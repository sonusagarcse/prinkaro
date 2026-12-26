from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timedelta, timezone
import gc
import re
import threading
import time
from pathlib import Path
from typing import Optional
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
    new_duplex_alert = Signal(list)
    cash_orders_updated = Signal(list, list)
    pause_state_changed = Signal(bool, str)
    spooler_alert = Signal(str, str)
    log_message = Signal(str)
    update_available = Signal(dict)
    broadcast_received = Signal(object)
    waiting_confirmations_updated = Signal(list)
    dashboard_presence_changed = Signal(bool)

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
        self._stop_event = threading.Event()
        self._force_connect = False
        self._update_checked = False
        self._active_jobs_count = 0
        self._state_lock = threading.Lock()
        self._in_flight_jobs: set[int] = set()
        self._printer_locks: dict[str, threading.Lock] = {}
        self._pending_spooler_checks: dict[int, dict] = {}
        self._seen_cash_ids: Optional[set[int]] = None
        self._seen_duplex_ids: Optional[set[int]] = None
        self._has_active_cash = False
        self._has_active_duplex = False
        self._dashboard_active = False
        self._last_cash_signature: Optional[tuple[int, int]] = None
        self._last_hb_printer_sig: Optional[str] = None
        self._last_hb_printer_full_sync = 0.0
        self._connect_backoff_sec = 0
        self._last_temp_cleanup = time.time()
        self._last_display_date = time.strftime("%Y-%m-%d")
        self._printer_health_state: dict[str, dict] = {}
        self._auto_paused_printers: set[str] = set()
        self.temp_dir = (get_app_data_dir() / "temp").resolve()
        self.temp_dir.mkdir(parents=True, exist_ok=True)

    def _get_printer_lock(self, printer_name: str) -> threading.Lock:
        key = printer_name or "__default__"
        with self._state_lock:
            lock = self._printer_locks.get(key)
            if lock is None:
                lock = threading.Lock()
                self._printer_locks[key] = lock
            return lock

    def _cleanup_stale_temp_files(self, max_age_sec: int = 7200) -> None:
        cutoff = time.time() - max_age_sec
        try:
            for item in self.temp_dir.iterdir():
                if item.is_file() and item.stat().st_mtime < cutoff:
                    item.unlink(missing_ok=True)
        except OSError:
            pass

    def is_paused(self) -> tuple[bool, str]:
        raw = str(self.config.paused_until or "").strip()
        if not raw:
            return False, ""
        if raw.lower() == "indefinite":
            return True, "Paused manually"
        try:
            until = datetime.fromisoformat(raw.replace("Z", "+00:00"))
            if until.tzinfo is None:
                until = until.replace(tzinfo=timezone.utc)
            now_utc = datetime.now(timezone.utc)
            if now_utc < until:
                mins = max(1, int((until - now_utc).total_seconds() // 60) + 1)
                return True, f"Paused (~{mins}m left)"
            self.config.paused_until = ""
            self.config.save()
        except ValueError:
            self.config.paused_until = ""
        return False, ""

    def set_paused(self, minutes: Optional[int] = None) -> None:
        if minutes is None:
            self.config.paused_until = "indefinite"
            label = "Paused manually"
        else:
            until = datetime.now(timezone.utc) + timedelta(minutes=max(1, int(minutes)))
            self.config.paused_until = until.isoformat()
            label = f"Paused ({int(minutes)}m)"
        self.config.save()
        self.pause_state_changed.emit(True, label)
        self.status_changed.emit(label)
        self.log_message.emit(f"Incoming auto-printing {label}.")

    def resume_printing(self) -> None:
        self.config.paused_until = ""
        self.config.save()
        self.pause_state_changed.emit(False, "")
        self.status_changed.emit("Online")
        self.log_message.emit("Incoming auto-printing resumed.")

    def _set_dashboard_active(self, active: bool) -> None:
        val = bool(active)
        if val != self._dashboard_active:
            self._dashboard_active = val
            self.dashboard_presence_changed.emit(val)
            self.log_message.emit(
                "Dashboard tab active — cash order popups delegated to Dashboard."
                if val
                else "Dashboard inactive — Windows Agent cash order alerts enabled."
            )

    def _emit_cash_orders(self, cash_orders: list[dict]) -> None:
        if not isinstance(cash_orders, list):
            return
        ids = {int(o["id"]) for o in cash_orders if o.get("id") is not None}
        if self._seen_cash_ids is None:
            # First poll after startup: treat all currently awaiting cash orders as newly surfaced alerts once
            self._seen_cash_ids = set(ids)
            new_orders = list(cash_orders)
        else:
            new_orders = [o for o in cash_orders if int(o.get("id", 0)) not in self._seen_cash_ids]
            self._seen_cash_ids.update(ids)
        # Priority rule: when the Shop Dashboard tab is actively visible, keep the list/badge synced
        # silently and suppress duplicate Agent toast/sound so the Dashboard popup stays on top.
        if self._dashboard_active:
            self.cash_orders_updated.emit(cash_orders, [])
            return
        self.cash_orders_updated.emit(cash_orders, new_orders)

    def _emit_duplex_jobs(self, duplex_jobs: list[dict]) -> None:
        if not isinstance(duplex_jobs, list):
            return
        ids = {int(dj["id"]) for dj in duplex_jobs if dj.get("id") is not None}
        if self._seen_duplex_ids is None:
            self._seen_duplex_ids = set(ids)
            new_jobs = list(duplex_jobs)
        else:
            new_jobs = [dj for dj in duplex_jobs if int(dj.get("id", 0)) not in self._seen_duplex_ids]
            self._seen_duplex_ids.update(ids)
        self.duplex_jobs_updated.emit(duplex_jobs)
        if new_jobs:
            self.new_duplex_alert.emit(new_jobs)

    def _poll_spooler_completions(self) -> None:
        with self._state_lock:
            items = list(self._pending_spooler_checks.items())
        if not items:
            return
        now = time.time()
        for job_id, meta in items:
            if now - meta["submitted_at"] < 3.0:
                continue
            state, reason = self.printer_mgr.inspect_spooler_job(
                meta["printer_name"], meta["spooler_id"], meta["doc_title"], is_network=bool(meta.get("is_network", False))
            )
            if state == "active":
                if now - meta["submitted_at"] < 600:
                    continue
                # Stop polling very old spooler entries silently
                with self._state_lock:
                    self._pending_spooler_checks.pop(job_id, None)
                continue

            with self._state_lock:
                self._pending_spooler_checks.pop(job_id, None)

            job_uid = meta["job_uid"]
            print_label = meta.get("print_number") or job_uid
            try:
                if state == "error":
                    self.api.update_job_status(job_id, "FAILED", failure_reason=reason, message=reason)
                    self.job_store.upsert_job(job_id, job_uid, meta["doc_name"], meta["printer_name"], "FAILED", spooler_job_id=meta["spooler_id"], error_message=reason, print_number=print_label)
                    self.log_message.emit(f"Spooler Error on Print {print_label}: {reason}")
                    self.spooler_alert.emit(f"Print Error ({meta['printer_name']})", f"{print_label}: {reason}")
                    # Auto-pause briefly if error indicates Paper Out / Offline and no other physical printers are online
                    self._handle_auto_pause_on_printer_error(meta["printer_name"], reason)
                else:
                    self.api.update_job_status(job_id, "COMPLETED", spooler_job_id=meta["spooler_id"], message="Printed cleanly by Windows Spooler.")
                    self.job_store.upsert_job(job_id, job_uid, meta["doc_name"], meta["printer_name"], "COMPLETED", spooler_job_id=meta["spooler_id"], print_number=print_label)
                    self.log_message.emit(f"Print {print_label} COMPLETED on {meta['printer_name']}.")
                self.jobs_updated.emit(self.job_store.list_recent())
            except ApiError as exc:
                self.logger.warning(f"Spooler completion update failed for {job_uid}: {exc}")

    def _handle_auto_pause_on_printer_error(self, printer_name: str, reason: str) -> None:
        if not printer_name:
            return
        low_reason = (reason or "").lower()
        if any(k in low_reason for k in ("error", "offline", "paper", "toner")):
            self._auto_paused_printers.add(printer_name)
            physical_online = [
                p for p in self.printer_mgr.list_printers()
                if not getattr(p, "is_virtual", False) and p.status == "online" and p.name != printer_name
            ]
            if not physical_online:
                self.set_paused(3)

    def _check_printer_health(self, printers: list) -> None:
        current_by_name = {p.name: p for p in printers if not getattr(p, "is_virtual", False)}
        # Detect USB disconnects (previously seen physical printer disappeared)
        for prev_name, prev_info in list(self._printer_health_state.items()):
            if prev_name not in current_by_name and not prev_info.get("missing"):
                prev_info["missing"] = True
                self.spooler_alert.emit("Printer Disconnected", f"{prev_name} USB/connection lost.")
                self.log_message.emit(f"ALERT: Physical printer '{prev_name}' disconnected.")

        for name, p in current_by_name.items():
            prev = self._printer_health_state.setdefault(name, {"status": p.status, "low_toner": False, "missing": False})
            if prev.get("missing"):
                prev["missing"] = False
                self.log_message.emit(f"Physical printer '{name}' reconnected.")
            if p.status != prev.get("status"):
                if p.status in ("offline", "error"):
                    self.spooler_alert.emit(f"Printer {p.status.title()}", f"{name} is {p.status}. Check power/paper.")
                    self.log_message.emit(f"ALERT: Printer '{name}' is now {p.status}.")
                elif p.status == "online" and name in self._auto_paused_printers:
                    self._auto_paused_printers.discard(name)
                    paused, _ = self.is_paused()
                    if paused:
                        self.resume_printing()
                        self.spooler_alert.emit("Printer Ready", f"{name} is back online. Printing resumed!")
                prev["status"] = p.status

            low_toner = bool(getattr(p, "low_toner", False))
            if low_toner and not prev.get("low_toner"):
                self.spooler_alert.emit("Low Ink / Toner Warning", f"{name} reported low toner/ink.")
                self.log_message.emit(f"WARNING: Printer '{name}' reported Low Ink / Toner.")
            prev["low_toner"] = low_toner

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
        self._stop_event.set()

    def run(self) -> None:
        self._cleanup_stale_temp_files()
        last_heartbeat = 0.0
        last_printer_refresh = 0.0
        last_duplex_poll = 0.0
        last_cash_poll = 0.0
        cached_printers = []
        last_printer_payload = None
        connected = False

        executor = ThreadPoolExecutor(max_workers=4, thread_name_prefix="pk-printer")
        try:
            while self._running:
                if not self.license_mgr.is_activated():
                    self.status_changed.emit("Not Activated")
                    self._stop_event.wait(2)
                    continue

                valid, reason = self.license_mgr.verify_or_offline_grace()
                if not valid:
                    self.status_changed.emit(f"License Blocked: {reason}")
                    connected = False
                    self._stop_event.wait(10)
                    continue

                now = time.time()
                if not cached_printers or self._force_connect or (now - last_printer_refresh >= max(20, self.config.heartbeat_interval_sec)):
                    cached_printers = self.printer_mgr.list_printers(
                        skip_virtual=bool(getattr(self.config, "skip_virtual_printers", True))
                    )
                    last_printer_refresh = now
                    self._check_printer_health(cached_printers)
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
                        self._connect_backoff_sec = 0
                        connect_data = res.get("data", {}) or {}
                        synced_cnt = connect_data.get("printers_synced", len(printers))
                        paused, pause_label = self.is_paused()
                        self.pause_state_changed.emit(paused, pause_label)
                        self.status_changed.emit(pause_label if paused else "Online")
                        self.log_message.emit(f"Connected to EazyPrynt server. Synced {synced_cnt} printer(s).")
                        if "broadcast" in connect_data:
                            self.broadcast_received.emit(connect_data.get("broadcast"))
                        if "waiting_confirmations" in connect_data:
                            self.waiting_confirmations_updated.emit(connect_data.get("waiting_confirmations") or [])
                        if not self._update_checked:
                            self._update_checked = True
                            try:
                                from updater import is_newer_version, verify_update_manifest
                                ver_data = self.api.check_version().get("data", {})
                                latest = ver_data.get("latest_version", "")
                                if latest and is_newer_version(latest, APP_VERSION):
                                    verify_update_manifest(ver_data, self.config.trusted_public_keys, APP_VERSION)
                                    self.update_available.emit(ver_data)
                            except Exception as exc:
                                self.logger.warning(f"Update check skipped/rejected: {exc}")
                    except ApiError as exc:
                        base_wait = max(3, int(self.config.poll_interval_sec))
                        self._connect_backoff_sec = base_wait if self._connect_backoff_sec <= 0 else min(30, self._connect_backoff_sec * 2)
                        self.status_changed.emit(f"Offline ({reason})")
                        self.log_message.emit(f"Sync/Connect failed: {exc} (retry in {self._connect_backoff_sec}s)")
                        self.logger.warning(f"Connect failed: {exc}")
                        self._stop_event.wait(self._connect_backoff_sec)
                        continue

                now = time.time()
                today_str = time.strftime("%Y-%m-%d")
                if today_str != self._last_display_date:
                    self._last_display_date = today_str
                    self.jobs_updated.emit(self.job_store.list_recent())
                if now - self._last_temp_cleanup >= 6 * 3600:
                    self._cleanup_stale_temp_files()
                    self._last_temp_cleanup = now
                if now - last_heartbeat >= self.config.heartbeat_interval_sec:
                    try:
                        metrics = self.device_mgr.get_system_metrics()
                        with self._state_lock:
                            active_cnt = self._active_jobs_count
                        printers_snap_payload = [p.to_api_dict() for p in printers]
                        snap_sig = str([(p.get("name"), p.get("status")) for p in printers_snap_payload])
                        send_snapshot = (
                            snap_sig != self._last_hb_printer_sig
                            or (now - self._last_hb_printer_full_sync >= 180)
                        )
                        hb_res = self.api.send_heartbeat(
                            cpu_percent=metrics["cpu_percent"],
                            memory_percent=metrics["memory_percent"],
                            active_jobs_count=active_cnt,
                            printers_snapshot=printers_snap_payload if send_snapshot else None,
                        )
                        if send_snapshot:
                            self._last_hb_printer_sig = snap_sig
                            self._last_hb_printer_full_sync = now
                        last_heartbeat = now
                        hb_data = hb_res.get("data") or {}
                        if "dashboard_active" in hb_data:
                            self._set_dashboard_active(bool(hb_data.get("dashboard_active")))
                        if "pending_cash_orders" in hb_data:
                            hb_cash = hb_data.get("pending_cash_orders") or []
                            self._has_active_cash = len(hb_cash) > 0
                            hb_latest_id = max((int(o.get("id") or 0) for o in hb_cash), default=0)
                            self._last_cash_signature = (len(hb_cash), hb_latest_id)
                            self._emit_cash_orders(hb_cash)
                            last_cash_poll = now
                        if "broadcast" in hb_data:
                            self.broadcast_received.emit(hb_data.get("broadcast"))
                        if "waiting_confirmations" in hb_data:
                            self.waiting_confirmations_updated.emit(hb_data.get("waiting_confirmations") or [])
                    except ApiError as exc:
                        self.logger.warning(f"Heartbeat failed: {exc}")

                self._poll_spooler_completions()

                paused, pause_label = self.is_paused()
                self.pause_state_changed.emit(paused, pause_label)
                if paused:
                    if now - last_cash_poll >= max(10, self.config.poll_interval_sec * 2):
                        try:
                            cash_orders = self.api.fetch_cash_orders()
                            self._has_active_cash = len(cash_orders) > 0
                            self._emit_cash_orders(cash_orders)
                            last_cash_poll = now
                        except ApiError:
                            last_cash_poll = now
                    self.status_changed.emit(pause_label)
                else:
                    try:
                        pending_jobs, jobs_meta = self.api.fetch_jobs_with_meta()
                        for job in pending_jobs:
                            if not self._running:
                                break
                            jid = int(job["id"])
                            if self.job_store.has_processed(jid):
                                continue
                            with self._state_lock:
                                if jid in self._in_flight_jobs:
                                    continue
                                self._in_flight_jobs.add(jid)
                            executor.submit(self._process_job, job)
                        if self.job_store.consume_dirty():
                            self.jobs_updated.emit(self.job_store.list_recent())

                        if "dashboard_active" in jobs_meta:
                            self._set_dashboard_active(bool(jobs_meta.get("dashboard_active")))
                        if "pending_cash_count" in jobs_meta:
                            cash_cnt = int(jobs_meta.get("pending_cash_count") or 0)
                            if cash_cnt > 0:
                                has_latest_id = "latest_cash_id" in jobs_meta
                                cur_sig = (cash_cnt, int(jobs_meta.get("latest_cash_id") or 0))
                                sig_changed = has_latest_id and cur_sig != self._last_cash_signature
                                due_fallback = (not has_latest_id) and (now - last_cash_poll >= max(8, self.config.poll_interval_sec))
                                if sig_changed or due_fallback:
                                    try:
                                        cash_orders = self.api.fetch_cash_orders()
                                        self._has_active_cash = len(cash_orders) > 0
                                        if has_latest_id:
                                            self._last_cash_signature = cur_sig
                                        self._emit_cash_orders(cash_orders)
                                        last_cash_poll = now
                                    except ApiError:
                                        last_cash_poll = now
                            elif self._has_active_cash:
                                self._has_active_cash = False
                                self._last_cash_signature = (0, 0)
                                self._emit_cash_orders([])
                                last_cash_poll = now
                        elif now - last_cash_poll >= max(10, self.config.poll_interval_sec * 2):
                            try:
                                cash_orders = self.api.fetch_cash_orders()
                                self._has_active_cash = len(cash_orders) > 0
                                self._emit_cash_orders(cash_orders)
                                last_cash_poll = now
                            except ApiError:
                                last_cash_poll = now

                        if "pending_duplex_count" in jobs_meta:
                            duplex_cnt = int(jobs_meta.get("pending_duplex_count") or 0)
                            if duplex_cnt > 0:
                                if now - last_duplex_poll >= max(8, self.config.poll_interval_sec):
                                    try:
                                        duplex_jobs = self.api.fetch_duplex_jobs()
                                        self._has_active_duplex = len(duplex_jobs) > 0
                                        self._emit_duplex_jobs(duplex_jobs)
                                        last_duplex_poll = now
                                    except ApiError as exc:
                                        self.logger.warning(f"Duplex poll failed: {exc}")
                            elif self._has_active_duplex:
                                self._has_active_duplex = False
                                self._emit_duplex_jobs([])
                                last_duplex_poll = now
                        elif now - last_duplex_poll >= max(8, self.config.poll_interval_sec):
                            try:
                                duplex_jobs = self.api.fetch_duplex_jobs()
                                self._has_active_duplex = len(duplex_jobs) > 0
                                self._emit_duplex_jobs(duplex_jobs)
                                last_duplex_poll = now
                            except ApiError as exc:
                                self.logger.warning(f"Duplex poll failed: {exc}")
                    except ApiError as exc:
                        self.status_changed.emit("Reconnecting...")
                        self.logger.warning(f"Job poll failed: {exc}")
                        connected = False

                self._stop_event.wait(self.config.poll_interval_sec)
        finally:
            try:
                if self.config.device_token:
                    self.api.send_disconnect()
            except Exception:
                pass
            executor.shutdown(wait=False, cancel_futures=False)

    def _process_job(self, job: dict) -> None:
        job_id = int(job["id"])
        job_uid = self.safe_filename(str(job["job_uid"]), fallback=f"job_{job_id}")
        raw_print_code = str(job.get("print_code") or "").strip()
        print_label = f"#{raw_print_code}" if raw_print_code else (str(job.get("order_number") or "").strip() or job_uid)

        if self.job_store.has_processed(job_id):
            return

        doc_info = job.get("document") or {}
        doc_name = self.safe_filename(doc_info.get("original_name") or f"{job_uid}.pdf")
        raw_printer_name = job.get("printer_name") or ""
        if job.get("strict_printer") and not raw_printer_name:
            self.log_message.emit(f"Skipped {job_uid}: waiting for compatible online printer (strict routing).")
            return
        printer_name = raw_printer_name or self.config.default_printer or ""
        temp_file = self.safe_temp_path(doc_name, prefix=f"{job_uid}_")

        with self._state_lock:
            self._active_jobs_count += 1
        printer_lock = self._get_printer_lock(printer_name)
        try:
            with printer_lock:
                accepted = self.api.accept_job(job_id)
                download_url = accepted["download_url"]
                expected_hash = accepted.get("file_hash", "")
                mime_type = accepted.get("mime_type", "application/pdf")
                copies = int(accepted.get("copies", 1))
                configuration = accepted.get("configuration") or {}

                self.api.update_job_status(job_id, "DOWNLOADING", message="Downloading document...")
                self.job_store.upsert_job(job_id, job_uid, doc_name, printer_name, "DOWNLOADING", print_number=print_label)

                self.api.download_file(download_url, temp_file)
                if not PdfProcessor.verify_sha256(temp_file, expected_hash):
                    raise RuntimeError("Downloaded file SHA-256 integrity check failed.")

                self.api.update_job_status(job_id, "PRINTING", message="Submitting to Windows Print Spooler...")
                self.job_store.upsert_job(job_id, job_uid, doc_name, printer_name, "PRINTING", print_number=print_label)

                spooler_id = self.print_engine.print_document(
                    file_path=temp_file,
                    mime_type=mime_type,
                    printer_name=printer_name or None,
                    configuration=configuration,
                    copies=copies,
                    job_uid=job_uid,
                )

                self.api.update_job_status(
                    job_id,
                    "SUBMITTED_TO_SPOOLER",
                    spooler_job_id=spooler_id,
                    message=f"Submitted to Windows Spooler (ID: {spooler_id}).",
                )
                self.job_store.upsert_job(
                    job_id, job_uid, doc_name, printer_name, "SUBMITTED_TO_SPOOLER", spooler_job_id=spooler_id, print_number=print_label
                )
                matched_p = self.printer_mgr.get_printer(printer_name or self.config.default_printer or "")
                with self._state_lock:
                    self._pending_spooler_checks[job_id] = {
                        "job_uid": job_uid,
                        "print_number": print_label,
                        "doc_name": doc_name,
                        "printer_name": printer_name or self.config.default_printer or "",
                        "is_network": bool(getattr(matched_p, "is_network", False)) if matched_p else False,
                        "spooler_id": spooler_id,
                        "doc_title": f"EazyPrynt-{job_uid}",
                        "submitted_at": time.time(),
                    }
                self.log_message.emit(f"Print {print_label} submitted to spooler ({spooler_id}).")
        except Exception as exc:
            err_msg = str(exc)
            self.logger.error(f"Job {job_uid} failed: {err_msg}")
            self.job_store.upsert_job(job_id, job_uid, doc_name, printer_name, "FAILED", error_message=err_msg, print_number=print_label)
            try:
                self.api.update_job_status(job_id, "FAILED", failure_reason=err_msg)
            except ApiError:
                pass
            self.log_message.emit(f"Print {print_label} FAILED: {err_msg}")
        finally:
            with self._state_lock:
                self._active_jobs_count = max(0, self._active_jobs_count - 1)
                self._in_flight_jobs.discard(job_id)
            if temp_file.exists():
                try:
                    temp_file.unlink()
                except OSError:
                    pass
            self.jobs_updated.emit(self.job_store.list_recent())
            gc.collect()

    def execute_manual_duplex_pass(self, job_data: dict, pass_number: int) -> str:
        duplex_id = int(job_data["id"])
        download_url = job_data.get("download_url")
        expected_hash = str(job_data.get("file_hash") or "").strip().lower()
        if not download_url:
            raise RuntimeError("Missing document download URL for duplex job.")
        if len(expected_hash) != 64:
            raise RuntimeError("Missing valid SHA-256 checksum for duplex job.")

        source_pdf = self.safe_temp_path(f"duplex_{duplex_id}_source.pdf")
        if source_pdf.exists() and not PdfProcessor.verify_sha256(source_pdf, expected_hash):
            source_pdf.unlink(missing_ok=True)

        if not source_pdf.exists():
            self.api.download_file(download_url, source_pdf)
            if not PdfProcessor.verify_sha256(source_pdf, expected_hash):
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
