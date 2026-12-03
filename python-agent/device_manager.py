import base64
import ctypes
import hashlib
import json
import os
import platform
import socket
import sys
import uuid
from pathlib import Path
from typing import Optional

import psutil
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import ec

from config import AgentConfig, get_app_data_dir
from crypto_utils import dpapi_available, dpapi_protect, dpapi_unprotect, public_key_fingerprint


class DeviceKeyCorruptedError(RuntimeError):
    """Raised when an activated device's key material is missing, corrupted, or belongs to a different PC."""


class DeviceManager:
    def __init__(self, config: AgentConfig):
        self.config = config
        self._last_mode: str = config.key_protection_mode or ""

    @staticmethod
    def is_tpm_available() -> bool:
        if sys.platform != "win32":
            return False
        try:
            ncrypt = ctypes.windll.ncrypt
            h_prov = ctypes.c_void_p()
            status = ncrypt.NCryptOpenStorageProvider(
                ctypes.byref(h_prov),
                "Microsoft Platform Crypto Provider",
                0,
            )
            if status == 0 and h_prov.value:
                ncrypt.NCryptFreeObject(h_prov)
                return True
        except Exception:
            return False
        return False

    def ensure_device_uid(self) -> str:
        if not self.config.device_uid:
            self.config.device_uid = f"WIN-{uuid.uuid4().hex[:16].upper()}"
            if not self.config.device_name:
                self.config.device_name = socket.gethostname()
            self.config.save()
        return self.config.device_uid

    def get_os_info(self) -> str:
        return f"{platform.system()} {platform.release()} ({platform.machine()})"

    def get_hardware_fingerprint(self) -> str:
        """Informational machine identifier only — never used as authentication secret."""
        machine_guid = ""
        if sys.platform == "win32":
            try:
                import winreg
                with winreg.OpenKey(winreg.HKEY_LOCAL_MACHINE, r"SOFTWARE\Microsoft\Cryptography") as key:
                    machine_guid, _ = winreg.QueryValueEx(key, "MachineGuid")
            except Exception:
                machine_guid = ""
        parts = [
            str(machine_guid),
            platform.node(),
            platform.machine(),
            str(uuid.getnode()),
        ]
        return hashlib.sha256("|".join(parts).encode("utf-8")).hexdigest()

    def get_system_metrics(self) -> dict:
        return {
            "cpu_percent": psutil.cpu_percent(interval=0.1),
            "memory_percent": psutil.virtual_memory().percent,
            "os": self.get_os_info(),
            "hostname": socket.gethostname(),
            "key_protection_mode": self.get_protection_mode(),
        }

    def get_protection_mode(self) -> str:
        if self._last_mode:
            return self._last_mode
        if self.key_bin_path().exists():
            return "dpapi" if dpapi_available() else "software"
        return "tpm_cng" if self.is_tpm_available() else ("dpapi" if dpapi_available() else "software")

    def key_bin_path(self) -> Path:
        return get_app_data_dir() / "device_key.bin"

    def key_pub_path(self) -> Path:
        return get_app_data_dir() / "device_key.pub.pem"

    def _load_private_key(self) -> Optional[ec.EllipticCurvePrivateKey]:
        bin_path = self.key_bin_path()
        if not bin_path.exists():
            return None

        raw = bin_path.read_bytes()
        try:
            if raw.startswith(b"DPAPI1:"):
                pem_bytes = dpapi_unprotect(raw[7:])
                self._last_mode = "dpapi"
            elif raw.startswith(b"SW1:"):
                # Non-Windows fallback ONLY (never written as plaintext on Windows)
                pem_bytes = base64.b64decode(raw[4:])
                self._last_mode = "software"
            else:
                raise DeviceKeyCorruptedError("Unrecognized protected key container format.")

            priv = serialization.load_pem_private_key(pem_bytes, password=None)
            if not isinstance(priv, ec.EllipticCurvePrivateKey):
                raise DeviceKeyCorruptedError("Key container does not hold an ECDSA key.")
            return priv
        except DeviceKeyCorruptedError:
            raise
        except Exception as exc:
            raise DeviceKeyCorruptedError(
                f"Device private key could not be decrypted (machine/user mismatch or tampered file): {exc}"
            ) from exc

    def get_or_create_device_public_key(self) -> str:
        """Generate or load an ECDSA P-256 keypair protected by Windows DPAPI (or non-exportable store).
        Never silently overwrites an active device's missing/corrupted private key!
        """
        bin_path = self.key_bin_path()
        pub_path = self.key_pub_path()

        # Scrub any legacy plaintext private_seed file
        legacy_json = get_app_data_dir() / "device_key.json"
        if legacy_json.exists():
            try:
                legacy_json.unlink()
            except OSError:
                pass

        if bin_path.exists():
            priv = self._load_private_key()
            if priv is None:
                raise DeviceKeyCorruptedError("Device key file unreadable.")
            pub_pem = priv.public_key().public_bytes(
                serialization.Encoding.PEM,
                serialization.PublicFormat.SubjectPublicKeyInfo,
            ).decode("utf-8").strip()
            pub_path.write_text(pub_pem, encoding="utf-8")
            return pub_pem

        # Guard against silent key regeneration when device already holds an active token
        if self.config.device_token and self.config.certificate:
            raise DeviceKeyCorruptedError(
                "Missing protected device private key for already-activated device. Recovery or transfer required."
            )

        priv = ec.generate_private_key(ec.SECP256R1())
        priv_pem = priv.private_bytes(
            serialization.Encoding.PEM,
            serialization.PrivateFormat.PKCS8,
            serialization.NoEncryption(),
        )
        pub_pem = priv.public_key().public_bytes(
            serialization.Encoding.PEM,
            serialization.PublicFormat.SubjectPublicKeyInfo,
        ).decode("utf-8").strip()

        if dpapi_available():
            protected = b"DPAPI1:" + dpapi_protect(priv_pem)
            mode = "dpapi"
        else:
            protected = b"SW1:" + base64.b64encode(priv_pem)
            mode = "software"

        bin_path.write_bytes(protected)
        pub_path.write_text(pub_pem, encoding="utf-8")

        self._last_mode = mode
        if self.config.key_protection_mode != mode:
            self.config.key_protection_mode = mode
            self.config.save()

        return pub_pem

    def get_public_key_fingerprint(self) -> str:
        pub = self.get_or_create_device_public_key()
        return public_key_fingerprint(pub)

    def sign_challenge(self, challenge_id: str, challenge: str, device_uid: str, action: str) -> str:
        """Sign server challenge digest using device ECDSA P-256 private key (matches PHP verifyAndConsumeDeviceChallenge)."""
        priv = self._load_private_key()
        if priv is None:
            raise DeviceKeyCorruptedError("Cannot sign challenge: device private key unavailable.")

        challenge_hash = hashlib.sha256(challenge.encode("utf-8")).hexdigest()
        message = f"{challenge_id}|{challenge_hash}|{device_uid}|{action}".encode("utf-8")
        der_sig = priv.sign(message, ec.ECDSA(hashes.SHA256()))
        return base64.b64encode(der_sig).decode("ascii")
