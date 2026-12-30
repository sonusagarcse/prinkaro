import json
import sys
import threading
import webbrowser
import zipfile
from pathlib import Path

from PySide6.QtCore import Qt, QThread, QTimer, Signal
from PySide6.QtGui import QAction, QIcon, QPixmap
from PySide6.QtWidgets import (
    QApplication,
    QCheckBox,
    QComboBox,
    QDialog,
    QFileDialog,
    QFormLayout,
    QFrame,
    QHBoxLayout,
    QHeaderView,
    QInputDialog,
    QLabel,
    QLineEdit,
    QMainWindow,
    QMenu,
    QMessageBox,
    QPushButton,
    QSystemTrayIcon,
    QTableWidget,
    QTableWidgetItem,
    QTabWidget,
    QTextEdit,
    QVBoxLayout,
    QWidget,
)

from api_client import DownloadCancelledError
from config import APP_VERSION, create_desktop_shortcut, get_app_data_dir, get_resource_path, is_allowed_server_url, mask_license_key, set_windows_autostart
from ui.update_dialog import UpdateProgressDialog
from updater import (
    apply_delta_update_and_restart,
    apply_update_and_restart,
    download_and_verify_delta_update,
    download_and_verify_update,
    is_newer_version,
    is_onedir_install,
    verify_update_manifest,
)
from voice_alert import HindiVoiceNotifier


class DuplexActionThread(QThread):
    succeeded = Signal(str, list)
    failed = Signal(str)

    def __init__(self, worker, api, action: str, job_data: dict):
        super().__init__()
        self.worker = worker
        self.api = api
        self.action = action
        self.job_data = job_data

    def run(self) -> None:
        try:
            duplex_id = int(self.job_data["id"])
            if self.action == "first_pass":
                sid = self.worker.execute_manual_duplex_pass(self.job_data, 1)
                msg = f"First Pass sent to printer (Spooler {sid}). Remove printed pages and reinsert as instructed."
            elif self.action == "confirm_reinsertion":
                self.api.confirm_duplex_reinsertion(duplex_id)
                msg = "Paper reinsertion confirmed. Click 'Continue Second Pass' to print back sides."
            elif self.action == "second_pass":
                sid = self.worker.execute_manual_duplex_pass(self.job_data, 2)
                msg = f"Second Pass sent to printer (Spooler {sid}). Manual Duplex job completed!"
            elif self.action == "cancel":
                self.api.update_duplex_job_status(duplex_id, 2, "cancelled", "Cancelled from agent UI.")
                msg = f"Duplex job #{duplex_id} cancelled."
            else:
                msg = "Action completed."

            try:
                refreshed = self.api.fetch_duplex_jobs()
            except Exception:
                refreshed = []
            self.succeeded.emit(msg, refreshed)
        except Exception as exc:
            self.failed.emit(str(exc))


class ActivationThread(QThread):
    succeeded = Signal(dict)
    failed = Signal(str)

    def __init__(self, license_mgr, key: str):
        super().__init__()
        self.license_mgr = license_mgr
        self.key = key

    def run(self) -> None:
        try:
            data = self.license_mgr.activate(self.key)
            self.succeeded.emit(data)
        except Exception as exc:
            self.failed.emit(str(exc))


class UpdateCheckThread(QThread):
    up_to_date = Signal(str)
    update_ready = Signal(dict)
    failed = Signal(str)

    def __init__(self, api, config):
        super().__init__()
        self.api = api
        self.config = config

    def run(self) -> None:
        try:
            ver_data = self.api.check_version().get("data", {})
            latest = str(ver_data.get("latest_version") or APP_VERSION)
            if not is_newer_version(latest, APP_VERSION):
                self.up_to_date.emit(APP_VERSION)
                return
            verify_update_manifest(ver_data, self.config.trusted_public_keys, APP_VERSION)
            self.update_ready.emit(ver_data)
        except Exception as exc:
            self.failed.emit(str(exc))


class UpdateDownloadThread(QThread):
    progress = Signal(int, int)
    stage = Signal(str)
    downloaded = Signal(str)
    cancelled = Signal()
    failed = Signal(str)

    def __init__(self, api, ver_data: dict, trusted_public_keys: dict):
        super().__init__()
        self.api = api
        self.ver_data = ver_data
        self.trusted_public_keys = trusted_public_keys
        self._cancel_event = threading.Event()

    def cancel(self) -> None:
        self._cancel_event.set()

    def run(self) -> None:
        try:
            # Option 2: Prefer changed-files delta update when running as --onedir and server offers a signed delta_manifest
            if is_onedir_install() and isinstance(self.ver_data.get("delta_manifest"), dict):
                try:
                    delta_plan = download_and_verify_delta_update(
                        self.api,
                        self.ver_data,
                        trusted_public_keys=self.trusted_public_keys,
                        progress_callback=lambda dl, total: self.progress.emit(int(dl), int(total)),
                        stage_callback=lambda st: self.stage.emit(str(st)),
                        cancel_check=self._cancel_event.is_set,
                    )
                    if delta_plan is not None:
                        self.downloaded.emit(str(delta_plan))
                        return
                except DownloadCancelledError:
                    raise
                except Exception:
                    # Fall back cleanly to full EXE download if delta manifest is unavailable/incompatible
                    pass

            new_exe = download_and_verify_update(
                self.api,
                self.ver_data,
                trusted_public_keys=self.trusted_public_keys,
                progress_callback=lambda dl, total: self.progress.emit(int(dl), int(total)),
                stage_callback=lambda st: self.stage.emit(str(st)),
                cancel_check=self._cancel_event.is_set,
            )
            self.downloaded.emit(str(new_exe))
        except DownloadCancelledError:
            self.cancelled.emit()
        except Exception as exc:
            self.failed.emit(str(exc))


class SyncPrintersThread(QThread):
    succeeded = Signal(list, int, int, str)
    failed = Signal(str, list)

    def __init__(self, api, config, license_mgr, printer_mgr, device_mgr):
        super().__init__()
        self.api = api
        self.config = config
        self.license_mgr = license_mgr
        self.printer_mgr = printer_mgr
        self.device_mgr = device_mgr

    def run(self) -> None:
        printers_objs = self.printer_mgr.list_printers(
            skip_virtual=bool(getattr(self.config, "skip_virtual_printers", True))
        )
        payload = [p.to_api_dict() for p in printers_objs]
        if not self.license_mgr.is_activated():
            self.failed.emit("Device is not activated yet. Activate license first to sync printers to the portal.", payload)
            return
        try:
            res = self.api.connect_agent(
                agent_name=self.config.device_name or self.config.device_uid,
                version=APP_VERSION,
                system_info=self.device_mgr.get_system_metrics(),
                printers=payload,
            )
            data = (res or {}).get("data") or {}
            synced_cnt = int(data.get("printers_synced", len(payload)))
            max_printers = int(data.get("max_printers", 0) or 0)
            msg = str((res or {}).get("message") or "Printers synced with portal.")
            self.succeeded.emit(payload, synced_cnt, max_printers, msg)
        except Exception as exc:
            self.failed.emit(str(exc), payload)


class CashApproveThread(QThread):
    succeeded = Signal(dict)
    failed = Signal(str)

    def __init__(self, api, order_id: int):
        super().__init__()
        self.api = api
        self.order_id = order_id

    def run(self) -> None:
        try:
            res = self.api.approve_cash_order(self.order_id)
            self.succeeded.emit(res)
        except Exception as exc:
            self.failed.emit(str(exc))


class TestPrintThread(QThread):
    succeeded = Signal(str)
    failed = Signal(str)

    def __init__(self, print_engine, printer_name: str):
        super().__init__()
        self.print_engine = print_engine
        self.printer_name = printer_name

    def run(self) -> None:
        try:
            sid = self.print_engine.print_diagnostic_test_page(self.printer_name)
            self.succeeded.emit(str(sid))
        except Exception as exc:
            self.failed.emit(str(exc))


class CashRejectThread(QThread):
    succeeded = Signal(dict)
    failed = Signal(str)

    def __init__(self, api, order_id: int, reason: str):
        super().__init__()
        self.api = api
        self.order_id = order_id
        self.reason = reason

    def run(self) -> None:
        try:
            res = self.api.reject_cash_order(self.order_id, self.reason)
            self.succeeded.emit(res)
        except Exception as exc:
            self.failed.emit(str(exc))


class RetryJobThread(QThread):
    succeeded = Signal(dict)
    failed = Signal(str)

    def __init__(self, api, job_store, job_id: int):
        super().__init__()
        self.api = api
        self.job_store = job_store
        self.job_id = job_id

    def run(self) -> None:
        try:
            res = self.api.retry_job(self.job_id)
            self.job_store.mark_queued(self.job_id)
            self.succeeded.emit(res)
        except Exception as exc:
            self.failed.emit(str(exc))


class WaitingJobActionThread(QThread):
    succeeded = Signal(dict, str)
    failed = Signal(str)

    def __init__(self, api, job_id: int, action: str, printer_id=None):
        super().__init__()
        self.api = api
        self.job_id = int(job_id)
        self.action = action
        self.printer_id = printer_id

    def run(self) -> None:
        try:
            if self.action == "confirm":
                res = self.api.confirm_waiting_job(self.job_id, self.printer_id)
            elif self.action == "complete":
                res = self.api.mark_job_completed_manual(self.job_id)
            elif self.action == "cancel":
                res = self.api.cancel_waiting_job(self.job_id, "Cancelled from Windows Agent prompt.")
            else:
                raise ValueError(f"Unknown action: {self.action}")
            self.succeeded.emit(res, self.action)
        except Exception as exc:
            self.failed.emit(str(exc))


