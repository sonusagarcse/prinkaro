import subprocess
import sys
from pathlib import Path


def build():
    root = Path(__file__).parent
    icon_file = root / "assets" / "printkaro.ico"
    assets_dir = root / "assets"

    cmd = [
        sys.executable,
        "-m",
        "PyInstaller",
        "--noconfirm",
        "--onefile",
        "--windowed",
        "--name",
        "PrintKaro-Agent",
        f"--icon={icon_file}",
        f"--add-data={assets_dir};assets",
        str(root / "main.py"),
    ]
    subprocess.check_call(cmd, cwd=str(root))
    print("Build complete: dist/PrintKaro-Agent.exe")


if __name__ == "__main__":
    build()
