import base64
import json
import os
import subprocess
import sys
from dataclasses import asdict, dataclass, field
from pathlib import Path
from typing import Any
from urllib.parse import urlparse

from crypto_utils import dpapi_available, dpapi_protect, dpapi_unprotect

try:
    import winreg
except ImportError:
    winreg = None


APP_NAME = "EazyPrynt Agent"
APP_VERSION = "1.1.3"
# Optional build-time pinned root ECDSA public keys {key_id: pem}
PINNED_PUBLIC_KEYS: dict[str, str] = {}


def get_resource_path(relative_path: str) -> Path:
    base = Path(getattr(sys, "_MEIPASS", Path(__file__).resolve().parent))
    return base / relative_path


def get_app_data_dir() -> Path:
    base = os.environ.get("LOCALAPPDATA") or str(Path.home() / ".local" / "share")
    path = Path(base) / APP_NAME
    path.mkdir(parents=True, exist_ok=True)
    return path


def is_allowed_server_url(url: str) -> bool:
    parsed = urlparse((url or "").strip())
    if parsed.scheme == "https" and bool(parsed.netloc):
        return True
    if parsed.scheme == "http" and parsed.hostname in ("localhost", "127.0.0.1", "::1"):
        return True
    return False


def set_windows_autostart(enabled: bool) -> None:
    if winreg is None:
        return
    key_path = r"Software\Microsoft\Windows\CurrentVersion\Run"
    if getattr(sys, "frozen", False):
        val = f'"{sys.executable}" --tray'
    else:
        pyw = Path(sys.executable).with_name("pythonw.exe")
        py_bin = str(pyw if pyw.exists() else sys.executable)
        script = str(Path(__file__).resolve().parent / "main.py")
        val = f'"{py_bin}" "{script}" --tray'
    try:
        with winreg.OpenKey(winreg.HKEY_CURRENT_USER, key_path, 0, winreg.KEY_SET_VALUE) as key:
            if enabled:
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
    icon = str(get_resource_path("assets/printkaro.ico")).replace("'", "''")
    if getattr(sys, "frozen", False):
        target = str(sys.executable).replace("'", "''")
        args_line = ""
    else:
        pyw = Path(sys.executable).with_name("pythonw.exe")
        target = str(pyw if pyw.exists() else sys.executable).replace("'", "''")
        script = str(Path(__file__).resolve().parent / "main.py").replace("'", "''")
        args_line = f"$s.Arguments='\"{script}\"';"
    ps_cmd = (
        "$desk=[Environment]::GetFolderPath('Desktop');"
        "$lnk=Join-Path $desk 'EazyPrynt Agent.lnk';"
        "$s=(New-Object -COM WScript.Shell).CreateShortcut($lnk);"
        f"$s.TargetPath='{target}';"
        f"{args_line}"
        f"$s.IconLocation='{icon}';"
        "$s.Save()"
    )
    try:
        subprocess.run(["powershell", "-NoProfile", "-Command", ps_cmd], check=True, creationflags=0x08000000)
        return True
    except Exception:
        return False


def mask_license_key(code: str, visible_tail: int = 4) -> str:
    """Mask a license key preserving dashes while exposing only the last `visible_tail` characters."""
    raw = str(code or "").strip()
    if not raw:
        return ""
    alnum_indices = [i for i, ch in enumerate(raw) if ch.isalnum()]
    if len(alnum_indices) <= visible_tail:
        return "*" * len(raw)
    hide_upto = set(alnum_indices[:-visible_tail])
    return "".join("*" if i in hide_upto else ch for i, ch in enumerate(raw))


def _protect_token(token: str) -> str:
    if not token:
        return ""
    if dpapi_available():
        blob = dpapi_protect(token.encode("utf-8"))
        return "dpapi:" + base64.b64encode(blob).decode("ascii")
    return token


def _unprotect_token(stored: str) -> str:
    if not stored:
        return ""
    if stored.startswith("dpapi:"):
        if not dpapi_available():
            return ""
        raw = base64.b64decode(stored[6:])
        return dpapi_unprotect(raw).decode("utf-8")
    return stored


@dataclass
class AgentConfig:
    server_url: str = "https://eazyprynt.in"
    device_uid: str = ""
    device_name: str = ""
    device_token: str = ""
    shop_name: str = ""
    license_code: str = ""
    offline_grace_until: str = ""
    certificate: dict[str, Any] = field(default_factory=dict)
    offline_lease: dict[str, Any] = field(default_factory=dict)
    trusted_public_keys: dict[str, str] = field(default_factory=dict)
    last_trusted_server_time: str = ""
    last_monotonic_sec: float = 0.0
    key_protection_mode: str = ""
    poll_interval_sec: int = 5
    heartbeat_interval_sec: int = 30
    auto_start: bool = True
    autostart_initialized: bool = False
    start_minimized: bool = True
    cash_sound_enabled: bool = True
    paused_until: str = ""
    default_printer: str = ""
    skip_virtual_printers: bool = True
    desktop_shortcut_created: bool = False
    dismissed_broadcast_ids: list[int] = field(default_factory=list)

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
            if "server_url" in valid_fields and not is_allowed_server_url(str(valid_fields["server_url"])):
                valid_fields["server_url"] = cls.server_url
            if "device_token" in valid_fields:
                try:
                    valid_fields["device_token"] = _unprotect_token(str(valid_fields["device_token"]))
                except Exception:
                    valid_fields["device_token"] = ""
            return cls(**valid_fields)
        except Exception:
            return cls()

    def save(self) -> None:
        raw = asdict(self)
        raw["device_token"] = _protect_token(self.device_token)
        tmp = self.config_path().with_suffix(".tmp")
        tmp.write_text(json.dumps(raw, indent=2), encoding="utf-8")
        tmp.replace(self.config_path())
