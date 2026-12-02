from pathlib import Path
from typing import Any, Optional
import requests


class ApiError(Exception):
    def __init__(self, message: str, status_code: Optional[int] = None):
        super().__init__(message)
        self.status_code = status_code


class PrintKaroApiClient:
    def __init__(self, base_url: str, device_uid: str = "", device_token: str = "", timeout: int = 15):
        self.base_url = base_url.rstrip("/")
        self.device_uid = device_uid
        self.device_token = device_token
        self.timeout = timeout
        self.session = requests.Session()

    def _headers(self) -> dict[str, str]:
        headers = {"Accept": "application/json"}
        if self.device_uid:
            headers["X-Device-UID"] = self.device_uid
        if self.device_token:
            headers["X-Device-Token"] = self.device_token
        return headers

    def _request(self, method: str, path: str, **kwargs: Any) -> dict[str, Any]:
        url = f"{self.base_url}/api/v1{path}"
        try:
            resp = self.session.request(
                method, url, headers=self._headers(), timeout=self.timeout, **kwargs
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

    def activate_license(self, license_key: str, device_uid: str, device_name: str, os_info: str) -> dict[str, Any]:
        return self._request(
            "POST",
            "/license/activate",
            json={
                "license_key": license_key,
                "device_uid": device_uid,
                "device_name": device_name,
                "os_info": os_info,
            },
        )

    def activate_transfer(
        self,
        transfer_token: str,
        device_uid: str,
        device_name: str,
        device_public_key: str,
        os_info: str,
    ) -> dict[str, Any]:
        return self._request(
            "POST",
            "/license/transfer-activate",
            json={
                "transfer_token": transfer_token,
                "device_uid": device_uid,
                "device_name": device_name,
                "device_public_key": device_public_key,
                "os_info": os_info,
            },
        )

    def verify_license(self) -> dict[str, Any]:
        return self._request("POST", "/license/verify")

    def check_version(self) -> dict[str, Any]:
        return self._request("GET", "/agent/version")

    def deactivate_license(self) -> dict[str, Any]:
        return self._request("POST", "/license/deactivate")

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

    def send_heartbeat(self, cpu_percent: float, memory_percent: float, active_jobs_count: int, printers_snapshot: list[dict]) -> dict[str, Any]:
        return self._request(
            "POST",
            "/agent/heartbeat",
            json={
                "cpu_percent": cpu_percent,
                "memory_percent": memory_percent,
                "active_jobs_count": active_jobs_count,
                "printers_snapshot": printers_snapshot,
            },
        )

    def fetch_jobs(self) -> list[dict[str, Any]]:
        res = self._request("GET", "/agent/jobs")
        return res.get("data", [])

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

    def download_file(self, download_url: str, dest_path: Path) -> Path:
        try:
            resp = self.session.get(download_url, headers=self._headers(), stream=True, timeout=30)
            resp.raise_for_status()
            dest_path.parent.mkdir(parents=True, exist_ok=True)
            with open(dest_path, "wb") as f:
                for chunk in resp.iter_content(chunk_size=8192):
                    if chunk:
                        f.write(chunk)
            return dest_path
        except requests.RequestException as exc:
            raise ApiError(f"Download failed: {exc}") from exc
