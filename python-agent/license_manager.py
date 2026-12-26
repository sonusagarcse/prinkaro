import time
from datetime import datetime, timezone
from typing import Any, Optional

from api_client import ApiError, PrintKaroApiClient
from config import AgentConfig
from crypto_utils import verify_server_signature
from device_manager import DeviceKeyCorruptedError, DeviceManager


class PrintAuthorizationError(PermissionError):
    """Raised when the centralized print execution guard rejects a print job."""


class LicenseManager:
    CLOCK_ROLLBACK_TOLERANCE_SEC = 300  # Allow small 5-minute NTP drift only

    def __init__(self, config: AgentConfig, api: PrintKaroApiClient, device_mgr: DeviceManager):
        self.config = config
        self.api = api
        self.device_mgr = device_mgr

    def is_activated(self) -> bool:
        return bool(self.config.device_token and self.config.device_uid)

    def activate(self, license_key: str) -> dict:
        uid = self.device_mgr.ensure_device_uid()
        pub_key = self.device_mgr.get_or_create_device_public_key()
        mode = self.device_mgr.get_protection_mode()
        hw_fp = self.device_mgr.get_hardware_fingerprint()

        key = license_key.strip()
        if key.upper().startswith("PKT-"):
            return self.activate_with_transfer(key)

        res = self.api.activate_license(
            license_key=key,
            device_uid=uid,
            device_name=self.config.device_name or uid,
            os_info=self.device_mgr.get_os_info(),
            device_public_key=pub_key,
            key_protection_mode=mode,
            hardware_fingerprint=hw_fp,
        )
        return self._store_activation_result(uid, res)

    def activate_with_transfer(self, transfer_token: str) -> dict:
        uid = self.device_mgr.ensure_device_uid()
        pub_key = self.device_mgr.get_or_create_device_public_key()
        mode = self.device_mgr.get_protection_mode()
        hw_fp = self.device_mgr.get_hardware_fingerprint()

        res = self.api.activate_transfer(
            transfer_token=transfer_token.strip(),
            device_uid=uid,
            device_name=self.config.device_name or uid,
            device_public_key=pub_key,
            os_info=self.device_mgr.get_os_info(),
            key_protection_mode=mode,
            hardware_fingerprint=hw_fp,
        )
        return self._store_activation_result(uid, res)

    def _store_activation_result(self, uid: str, res: dict) -> dict:
        data = res.get("data", {})
        self.config.device_token = data.get("device_token", "")
        self.config.offline_grace_until = data.get("offline_grace_until", "")
        self.config.license_code = data.get("license", {}).get("license_code", "")
        self.config.shop_name = data.get("shop", {}).get("name", "")
        if data.get("certificate"):
            self.config.certificate = data["certificate"]
        if data.get("offline_lease"):
            self.config.offline_lease = data["offline_lease"]
            self._record_server_clock(data["offline_lease"].get("server_time", ""))
        if data.get("public_keys"):
            self.config.trusted_public_keys = data["public_keys"]
        self.config.save()

        self.api.device_uid = uid
        self.api.device_token = self.config.device_token
        return data

    def _record_server_clock(self, server_time_iso: str) -> None:
        if not server_time_iso:
            return
        try:
            datetime.fromisoformat(server_time_iso.replace("Z", "+00:00"))
            self.config.last_trusted_server_time = server_time_iso
            self.config.last_monotonic_sec = time.monotonic()
        except ValueError:
            pass

    def _parse_iso(self, raw: Optional[str]) -> Optional[datetime]:
        if not raw:
            return None
        try:
            dt = datetime.fromisoformat(raw.replace("Z", "+00:00"))
            return dt if dt.tzinfo else dt.replace(tzinfo=timezone.utc)
        except ValueError:
            return None

    def check_clock_rollback(self) -> tuple[bool, str]:
        """Detect suspicious system clock rollback relative to last verified server timestamp."""
        lease = self.config.offline_lease or {}
        signed_srv = lease.get("server_time") if lease and verify_server_signature(
            lease, lease.get("signature"), self.config.trusted_public_keys
        ) else None
        last_srv = self._parse_iso(signed_srv or self.config.last_trusted_server_time)
        if not last_srv:
            return True, "OK"

        now_utc = datetime.now(timezone.utc)
        elapsed_mono = max(0.0, time.monotonic() - float(self.config.last_monotonic_sec or 0.0))

        # Expected wall-clock lower bound: never before last server time minus NTP tolerance;
        # and if monotonic clock has kept ticking since last sync (same OS boot), add it.
        expected_min_utc = last_srv.timestamp() - self.CLOCK_ROLLBACK_TOLERANCE_SEC
        if self.config.last_monotonic_sec and time.monotonic() >= float(self.config.last_monotonic_sec):
            expected_min_utc = (last_srv.timestamp() + elapsed_mono) - self.CLOCK_ROLLBACK_TOLERANCE_SEC

        if now_utc.timestamp() < expected_min_utc:
            return False, "System clock rollback detected. Connect to internet to re-verify license."

        return True, "OK"

    def verify_local_certificate(self) -> tuple[bool, str]:
        cert = self.config.certificate or {}
        if not cert:
            return False, "Missing device license certificate."

        if not verify_server_signature(cert, cert.get("signature"), self.config.trusted_public_keys):
            return False, "License certificate signature invalid or unknown signing key."

        if cert.get("device_uid") != self.config.device_uid:
            return False, "License certificate bound to a different device UID."

        if self.config.license_code and cert.get("license_code") != self.config.license_code:
            return False, "License certificate code mismatch."

        # Bind certificate to local protected ECDSA key fingerprint when present
        try:
            local_fp = self.device_mgr.get_public_key_fingerprint()
            cert_fp = cert.get("device_public_key_fingerprint")
            if cert_fp and not cert_fp.startswith("UNBOUND") and cert_fp != local_fp:
                return False, "Certificate does not match this PC's cryptographic device identity."
        except DeviceKeyCorruptedError as exc:
            return False, str(exc)

        now_utc = datetime.now(timezone.utc)
        issued_at = self._parse_iso(cert.get("issued_at"))
        lic_exp = self._parse_iso(cert.get("expires_at"))
        cert_exp = self._parse_iso(cert.get("certificate_expires_at"))
        if issued_at and (now_utc.timestamp() + self.CLOCK_ROLLBACK_TOLERANCE_SEC) < issued_at.timestamp():
            return False, "System clock is behind certificate issue timestamp."
        if lic_exp and now_utc >= lic_exp:
            return False, "License expired in local certificate."
        if cert_exp and now_utc >= cert_exp:
            return False, "Local device certificate expired."

        return True, "Certificate valid"

    def verify_offline_lease(self) -> tuple[bool, str]:
        clock_ok, clock_reason = self.check_clock_rollback()
        if not clock_ok:
            return False, clock_reason

        lease = self.config.offline_lease or {}
        if not lease:
            return False, "Missing signed offline authorization lease."

        if not verify_server_signature(lease, lease.get("signature"), self.config.trusted_public_keys):
            return False, "Offline lease signature invalid or tampered."

        if lease.get("device_uid") != self.config.device_uid:
            return False, "Offline lease bound to a different device UID."

        if self.config.license_code and lease.get("license_code") != self.config.license_code:
            return False, "Offline lease license mismatch."

        now_utc = datetime.now(timezone.utc)
        lease_exp = self._parse_iso(lease.get("expires_at"))
        lic_exp = self._parse_iso(lease.get("license_expires_at"))
        if not lease_exp:
            return False, "Offline lease missing expiration timestamp."
        if now_utc >= lease_exp:
            return False, "Signed offline grace lease has expired."
        if lic_exp and now_utc >= lic_exp:
            return False, "License has expired during offline period."

        if self.config.certificate:
            cert_ok, cert_reason = self.verify_local_certificate()
            if not cert_ok:
                return False, cert_reason

        return True, "Offline Grace Active"

    def verify_or_offline_grace(self) -> tuple[bool, str]:
        if not self.is_activated():
            return False, "Not activated"

        # Ensure device private key wasn't deleted/copied from another machine
        if self.device_mgr.key_bin_path().exists() or self.config.certificate:
            try:
                self.device_mgr.get_or_create_device_public_key()
            except DeviceKeyCorruptedError as exc:
                return False, str(exc)

        try:
            res = self.api.verify_license()
            data = res.get("data", {})
            if data.get("valid"):
                self.config.offline_grace_until = data.get("offline_grace_until", self.config.offline_grace_until)
                if data.get("offline_lease"):
                    self.config.offline_lease = data["offline_lease"]
                if data.get("certificate"):
                    self.config.certificate = data["certificate"]
                if data.get("public_keys"):
                    self.config.trusted_public_keys = data["public_keys"]
                self._record_server_clock(data.get("server_time", ""))
                self.config.save()

                # Automatically rotate device bearer token when within 7 days of expiry
                token_exp = self._parse_iso(data.get("token_expires_at"))
                if token_exp and (token_exp - datetime.now(timezone.utc)).total_seconds() < 7 * 86400:
                    try:
                        self.rotate_token()
                    except Exception:
                        pass

                return True, "Online Verified"
            return False, data.get("reason", "Invalid license")
        except ApiError as exc:
            if exc.status_code in (401, 403):
                return False, str(exc)
            # Network error: verify cryptographic signed offline lease & clock integrity
            return self.verify_offline_lease()

    def within_offline_grace(self) -> bool:
        ok, _ = self.verify_offline_lease()
        return ok

    def authorize_print_execution(self, printer_name: Optional[str] = None) -> None:
        """Centralized PrintExecutionGuard invoked before every physical spooler submission."""
        if not self.is_activated():
            raise PrintAuthorizationError("Device is not activated for printing.")

        # Validate local certificate unconditionally when present (blocks tampered/cleared trust keys)
        if self.config.certificate:
            cert_ok, cert_msg = self.verify_local_certificate()
            if not cert_ok:
                raise PrintAuthorizationError(cert_msg)

        clock_ok, clock_msg = self.check_clock_rollback()
        if not clock_ok:
            raise PrintAuthorizationError(clock_msg)

        # Verify cryptographic offline lease signature + expiration whenever offline lease is stored
        if self.config.offline_lease:
            lease_ok, lease_msg = self.verify_offline_lease()
            if not lease_ok:
                valid, reason = self.verify_or_offline_grace()
                if not valid:
                    raise PrintAuthorizationError(f"Print blocked: {reason or lease_msg}")
        elif not self.config.certificate:
            valid, reason = self.verify_or_offline_grace()
            if not valid:
                raise PrintAuthorizationError(f"Print blocked: {reason}")

    def rotate_token(self) -> str:
        """Rotate device bearer token using ECDSA challenge-response proof of possession."""
        chl = self.api.request_challenge("refresh_token")
        sig = self.device_mgr.sign_challenge(
            chl["challenge_id"],
            chl["challenge"],
            self.config.device_uid,
            "refresh_token",
        )
        res = self.api.refresh_device_token(challenge_id=chl["challenge_id"], signature=sig)
        new_token = res.get("data", {}).get("device_token", "")
        if new_token:
            self.config.device_token = new_token
            self.config.save()
            self.api.device_token = new_token
        return new_token

    def deactivate(self) -> tuple[bool, str]:
        server_ok = False
        server_error = ""
        try:
            if self.is_activated():
                try:
                    chl = self.api.request_challenge("deactivate")
                    sig = self.device_mgr.sign_challenge(
                        chl["challenge_id"],
                        chl["challenge"],
                        self.config.device_uid,
                        "deactivate",
                    )
                    self.api.deactivate_license(challenge_id=chl["challenge_id"], signature=sig)
                    server_ok = True
                except Exception as exc:
                    # Fallback if server/key state differs
                    try:
                        self.api.deactivate_license()
                        server_ok = True
                    except Exception as fallback_exc:
                        server_error = str(fallback_exc or exc)
        finally:
            self.config.device_token = ""
            self.config.license_code = ""
            self.config.shop_name = ""
            self.config.offline_grace_until = ""
            self.config.certificate = {}
            self.config.offline_lease = {}
            self.config.save()
            self.api.device_token = ""

        return server_ok, server_error
