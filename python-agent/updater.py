import hashlib
import os
import secrets
import subprocess
import sys
from pathlib import Path
from typing import Any, Callable, Optional

from api_client import PrintKaroApiClient
from config import APP_VERSION, PINNED_PUBLIC_KEYS, get_app_data_dir, is_allowed_server_url
from crypto_utils import verify_server_signature


class UpdateVerificationError(RuntimeError):
    """Raised when an update manifest or executable fails cryptographic verification."""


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
