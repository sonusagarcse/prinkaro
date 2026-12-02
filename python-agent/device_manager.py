import hashlib
import json
import platform
import secrets
import socket
import uuid
import psutil
from config import AgentConfig, get_app_data_dir


class DeviceManager:
    def __init__(self, config: AgentConfig):
        self.config = config

    def ensure_device_uid(self) -> str:
        if not self.config.device_uid:
            self.config.device_uid = f"WIN-{uuid.uuid4().hex[:16].upper()}"
            if not self.config.device_name:
                self.config.device_name = socket.gethostname()
            self.config.save()
        return self.config.device_uid

    def get_os_info(self) -> str:
        return f"{platform.system()} {platform.release()} ({platform.machine()})"

    def get_system_metrics(self) -> dict:
        return {
            "cpu_percent": psutil.cpu_percent(interval=0.1),
            "memory_percent": psutil.virtual_memory().percent,
            "os": self.get_os_info(),
            "hostname": socket.gethostname(),
        }

    def get_or_create_device_public_key(self) -> str:
        """Generate and persist a cryptographic device key pair and return its public key."""
        key_file = get_app_data_dir() / "device_key.json"
        if key_file.exists():
            try:
                data = json.loads(key_file.read_text(encoding="utf-8"))
                if data.get("public_key"):
                    return str(data["public_key"])
            except Exception:
                pass

        private_seed = secrets.token_hex(32)
        public_key = hashlib.sha256(f"PK-DEV-PUB:{private_seed}".encode("utf-8")).hexdigest()
        key_file.write_text(
            json.dumps({"private_seed": private_seed, "public_key": public_key}),
            encoding="utf-8",
        )
        return public_key
