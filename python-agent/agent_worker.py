import gc
import re
import time
from pathlib import Path
from PySide6.QtCore import QThread, Signal

from api_client import ApiError, PrintKaroApiClient
from config import APP_VERSION, AgentConfig, get_app_data_dir
from device_manager import DeviceManager
from duplex_engine import ManualDuplexEngine
from job_queue import LocalJobStore
from license_manager import LicenseManager
from pdf_processor import PdfProcessor
from print_engine import PrintEngine
from printer_manager import PrinterManager


class AgentWorker(QThread):
    status_changed = Signal(str)
    printers_updated = Signal(list)
    jobs_updated = Signal(list)
    duplex_jobs_updated = Signal(list)
    log_message = Signal(str)
    update_available = Signal(dict)

    def __init__(
        self,
        config: AgentConfig,
        api: PrintKaroApiClient,
        license_mgr: LicenseManager,
        device_mgr: DeviceManager,
        printer_mgr: PrinterManager,
        print_engine: PrintEngine,
        job_store: LocalJobStore,
        logger,
    ):
        super().__init__()
        self.config = config
        self.api = api
        self.license_mgr = license_mgr
        self.device_mgr = device_mgr
        self.printer_mgr = printer_mgr
        self.print_engine = print_engine
        self.print_engine.set_authorization_guard(self.license_mgr.authorize_print_execution)
        self.job_store = job_store
        self.logger = logger
        self._running = True
        self._force_connect = False
        self._update_checked = False
        self._active_jobs_count = 0
        self.temp_dir = (get_app_data_dir() / "temp").resolve()
        self.temp_dir.mkdir(parents=True, exist_ok=True)

    @staticmethod
    def safe_filename(raw_name: str, fallback: str = "document.pdf") -> str:
        base = Path(str(raw_name or fallback)).name
        cleaned = re.sub(r"[^A-Za-z0-9._-]", "_", base).lstrip(".")
        return cleaned[:120] or fallback

    def safe_temp_path(self, raw_name: str, prefix: str = "") -> Path:
        safe_name = self.safe_filename(raw_name)
        candidate = (self.temp_dir / f"{prefix}{safe_name}").resolve()
        if not candidate.is_relative_to(self.temp_dir):
            raise RuntimeError("Blocked unsafe document path outside agent temp directory.")
        return candidate

    def trigger_sync(self) -> None:
        self._force_connect = True

    def stop(self) -> None:
        self._running = False

    def run(self) -> None:
        last_heartbeat = 0.0
        last_printer_refresh = 0.0
        last_duplex_poll = 0.0
        cached_printers = []
        last_printer_payload = None
        connected = False

        while self._running:
            if not self.license_mgr.is_activated():
                self.status_changed.emit("Not Activated")
                time.sleep(2)
                continue

            valid, reason = self.license_mgr.verify_or_offline_grace()
            if not valid:
                self.status_changed.emit(f"License Blocked: {reason}")
                connected = False
                time.sleep(10)
                continue

            now = time.time()
            if not cached_printers or self._force_connect or (now - last_printer_refresh >= max(30, self.config.heartbeat_interval_sec)):
                cached_printers = self.printer_mgr.list_printers()
                last_printer_refresh = now
                printer_payload = [p.to_api_dict() for p in cached_printers]
                if printer_payload != last_printer_payload:
                    last_printer_payload = printer_payload
                    self.printers_updated.emit(printer_payload)
            printers = cached_printers

            if not connected or self._force_connect:
                self._force_connect = False
                try:
                    res = self.api.connect_agent(
                        agent_name=self.config.device_name or self.config.device_uid,
                        version=APP_VERSION,
                        system_info=self.device_mgr.get_system_metrics(),
                        printers=[p.to_api_dict() for p in printers],
                    )
                    connected = True
                    synced_cnt = res.get("data", {}).get("printers_synced", len(printers))
                    self.status_changed.emit("Online")
                    self.log_message.emit(f"Connected to EazyPrynt server. Synced {synced_cnt} printer(s).")
                    if not self._update_checked:
                        self._update_checked = True
                        try:
                            from updater import is_newer_version, verify_update_manifest
                            ver_data = self.api.check_version().get("data", {})
                            if ver_data.get("public_keys"):
                                self.config.trusted_public_keys = ver_data["public_keys"]
                                self.config.save()
                            latest = ver_data.get("latest_version", "")
                            if latest and is_newer_version(latest, APP_VERSION):
                                verify_update_manifest(ver_data, self.config.trusted_public_keys, APP_VERSION)
                                self.update_available.emit(ver_data)
                        except Exception as exc:
                            self.logger.warning(f"Update check skipped/rejected: {exc}")
                except ApiError as exc:
                    self.status_changed.emit(f"Offline ({reason})")
                    self.log_message.emit(f"Sync/Connect failed: {exc}")
                    self.logger.warning(f"Connect failed: {exc}")
                    time.sleep(self.config.poll_interval_sec)
                    continue

            now = time.time()
            if now - last_heartbeat >= self.config.heartbeat_interval_sec:
                try:
                    metrics = self.device_mgr.get_system_metrics()
                    self.api.send_heartbeat(
                        cpu_percent=metrics["cpu_percent"],
                        memory_percent=metrics["memory_percent"],
                        active_jobs_count=self._active_jobs_count,
                        printers_snapshot=[p.to_api_dict() for p in printers],
                    )
                    last_heartbeat = now
                except ApiError as exc:
                    self.logger.warning(f"Heartbeat failed: {exc}")

            try:
                pending_jobs = self.api.fetch_jobs()
                for job in pending_jobs:
                    if not self._running:
                        break
                    self._process_job(job)
                self.jobs_updated.emit(self.job_store.list_recent())
                if now - last_duplex_poll >= max(10, self.config.poll_interval_sec * 2):
                    try:
                        duplex_jobs = self.api.fetch_duplex_jobs()
                        self.duplex_jobs_updated.emit(duplex_jobs)
                        last_duplex_poll = now
                    except ApiError as exc:
                        self.logger.warning(f"Duplex poll failed: {exc}")
            except ApiError as exc:
                self.status_changed.emit("Reconnecting...")
                self.logger.warning(f"Job poll failed: {exc}")
                connected = False

            time.sleep(self.config.poll_interval_sec)

    def _process_job(self, job: dict) -> None:
        job_id = int(job["id"])
        job_uid = self.safe_filename(str(job["job_uid"]), fallback=f"job_{job_id}")

        if self.job_store.has_processed(job_id):
            return

        doc_info = job.get("document") or {}
        doc_name = self.safe_filename(doc_info.get("original_name") or f"{job_uid}.pdf")
        printer_name = job.get("printer_name") or self.config.default_printer or ""
        temp_file = self.safe_temp_path(doc_name, prefix=f"{job_uid}_")

        self._active_jobs_count += 1
        try:
            accepted = self.api.accept_job(job_id)
            download_url = accepted["download_url"]
            expected_hash = accepted.get("file_hash", "")
            mime_type = accepted.get("mime_type", "application/pdf")
            copies = int(accepted.get("copies", 1))
            configuration = accepted.get("configuration") or {}

            self.api.update_job_status(job_id, "DOWNLOADING", message="Downloading document...")
            self.job_store.upsert_job(job_id, job_uid, doc_name, printer_name, "DOWNLOADING")

            self.api.download_file(download_url, temp_file)
            if not PdfProcessor.verify_sha256(temp_file, expected_hash):
                raise RuntimeError("Downloaded file SHA-256 integrity check failed.")

            self.api.update_job_status(job_id, "PRINTING", message="Submitting to Windows Print Spooler...")
            self.job_store.upsert_job(job_id, job_uid, doc_name, printer_name, "PRINTING")

            spooler_id = self.print_engine.print_document(
                file_path=temp_file,
                mime_type=mime_type,
                printer_name=printer_name or None,
                configuration=configuration,
                copies=copies,
            )

            self.api.update_job_status(
                job_id,
                "SUBMITTED_TO_SPOOLER",
                spooler_job_id=spooler_id,
                message=f"Submitted to Windows Spooler (ID: {spooler_id}).",
            )
            self.job_store.upsert_job(
                job_id, job_uid, doc_name, printer_name, "SUBMITTED_TO_SPOOLER", spooler_job_id=spooler_id
            )
            self.log_message.emit(f"Job {job_uid} submitted to spooler ({spooler_id}).")
        except Exception as exc:
            err_msg = str(exc)
            self.logger.error(f"Job {job_uid} failed: {err_msg}")
            self.job_store.upsert_job(job_id, job_uid, doc_name, printer_name, "FAILED", error_message=err_msg)
            try:
                self.api.update_job_status(job_id, "FAILED", failure_reason=err_msg)
            except ApiError:
                pass
            self.log_message.emit(f"Job {job_uid} FAILED: {err_msg}")
        finally:
            self._active_jobs_count = max(0, self._active_jobs_count - 1)
            if temp_file.exists():
                try:
                    temp_file.unlink()
                except OSError:
                    pass
            gc.collect()

    def execute_manual_duplex_pass(self, job_data: dict, pass_number: int) -> str:
        duplex_id = int(job_data["id"])
        download_url = job_data.get("download_url")
        expected_hash = str(job_data.get("file_hash") or "")
        if not download_url:
            raise RuntimeError("Missing document download URL for duplex job.")

        source_pdf = self.safe_temp_path(f"duplex_{duplex_id}_source.pdf")
        if source_pdf.exists() and expected_hash and not PdfProcessor.verify_sha256(source_pdf, expected_hash):
            source_pdf.unlink(missing_ok=True)

        if not source_pdf.exists():
            self.api.download_file(download_url, source_pdf)
            if expected_hash and not PdfProcessor.verify_sha256(source_pdf, expected_hash):
                source_pdf.unlink(missing_ok=True)
                raise RuntimeError("Downloaded duplex source PDF failed SHA-256 verification.")

        engine = ManualDuplexEngine(self.print_engine)
        if pass_number == 1:
            self.api.update_duplex_job_status(duplex_id, 1, "printing")
            pass1_pdf = None
            try:
                pass1_pdf, spooler_id = engine.run_first_pass(job_data, source_pdf, self.temp_dir)
                self.api.update_duplex_job_status(duplex_id, 1, "submitted")
                self.log_message.emit(f"Duplex #{duplex_id} Pass 1 submitted ({spooler_id}). Waiting for paper reinsertion.")
                return spooler_id
            except Exception as exc:
                self.api.update_duplex_job_status(duplex_id, 1, "failed", str(exc))
                raise
            finally:
                if pass1_pdf is not None:
                    pass1_pdf.unlink(missing_ok=True)
        else:
            self.api.update_duplex_job_status(duplex_id, 2, "printing")
            pass2_pdf = None
            try:
                pass2_pdf, spooler_id = engine.run_second_pass(job_data, source_pdf, self.temp_dir)
                self.api.update_duplex_job_status(duplex_id, 2, "completed")
                self.log_message.emit(f"Duplex #{duplex_id} Pass 2 completed ({spooler_id}).")
                return str(spooler_id)
            except Exception as exc:
                self.api.update_duplex_job_status(duplex_id, 2, "failed", str(exc))
                raise
            finally:
                if pass2_pdf is not None:
                    pass2_pdf.unlink(missing_ok=True)
                source_pdf.unlink(missing_ok=True)
