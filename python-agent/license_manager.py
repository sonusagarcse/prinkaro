from datetime import datetime, timezone
from api_client import ApiError, PrintKaroApiClient
from config import AgentConfig
from device_manager import DeviceManager


class LicenseManager:
    def __init__(self, config: AgentConfig, api: PrintKaroApiClient, device_mgr: DeviceManager):
        self.config = config
        self.api = api
        self.device_mgr = device_mgr

    def is_activated(self) -> bool:
        return bool(self.config.device_token and self.config.device_uid)

    def activate(self, license_key: str) -> dict:
        uid = self.device_mgr.ensure_device_uid()
        key = license_key.strip()
        if key.upper().startswith("PKT-"):
            return self.activate_with_transfer(key)

        res = self.api.activate_license(
            license_key=key,
            device_uid=uid,
            device_name=self.config.device_name or uid,
            os_info=self.device_mgr.get_os_info(),
        )
        return self._store_activation_result(uid, res)

    def activate_with_transfer(self, transfer_token: str) -> dict:
        uid = self.device_mgr.ensure_device_uid()
        pub_key = self.device_mgr.get_or_create_device_public_key()
        res = self.api.activate_transfer(
            transfer_token=transfer_token.strip(),
            device_uid=uid,
            device_name=self.config.device_name or uid,
            device_public_key=pub_key,
            os_info=self.device_mgr.get_os_info(),
        )
        return self._store_activation_result(uid, res)

    def _store_activation_result(self, uid: str, res: dict) -> dict:
        data = res.get("data", {})
        self.config.device_token = data.get("device_token", "")
        self.config.offline_grace_until = data.get("offline_grace_until", "")
        self.config.license_code = data.get("license", {}).get("license_code", "")
        self.config.shop_name = data.get("shop", {}).get("name", "")
        self.config.save()

        self.api.device_uid = uid
        self.api.device_token = self.config.device_token
        return data

    def verify_or_offline_grace(self) -> tuple[bool, str]:
        if not self.is_activated():
            return False, "Not activated"

        try:
            res = self.api.verify_license()
            data = res.get("data", {})
            if data.get("valid"):
                self.config.offline_grace_until = data.get("offline_grace_until", self.config.offline_grace_until)
                self.config.save()
                return True, "Online Verified"
            return False, data.get("reason", "Invalid license")
        except ApiError as exc:
            if exc.status_code in (401, 403):
                return False, str(exc)
            # Network error: check offline grace period
            if self.within_offline_grace():
                return True, "Offline Grace Active"
            return False, f"Offline & grace expired: {exc}"

    def within_offline_grace(self) -> bool:
        if not self.config.offline_grace_until:
            return False
        try:
            grace_dt = datetime.fromisoformat(self.config.offline_grace_until.replace("Z", "+00:00"))
            return datetime.now(timezone.utc) < grace_dt
        except ValueError:
            return False

    def deactivate(self) -> None:
        try:
            if self.is_activated():
                self.api.deactivate_license()
        finally:
            self.config.device_token = ""
            self.config.license_code = ""
            self.config.shop_name = ""
            self.config.offline_grace_until = ""
            self.config.save()
            self.api.device_token = ""
