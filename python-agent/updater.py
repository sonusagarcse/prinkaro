import hashlib
import json
import os
import secrets
import shutil
import subprocess
import sys
from pathlib import Path
from typing import Any, Callable, Optional
from urllib.parse import quote

from api_client import DownloadCancelledError, PrintKaroApiClient
from config import APP_VERSION, PINNED_PUBLIC_KEYS, get_app_data_dir, is_allowed_server_url
from crypto_utils import verify_server_signature


class UpdateVerificationError(RuntimeError):
    """Raised when an update manifest or executable fails cryptographic verification."""


def is_onedir_install() -> bool:
    """Return True when running from a PyInstaller --onedir folder install (has sibling _internal dir)."""
    if not getattr(sys, "frozen", False):
        return False
    install_dir = Path(sys.executable).resolve().parent
    return (install_dir / "_internal").is_dir()


def _sha256_file(path: Path) -> str:
    sha = hashlib.sha256()
    with open(path, "rb") as f:
        for chunk in iter(lambda: f.read(65536), b""):
            sha.update(chunk)
    return sha.hexdigest().lower()


def _is_safe_rel_path(rel_path: str) -> bool:
    norm = (rel_path or "").replace("\\", "/").strip()
    if not norm or norm.startswith("/") or "\x00" in norm:
        return False
    parts = norm.split("/")
    if any(p in ("", ".", "..") for p in parts):
        return False
    if any(ch in norm for ch in (":", '"', "%", "&", "|", "^", "\n", "\r")):
        return False
    return True


def verify_delta_manifest(
    ver_data: dict[str, Any],
    trusted_public_keys: dict[str, str],
    current_version: str = APP_VERSION,
) -> Optional[dict[str, Any]]:
    """Verify signed delta_manifest envelope if server provides one. Returns None if absent."""
    dm = ver_data.get("delta_manifest")
    if not isinstance(dm, dict):
        return None

    keys = PINNED_PUBLIC_KEYS or trusted_public_keys or ver_data.get("public_keys") or {}
    if not verify_server_signature(dm, dm.get("signature"), keys):
        raise UpdateVerificationError("Delta manifest signature invalid or unknown signing key.")

    latest = str(dm.get("version") or "")
    min_supported = str(dm.get("min_supported_version") or "0.0.0")
    if parse_version(latest) <= parse_version(current_version):
        return None
    if parse_version(latest) < parse_version(min_supported):
        raise UpdateVerificationError(f"Delta version v{latest} is below minimum supported v{min_supported}.")

    manifest_sha = str(dm.get("manifest_sha256") or "").strip().lower()
    if len(manifest_sha) != 64:
        raise UpdateVerificationError("Delta manifest is missing a valid manifest_sha256.")

    manifest_url = str(dm.get("manifest_url") or "")
    file_base_url = str(dm.get("file_base_url") or "")
    if not is_allowed_server_url(manifest_url) or not is_allowed_server_url(file_base_url):
        raise UpdateVerificationError("Delta update URLs failed HTTPS / allowed origin policy.")

    return dm


