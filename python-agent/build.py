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
UninstallDisplayIcon={{app}}\\PrintKaro-Agent.exe

[Files]
Source: "dist\\PrintKaro-Agent\\*"; DestDir: "{{app}}"; Flags: ignoreversion recursesubdirs createallsubdirs

[Icons]
Name: "{{group}}\\EazyPrynt Agent"; Filename: "{{app}}\\PrintKaro-Agent.exe"
Name: "{{autodesktop}}\\EazyPrynt Agent"; Filename: "{{app}}\\PrintKaro-Agent.exe"
Name: "{{userstartup}}\\EazyPrynt Agent"; Filename: "{{app}}\\PrintKaro-Agent.exe"; Parameters: "--tray"

[Run]
Filename: "{{app}}\\PrintKaro-Agent.exe"; Description: "Launch EazyPrynt Agent"; Flags: nowait postinstall skipifsilent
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
        "PrintKaro-Agent",
        f"--icon={icon_file}",
        f"--add-data={assets_dir};assets",
        str(root / "main.py"),
    ]
    subprocess.check_call(cmd, cwd=str(root))

    out_exe = (root / "dist" / "PrintKaro-Agent" / "PrintKaro-Agent.exe") if onedir else (root / "dist" / "PrintKaro-Agent.exe")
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
