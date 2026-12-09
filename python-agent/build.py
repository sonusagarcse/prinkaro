import argparse
import os
import shutil
import subprocess
import sys
from pathlib import Path

from config import APP_VERSION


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

    if with_installer or onedir:
        iss = write_inno_setup_script(root, APP_VERSION)
        print(f"Generated Inno Setup script: {iss}")
        iscc = shutil.which("ISCC")
        if with_installer and iscc:
            subprocess.check_call([iscc, str(iss)], cwd=str(root))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description="Build EazyPrynt Agent")
    parser.add_argument("--onedir", action="store_true", help="Build fast-launch folder bundle for Inno Setup")
    parser.add_argument("--installer", action="store_true", help="Generate/compile Inno Setup installer")
    args = parser.parse_args()
    build(onedir=args.onedir or args.installer, with_installer=args.installer)