def download_and_verify_delta_update(
    api: PrintKaroApiClient,
    ver_data: dict[str, Any],
    trusted_public_keys: Optional[dict[str, str]] = None,
    progress_callback: Optional[Callable[[int, int], None]] = None,
    stage_callback: Optional[Callable[[str], None]] = None,
    cancel_check: Optional[Callable[[], bool]] = None,
) -> Optional[Path]:
    """
    Download ONLY changed/missing files for a --onedir installation.
    Returns path to delta plan JSON if a delta update is staged, or None if delta is not applicable
    (caller should fall back to full EXE update).
    """
    if not is_onedir_install():
        return None

    dm = verify_delta_manifest(ver_data, trusted_public_keys or {}, APP_VERSION)
    if dm is None:
        return None

    install_dir = Path(sys.executable).resolve().parent
    if not os.access(install_dir, os.W_OK):
        raise PermissionError(
            f"Install directory '{install_dir}' is not writable without administrator rights. Run the EazyPrynt installer to upgrade."
        )

    if stage_callback:
        stage_callback("verifying_manifest")

    update_root = get_app_data_dir() / "update"
    delta_root = update_root / "delta"
    if delta_root.exists():
        shutil.rmtree(delta_root, ignore_errors=True)
    files_stage = delta_root / "files"
    files_stage.mkdir(parents=True, exist_ok=True)

    manifest_tmp = delta_root / "onedir-manifest.json"
    api.download_file(str(dm["manifest_url"]), manifest_tmp, cancel_check=cancel_check)
    actual_manifest_sha = _sha256_file(manifest_tmp)
    if actual_manifest_sha != str(dm["manifest_sha256"]).strip().lower():
        shutil.rmtree(delta_root, ignore_errors=True)
        raise UpdateVerificationError("Downloaded delta manifest failed SHA-256 verification.")

    parsed = json.loads(manifest_tmp.read_text(encoding="utf-8"))
    manifest_files = parsed.get("files") or []
    if not isinstance(manifest_files, list) or not manifest_files:
        shutil.rmtree(delta_root, ignore_errors=True)
        return None

    # Compare every manifest entry against local install_dir to find ONLY changed/missing files
    changed: list[dict[str, Any]] = []
    for entry in manifest_files:
        rel = str(entry.get("path") or "").replace("\\", "/")
        expected_sha = str(entry.get("sha256") or "").strip().lower()
        expected_size = int(entry.get("size") or 0)
        if not _is_safe_rel_path(rel) or len(expected_sha) != 64:
            shutil.rmtree(delta_root, ignore_errors=True)
            raise UpdateVerificationError(f"Unsafe entry in delta manifest: {rel}")

        local_file = (install_dir / rel).resolve()
        if not local_file.is_relative_to(install_dir):
            shutil.rmtree(delta_root, ignore_errors=True)
            raise UpdateVerificationError(f"Path escape blocked in delta manifest: {rel}")

        needs_dl = True
        if local_file.is_file() and local_file.stat().st_size == expected_size:
            if _sha256_file(local_file) == expected_sha:
                needs_dl = False
        if needs_dl:
            changed.append({"path": rel, "size": expected_size, "sha256": expected_sha})

    total_changed_bytes = sum(max(1, int(c["size"])) for c in changed)
    file_base = str(dm["file_base_url"])
    sep = "&" if "?" in file_base else "?"

    if stage_callback:
        stage_callback("downloading")

    downloaded_so_far = 0
    for c in changed:
        if cancel_check and cancel_check():
            shutil.rmtree(delta_root, ignore_errors=True)
            raise DownloadCancelledError("Update download cancelled by user.")
        rel = c["path"]
        url = f"{file_base}{sep}path={quote(rel, safe='/')}"
        dest = (files_stage / rel).resolve()
        if not dest.is_relative_to(files_stage.resolve()):
            shutil.rmtree(delta_root, ignore_errors=True)
            raise UpdateVerificationError(f"Unsafe staging path for {rel}")
        dest.parent.mkdir(parents=True, exist_ok=True)

        base_done = downloaded_so_far

        def _file_prog(dl: int, _total: int, _base: int = base_done) -> None:
            if progress_callback:
                progress_callback(min(total_changed_bytes, _base + int(dl)), total_changed_bytes)

        api.download_file(url, dest, progress_callback=_file_prog, cancel_check=cancel_check)
        actual_sha = _sha256_file(dest)
        if actual_sha != c["sha256"]:
            shutil.rmtree(delta_root, ignore_errors=True)
            raise UpdateVerificationError(f"Downloaded file failed SHA-256 check: {rel}")
        downloaded_so_far += max(1, int(c["size"]))
        if progress_callback:
            progress_callback(min(total_changed_bytes, downloaded_so_far), total_changed_bytes)

    if stage_callback:
        stage_callback("verifying_integrity")

    plan_path = delta_root / "delta-plan.json"
    plan = {
        "mode": "delta",
        "version": str(parsed.get("version") or dm.get("version") or ""),
        "install_dir": str(install_dir),
        "staging_dir": str(files_stage.resolve()),
        "exe_path": str(Path(sys.executable).resolve()),
        "files": [c["path"] for c in changed],
    }
    plan_path.write_text(json.dumps(plan, indent=2), encoding="utf-8")
    return plan_path


