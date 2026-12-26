import time
from pathlib import Path
from typing import Any, Callable, Optional
from urllib.parse import urlparse
import requests
from requests.adapters import HTTPAdapter
from urllib3.util.retry import Retry

from config import is_allowed_server_url


class ApiError(Exception):
    def __init__(self, message: str, status_code: Optional[int] = None):
        super().__init__(message)
        self.status_code = status_code


class DownloadCancelledError(Exception):
    """Raised when a user cancels an in-progress download."""


class PrintKaroApiClient:
    def __init__(
        self,
        base_url: str,
        device_uid: str = "",
        device_token: str = "",
        timeout: int = 15,
        enforce_https: bool = False,
    ):
        self.base_url = base_url.rstrip("/")
        if enforce_https and not is_allowed_server_url(self.base_url):
            raise ValueError("Insecure HTTP URL blocked for non-localhost server. Use HTTPS.")
        self.device_uid = device_uid
        self.device_token = device_token
        self.timeout = timeout
        self.session = requests.Session()
        retry_cfg = Retry(
            total=2,
            connect=2,
            read=1,
            backoff_factor=0.4,
            status_forcelist=(502, 503, 504),
            allowed_methods=frozenset(["GET", "HEAD", "OPTIONS"]),
        )
        adapter = HTTPAdapter(max_retries=retry_cfg)
        self.session.mount("https://", adapter)
        self.session.mount("http://", adapter)

    def _headers(self, include_auth: bool = True) -> dict[str, str]:
        headers = {"Accept": "application/json"}
        if include_auth:
            if self.device_uid:
                headers["X-Device-UID"] = self.device_uid
            if self.device_token:
                headers["X-Device-Token"] = self.device_token
        return headers

    def _same_origin(self, url: str) -> bool:
        target = urlparse(url)
        base = urlparse(self.base_url)
        return target.scheme == base.scheme and target.netloc == base.netloc

    def _request(
        self,
        method: str,
        path: str,
        extra_headers: Optional[dict[str, str]] = None,
        **kwargs: Any,
    ) -> dict[str, Any]:
        url = f"{self.base_url}/api/v1{path}"
        headers = self._headers()
        if extra_headers:
            headers.update(extra_headers)
        try:
            resp = self.session.request(
                method, url, headers=headers, timeout=self.timeout, **kwargs
            )
        except requests.RequestException as exc:
            raise ApiError(f"Network error: {exc}") from exc

        try:
            data = resp.json()
        except ValueError:
            data = {"message": resp.text}

        if not resp.ok:
            msg = data.get("message") or f"HTTP {resp.status_code}"
            raise ApiError(msg, status_code=resp.status_code)
        return data

    def fetch_public_keys(self) -> dict[str, Any]:
        return self._request("GET", "/license/public-keys")

    def activate_license(
        self,
        license_key: str,
        device_uid: str,
        device_name: str,
        os_info: str,
        device_public_key: str = "",
        key_protection_mode: str = "",
        hardware_fingerprint: str = "",
    ) -> dict[str, Any]:
        payload: dict[str, Any] = {
            "license_key": license_key,
            "device_uid": device_uid,
            "device_name": device_name,
            "os_info": os_info,
        }
        if device_public_key:
            payload["device_public_key"] = device_public_key
        if key_protection_mode:
            payload["key_protection_mode"] = key_protection_mode
        if hardware_fingerprint:
            payload["hardware_fingerprint"] = hardware_fingerprint

        return self._request("POST", "/license/activate", json=payload)

    def activate_transfer(
        self,
        transfer_token: str,
        device_uid: str,
        device_name: str,
        device_public_key: str,
        os_info: str,
        key_protection_mode: str = "",
        hardware_fingerprint: str = "",
    ) -> dict[str, Any]:
        payload: dict[str, Any] = {
            "transfer_token": transfer_token,
            "device_uid": device_uid,
            "device_name": device_name,
            "device_public_key": device_public_key,
            "os_info": os_info,
        }
        if key_protection_mode:
            payload["key_protection_mode"] = key_protection_mode
        if hardware_fingerprint:
            payload["hardware_fingerprint"] = hardware_fingerprint

        return self._request("POST", "/license/transfer-activate", json=payload)

    def request_challenge(self, action: str = "auth_proof") -> dict[str, Any]:
        res = self._request("POST", "/device/challenge", json={"action": action})
        return res.get("data", {})

    def verify_challenge(self, challenge_id: str, signature: str, action: str = "auth_proof") -> dict[str, Any]:
        return self._request(
            "POST",
            "/device/verify-challenge",
            json={"challenge_id": challenge_id, "signature": signature, "action": action},
        )

    def refresh_device_token(self, challenge_id: str = "", signature: str = "") -> dict[str, Any]:
        extra = {}
        if challenge_id and signature:
            extra["X-Device-Challenge"] = challenge_id
            extra["X-Device-Signature"] = signature
        return self._request("POST", "/device/refresh-token", extra_headers=extra)

    def verify_license(self) -> dict[str, Any]:
        return self._request("POST", "/license/verify")

    def check_version(self) -> dict[str, Any]:
        return self._request("GET", "/agent/version")

    def deactivate_license(self, challenge_id: str = "", signature: str = "") -> dict[str, Any]:
        extra = {}
        if challenge_id and signature:
            extra["X-Device-Challenge"] = challenge_id
            extra["X-Device-Signature"] = signature
        return self._request("POST", "/license/deactivate", extra_headers=extra)

    def connect_agent(self, agent_name: str, version: str, system_info: dict, printers: list[dict]) -> dict[str, Any]:
        return self._request(
            "POST",
            "/agent/connect",
            json={
                "agent_name": agent_name,
                "version": version,
                "system_info": system_info,
                "printers": printers,
            },
        )

    def send_heartbeat(
        self,
        cpu_percent: float,
        memory_percent: float,
        active_jobs_count: int,
        printers_snapshot: Optional[list[dict]] = None,
    ) -> dict[str, Any]:
        payload: dict[str, Any] = {
            "cpu_percent": cpu_percent,
            "memory_percent": memory_percent,
            "active_jobs_count": active_jobs_count,
        }
        if printers_snapshot is not None:
            payload["printers_snapshot"] = printers_snapshot
        return self._request("POST", "/agent/heartbeat", json=payload)

    def send_disconnect(self) -> None:
        try:
            self._request("POST", "/agent/disconnect")
        except Exception:
            pass

    def fetch_jobs(self) -> list[dict[str, Any]]:
        res = self._request("GET", "/agent/jobs")
        return res.get("data", [])

    def fetch_jobs_with_meta(self) -> tuple[list[dict[str, Any]], dict[str, Any]]:
        res = self._request("GET", "/agent/jobs")
        return res.get("data", []), (res.get("meta") or {})

    def fetch_cash_orders(self) -> list[dict[str, Any]]:
        res = self._request("GET", "/agent/cash-orders")
        return res.get("data", [])

    def approve_cash_order(self, order_id: int) -> dict[str, Any]:
        return self._request("POST", f"/agent/cash-orders/{int(order_id)}/approve")

    def reject_cash_order(self, order_id: int, reason: str = "") -> dict[str, Any]:
        payload = {"reason": reason} if reason else {}
        return self._request("POST", f"/agent/cash-orders/{int(order_id)}/reject", json=payload)

    def retry_job(self, job_id: int) -> dict[str, Any]:
        return self._request("POST", f"/agent/jobs/{int(job_id)}/retry")

    def confirm_waiting_job(self, job_id: int, printer_id: Optional[int] = None) -> dict[str, Any]:
        payload = {"printer_id": int(printer_id)} if printer_id else {}
        return self._request("POST", f"/agent/jobs/{int(job_id)}/confirm-print", json=payload)

    def mark_job_completed_manual(self, job_id: int) -> dict[str, Any]:
        return self._request("POST", f"/agent/jobs/{int(job_id)}/mark-completed")

    def cancel_waiting_job(self, job_id: int, reason: str = "") -> dict[str, Any]:
        payload = {"reason": reason} if reason else {}
        return self._request("POST", f"/agent/jobs/{int(job_id)}/cancel", json=payload)

    def accept_job(self, job_id: int) -> dict[str, Any]:
        res = self._request("POST", f"/agent/jobs/{job_id}/accept")
        return res.get("data", {})

    def update_job_status(
        self,
        job_id: int,
        status: str,
        spooler_job_id: Optional[str] = None,
        failure_reason: Optional[str] = None,
        message: Optional[str] = None,
    ) -> dict[str, Any]:
        return self._request(
            "POST",
            f"/agent/jobs/{job_id}/status",
            json={
                "status": status,
                "spooler_job_id": spooler_job_id,
                "failure_reason": failure_reason,
                "message": message,
            },
        )

    def fetch_duplex_jobs(self) -> list[dict[str, Any]]:
        res = self._request("GET", "/agent/duplex-jobs")
        return res.get("data", [])

    def update_duplex_job_status(
        self,
        duplex_job_id: int,
        pass_number: int,
        status: str,
        error_message: Optional[str] = None,
    ) -> dict[str, Any]:
        return self._request(
            "POST",
            f"/agent/duplex-jobs/{duplex_job_id}/status",
            json={
                "pass_number": pass_number,
                "status": status,
                "error_message": error_message,
            },
        )

    def confirm_duplex_reinsertion(self, duplex_job_id: int) -> dict[str, Any]:
        return self._request("POST", f"/agent/duplex-jobs/{duplex_job_id}/confirm-reinsertion")

    def download_file(
        self,
        download_url: str,
        dest_path: Path,
        progress_callback: Optional[Callable[[int, int], None]] = None,
        cancel_check: Optional[Callable[[], bool]] = None,
    ) -> Path:
        if not is_allowed_server_url(download_url):
            raise ApiError("Blocked insecure or unsupported download URL scheme.")

        safe_url = download_url.split("?", 1)[0]
        # Never forward device bearer token to third-party origins
        include_auth = self._same_origin(download_url)
        try:
            resp = self.session.get(
                download_url,
                headers=self._headers(include_auth=include_auth),
                stream=True,
                timeout=30,
                allow_redirects=False,
            )
            if resp.is_redirect or resp.is_permanent_redirect:
                raise ApiError("Redirects blocked during secure file download.")
            resp.raise_for_status()

            try:
                total_bytes = int(resp.headers.get("Content-Length") or 0)
            except (TypeError, ValueError):
                total_bytes = 0

            downloaded_bytes = 0
            last_emit_at = 0.0
            dest_path.parent.mkdir(parents=True, exist_ok=True)
            with open(dest_path, "wb") as f:
                for chunk in resp.iter_content(chunk_size=16384):
                    if cancel_check and cancel_check():
                        raise DownloadCancelledError("Update download cancelled by user.")
                    if chunk:
                        f.write(chunk)
                        downloaded_bytes += len(chunk)
                        if progress_callback:
                            now = time.monotonic()
                            if (now - last_emit_at) >= 0.05:
                                progress_callback(downloaded_bytes, total_bytes)
                                last_emit_at = now
            if progress_callback:
                progress_callback(downloaded_bytes, total_bytes or downloaded_bytes)
            return dest_path
        except DownloadCancelledError:
            dest_path.unlink(missing_ok=True)
            raise
        except ApiError:
            raise
        except requests.RequestException as exc:
            dest_path.unlink(missing_ok=True)
            status = getattr(getattr(exc, "response", None), "status_code", 0)
            raise ApiError(f"Download failed from {safe_url} (HTTP {status}).", status_code=status) from exc
