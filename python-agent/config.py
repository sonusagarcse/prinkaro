import json
import os
import subprocess
import sys
from dataclasses import asdict, dataclass
from pathlib import Path

try:
    import winreg
except ImportError:
    winreg = None


APP_NAME = "PrintKaroAgent"
APP_VERSION = "1.0.3"


def get_resource_path(relative_path: str) -> Path:
    base = Path(getattr(sys, "_MEIPASS", Path(__file__).resolve().parent))
    return base / relative_path


def get_app_data_dir() -> Path:
    base = os.environ.get("LOCALAPPDATA") or str(Path.home() / ".local" / "share")
    path = Path(base) / APP_NAME
    path.mkdir(parents=True, exist_ok=True)
    return path


def set_windows_autostart(enabled: bool) -> None:
    if winreg is None:
        return
    key_path = r"Software\Microsoft\Windows\CurrentVersion\Run"
    exe = sys.executable if getattr(sys, "frozen", False) else f'"{sys.executable}" "{Path(__file__).resolve().parent / "main.py"}"'
    try:
        with winreg.OpenKey(winreg.HKEY_CURRENT_USER, key_path, 0, winreg.KEY_SET_VALUE) as key:
            if enabled:
                val = f'"{exe}"' if getattr(sys, "frozen", False) else exe
                winreg.SetValueEx(key, APP_NAME, 0, winreg.REG_SZ, val)
            else:
                try:
                    winreg.DeleteValue(key, APP_NAME)
                except FileNotFoundError:
                    pass
    except OSError:
        pass


def create_desktop_shortcut() -> bool:
    if sys.platform != "win32":
        return False
    desktop = Path.home() / "Desktop"
    shortcut = desktop / "PrintKaro Agent.lnk"
    target = sys.executable if getattr(sys, "frozen", False) else str(Path(__file__).resolve().parent / "main.py")
    icon = str(get_resource_path("assets/printkaro.ico"))
    ps_cmd = (
        f'$s=(New-Object -COM WScript.Shell).CreateShortcut("{shortcut}");'
        f'$s.TargetPath="{target}";'
        f'$s.IconLocation="{icon}";'
        f'$s.Save()'
    )
    try:
        subprocess.run(["powershell", "-NoProfile", "-Command", ps_cmd], check=True, creationflags=0x08000000)
        return True
    except Exception:
        return False


@dataclass
class AgentConfig:
    server_url: str = "http://localhost/print_project/public"
    device_uid: str = ""
    device_name: str = ""
    device_token: str = ""
    shop_name: str = ""
    license_code: str = ""
    offline_grace_until: str = ""
    poll_interval_sec: int = 5
    heartbeat_interval_sec: int = 30
    auto_start: bool = False
    default_printer: str = ""

    @classmethod
    def config_path(cls) -> Path:
        return get_app_data_dir() / "config.json"

    @classmethod
    def load(cls) -> "AgentConfig":
        p = cls.config_path()
        if not p.exists():
            return cls()
        try:
            data = json.loads(p.read_text(encoding="utf-8"))
            valid_fields = {k: v for k, v in data.items() if k in cls.__dataclass_fields__}
            return cls(**valid_fields)
        except Exception:
            return cls()

    def save(self) -> None:
        self.config_path().write_text(json.dumps(asdict(self), indent=2), encoding="utf-8")