def apply_delta_update_and_restart(plan_path: Path) -> bool:
    """Apply staged changed files over a --onedir installation via hidden PowerShell and relaunch."""
    if not is_onedir_install():
        return False

    plan = json.loads(plan_path.read_text(encoding="utf-8"))
    install_dir = Path(plan["install_dir"]).resolve()
    staging_dir = Path(plan["staging_dir"]).resolve()
    exe_path = Path(plan["exe_path"]).resolve()

    for label, p in (("install dir", install_dir), ("staging dir", staging_dir), ("exe", exe_path)):
        s = str(p)
        if any(ch in s for ch in ('%', '"', "\n", "\r", "&", "|", "^")):
            raise RuntimeError(f"Unsafe characters in {label} path.")

    if not os.access(install_dir, os.W_OK):
        raise PermissionError(f"Install directory '{install_dir}' is not writable without administrator rights.")

    ps_src = str(staging_dir).replace("'", "''")
    ps_dst = str(install_dir).replace("'", "''")
    ps_exe = str(exe_path).replace("'", "''")
    ps_delta = str(plan_path.parent.resolve()).replace("'", "''")

    ps_script = (
        "$ErrorActionPreference = 'SilentlyContinue'; "
        "Start-Sleep -Milliseconds 1400; "
        f"$src = '{ps_src}'; $dst = '{ps_dst}'; $exe = '{ps_exe}'; "
        "for ($i = 0; $i -lt 30; $i++) { "
        "  try { "
        "    Get-ChildItem -LiteralPath $src -Recurse -File | ForEach-Object { "
        "      $rel = $_.FullName.Substring($src.Length).TrimStart('\\'); "
        "      $target = Join-Path $dst $rel; "
        "      $tdir = Split-Path -Parent $target; "
        "      if (-not (Test-Path -LiteralPath $tdir)) { New-Item -ItemType Directory -Path $tdir -Force | Out-Null }; "
        "      Copy-Item -LiteralPath $_.FullName -Destination $target -Force -ErrorAction Stop "
        "    }; "
        f"    Remove-Item -LiteralPath '{ps_delta}' -Recurse -Force -ErrorAction SilentlyContinue; "
        "    Start-Sleep -Milliseconds 350; "
        "    Start-Process -FilePath $exe -ArgumentList '--updated'; "
        "    break "
        "  } catch { Start-Sleep -Milliseconds 600 } "
        "}"
    )

    clean_env = {
        k: v for k, v in os.environ.items()
        if not k.startswith("_MEI") and not k.startswith("_PYI_")
    }
    startupinfo = subprocess.STARTUPINFO()
    startupinfo.dwFlags |= subprocess.STARTF_USESHOWWINDOW
    startupinfo.wShowWindow = 0

    subprocess.Popen(
        [
            "powershell.exe",
            "-NoProfile",
            "-NonInteractive",
            "-WindowStyle",
            "Hidden",
            "-Command",
            ps_script,
        ],
        env=clean_env,
        startupinfo=startupinfo,
        stdin=subprocess.DEVNULL,
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
        close_fds=True,
        creationflags=0x08000000,
    )
    return True


def parse_version(version_str: str) -> tuple[int, ...]:
    parts = []
    for seg in (version_str or "0.0.0").strip().lstrip("v").split("."):
        digits = "".join(ch for ch in seg if ch.isdigit())
        parts.append(int(digits) if digits else 0)
    return tuple(parts)


def is_newer_version(latest: str, current: str = APP_VERSION) -> bool:
    return parse_version(latest) > parse_version(current)


def verify_update_manifest(
    ver_data: dict[str, Any],
    trusted_public_keys: dict[str, str],
    current_version: str = APP_VERSION,
) -> dict[str, Any]:
    manifest = ver_data.get("manifest")
    if not isinstance(manifest, dict):
        raise UpdateVerificationError("Server did not return a signed update manifest.")

    # Never allow an unauthenticated /version payload to override pinned or stored trust keys
    keys = PINNED_PUBLIC_KEYS or trusted_public_keys or ver_data.get("public_keys") or {}
    if not verify_server_signature(manifest, manifest.get("signature"), keys):
        raise UpdateVerificationError("Update manifest cryptographic signature invalid or unknown signing key.")

    latest = str(manifest.get("version") or "")
    min_supported = str(manifest.get("min_supported_version") or "0.0.0")
    if parse_version(latest) <= parse_version(current_version):
        raise UpdateVerificationError(f"Blocked update downgrade or same-version install (v{latest} <= v{current_version}).")
    if parse_version(latest) < parse_version(min_supported):
        raise UpdateVerificationError(f"Manifest version v{latest} is below minimum supported v{min_supported}.")

    if not manifest.get("sha256") or len(str(manifest["sha256"]).strip()) != 64:
        raise UpdateVerificationError("Signed update manifest is missing a valid SHA-256 package digest.")

    dl_url = str(manifest.get("download_url") or "")
    if not is_allowed_server_url(dl_url):
        raise UpdateVerificationError("Update download URL failed HTTPS / allowed origin policy.")

    return manifest


def verify_windows_authenticode(file_path: Path) -> bool:
    """Verify Authenticode publisher signature on Windows when signed releases are distributed."""
    if sys.platform != "win32":
        return True
    try:
        escaped = str(file_path).replace("'", "''")
        res = subprocess.run(
            ["powershell", "-NoProfile", "-Command", f"(Get-AuthenticodeSignature -FilePath '{escaped}').Status"],
            capture_output=True,
            text=True,
            timeout=10,
            creationflags=0x08000000,
        )
        return res.returncode == 0 and res.stdout.strip() == "Valid"
    except Exception:
        return False


