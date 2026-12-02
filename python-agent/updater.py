import hashlib
import os
import subprocess
import sys
from pathlib import Path
from typing import Optional

from api_client import PrintKaroApiClient
from config import APP_VERSION, get_app_data_dir


def parse_version(version_str: str) -> tuple[int, ...]:
    parts = []
    for seg in (version_str or "0.0.0").strip().lstrip("v").split("."):
        digits = "".join(ch for ch in seg if ch.isdigit())
        parts.append(int(digits) if digits else 0)
    return tuple(parts)


def is_newer_version(latest: str, current: str = APP_VERSION) -> bool:
    return parse_version(latest) > parse_version(current)


def download_and_verify_update(api: PrintKaroApiClient, download_url: str, expected_sha256: Optional[str]) -> Path:
    update_dir = get_app_data_dir() / "update"
    update_dir.mkdir(parents=True, exist_ok=True)
    target = update_dir / "PrintKaro-Agent-new.exe"

    api.download_file(download_url, target)

    if expected_sha256:
        actual = hashlib.sha256(target.read_bytes()).hexdigest().lower()
        if actual != expected_sha256.lower():
            target.unlink(missing_ok=True)
            raise RuntimeError("Downloaded update failed SHA-256 integrity verification.")

    return target


def apply_update_and_restart(new_exe: Path) -> bool:
    if not getattr(sys, "frozen", False):
        return False

    current_exe = Path(sys.executable)
    bat_path = new_exe.parent / "apply_update.bat"
    bat_content = (
        "@echo off\r\n"
        "set \"_MEIPASS=\"\r\n"
        "set \"_MEIPASS2=\"\r\n"
        "set \"_PYI_APPLICATION_HOME_DIR=\"\r\n"
        "set \"_PYI_PARENT_PROCESS_LEVEL=\"\r\n"
        "ping 127.0.0.1 -n 3 > nul\r\n"
        ":retry\r\n"
        f'move /Y "{new_exe}" "{current_exe}" > nul 2>&1\r\n'
        "if errorlevel 1 (\r\n"
        "    ping 127.0.0.1 -n 2 > nul\r\n"
        "    goto retry\r\n"
        ")\r\n"
        f'start "" "{current_exe}"\r\n'
        f'del "%~f0"\r\n'
    )
    bat_path.write_text(bat_content, encoding="utf-8")

    clean_env = {
        k: v for k, v in os.environ.items()
        if not k.startswith("_MEI") and not k.startswith("_PYI_")
    }
    subprocess.Popen(
        ["cmd.exe", "/c", str(bat_path)],
        env=clean_env,
        creationflags=0x08000000 | 0x00000008,
    )
    return True