QSS = """
QWidget {
    color: #0f172a;
    font-family: 'Segoe UI', Arial, sans-serif;
}
QMainWindow { background-color: #f1f5f9; }
QFrame#TopHeader {
    background: qlineargradient(x1:0, y1:0, x2:1, y2:0, stop:0 #0f172a, stop:1 #1e293b);
    border-radius: 14px;
}
QLabel#ShopTitle { color: #ffffff; font-size: 16px; font-weight: 700; }
QLabel#SubTitle { color: #cbd5e1; font-size: 12px; }
QLabel#StatusPill {
    background-color: #1e293b; color: #38bdf8;
    border: 1px solid #334155; border-radius: 12px;
    padding: 5px 12px; font-weight: 600; font-size: 12px;
}
QTabWidget::pane {
    background: #ffffff; border: 1px solid #cbd5e1; border-radius: 12px; padding: 14px;
}
QTabBar::tab {
    background: #e2e8f0; color: #334155; padding: 9px 18px;
    border-top-left-radius: 8px; border-top-right-radius: 8px;
    margin-right: 4px; font-weight: 600; font-size: 13px;
}
QTabBar::tab:selected {
    background: #ffffff; color: #1e3a8a; border-bottom: 2px solid #4f46e5;
}
QLabel, QCheckBox { color: #0f172a; font-size: 13px; }
QTableWidget {
    background: #ffffff; alternate-background-color: #f8fafc; color: #0f172a;
    border: 1px solid #e2e8f0; border-radius: 8px; gridline-color: #f1f5f9;
    font-size: 13px;
}
QTableWidget::item { color: #0f172a; padding: 6px; }
QHeaderView::section {
    background-color: #f1f5f9; color: #1e293b; padding: 8px;
    border: none; border-bottom: 1px solid #cbd5e1; font-weight: 700;
}
QLineEdit, QComboBox {
    padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px;
    background: #ffffff; color: #0f172a; font-size: 13px;
}
QComboBox QAbstractItemView {
    background: #ffffff; color: #0f172a; selection-background-color: #e0e7ff; selection-color: #1e3a8a;
}
QLineEdit:focus, QComboBox:focus { border: 1.5px solid #4f46e5; }
QPushButton {
    background-color: #4f46e5; color: #ffffff; border: none;
    border-radius: 8px; padding: 9px 16px; font-weight: 600; font-size: 13px;
}
QPushButton:hover { background-color: #4338ca; }
QPushButton:disabled { background-color: #94a3b8; color: #ffffff; }
QPushButton#DangerBtn { background-color: #e11d48; color: #ffffff; }
QPushButton#DangerBtn:hover { background-color: #be123c; }
QPushButton#SecondaryBtn { background-color: #0f172a; color: #ffffff; }
QPushButton#SecondaryBtn:hover { background-color: #1e293b; }
QTextEdit {
    background: #0f172a; color: #e2e8f0; border-radius: 8px;
    padding: 8px; font-family: Consolas, monospace; font-size: 12px;
}
QMessageBox { background-color: #ffffff; color: #0f172a; }
QMessageBox QLabel { color: #0f172a; }
"""