def download_and_verify_update(
    api: PrintKaroApiClient,
    ver_data: dict[str, Any],
    trusted_public_keys: Optional[dict[str, str]] = None,
    require_authenticode: bool = False,
    progress_callback: Optional[Callable[[int, int], None]] = None,
    stage_callback: Optional[Callable[[str], None]] = None,
    cancel_check: Optional[Callable[[], bool]] = None,
) -> Path:
    if stage_callback:
        stage_callback("verifying_manifest")
    manifest = verify_update_manifest(ver_data, trusted_public_keys or {}, APP_VERSION)
    download_url = str(manifest["download_url"])
    expected_sha256 = str(manifest["sha256"]).strip().lower()

    if getattr(sys, "frozen", False):
        current_exe = Path(sys.executable)
        if not os.access(current_exe.parent, os.W_OK):
            raise PermissionError(
                f"Install directory '{current_exe.parent}' is not writable without administrator rights. Run the EazyPrynt installer to upgrade."
            )

    update_dir = get_app_data_dir() / "update"
    update_dir.mkdir(parents=True, exist_ok=True)
    target = (update_dir / "EazyPrynt-Agent-new.exe").resolve()
    if not target.is_relative_to(update_dir.resolve()):
        raise UpdateVerificationError("Unsafe update staging path.")

    if stage_callback:
        stage_callback("downloading")

    if progress_callback is not None or cancel_check is not None:
        api.download_file(
            download_url,
            target,
            progress_callback=progress_callback,
            cancel_check=cancel_check,
        )
    else:
        api.download_file(download_url, target)

    if stage_callback:
        stage_callback("verifying_integrity")

    # Mandatory streaming SHA-256 verification
    sha = hashlib.sha256()
    with open(target, "rb") as f:
        for chunk in iter(lambda: f.read(65536), b""):
            sha.update(chunk)
    actual = sha.hexdigest().lower()

    if actual != expected_sha256:
        target.unlink(missing_ok=True)
        raise UpdateVerificationError("Downloaded update failed SHA-256 integrity verification.")

    if require_authenticode and not verify_windows_authenticode(target):
        target.unlink(missing_ok=True)
        raise UpdateVerificationError("Downloaded executable failed Windows Authenticode publisher signature check.")

    return target


def apply_update_and_restart(new_exe: Path) -> bool:
    if not getattr(sys, "frozen", False):
        return False

    current_exe = Path(sys.executable)
    for label, p in (("current executable", current_exe), ("update executable", new_exe)):
        s = str(p)
        if any(ch in s for ch in ('%', '"', "\n", "\r", "&", "|", "^")):
            raise RuntimeError(f"Unsafe characters in {label} path.")

    if not os.access(current_exe.parent, os.W_OK):
        raise PermissionError(
            f"Install directory '{current_exe.parent}' is not writable without administrator rights. Run the PrintKaro installer to upgrade."
        )

    ps_cur = str(current_exe).replace("'", "''")
    ps_new = str(new_exe).replace("'", "''")
    ps_script = (
        "$ErrorActionPreference = 'SilentlyContinue'; "
        "Start-Sleep -Milliseconds 1200; "
        f"$src = '{ps_new}'; $dst = '{ps_cur}'; "
        "for ($i = 0; $i -lt 30; $i++) { "
        "  try { "
        "    Move-Item -LiteralPath $src -Destination $dst -Force -ErrorAction Stop; "
        "    Start-Sleep -Milliseconds 400; "
        "    Start-Process -FilePath $dst -ArgumentList '--updated'; "
        "    break "
        "  } catch { Start-Sleep -Milliseconds 500 } "
        "}"
    )

    clean_env = {
        k: v for k, v in os.environ.items()
        if not k.startswith("_MEI") and not k.startswith("_PYI_")
    }
    startupinfo = subprocess.STARTUPINFO()
    startupinfo.dwFlags |= subprocess.STARTF_USESHOWWINDOW
    startupinfo.wShowWindow = 0

    subprocess.Popen(
        [
            "powershell.exe",
            "-NoProfile",
            "-NonInteractive",
            "-WindowStyle",
            "Hidden",
            "-Command",
            ps_script,
        ],
        env=clean_env,
        startupinfo=startupinfo,
        stdin=subprocess.DEVNULL,
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
        close_fds=True,
        creationflags=0x08000000,
    )
    return True
