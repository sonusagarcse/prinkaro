import argparse
import hashlib
import json
import os
import shutil
import subprocess
import sys
import zipfile
from pathlib import Path

from config import APP_VERSION


def generate_onedir_manifest_and_zip(onedir_path: Path, version: str) -> tuple[Path, Path]:
    """Generate SHA-256 delta manifest JSON inside dist/EazyPrynt-Agent/ and a single uploadable ZIP."""
    files_list = []
    total_bytes = 0
    for fpath in sorted(onedir_path.rglob("*")):
        if not fpath.is_file():
            continue
        rel = fpath.relative_to(onedir_path).as_posix()
        if rel == "onedir-manifest.json":
            continue
        size = fpath.stat().st_size
        sha = hashlib.sha256()
        with open(fpath, "rb") as fh:
            for chunk in iter(lambda: fh.read(65536), b""):
                sha.update(chunk)
        files_list.append({
            "path": rel,
            "size": size,
            "sha256": sha.hexdigest().lower(),
        })
        total_bytes += size

    manifest = {
        "version": version,
        "total_files": len(files_list),
        "total_bytes": total_bytes,
        "files": files_list,
    }
    manifest_path = onedir_path / "onedir-manifest.json"
    manifest_path.write_text(json.dumps(manifest, indent=2), encoding="utf-8")

    zip_path = onedir_path.parent / f"EazyPrynt-Agent-v{version}-onedir.zip"
    with zipfile.ZipFile(zip_path, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=6) as zf:
        for entry in files_list:
            zf.write(onedir_path / entry["path"], arcname=entry["path"])
        zf.write(manifest_path, arcname="onedir-manifest.json")

    return manifest_path, zip_path


def write_inno_setup_script(root: Path, version: str) -> Path:
    iss_path = root / "installer.iss"
    iss_content = f"""; Inno Setup script for EazyPrynt Agent v{version}
[Setup]
AppName=EazyPrynt Agent
AppVersion={version}
AppPublisher=EazyPrynt
DefaultDirName={{localappdata}}\\Programs\\EazyPrynt Agent
DefaultGroupName=EazyPrynt Agent
OutputDir=dist
OutputBaseFilename=EazyPrynt-Agent-Setup-v{version}
Compression=lzma
SolidCompression=yes
PrivilegesRequired=lowest
SetupIconFile=assets\\printkaro.ico
UninstallDisplayIcon={{app}}\\EazyPrynt-Agent.exe

[Files]
Source: "dist\\EazyPrynt-Agent\\*"; DestDir: "{{app}}"; Flags: ignoreversion recursesubdirs createallsubdirs

[Icons]
Name: "{{group}}\\EazyPrynt Agent"; Filename: "{{app}}\\EazyPrynt-Agent.exe"
Name: "{{autodesktop}}\\EazyPrynt Agent"; Filename: "{{app}}\\EazyPrynt-Agent.exe"
Name: "{{userstartup}}\\EazyPrynt Agent"; Filename: "{{app}}\\EazyPrynt-Agent.exe"; Parameters: "--tray"

[Run]
Filename: "{{app}}\\EazyPrynt-Agent.exe"; Description: "Launch EazyPrynt Agent"; Flags: nowait postinstall skipifsilent
"""
    iss_path.write_text(iss_content, encoding="utf-8")
    return iss_path


def sign_binary_if_configured(exe_path: Path) -> None:
    pfx = os.environ.get("EP_CODESIGN_PFX", "").strip()
    pwd = os.environ.get("EP_CODESIGN_PASSWORD", "")
    if not pfx or not exe_path.exists():
        return
    signtool = shutil.which("signtool") or "signtool"
    cmd = [
        signtool,
        "sign",
        "/fd",
        "SHA256",
        "/tr",
        "http://timestamp.digicert.com",
        "/td",
        "SHA256",
        "/f",
        pfx,
    ]
    if pwd:
        cmd.extend(["/p", pwd])
    cmd.append(str(exe_path))
    subprocess.check_call(cmd)


def build(onedir: bool = False, with_installer: bool = False) -> None:
    root = Path(__file__).parent
    icon_file = root / "assets" / "printkaro.ico"
    assets_dir = root / "assets"

    mode_flag = "--onedir" if onedir else "--onefile"
    cmd = [
        sys.executable,
        "-m",
        "PyInstaller",
        "--noconfirm",
        mode_flag,
        "--windowed",
        "--name",
        "EazyPrynt-Agent",
        f"--icon={icon_file}",
        f"--add-data={assets_dir};assets",
    ]

    # Exclude unused heavy packages to keep EXE smaller, faster to extract, and lighter on RAM
    for unused_mod in (
        "numpy",
        "pandas",
        "matplotlib",
        "scipy",
        "tkinter",
        "PySide6.QtQml",
        "PySide6.QtQuick",
        "PySide6.QtWebEngineCore",
        "PySide6.QtWebEngineWidgets",
        "PySide6.QtMultimedia",
        "PySide6.Qt3DCore",
        "PySide6.QtSql",
    ):
        cmd.extend(["--exclude-module", unused_mod])

    # Ensure MFC / VC++ runtime DLLs are self-contained inside the agent package
    system32 = Path(os.environ.get("SystemRoot", r"C:\Windows")) / "System32"
    for dll_name in ("mfc140u.dll", "mfc140.dll", "mfc140enu.dll", "vcruntime140.dll", "vcruntime140_1.dll", "msvcp140.dll"):
        dll_path = system32 / dll_name
        if dll_path.exists():
            cmd.append(f"--add-binary={dll_path};.")
            if dll_name.startswith("mfc140"):
                cmd.append(f"--add-binary={dll_path};pythonwin")

    cmd.append(str(root / "main.py"))
    subprocess.check_call(cmd, cwd=str(root))

    out_exe = (root / "dist" / "EazyPrynt-Agent" / "EazyPrynt-Agent.exe") if onedir else (root / "dist" / "EazyPrynt-Agent.exe")
    sign_binary_if_configured(out_exe)
    print(f"Build complete ({mode_flag}): {out_exe}")

    if onedir:
        manifest_path, zip_path = generate_onedir_manifest_and_zip(root / "dist" / "EazyPrynt-Agent", APP_VERSION)
        print(f"Generated delta manifest: {manifest_path}")
        print(f"Generated onedir bundle ZIP: {zip_path}")

    if with_installer or onedir:
        iss = write_inno_setup_script(root, APP_VERSION)
        print(f"Generated Inno Setup script: {iss}")
        iscc = shutil.which("ISCC") or next(
            (
                str(p)
                for p in (
                    Path(os.environ.get("ProgramFiles(x86)", r"C:\Program Files (x86)")) / "Inno Setup 6" / "ISCC.exe",
                    Path(os.environ.get("ProgramFiles", r"C:\Program Files")) / "Inno Setup 6" / "ISCC.exe",
                    Path(os.environ.get("LOCALAPPDATA", "")) / "Programs" / "Inno Setup 6" / "ISCC.exe",
                )
                if p.is_file()
            ),
            None,
        )
        if with_installer and iscc:
            subprocess.check_call([iscc, str(iss)], cwd=str(root))
        elif with_installer:
            raise RuntimeError("Inno Setup compiler (ISCC.exe) not found. Install Inno Setup 6 to build Setup.exe.")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description="Build EazyPrynt Agent")
    parser.add_argument("--onedir", action="store_true", help="Build fast-launch folder bundle for Inno Setup")
    parser.add_argument("--installer", action="store_true", help="Generate/compile Inno Setup installer")
    args = parser.parse_args()
    build(onedir=args.onedir or args.installer, with_installer=args.installer)