class MainWindow(QMainWindow):
    def __init__(self, config, api, license_mgr, printer_mgr, job_store, worker):
        super().__init__()
        self.config = config
        self.api = api
        self.license_mgr = license_mgr
        self.printer_mgr = printer_mgr
        self.job_store = job_store
        self.worker = worker
        self._act_thread = None
        self._duplex_thread = None
        self._update_check_thread = None
        self._update_dl_thread = None
        self._cash_thread = None
        self._cash_reject_thread = None
        self._retry_job_thread = None
        self._waiting_action_thread = None
        self._test_print_thread = None
        self._duplex_jobs = []
        self._cash_orders = []
        self._filtered_cash_orders = []
        self._recent_jobs = []
        self._waiting_confirmations = []
        self._alerted_waiting_ids = set()
        self._selected_duplex_id = None
        self._selected_cash_id = None
        self._selected_job_id = None
        self._pending_tray_tab = None
        self._active_broadcast = None
        self._shown_broadcast_popups = set()
        self._voice_notifier = HindiVoiceNotifier()

        self.setWindowTitle(f"EazyPrynt Agent v{APP_VERSION}")
        self.resize(920, 620)
        self.setStyleSheet(QSS)

        icon_path = get_resource_path("assets/printkaro.ico")
        if icon_path.exists():
            self.app_icon = QIcon(str(icon_path))
            self.setWindowIcon(self.app_icon)
        else:
            self.app_icon = QIcon()

        central = QWidget()
        self.setCentralWidget(central)
        root = QVBoxLayout(central)
        root.setContentsMargins(16, 16, 16, 16)
        root.setSpacing(14)

        # Branded Top Header
        header_frame = QFrame()
        header_frame.setObjectName("TopHeader")
        header = QHBoxLayout(header_frame)
        header.setContentsMargins(18, 14, 18, 14)

        logo_lbl = QLabel()
        png_path = get_resource_path("assets/printkaro.png")
        if png_path.exists():
            logo_lbl.setPixmap(QPixmap(str(png_path)).scaled(40, 40, Qt.KeepAspectRatio, Qt.SmoothTransformation))
        header.addWidget(logo_lbl)

        title_box = QVBoxLayout()
        title_box.setSpacing(2)
        self.shop_label = QLabel(f"EazyPrynt Agent  •  {self.config.shop_name or 'Not Activated'}")
        self.shop_label.setObjectName("ShopTitle")
        self.sub_label = QLabel(f"Device: {self.config.device_name or self.config.device_uid}  |  v{APP_VERSION}")
        self.sub_label.setObjectName("SubTitle")
        title_box.addWidget(self.shop_label)
        title_box.addWidget(self.sub_label)
        header.addLayout(title_box)
        header.addStretch()

        self.pause_btn = QPushButton("Pause Prints")
        self.pause_btn.setObjectName("SecondaryBtn")
        self.pause_btn.clicked.connect(self._toggle_pause_clicked)
        header.addWidget(self.pause_btn)

        self.status_label = QLabel("● Initializing...")
        self.status_label.setObjectName("StatusPill")
        header.addWidget(self.status_label)
        root.addWidget(header_frame)

        # Broadcast / Promo / Update Notice Banner (hidden unless admin publishes an active campaign)
        self.broadcast_banner = QFrame()
        self.broadcast_banner.setObjectName("BroadcastBanner")
        self.broadcast_banner.setVisible(False)
        bc_layout = QHBoxLayout(self.broadcast_banner)
        bc_layout.setContentsMargins(14, 12, 14, 12)
        bc_layout.setSpacing(12)

        self.broadcast_icon = QLabel("📢")
        self.broadcast_icon.setAlignment(Qt.AlignCenter)
        self.broadcast_icon.setFixedSize(36, 36)
        self.broadcast_icon.setStyleSheet(
            "background: rgba(29, 78, 216, 0.12); color: #1D4ED8; border: none; "
            "border-radius: 10px; font-size: 17px;"
        )
        bc_layout.addWidget(self.broadcast_icon, 0, Qt.AlignVCenter)

        bc_text_col = QVBoxLayout()
        bc_text_col.setSpacing(3)

        bc_top_row = QHBoxLayout()
        bc_top_row.setSpacing(8)
        self.broadcast_badge = QLabel("NOTICE")
        self.broadcast_badge.setStyleSheet(
            "background: #1D4ED8; color: #FFFFFF; border: none; border-radius: 5px; "
            "padding: 2px 7px; font-size: 10px; font-weight: 800; letter-spacing: 0.4px;"
        )
        self.broadcast_title = QLabel("")
        self.broadcast_title.setStyleSheet(
            "color: #0F172A; font-size: 13.5px; font-weight: 700; background: transparent; border: none;"
        )
        self.broadcast_title.setWordWrap(True)
        bc_top_row.addWidget(self.broadcast_badge, 0, Qt.AlignVCenter)
        bc_top_row.addWidget(self.broadcast_title, 1, Qt.AlignVCenter)
        bc_text_col.addLayout(bc_top_row)

        self.broadcast_msg = QLabel("")
        self.broadcast_msg.setStyleSheet(
            "color: #334155; font-size: 12.5px; background: transparent; border: none;"
        )
        self.broadcast_msg.setWordWrap(True)
        bc_text_col.addWidget(self.broadcast_msg)
        bc_layout.addLayout(bc_text_col, 1)

        self.broadcast_cta_btn = QPushButton("Open →")
        self.broadcast_cta_btn.setCursor(Qt.PointingHandCursor)
        self.broadcast_cta_btn.setVisible(False)
        self.broadcast_cta_btn.setStyleSheet(
            "QPushButton { background: #FF6A00; color: #FFFFFF; border: none; border-radius: 8px; "
            "padding: 7px 14px; font-size: 12px; font-weight: 700; }"
            "QPushButton:hover { background: #E55E00; }"
        )
        self.broadcast_cta_btn.clicked.connect(self._open_broadcast_cta)
        bc_layout.addWidget(self.broadcast_cta_btn, 0, Qt.AlignVCenter)

        self.broadcast_dismiss_btn = QPushButton("✕")
        self.broadcast_dismiss_btn.setToolTip("Dismiss notification")
        self.broadcast_dismiss_btn.setCursor(Qt.PointingHandCursor)
        self.broadcast_dismiss_btn.setFixedSize(28, 28)
        self.broadcast_dismiss_btn.setStyleSheet(
            "QPushButton { background: rgba(15, 23, 42, 0.07); color: #475569; border: none; "
            "border-radius: 14px; padding: 0px; font-size: 13px; font-weight: 700; }"
            "QPushButton:hover { background: rgba(15, 23, 42, 0.16); color: #0F172A; }"
        )
        self.broadcast_dismiss_btn.clicked.connect(self._dismiss_broadcast)
        bc_layout.addWidget(self.broadcast_dismiss_btn, 0, Qt.AlignTop)

        root.addWidget(self.broadcast_banner)

        # Old (>5 min) Waiting Job Confirmation Banner (shown when printer returns online with queued old jobs)
        self.waiting_banner = QFrame()
        self.waiting_banner.setObjectName("WaitingBanner")
        self.waiting_banner.setVisible(False)
        self.waiting_banner.setStyleSheet(
            "QFrame#WaitingBanner { background: #FFFBEB; border: 1px solid #F59E0B; "
            "border-left: 5px solid #D97706; border-radius: 12px; }"
        )
        wb_layout = QHBoxLayout(self.waiting_banner)
        wb_layout.setContentsMargins(14, 10, 14, 10)
        wb_layout.setSpacing(10)

        wb_text_col = QVBoxLayout()
        wb_text_col.setSpacing(2)
        self.waiting_title = QLabel("Old Waiting Print Job (>5 min)")
        self.waiting_title.setStyleSheet("color: #92400E; font-size: 13px; font-weight: 700; background: transparent;")
        self.waiting_desc = QLabel("")
        self.waiting_desc.setWordWrap(True)
        self.waiting_desc.setStyleSheet("color: #78350F; font-size: 12px; background: transparent;")
        wb_text_col.addWidget(self.waiting_title)
        wb_text_col.addWidget(self.waiting_desc)
        wb_layout.addLayout(wb_text_col, 1)

        self.waiting_job_combo = QComboBox()
        self.waiting_job_combo.setMinimumWidth(190)
        self.waiting_job_combo.currentIndexChanged.connect(self._render_selected_waiting_job)
        wb_layout.addWidget(self.waiting_job_combo)

        self.btn_wait_print = QPushButton("Print Now")
        self.btn_wait_print.setStyleSheet("QPushButton { background: #059669; color: #fff; border-radius: 8px; padding: 7px 12px; font-weight: 700; } QPushButton:hover { background: #047857; }")
        self.btn_wait_print.clicked.connect(lambda: self._run_waiting_action("confirm"))
        wb_layout.addWidget(self.btn_wait_print)

        self.btn_wait_done = QPushButton("Already Printed (Done)")
        self.btn_wait_done.setStyleSheet("QPushButton { background: #0284C7; color: #fff; border-radius: 8px; padding: 7px 12px; font-weight: 700; } QPushButton:hover { background: #0369A1; }")
        self.btn_wait_done.clicked.connect(lambda: self._run_waiting_action("complete"))
        wb_layout.addWidget(self.btn_wait_done)

        self.btn_wait_cancel = QPushButton("Cancel")
        self.btn_wait_cancel.setObjectName("DangerBtn")
        self.btn_wait_cancel.clicked.connect(lambda: self._run_waiting_action("cancel"))
        wb_layout.addWidget(self.btn_wait_cancel)

        root.addWidget(self.waiting_banner)

        self.tabs = QTabWidget()
        root.addWidget(self.tabs)

        self._build_queue_tab()
        self._build_cash_tab()
        self._build_duplex_tab()
        self._build_printers_tab()
        self._build_license_tab()
        self._build_logs_tab()

        self._setup_tray()

        self.worker.status_changed.connect(self._on_status)
        self.worker.printers_updated.connect(self._on_printers)
        self.worker.jobs_updated.connect(self._on_jobs)
        self.worker.duplex_jobs_updated.connect(self._on_duplex_jobs)
        self.worker.new_duplex_alert.connect(self._on_new_duplex_alert)
        self.worker.cash_orders_updated.connect(self._on_cash_orders)
        self.worker.pause_state_changed.connect(self._on_pause_state_changed)
        self.worker.spooler_alert.connect(self._on_spooler_alert)
        self.worker.log_message.connect(self._on_log)
        self.worker.update_available.connect(self._on_update_available)
        self.worker.broadcast_received.connect(self._on_broadcast_received)
        self.worker.waiting_confirmations_updated.connect(self._on_waiting_confirmations)
        self.worker.dashboard_presence_changed.connect(self._on_dashboard_presence_changed)

    def _build_queue_tab(self) -> None:
        tab = QWidget()
        layout = QVBoxLayout(tab)
        self.jobs_table = QTableWidget(0, 5)
        self.jobs_table.setAlternatingRowColors(True)
        self.jobs_table.setEditTriggers(QTableWidget.NoEditTriggers)
        self.jobs_table.setSelectionBehavior(QTableWidget.SelectRows)
        self.jobs_table.setSelectionMode(QTableWidget.SingleSelection)
        self.jobs_table.setHorizontalHeaderLabels(["Print No.", "Document", "Printer", "Status", "Spooler ID"])
        self.jobs_table.horizontalHeader().setSectionResizeMode(QHeaderView.Stretch)
        self.jobs_table.itemSelectionChanged.connect(self._on_job_selected)
        layout.addWidget(self.jobs_table)

        row = QHBoxLayout()
        self.btn_retry_job = QPushButton("Retry / Reprint Selected Failed Job")
        self.btn_retry_job.setEnabled(False)
        self.btn_retry_job.clicked.connect(self._retry_selected_failed_job)
        row.addWidget(self.btn_retry_job)
        row.addStretch()
        self.lbl_hidden_completed = QLabel("")
        self.lbl_hidden_completed.setStyleSheet("color: #64748b; font-size: 12px;")
        row.addWidget(self.lbl_hidden_completed)
        self.show_completed_cb = QCheckBox("Show Completed")
        self.show_completed_cb.setChecked(False)
        self.show_completed_cb.toggled.connect(self._render_jobs_table)
        row.addWidget(self.show_completed_cb)
        layout.addLayout(row)
        self.tabs.addTab(tab, "Print Queue & History")

    def _build_cash_tab(self) -> None:
        tab = QWidget()
        layout = QVBoxLayout(tab)

        top_bar = QHBoxLayout()
        info = QLabel("Pending Cash Orders appear here even when Chrome is closed. Collect cash and approve or reject cleanly.")
        info.setWordWrap(True)
        info.setStyleSheet("color: #334155; font-size: 12px;")
        self.cash_search_input = QLineEdit()
        self.cash_search_input.setPlaceholderText("Search Print Code (PK-...) or Order #")
        self.cash_search_input.setMaximumWidth(260)
        self.cash_search_input.textChanged.connect(self._render_cash_table)
        top_bar.addWidget(info, 1)
        top_bar.addWidget(self.cash_search_input)
        layout.addLayout(top_bar)

        self.cash_table = QTableWidget(0, 6)
        self.cash_table.setAlternatingRowColors(True)
        self.cash_table.setEditTriggers(QTableWidget.NoEditTriggers)
        self.cash_table.setSelectionBehavior(QTableWidget.SelectRows)
        self.cash_table.setSelectionMode(QTableWidget.SingleSelection)
        self.cash_table.setHorizontalHeaderLabels(["Order #", "Print Code", "Amount", "Document", "Customer", "Time"])
        self.cash_table.horizontalHeader().setSectionResizeMode(QHeaderView.Stretch)
        self.cash_table.itemSelectionChanged.connect(self._on_cash_selected)
        layout.addWidget(self.cash_table)

        row = QHBoxLayout()
        self.btn_approve_cash = QPushButton("Collect Cash & Approve Print")
        self.btn_approve_cash.setEnabled(False)
        self.btn_approve_cash.clicked.connect(self._approve_selected_cash_order)

        self.btn_reject_cash = QPushButton("Reject Order")
        self.btn_reject_cash.setObjectName("DangerBtn")
        self.btn_reject_cash.setEnabled(False)
        self.btn_reject_cash.clicked.connect(self._reject_selected_cash_order)

        self.cash_sound_cb = QCheckBox("Play Hindi Voice & sound alert for new Cash Orders")
        self.cash_sound_cb.setChecked(bool(getattr(self.config, "cash_sound_enabled", True)))
        self.cash_sound_cb.toggled.connect(self._toggle_cash_sound)

        row.addWidget(self.btn_approve_cash)
        row.addWidget(self.btn_reject_cash)
        row.addStretch()
        row.addWidget(self.cash_sound_cb)
        layout.addLayout(row)

        self.cash_tab_index = self.tabs.addTab(tab, "Cash Orders")

    def _build_duplex_tab(self) -> None:
        tab = QWidget()
        layout = QVBoxLayout(tab)

        self.duplex_table = QTableWidget(0, 7)
        self.duplex_table.setAlternatingRowColors(True)
        self.duplex_table.setEditTriggers(QTableWidget.NoEditTriggers)
        self.duplex_table.setSelectionBehavior(QTableWidget.SelectRows)
        self.duplex_table.setSelectionMode(QTableWidget.SingleSelection)
        self.duplex_table.setHorizontalHeaderLabels([
            "Order ID", "Document", "Printer", "Pages / Sheets", "First Pass", "Second Pass", "Stage"
        ])
        self.duplex_table.horizontalHeader().setSectionResizeMode(QHeaderView.Stretch)
        self.duplex_table.itemSelectionChanged.connect(self._on_duplex_selected)
        layout.addWidget(self.duplex_table)

        instr_lbl = QLabel("Paper Reinsertion Instructions (Printer-Specific):")
        instr_lbl.setStyleSheet("font-weight: 700; color: #1e3a8a;")
        layout.addWidget(instr_lbl)

        self.duplex_instructions = QTextEdit()
        self.duplex_instructions.setReadOnly(True)
        self.duplex_instructions.setMaximumHeight(90)
        self.duplex_instructions.setStyleSheet("background: #eff6ff; color: #1e293b; border: 1px solid #bfdbfe; border-radius: 8px; padding: 8px;")
        self.duplex_instructions.setPlainText("Select a Manual Duplex job above to view printer-specific paper reinsertion instructions.")
        layout.addWidget(self.duplex_instructions)

        btn_row = QHBoxLayout()
        self.btn_pass1 = QPushButton("Start First Pass")
        self.btn_confirm = QPushButton("Confirm Paper Reinserted")
        self.btn_pass2 = QPushButton("Continue Second Pass")
        self.btn_retry2 = QPushButton("Retry Second Pass")
        self.btn_cancel_duplex = QPushButton("Cancel Job")
        self.btn_cancel_duplex.setObjectName("DangerBtn")

        self.btn_pass1.clicked.connect(lambda: self._trigger_duplex_action("first_pass"))
        self.btn_confirm.clicked.connect(lambda: self._trigger_duplex_action("confirm_reinsertion"))
        self.btn_pass2.clicked.connect(lambda: self._trigger_duplex_action("second_pass"))
        self.btn_retry2.clicked.connect(lambda: self._trigger_duplex_action("second_pass"))
        self.btn_cancel_duplex.clicked.connect(lambda: self._trigger_duplex_action("cancel"))

        for b in (self.btn_pass1, self.btn_confirm, self.btn_pass2, self.btn_retry2, self.btn_cancel_duplex):
            b.setEnabled(False)
            btn_row.addWidget(b)
        layout.addLayout(btn_row)

        self.duplex_tab_index = self.tabs.addTab(tab, "Manual Duplex")

    def _build_printers_tab(self) -> None:
        tab = QWidget()
        layout = QVBoxLayout(tab)
        self.printers_table = QTableWidget(0, 5)
        self.printers_table.setAlternatingRowColors(True)
        self.printers_table.setEditTriggers(QTableWidget.NoEditTriggers)
        self.printers_table.setHorizontalHeaderLabels(["Printer Name", "Driver", "Status", "Color", "Duplex"])
        self.printers_table.horizontalHeader().setSectionResizeMode(QHeaderView.Stretch)
        layout.addWidget(self.printers_table)

        row = QHBoxLayout()
        self.default_printer_combo = QComboBox()
        save_btn = QPushButton("Set Fallback Printer")
        save_btn.clicked.connect(self._save_default_printer)
        self.test_print_btn = QPushButton("Print Test Page")
        self.test_print_btn.setObjectName("SecondaryBtn")
        self.test_print_btn.clicked.connect(self._print_test_page)
        self.sync_printers_btn = QPushButton("Sync Printers")
        self.sync_printers_btn.setObjectName("PrimaryBtn")
        self.sync_printers_btn.setToolTip("Rescan Windows printers and push any missing printer to the portal")
        self.sync_printers_btn.clicked.connect(self._sync_printers_now)
        row.addWidget(QLabel("Fallback Printer:"))
        row.addWidget(self.default_printer_combo, 1)
        row.addWidget(save_btn)
        row.addWidget(self.test_print_btn)
        row.addWidget(self.sync_printers_btn)
        layout.addLayout(row)

        self.skip_virtual_cb = QCheckBox("Skip Virtual Printers (PDF, XPS, OneNote, Fax)")
        self.skip_virtual_cb.setChecked(bool(getattr(self.config, "skip_virtual_printers", True)))
        self.skip_virtual_cb.toggled.connect(self._toggle_skip_virtual)
        layout.addWidget(self.skip_virtual_cb)

        self.tabs.addTab(tab, "Printers")

    def _build_license_tab(self) -> None:
        tab = QWidget()
        form = QFormLayout(tab)
        form.setSpacing(12)

        self.server_input = QLineEdit(self.config.server_url)
        self.key_input = QLineEdit()
        self.key_input.setPlaceholderText("PKR-XXXX-XXXX-XXXX-XXXX  or  PKT-... (Transfer Token)")
        self.device_name_input = QLineEdit(self.config.device_name)
        self.autostart_cb = QCheckBox("Start EazyPrynt Agent automatically with Windows")
        self.autostart_cb.setChecked(self.config.auto_start)
        self.autostart_cb.toggled.connect(self._toggle_autostart)

        self.start_min_cb = QCheckBox("Start minimized in system tray on Windows boot")
        self.start_min_cb.setChecked(bool(getattr(self.config, "start_minimized", True)))
        self.start_min_cb.toggled.connect(self._toggle_start_minimized)

        self.act_btn = QPushButton("Activate License")
        self.act_btn.clicked.connect(self._activate_license)

        self.deact_btn = QPushButton("Deactivate Device")
        self.deact_btn.setObjectName("DangerBtn")
        self.deact_btn.clicked.connect(self._deactivate_license)

        shortcut_btn = QPushButton("Create Desktop Shortcut")
        shortcut_btn.setObjectName("SecondaryBtn")
        shortcut_btn.clicked.connect(self._make_shortcut)

        self.update_btn = QPushButton("Check for Updates")
        self.update_btn.setObjectName("SecondaryBtn")
        self.update_btn.clicked.connect(self._manual_check_update)

        form.addRow("Server URL:", self.server_input)
        form.addRow("Device Name:", self.device_name_input)
        form.addRow("License Key:", self.key_input)
        form.addRow("", self.autostart_cb)
        form.addRow("", self.start_min_cb)

        btns = QHBoxLayout()
        btns.addWidget(self.act_btn)
        btns.addWidget(self.deact_btn)
        btns.addWidget(shortcut_btn)
        btns.addWidget(self.update_btn)
        form.addRow("", btns)
        self.tabs.addTab(tab, "License & Settings")
        self._sync_license_key_display()

    def _sync_license_key_display(self) -> None:
        is_active = self.license_mgr.is_activated() and bool(self.config.license_code)
        if is_active:
            self.key_input.setText(mask_license_key(self.config.license_code, visible_tail=4))
            self.key_input.setReadOnly(True)
            self.act_btn.setEnabled(False)
            self.act_btn.setText("Activated")
            self.deact_btn.setEnabled(True)
        else:
            self.key_input.setReadOnly(False)
            if not self.key_input.isModified():
                self.key_input.clear()
            self.act_btn.setEnabled(True)
            self.act_btn.setText("Activate License")
            self.deact_btn.setEnabled(self.license_mgr.is_activated())

    def _build_logs_tab(self) -> None:
        tab = QWidget()
        layout = QVBoxLayout(tab)
        self.log_box = QTextEdit()
        self.log_box.setReadOnly(True)
        layout.addWidget(self.log_box)
        row = QHBoxLayout()
        row.addStretch()
        export_btn = QPushButton("Export Support Bundle (.zip)")
        export_btn.setObjectName("SecondaryBtn")
        export_btn.clicked.connect(self._export_support_bundle)
        row.addWidget(export_btn)
        layout.addLayout(row)
        self.tabs.addTab(tab, "Activity Logs")

    def _setup_tray(self) -> None:
        self.tray = QSystemTrayIcon(self.app_icon, self)
        self.tray.setToolTip("EazyPrynt Agent")
        menu = QMenu()
        show_act = QAction("Open EazyPrynt Agent", self)
        show_act.triggered.connect(lambda: self._restore_window())
        self.tray_cash_act = QAction("Cash Orders", self)
        self.tray_cash_act.triggered.connect(self._open_cash_orders_tab)
        self.tray_pause_act = QAction("Pause Incoming Prints (10 min)", self)
        self.tray_pause_act.triggered.connect(self._toggle_pause_clicked)
        quit_act = QAction("Exit Agent", self)
        quit_act.triggered.connect(QApplication.quit)
        menu.addAction(show_act)
        menu.addAction(self.tray_cash_act)
        menu.addAction(self.tray_pause_act)
        menu.addSeparator()
        menu.addAction(quit_act)
        self.tray.setContextMenu(menu)
        self.tray.activated.connect(self._on_tray_activated)
        self.tray.messageClicked.connect(self._on_tray_message_clicked)
        self.tray.show()

    def _restore_window(self, tab_index: int | None = None) -> None:
        self.show()
        self.setWindowState((self.windowState() & ~Qt.WindowMinimized) | Qt.WindowActive)
        self.showNormal()
        self.raise_()
        self.activateWindow()
        if tab_index is not None and 0 <= tab_index < self.tabs.count():
            self.tabs.setCurrentIndex(tab_index)

    def _open_cash_orders_tab(self) -> None:
        self._restore_window(self.cash_tab_index)
        if self.cash_table.rowCount() > 0 and self.cash_table.currentRow() < 0:
            self.cash_table.selectRow(0)

    def _on_tray_activated(self, reason) -> None:
        if reason in (QSystemTrayIcon.DoubleClick, QSystemTrayIcon.Trigger):
            if self._cash_orders:
                self._open_cash_orders_tab()
            else:
                self._restore_window()

    def _on_tray_message_clicked(self) -> None:
        target_tab = self._pending_tray_tab
        self._pending_tray_tab = None
        if target_tab is None and self._cash_orders:
            target_tab = self.cash_tab_index
        self._restore_window(target_tab)
        if target_tab == self.cash_tab_index and self.cash_table.rowCount() > 0:
            self.cash_table.selectRow(0)

    def closeEvent(self, event) -> None:
        if self.tray.isVisible():
            event.ignore()
            self.hide()
            self._pending_tray_tab = None
            self.tray.showMessage("EazyPrynt Agent", "Running in background system tray.", QSystemTrayIcon.Information, 2000)
        else:
            super().closeEvent(event)

    def _toggle_autostart(self, checked: bool) -> None:
        self.config.auto_start = checked
        self.config.autostart_initialized = True
        self.config.save()
        set_windows_autostart(checked)

    def _on_broadcast_received(self, payload) -> None:
        if not isinstance(payload, dict) or not payload.get("id"):
            self._active_broadcast = None
            self.broadcast_banner.setVisible(False)
            return

        bc_id = int(payload["id"])
        dismissed = set(int(x) for x in (self.config.dismissed_broadcast_ids or []))
        if bc_id in dismissed:
            self._active_broadcast = None
            self.broadcast_banner.setVisible(False)
            return

        self._active_broadcast = payload
        bc_type = str(payload.get("type") or "info").lower()
        styles = {
            "promo": ("OFFER", "🎁", "#FFF7ED", "#FFEDD5", "#FDBA74", "#EA580C", "#C2410C", "rgba(234, 88, 12, 0.14)"),
            "update": ("UPDATE", "🚀", "#EFF6FF", "#DBEAFE", "#93C5FD", "#1D4ED8", "#1E40AF", "rgba(29, 78, 216, 0.12)"),
            "urgent": ("URGENT", "⚠️", "#FEF2F2", "#FEE2E2", "#FCA5A5", "#DC2626", "#B91C1C", "rgba(220, 38, 38, 0.12)"),
            "info": ("NOTICE", "📢", "#F0F9FF", "#E0F2FE", "#7DD3FC", "#0369A1", "#075985", "rgba(3, 105, 161, 0.12)"),
        }
        badge_txt, icon_txt, grad1, grad2, border_hex, accent_hex, hover_hex, chip_bg = styles.get(bc_type, styles["info"])

        self.broadcast_banner.setStyleSheet(
            f"QFrame#BroadcastBanner {{ "
            f"background: qlineargradient(x1:0, y1:0, x2:1, y2:0, stop:0 {grad1}, stop:1 {grad2}); "
            f"border: 1px solid {border_hex}; border-left: 5px solid {accent_hex}; border-radius: 12px; "
            f"}}"
        )
        self.broadcast_icon.setText(icon_txt)
        self.broadcast_icon.setStyleSheet(
            f"background: {chip_bg}; color: {accent_hex}; border: none; border-radius: 10px; font-size: 17px;"
        )
        self.broadcast_badge.setText(badge_txt)
        self.broadcast_badge.setStyleSheet(
            f"background: {accent_hex}; color: #FFFFFF; border: none; border-radius: 5px; "
            f"padding: 2px 7px; font-size: 10px; font-weight: 800; letter-spacing: 0.4px;"
        )
        self.broadcast_title.setText(str(payload.get("title") or ""))
        self.broadcast_msg.setText(str(payload.get("message") or ""))

        cta_url = str(payload.get("cta_url") or "").strip()
        cta_label = str(payload.get("cta_label") or "View Details").strip()
        if cta_url.lower().startswith(("http://", "https://")):
            self.broadcast_cta_btn.setText(f"{cta_label} →")
            self.broadcast_cta_btn.setStyleSheet(
                f"QPushButton {{ background: {accent_hex}; color: #FFFFFF; border: none; border-radius: 8px; "
                f"padding: 7px 14px; font-size: 12px; font-weight: 700; }}"
                f"QPushButton:hover {{ background: {hover_hex}; }}"
            )
            self.broadcast_cta_btn.setVisible(True)
        else:
            self.broadcast_cta_btn.setVisible(False)

        self.broadcast_banner.setVisible(True)

        if str(payload.get("display_mode") or "banner") == "popup" and bc_id not in self._shown_broadcast_popups:
            self._shown_broadcast_popups.add(bc_id)
            if self.tray.isVisible():
                self.tray.showMessage(
                    str(payload.get("title") or "EazyPrynt Notice"),
                    str(payload.get("message") or "")[:180],
                    QSystemTrayIcon.Information,
                    4500,
                )
            self._show_broadcast_popup(payload, badge_txt, icon_txt, accent_hex, hover_hex)

    def _show_broadcast_popup(self, payload: dict, badge_txt: str, icon_txt: str, accent_hex: str, hover_hex: str) -> None:
        dlg = QDialog(self)
        dlg.setWindowTitle("EazyPrynt Announcement")
        dlg.setFixedWidth(430)
        dlg.setStyleSheet("QDialog { background-color: #FFFFFF; }")
        dlg.setWindowFlags(dlg.windowFlags() & ~Qt.WindowContextHelpButtonHint)

        layout = QVBoxLayout(dlg)
        layout.setContentsMargins(20, 18, 20, 18)
        layout.setSpacing(14)

        hero = QFrame()
        hero.setStyleSheet(
            f"QFrame {{ background: qlineargradient(x1:0, y1:0, x2:1, y2:1, stop:0 #0B3B8C, stop:1 {accent_hex}); border-radius: 12px; }}"
        )
        hero_l = QHBoxLayout(hero)
        hero_l.setContentsMargins(16, 14, 16, 14)
        hero_l.setSpacing(12)

        icon_lbl = QLabel(icon_txt)
        icon_lbl.setAlignment(Qt.AlignCenter)
        icon_lbl.setFixedSize(42, 42)
        icon_lbl.setStyleSheet(
            "background: rgba(255, 255, 255, 0.18); color: #FFFFFF; border: none; border-radius: 11px; font-size: 20px;"
        )
        hero_l.addWidget(icon_lbl)

        hero_txt = QVBoxLayout()
        hero_txt.setSpacing(2)
        tag_lbl = QLabel(badge_txt)
        tag_lbl.setStyleSheet("color: #DBEAFE; font-size: 10px; font-weight: 800; letter-spacing: 0.6px; background: transparent; border: none;")
        title_lbl = QLabel(str(payload.get("title") or ""))
        title_lbl.setWordWrap(True)
        title_lbl.setStyleSheet("color: #FFFFFF; font-size: 15px; font-weight: 700; background: transparent; border: none;")
        hero_txt.addWidget(tag_lbl)
        hero_txt.addWidget(title_lbl)
        hero_l.addLayout(hero_txt, 1)
        layout.addWidget(hero)

        msg_lbl = QLabel(str(payload.get("message") or ""))
        msg_lbl.setWordWrap(True)
        msg_lbl.setStyleSheet("color: #1E293B; font-size: 13px; line-height: 1.45; background: transparent; border: none;")
        layout.addWidget(msg_lbl)

        btn_row = QHBoxLayout()
        btn_row.addStretch(1)

        cta_url = str(payload.get("cta_url") or "").strip()
        cta_label = str(payload.get("cta_label") or "View Details").strip()
        if cta_url.lower().startswith(("http://", "https://")):
            cta_btn = QPushButton(f"{cta_label} →")
            cta_btn.setCursor(Qt.PointingHandCursor)
            cta_btn.setStyleSheet(
                f"QPushButton {{ background: {accent_hex}; color: #FFFFFF; border: none; border-radius: 8px; padding: 8px 16px; font-size: 13px; font-weight: 700; }}"
                f"QPushButton:hover {{ background: {hover_hex}; }}"
            )
            cta_btn.clicked.connect(lambda: (self._open_broadcast_cta(), dlg.accept()))
            btn_row.addWidget(cta_btn)

        close_btn = QPushButton("Got It")
        close_btn.setCursor(Qt.PointingHandCursor)
        close_btn.setStyleSheet(
            "QPushButton { background: #F1F5F9; color: #334155; border: 1px solid #CBD5E1; border-radius: 8px; padding: 8px 16px; font-size: 13px; font-weight: 600; }"
            "QPushButton:hover { background: #E2E8F0; }"
        )
        close_btn.clicked.connect(dlg.accept)
        btn_row.addWidget(close_btn)
        layout.addLayout(btn_row)

        dlg.show()
        dlg.raise_()
        dlg.activateWindow()
        self._active_broadcast_popup = dlg

    def _open_broadcast_cta(self) -> None:
        bc = self._active_broadcast or {}
        url = str(bc.get("cta_url") or "").strip()
        if url.lower().startswith(("http://", "https://")):
            webbrowser.open(url)

    def _dismiss_broadcast(self) -> None:
        bc = self._active_broadcast or {}
        bc_id = bc.get("id")
        if bc_id:
            ids = list(self.config.dismissed_broadcast_ids or [])
            if int(bc_id) not in ids:
                ids.append(int(bc_id))
            self.config.dismissed_broadcast_ids = ids[-100:]
            self.config.save()
        self._active_broadcast = None
        self.broadcast_banner.setVisible(False)

    def _make_shortcut(self) -> None:
        if create_desktop_shortcut():
            QMessageBox.information(self, "Shortcut Created", "EazyPrynt Agent icon added to your Desktop!")
        else:
            QMessageBox.warning(self, "Shortcut", "Could not create desktop shortcut automatically.")

    def _activate_license(self) -> None:
        server_url = self.server_input.text().strip().rstrip("/")
        if not is_allowed_server_url(server_url):
            QMessageBox.warning(
                self,
                "Insecure Server URL",
                "Please use HTTPS (https://...) for remote EazyPrynt servers. HTTP is allowed only for localhost.",
            )
            return
        self.config.server_url = server_url
        self.config.device_name = self.device_name_input.text().strip()
        self.config.save()
        self.api.base_url = self.config.server_url

        key = self.key_input.text().strip()
        if not key:
            QMessageBox.warning(self, "Validation", "Please enter a valid license key.")
            return

        self.act_btn.setEnabled(False)
        self.act_btn.setText("Activating...")
        self._act_thread = ActivationThread(self.license_mgr, key)
        self._act_thread.succeeded.connect(self._on_activate_success)
        self._act_thread.failed.connect(self._on_activate_failed)
        self._act_thread.start()

    def _on_activate_success(self, data: dict) -> None:
        shop_name = data.get("shop", {}).get("name", "Activated")
        self.shop_label.setText(f"EazyPrynt Agent  •  {shop_name}")
        self._sync_license_key_display()
        self.worker.trigger_sync()
        QMessageBox.information(self, "Activated", f"Connected to {shop_name}! Syncing printers now...")

    def _manual_check_update(self) -> None:
        if self._update_check_thread and self._update_check_thread.isRunning():
            return
        self.update_btn.setEnabled(False)
        self.update_btn.setText("Checking...")
        self._update_check_thread = UpdateCheckThread(self.api, self.config)
        self._update_check_thread.up_to_date.connect(self._on_update_up_to_date)
        self._update_check_thread.update_ready.connect(self._on_update_check_ready)
        self._update_check_thread.failed.connect(self._on_update_check_failed)
        self._update_check_thread.start()

    def _on_update_up_to_date(self, version: str) -> None:
        self.update_btn.setEnabled(True)
        self.update_btn.setText("Check for Updates")
        QMessageBox.information(self, "Up to Date", f"You are running the latest version (v{version}).")

    def _on_update_check_ready(self, ver_data: dict) -> None:
        self.update_btn.setEnabled(True)
        self.update_btn.setText("Check for Updates")
        self._on_update_available(ver_data)

    def _on_update_check_failed(self, err: str) -> None:
        self.update_btn.setEnabled(True)
        self.update_btn.setText("Check for Updates")
        QMessageBox.warning(self, "Update Check Failed", err)

    def _on_update_available(self, ver_data: dict) -> None:
        latest = ver_data.get("latest_version", "")
        notes = ver_data.get("release_notes", "")
        reply = QMessageBox.question(
            self,
            "Update Available",
            f"EazyPrynt Agent v{latest} is available (current: v{APP_VERSION}).\n\n{notes}\n\nDownload and install now?",
            QMessageBox.Yes | QMessageBox.No,
        )
        if reply != QMessageBox.Yes:
            return
        if self._update_dl_thread and self._update_dl_thread.isRunning():
            if getattr(self, "_update_dialog", None):
                self._update_dialog.show()
                self._update_dialog.raise_()
                self._update_dialog.activateWindow()
            return

        self._active_update_ver_data = ver_data
        self._update_dialog = UpdateProgressDialog(APP_VERSION, str(latest), parent=self)
        self._update_dialog.cancel_requested.connect(self._cancel_update_download)
        self._update_dialog.retry_requested.connect(self._start_update_download)
        self._update_dialog.show()
        self._update_dialog.raise_()
        self._update_dialog.activateWindow()
        self._start_update_download()

    def _start_update_download(self) -> None:
        ver_data = getattr(self, "_active_update_ver_data", None)
        if not ver_data:
            return
        latest = ver_data.get("latest_version", "")
        self.update_btn.setEnabled(False)
        self.update_btn.setText("Updating...")
        self._on_log(f"Downloading EazyPrynt Agent v{latest}...")
        self._update_dl_thread = UpdateDownloadThread(self.api, ver_data, self.config.trusted_public_keys)
        if getattr(self, "_update_dialog", None):
            self._update_dl_thread.progress.connect(self._update_dialog.update_progress)
            self._update_dl_thread.stage.connect(self._update_dialog.set_stage)
        self._update_dl_thread.downloaded.connect(self._on_update_downloaded)
        self._update_dl_thread.cancelled.connect(self._on_update_download_cancelled)
        self._update_dl_thread.failed.connect(self._on_update_download_failed)
        self._update_dl_thread.start()

    def _cancel_update_download(self) -> None:
        if self._update_dl_thread and self._update_dl_thread.isRunning():
            self._update_dl_thread.cancel()

    def _on_update_download_cancelled(self) -> None:
        self.update_btn.setEnabled(True)
        self.update_btn.setText("Check for Updates")
        self._on_log("Agent update cancelled.")
        if getattr(self, "_update_dialog", None):
            self._update_dialog._finished = True
            self._update_dialog.reject()

    def _on_update_downloaded(self, exe_path_str: str) -> None:
        self.update_btn.setEnabled(True)
        self.update_btn.setText("Check for Updates")
        new_exe = Path(exe_path_str)
        dlg = getattr(self, "_update_dialog", None)

        if dlg:
            dlg.set_installing()

        def _apply_now() -> None:
            try:
                is_delta = new_exe.name == "delta-plan.json"
                applied = apply_delta_update_and_restart(new_exe) if is_delta else apply_update_and_restart(new_exe)
                if applied:
                    if dlg:
                        dlg._installing = False
                        dlg._finished = True
                        dlg.accept()
                    self.tray.hide()
                    QApplication.quit()
                else:
                    if dlg:
                        dlg.set_completed_dev_mode(str(new_exe))
                    else:
                        QMessageBox.information(self, "Downloaded", f"Update verified and saved to:\n{new_exe}")
            except Exception as exc:
                if dlg:
                    dlg.set_error(str(exc))
                else:
                    QMessageBox.critical(self, "Update Failed", str(exc))

        if dlg:
            QTimer.singleShot(900, _apply_now)
        else:
            _apply_now()

    def _on_update_download_failed(self, err: str) -> None:
        self.update_btn.setEnabled(True)
        self.update_btn.setText("Check for Updates")
        self._on_log(f"Update failed: {err}")
        dlg = getattr(self, "_update_dialog", None)
        if dlg:
            dlg.set_error(err)
        else:
            QMessageBox.critical(self, "Update Failed", err)

    def _toggle_start_minimized(self, checked: bool) -> None:
        self.config.start_minimized = bool(checked)
        self.config.save()

    def _toggle_skip_virtual(self, checked: bool) -> None:
        self.config.skip_virtual_printers = bool(checked)
        self.config.save()
        self._on_log("Virtual printers hidden." if checked else "Virtual printers shown.")
        self.worker.trigger_sync()

    def _sync_printers_now(self) -> None:
        if getattr(self, "_sync_printers_thread", None) and self._sync_printers_thread.isRunning():
            return
        self.sync_printers_btn.setEnabled(False)
        self.sync_printers_btn.setText("Syncing...")
        self._on_log("Rescanning Windows printers & syncing with portal...")
        self._sync_printers_thread = SyncPrintersThread(
            self.api, self.config, self.license_mgr, self.printer_mgr, self.worker.device_mgr
        )
        self._sync_printers_thread.succeeded.connect(self._on_sync_printers_done)
        self._sync_printers_thread.failed.connect(self._on_sync_printers_failed)
        self._sync_printers_thread.start()

    def _on_sync_printers_done(self, printers: list, synced_cnt: int, max_printers: int, msg: str) -> None:
        self.sync_printers_btn.setEnabled(True)
        self.sync_printers_btn.setText("Sync Printers")
        self._on_printers(printers)
        self.worker.trigger_sync()
        summary = f"Detected {len(printers)} Windows printer(s). Synced {synced_cnt} printer(s) with the portal."
        if max_printers > 0 and len(printers) > max_printers:
            summary += f"\n\nNote: Your plan allows {max_printers} enabled printer(s). Disable unused ones on the portal if a new printer appears disabled."
        self._on_log(summary.replace("\n\n", " "))
        QMessageBox.information(self, "Printers Synced", summary)

    def _on_sync_printers_failed(self, err: str, printers: list) -> None:
        self.sync_printers_btn.setEnabled(True)
        self.sync_printers_btn.setText("Sync Printers")
        if printers:
            self._on_printers(printers)
        self._on_log(f"Printer sync failed: {err}")
        QMessageBox.warning(self, "Sync Printers Failed", err)

    def _toggle_cash_sound(self, checked: bool) -> None:
        self.config.cash_sound_enabled = bool(checked)
        self.config.save()

    def _toggle_pause_clicked(self) -> None:
        paused, _ = self.worker.is_paused()
        if paused:
            self.worker.resume_printing()
        else:
            self.worker.set_paused(10)

    def _on_pause_state_changed(self, paused: bool, label: str) -> None:
        if paused:
            self.pause_btn.setText("Resume Prints")
            self.tray_pause_act.setText("Resume Incoming Prints")
        else:
            self.pause_btn.setText("Pause Prints")
            self.tray_pause_act.setText("Pause Incoming Prints (10 min)")

    def _play_cash_alert_sound(self, amount: float = 0.0, print_code: str = "", extra_count: int = 0) -> None:
        if not getattr(self.config, "cash_sound_enabled", True):
            return
        self._voice_notifier.speak_cash_order(amount, print_code, extra_count)

    def _refresh_tray_tooltip(self) -> None:
        cnt = len(self._cash_orders) if hasattr(self, "_cash_orders") else 0
        parts = ["EazyPrynt Agent"]
        if cnt > 0:
            parts.append(f"{cnt} Pending Cash Order(s)")
        if getattr(self, "_dashboard_active_flag", False):
            parts.append("Dashboard Active • Alerts Muted")
        self.tray.setToolTip(" • ".join(parts))

    def _on_dashboard_presence_changed(self, active: bool) -> None:
        self._dashboard_active_flag = bool(active)
        self._refresh_tray_tooltip()

    def _on_cash_orders(self, all_orders: list, new_orders: list) -> None:
        self._cash_orders = all_orders or []
        cnt = len(self._cash_orders)
        self.tabs.setTabText(self.cash_tab_index, f"Cash Orders ({cnt})" if cnt > 0 else "Cash Orders")
        self.tray_cash_act.setText(f"Pending Cash Orders ({cnt})" if cnt > 0 else "Cash Orders")
        self._refresh_tray_tooltip()
        self._render_cash_table()

        if new_orders:
            first = new_orders[0]
            amt = float(first.get("total_amount") or 0)
            code = str(first.get("print_code") or "")
            self._play_cash_alert_sound(amt, code, max(0, len(new_orders) - 1))
            msg = f"₹{amt:.2f} • Print Code: {code or '-'}"
            if len(new_orders) > 1:
                msg += f" (+{len(new_orders) - 1} more)"
            if self.tray.isVisible():
                self._pending_tray_tab = self.cash_tab_index
                self.tray.showMessage("New Cash Order Received", msg, QSystemTrayIcon.Information, 6000)
            self._on_log(f"CASH ORDER ALERT: {msg}")

    def _render_cash_table(self) -> None:
        q = (self.cash_search_input.text() if hasattr(self, "cash_search_input") else "").strip().lower()
        if q:
            filtered = [
                o for o in self._cash_orders
                if q in str(o.get("print_code") or "").lower()
                or q in str(o.get("order_number") or "").lower()
                or q in str(o.get("customer_name") or "").lower()
                or q in str(o.get("document_name") or "").lower()
            ]
        else:
            filtered = list(self._cash_orders)

        self._filtered_cash_orders = filtered
        prev_selected = self._selected_cash_id
        self.cash_table.blockSignals(True)
        self.cash_table.setRowCount(len(filtered))
        restore_row = -1
        for r, o in enumerate(filtered):
            if prev_selected is not None and int(o.get("id", 0)) == int(prev_selected):
                restore_row = r
            self.cash_table.setItem(r, 0, QTableWidgetItem(str(o.get("order_number") or "")))
            self.cash_table.setItem(r, 1, QTableWidgetItem(str(o.get("print_code") or "")))
            self.cash_table.setItem(r, 2, QTableWidgetItem(f"₹{float(o.get('total_amount') or 0):.2f}"))
            self.cash_table.setItem(r, 3, QTableWidgetItem(str(o.get("document_name") or "")))
            self.cash_table.setItem(r, 4, QTableWidgetItem(str(o.get("customer_name") or "Walk-in")))
            self.cash_table.setItem(r, 5, QTableWidgetItem(str(o.get("created_at") or "")))
        if restore_row >= 0:
            self.cash_table.selectRow(restore_row)
        else:
            self._selected_cash_id = None
        self.cash_table.blockSignals(False)
        self._refresh_cash_controls()

    def _selected_cash_order(self):
        row = self.cash_table.currentRow()
        if row < 0 or row >= len(self._filtered_cash_orders):
            return None
        return self._filtered_cash_orders[row]

    def _on_cash_selected(self) -> None:
        order = self._selected_cash_order()
        self._selected_cash_id = int(order["id"]) if order else None
        self._refresh_cash_controls()

    def _refresh_cash_controls(self) -> None:
        valid = self._selected_cash_order() is not None
        self.btn_approve_cash.setEnabled(valid)
        self.btn_reject_cash.setEnabled(valid)

    def _approve_selected_cash_order(self) -> None:
        order = self._selected_cash_order()
        if not order:
            return
        amt = float(order.get("total_amount") or 0)
        code = order.get("print_code", "-")
        reply = QMessageBox.question(
            self,
            "Confirm Cash Payment",
            f"Confirm ₹{amt:.2f} cash collected for Print Code {code}?\n\nApproved order will start printing immediately.",
            QMessageBox.Yes | QMessageBox.No,
        )
        if reply != QMessageBox.Yes:
            return
        self.btn_approve_cash.setEnabled(False)
        self.btn_reject_cash.setEnabled(False)
        self.btn_approve_cash.setText("Approving...")
        self._cash_thread = CashApproveThread(self.api, int(order["id"]))
        self._cash_thread.succeeded.connect(self._on_cash_approved)
        self._cash_thread.failed.connect(self._on_cash_approve_failed)
        self._cash_thread.start()

    def _on_cash_approved(self, res: dict) -> None:
        self.btn_approve_cash.setText("Collect Cash & Approve Print")
        self._on_log(res.get("message") or "Cash order approved for printing.")
        data = res.get("data") or {}
        if "pending_cash_orders" in data:
            self._on_cash_orders(data["pending_cash_orders"], [])
        QMessageBox.information(self, "Cash Approved", res.get("message") or "Order queued for printing!")

    def _on_cash_approve_failed(self, err: str) -> None:
        self.btn_approve_cash.setText("Collect Cash & Approve Print")
        self._refresh_cash_controls()
        QMessageBox.critical(self, "Cash Approval Failed", err)

    def _reject_selected_cash_order(self) -> None:
        order = self._selected_cash_order()
        if not order:
            return
        code = order.get("print_code", "-")
        reason, ok = QInputDialog.getText(
            self,
            "Reject Cash Order",
            f"Enter reason for rejecting Print Code {code}:",
            text="Customer cancelled / did not pay",
        )
        if not ok:
            return
        self.btn_approve_cash.setEnabled(False)
        self.btn_reject_cash.setEnabled(False)
        self.btn_reject_cash.setText("Rejecting...")
        self._cash_reject_thread = CashRejectThread(self.api, int(order["id"]), reason.strip())
        self._cash_reject_thread.succeeded.connect(self._on_cash_rejected)
        self._cash_reject_thread.failed.connect(self._on_cash_reject_failed)
        self._cash_reject_thread.start()

    def _on_cash_rejected(self, res: dict) -> None:
        self.btn_reject_cash.setText("Reject Order")
        self._on_log(res.get("message") or "Cash order rejected.")
        data = res.get("data") or {}
        if "pending_cash_orders" in data:
            self._on_cash_orders(data["pending_cash_orders"], [])
        QMessageBox.information(self, "Order Rejected", res.get("message") or "Cash order rejected.")

    def _on_cash_reject_failed(self, err: str) -> None:
        self.btn_reject_cash.setText("Reject Order")
        self._refresh_cash_controls()
        QMessageBox.critical(self, "Reject Failed", err)

    def _print_test_page(self) -> None:
        printer_name = str(self.default_printer_combo.currentData() or self.default_printer_combo.currentText() or "").strip()
        if not printer_name:
            QMessageBox.warning(self, "No Printer Selected", "Select a printer from the dropdown first.")
            return
        if self._test_print_thread and self._test_print_thread.isRunning():
            return
        self.test_print_btn.setEnabled(False)
        self.test_print_btn.setText("Printing Test...")
        self._test_print_thread = TestPrintThread(self.worker.print_engine, printer_name)
        self._test_print_thread.succeeded.connect(self._on_test_print_done)
        self._test_print_thread.failed.connect(self._on_test_print_failed)
        self._test_print_thread.start()

    def _on_test_print_done(self, sid: str) -> None:
        self.test_print_btn.setEnabled(True)
        self.test_print_btn.setText("Print Test Page")
        self._on_log(f"Diagnostic test page sent to spooler ({sid}).")
        QMessageBox.information(self, "Test Page Sent", f"Diagnostic test page submitted cleanly (Spooler {sid}).")

    def _on_test_print_failed(self, err: str) -> None:
        self.test_print_btn.setEnabled(True)
        self.test_print_btn.setText("Print Test Page")
        QMessageBox.critical(self, "Test Print Failed", err)

    def _on_spooler_alert(self, title: str, msg: str) -> None:
        if self.tray.isVisible():
            self._pending_tray_tab = 0
            self.tray.showMessage(title, msg, QSystemTrayIcon.Warning, 5000)

    def _export_support_bundle(self) -> None:
        default_name = str(Path.home() / "Desktop" / f"eazyprynt-support-{APP_VERSION}.zip")
        out_path, _ = QFileDialog.getSaveFileName(self, "Save Support Bundle", default_name, "Zip Files (*.zip)")
        if not out_path:
            return
        try:
            app_dir = get_app_data_dir()
            redacted_cfg = {
                "server_url": self.config.server_url,
                "device_uid": self.config.device_uid,
                "device_name": self.config.device_name,
                "shop_name": self.config.shop_name,
                "license_code": mask_license_key(self.config.license_code, visible_tail=4),
                "key_protection_mode": self.config.key_protection_mode,
                "app_version": APP_VERSION,
                "default_printer": self.config.default_printer,
                "paused_until": self.config.paused_until,
            }
            printers_dump = [p.to_api_dict() for p in self.printer_mgr.list_printers()]
            recent_jobs = self.job_store.list_recent(100)

            with zipfile.ZipFile(out_path, "w", compression=zipfile.ZIP_DEFLATED) as zf:
                zf.writestr("config_redacted.json", json.dumps(redacted_cfg, indent=2))
                zf.writestr("printers.json", json.dumps(printers_dump, indent=2))
                zf.writestr("recent_jobs.json", json.dumps(recent_jobs, indent=2))
                log_dir = app_dir / "logs"
                if log_dir.exists():
                    for lf in sorted(log_dir.glob("*.log*"))[:5]:
                        zf.write(lf, arcname=f"logs/{lf.name}")
            QMessageBox.information(self, "Support Bundle Saved", f"Redacted diagnostic zip saved to:\n{out_path}")
        except Exception as exc:
            QMessageBox.critical(self, "Export Failed", f"Could not create support bundle: {exc}")

    def _on_activate_failed(self, err: str) -> None:
        self.act_btn.setEnabled(True)
        self.act_btn.setText("Activate License")
        QMessageBox.critical(self, "Activation Failed", err)

    def _deactivate_license(self) -> None:
        if not self.license_mgr.is_activated():
            QMessageBox.information(self, "Not Activated", "This device is not currently activated.")
            return
        reply = QMessageBox.question(
            self,
            "Confirm Device Deactivation",
            "Are you sure you want to deactivate this device?\n\nPrinting on this PC will stop until you re-activate with a valid License Key.",
            QMessageBox.Yes | QMessageBox.No,
            QMessageBox.No,
        )
        if reply != QMessageBox.Yes:
            return
        self.deact_btn.setEnabled(False)
        self.deact_btn.setText("Deactivating...")
        try:
            server_ok, server_error = self.license_mgr.deactivate()
        finally:
            self.deact_btn.setEnabled(True)
            self.deact_btn.setText("Deactivate Device")

        # Reset UI & worker transient state cleanly so no stale shop data remains
        self.shop_label.setText("EazyPrynt Agent  •  Not Activated")
        self._on_status("Not Activated")
        self._on_cash_orders([], [])
        if hasattr(self.worker, "_seen_cash_ids"):
            self.worker._seen_cash_ids = None
        if hasattr(self.worker, "_last_cash_signature"):
            self.worker._last_cash_signature = None
        if hasattr(self.worker, "_dashboard_active"):
            self.worker._dashboard_active = False
        self._dashboard_active_flag = False
        self._refresh_tray_tooltip()
        self.key_input.clear()
        self.key_input.setModified(False)
        self._sync_license_key_display()

        if server_ok:
            QMessageBox.information(self, "Deactivated", "Device deactivated from license successfully.")
        else:
            detail = f"\n\nServer note: {server_error}" if server_error else ""
            QMessageBox.warning(
                self,
                "Deactivated Locally",
                "Device has been deactivated on this PC, but the server could not be reached to release the seat.\n"
                "Please revoke this device from your Shop Dashboard → License page if needed." + detail,
            )

    def _save_default_printer(self) -> None:
        selected = str(self.default_printer_combo.currentData() or self.default_printer_combo.currentText() or "").strip()
        if not selected:
            return
        self.config.default_printer = selected
        self.config.save()
        QMessageBox.information(self, "Saved", f"Fallback printer set to {self.config.default_printer}")

    def _on_status(self, text: str) -> None:
        self.status_label.setText(f"● {text}")
        if "Online" in text:
            self.status_label.setStyleSheet("background:#064e3b;color:#34d399;border:1px solid #059669;border-radius:12px;padding:5px 12px;font-weight:600;font-size:12px;")
        elif "Paused" in text:
            self.status_label.setStyleSheet("background:#78350f;color:#fde68a;border:1px solid #d97706;border-radius:12px;padding:5px 12px;font-weight:600;font-size:12px;")
        elif "Blocked" in text or "Offline" in text:
            self.status_label.setStyleSheet("background:#4c0519;color:#fda4af;border:1px solid #e11d48;border-radius:12px;padding:5px 12px;font-weight:600;font-size:12px;")

    def _on_printers(self, printers: list) -> None:
        self.printers_table.setRowCount(len(printers))
        desired_items = [(p["name"], bool(p.get("is_virtual", False))) for p in printers]
        current_items = [
            (self.default_printer_combo.itemData(i) or self.default_printer_combo.itemText(i), "[Virtual]" in self.default_printer_combo.itemText(i))
            for i in range(self.default_printer_combo.count())
        ]
        if desired_items != current_items:
            self.default_printer_combo.clear()
            for name, is_virt in desired_items:
                label = f"{name} [Virtual]" if is_virt else name
                self.default_printer_combo.addItem(label, userData=name)

            # Pre-select saved Fallback Printer, otherwise select first physical printer
            saved = str(self.config.default_printer or "").strip()
            idx = self.default_printer_combo.findData(saved) if saved else -1
            if idx < 0:
                idx = next((i for i, (_, is_virt) in enumerate(desired_items) if not is_virt), 0)
            if idx >= 0 and self.default_printer_combo.count() > 0:
                self.default_printer_combo.setCurrentIndex(idx)

        for r, p in enumerate(printers):
            disp_name = f"{p['name']} [Virtual]" if p.get("is_virtual") else p["name"]
            status_text = str(p.get("status", "unknown"))
            if p.get("low_toner"):
                status_text += " (Low Ink/Toner)"
            self.printers_table.setItem(r, 0, QTableWidgetItem(disp_name))
            self.printers_table.setItem(r, 1, QTableWidgetItem(p.get("driver_name", "")))
            self.printers_table.setItem(r, 2, QTableWidgetItem(status_text))
            self.printers_table.setItem(r, 3, QTableWidgetItem("Yes" if p.get("supports_color") else "No"))
            self.printers_table.setItem(r, 4, QTableWidgetItem("Yes" if p.get("supports_duplex") else "No"))

    def _on_jobs(self, jobs: list) -> None:
        self._recent_jobs = jobs or []
        self._render_jobs_table()

    def _render_jobs_table(self) -> None:
        all_jobs = getattr(self, "_recent_jobs", None) or []
        show_completed = bool(hasattr(self, "show_completed_cb") and self.show_completed_cb.isChecked())
        hidden_count = sum(1 for j in all_jobs if str(j.get("status") or "").upper() == "COMPLETED")
        if show_completed:
            visible_jobs = list(all_jobs)
        else:
            visible_jobs = [j for j in all_jobs if str(j.get("status") or "").upper() != "COMPLETED"]
        self._filtered_recent_jobs = visible_jobs

        if hasattr(self, "lbl_hidden_completed"):
            if not show_completed and hidden_count > 0:
                self.lbl_hidden_completed.setText(f"{hidden_count} completed hidden")
            else:
                self.lbl_hidden_completed.setText("")

        prev_job_id = self._selected_job_id
        self.jobs_table.blockSignals(True)
        self.jobs_table.setRowCount(len(visible_jobs))
        restore_row = -1
        for r, j in enumerate(visible_jobs):
            if prev_job_id is not None and int(j.get("job_id", 0)) == int(prev_job_id):
                restore_row = r
            print_label = str(j.get("print_number") or j.get("job_uid") or "")
            label_item = QTableWidgetItem(print_label)
            if j.get("job_uid"):
                label_item.setToolTip(f"Job UID: {j.get('job_uid')}")
            self.jobs_table.setItem(r, 0, label_item)
            self.jobs_table.setItem(r, 1, QTableWidgetItem(j.get("document_name", "")))
            self.jobs_table.setItem(r, 2, QTableWidgetItem(j.get("printer_name", "")))
            self.jobs_table.setItem(r, 3, QTableWidgetItem(j.get("status", "")))
            self.jobs_table.setItem(r, 4, QTableWidgetItem(j.get("spooler_job_id", "")))
        if restore_row >= 0:
            self.jobs_table.selectRow(restore_row)
        else:
            self._selected_job_id = None
        self.jobs_table.blockSignals(False)
        self._refresh_job_controls()

    def _selected_recent_job(self):
        row = self.jobs_table.currentRow()
        items = getattr(self, "_filtered_recent_jobs", None)
        if items is None:
            items = getattr(self, "_recent_jobs", None) or []
        if row < 0 or row >= len(items):
            return None
        return items[row]

    def _on_job_selected(self) -> None:
        job = self._selected_recent_job()
        self._selected_job_id = int(job["job_id"]) if job and job.get("job_id") is not None else None
        self._refresh_job_controls()

    def _refresh_job_controls(self) -> None:
        job = self._selected_recent_job()
        can_retry = bool(job and str(job.get("status") or "").upper() in ("FAILED", "CANCELLED"))
        self.btn_retry_job.setEnabled(can_retry)

    def _retry_selected_failed_job(self) -> None:
        job = self._selected_recent_job()
        if not job or job.get("job_id") is None:
            return
        self.btn_retry_job.setEnabled(False)
        self.btn_retry_job.setText("Re-queuing...")
        self._retry_job_thread = RetryJobThread(self.api, self.job_store, int(job["job_id"]))
        self._retry_job_thread.succeeded.connect(self._on_job_retried)
        self._retry_job_thread.failed.connect(self._on_job_retry_failed)
        self._retry_job_thread.start()

    def _on_job_retried(self, res: dict) -> None:
        self.btn_retry_job.setText("Retry / Reprint Selected Failed Job")
        self._on_log(res.get("message") or "Job re-queued cleanly.")
        self._on_jobs(self.job_store.list_recent())
        QMessageBox.information(self, "Reprint Queued", res.get("message") or "Print job re-queued cleanly!")

    def _on_job_retry_failed(self, err: str) -> None:
        self.btn_retry_job.setText("Retry / Reprint Selected Failed Job")
        self._refresh_job_controls()
        QMessageBox.critical(self, "Retry Failed", err)

    def _on_log(self, msg: str) -> None:
        import html
        self.log_box.append(html.escape(str(msg)))

    def _on_waiting_confirmations(self, items: list) -> None:
        self._waiting_confirmations = items or []
        if not self._waiting_confirmations:
            self.waiting_banner.setVisible(False)
            self.waiting_job_combo.clear()
            return

        current_id = self.waiting_job_combo.currentData()
        self.waiting_job_combo.blockSignals(True)
        self.waiting_job_combo.clear()
        for it in self._waiting_confirmations:
            label = f"{it.get('job_uid', '')} • {str(it.get('print_mode') or 'bw').upper()} ({it.get('wait_minutes', 0)}m wait)"
            self.waiting_job_combo.addItem(label, userData=int(it["id"]))
        if current_id is not None:
            idx = self.waiting_job_combo.findData(int(current_id))
            if idx >= 0:
                self.waiting_job_combo.setCurrentIndex(idx)
        self.waiting_job_combo.blockSignals(False)

        self._render_selected_waiting_job()
        self.waiting_banner.setVisible(True)

        new_ids = {int(it["id"]) for it in self._waiting_confirmations if int(it["id"]) not in self._alerted_waiting_ids}
        if new_ids:
            self._alerted_waiting_ids.update(new_ids)
            if self.tray.isVisible():
                self.tray.showMessage(
                    "Confirm Old Waiting Print Job",
                    f"{len(self._waiting_confirmations)} job(s) waited >5 min while printer was offline. Choose Print Now or Already Printed.",
                    QSystemTrayIcon.Warning,
                    5000,
                )

    def _render_selected_waiting_job(self) -> None:
        jid = self.waiting_job_combo.currentData()
        item = next((x for x in self._waiting_confirmations if int(x["id"]) == int(jid)), None) if jid is not None else None
        if not item:
            return
        cnt = len(self._waiting_confirmations)
        doc_name = str(item.get("document_name") or "Document")
        order_no = str(item.get("order_number") or "")
        wait_mins = int(item.get("wait_minutes") or 0)
        mode = str(item.get("print_mode") or "bw").upper()
        self.waiting_title.setText(f"Printer Back Online — {cnt} Waiting Job(s) (>5 min)")
        self.waiting_desc.setText(f"{doc_name} ({mode}, {order_no}, waited {wait_mins} min) — Print now or mark Done if already printed manually?")

    def _set_waiting_buttons_enabled(self, enabled: bool) -> None:
        self.btn_wait_print.setEnabled(enabled)
        self.btn_wait_done.setEnabled(enabled)
        self.btn_wait_cancel.setEnabled(enabled)

    def _run_waiting_action(self, action: str) -> None:
        jid = self.waiting_job_combo.currentData()
        if jid is None:
            return
        if action == "cancel":
            ans = QMessageBox.question(self, "Cancel Waiting Job", "Cancel this waiting print job?")
            if ans != QMessageBox.Yes:
                return
        self._set_waiting_buttons_enabled(False)
        self._waiting_action_thread = WaitingJobActionThread(self.api, int(jid), action)
        self._waiting_action_thread.succeeded.connect(self._on_waiting_action_done)
        self._waiting_action_thread.failed.connect(self._on_waiting_action_failed)
        self._waiting_action_thread.start()

    def _on_waiting_action_done(self, res: dict, action: str) -> None:
        self._set_waiting_buttons_enabled(True)
        jid = res.get("data", {}).get("job_id")
        if jid is not None:
            if action == "confirm":
                self.job_store.mark_queued(int(jid))
            self._waiting_confirmations = [x for x in self._waiting_confirmations if int(x["id"]) != int(jid)]
            self._on_waiting_confirmations(self._waiting_confirmations)
        self._on_log(res.get("message") or f"Waiting job {action} completed.")

    def _on_waiting_action_failed(self, err: str) -> None:
        self._set_waiting_buttons_enabled(True)
        QMessageBox.warning(self, "Waiting Job Action Failed", err)

    def _on_duplex_jobs(self, jobs: list) -> None:
        self._duplex_jobs = jobs or []
        cnt = len(self._duplex_jobs)
        self.tabs.setTabText(self.duplex_tab_index, f"Manual Duplex ({cnt})" if cnt > 0 else "Manual Duplex")
        self.duplex_table.setRowCount(cnt)
        selected_row = -1
        for r, dj in enumerate(self._duplex_jobs):
            if self._selected_duplex_id and int(dj["id"]) == int(self._selected_duplex_id):
                selected_row = r
            self.duplex_table.setItem(r, 0, QTableWidgetItem(str(dj.get("order_number") or dj.get("job_uid") or dj["id"])))
            self.duplex_table.setItem(r, 1, QTableWidgetItem(str(dj.get("document_name") or "")))
            self.duplex_table.setItem(r, 2, QTableWidgetItem(str(dj.get("printer_name") or "")))
            self.duplex_table.setItem(r, 3, QTableWidgetItem(f"{dj.get('total_pages', 0)}p / {dj.get('total_sheets', 0)}s"))
            self.duplex_table.setItem(r, 4, QTableWidgetItem(str(dj.get("first_pass_status") or "pending")))
            self.duplex_table.setItem(r, 5, QTableWidgetItem(str(dj.get("second_pass_status") or "pending")))
            self.duplex_table.setItem(r, 6, QTableWidgetItem(str(dj.get("stage") or "")))
        if selected_row >= 0:
            self.duplex_table.selectRow(selected_row)
        self._refresh_duplex_controls()

    def _on_new_duplex_alert(self, new_jobs: list) -> None:
        if not new_jobs:
            return
        first = new_jobs[0]
        label = str(first.get("order_number") or first.get("job_uid") or f"#{first.get('id')}")
        printer = str(first.get("printer_name") or "Printer")
        msg = f"Order {label} ready for Pass 1 on {printer} ({first.get('total_sheets', 1)} sheet(s))."
        self._on_log(f"MANUAL DUPLEX READY: {msg}")
        if self.tray.isVisible():
            self._pending_tray_tab = self.duplex_tab_index
            self.tray.showMessage("Manual Duplex Job Ready", msg, QSystemTrayIcon.Information, 5000)

    def _selected_duplex_job(self):
        row = self.duplex_table.currentRow()
        if row < 0 or row >= len(self._duplex_jobs):
            return None
        return self._duplex_jobs[row]

    def _on_duplex_selected(self) -> None:
        dj = self._selected_duplex_job()
        self._selected_duplex_id = int(dj["id"]) if dj else None
        self._refresh_duplex_controls()

    def _refresh_duplex_controls(self) -> None:
        dj = self._selected_duplex_job()
        if not dj:
            for b in (self.btn_pass1, self.btn_confirm, self.btn_pass2, self.btn_retry2, self.btn_cancel_duplex):
                b.setEnabled(False)
            return

        profile = dj.get("profile") or {}
        instr = profile.get("instructions_text") or "Remove printed sheets and reinsert into the input tray."
        self.duplex_instructions.setPlainText(
            f"Printer: {dj.get('printer_name')}\n"
            f"Instructions: {instr}\n"
            f"Odd Pages (Pass 1): {dj.get('odd_pages')}  |  Even Pages (Pass 2): {dj.get('even_pages')}"
        )

        stage = dj.get("stage", "")
        confirmed = bool(dj.get("operator_confirmation"))
        p1 = dj.get("first_pass_status", "pending")
        p2 = dj.get("second_pass_status", "pending")

        self.btn_pass1.setEnabled(stage == "QUEUED" or p1 in ("failed", "FAILED"))
        self.btn_confirm.setEnabled(stage == "WAITING_FOR_PAPER_REINSERTION" and not confirmed)
        self.btn_pass2.setEnabled(confirmed and stage == "SECOND_PASS_READY")
        self.btn_retry2.setEnabled(confirmed and p1 in ("submitted", "completed", "FIRST_PASS_SUBMITTED", "COMPLETED") and p2 in ("failed", "FAILED"))
        self.btn_cancel_duplex.setEnabled(stage not in ("COMPLETED", "CANCELLED"))

    def _trigger_duplex_action(self, action: str) -> None:
        dj = self._selected_duplex_job()
        if not dj:
            return
        if action == "cancel":
            if QMessageBox.question(self, "Cancel Duplex Job", f"Cancel Manual Duplex job #{dj['id']}?") != QMessageBox.Yes:
                return
        for b in (self.btn_pass1, self.btn_confirm, self.btn_pass2, self.btn_retry2, self.btn_cancel_duplex):
            b.setEnabled(False)
        self._duplex_thread = DuplexActionThread(self.worker, self.api, action, dj)
        self._duplex_thread.succeeded.connect(self._on_duplex_action_done)
        self._duplex_thread.failed.connect(lambda err: (self._on_log(f"Duplex Error: {err}"), QMessageBox.critical(self, "Manual Duplex Error", err), self._refresh_duplex_controls()))
        self._duplex_thread.start()

    def _on_duplex_action_done(self, msg: str, refreshed_jobs: list) -> None:
        self._on_log(msg)
        if isinstance(refreshed_jobs, list):
            self._on_duplex_jobs(refreshed_jobs)
        else:
            self._refresh_duplex_controls()
        QMessageBox.information(self, "Manual Duplex", msg)
