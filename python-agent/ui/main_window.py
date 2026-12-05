from PySide6.QtCore import Qt, QThread, Signal
from PySide6.QtGui import QAction, QIcon, QPixmap
from PySide6.QtWidgets import (
    QApplication,
    QCheckBox,
    QComboBox,
    QFormLayout,
    QFrame,
    QHBoxLayout,
    QHeaderView,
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

from config import APP_VERSION, create_desktop_shortcut, get_resource_path, is_allowed_server_url, set_windows_autostart
from updater import apply_update_and_restart, download_and_verify_update, is_newer_version


class DuplexActionThread(QThread):
    succeeded = Signal(str)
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
                self.succeeded.emit(f"First Pass sent to printer (Spooler {sid}). Remove printed pages and reinsert as instructed.")
            elif self.action == "confirm_reinsertion":
                self.api.confirm_duplex_reinsertion(duplex_id)
                self.succeeded.emit("Paper reinsertion confirmed. Click 'Continue Second Pass' to print back sides.")
            elif self.action == "second_pass":
                sid = self.worker.execute_manual_duplex_pass(self.job_data, 2)
                self.succeeded.emit(f"Second Pass sent to printer (Spooler {sid}). Manual Duplex job completed!")
            elif self.action == "cancel":
                self.api.update_duplex_job_status(duplex_id, 2, "cancelled", "Cancelled from agent UI.")
                self.succeeded.emit(f"Duplex job #{duplex_id} cancelled.")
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
        self._duplex_jobs = []
        self._selected_duplex_id = None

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

        self.status_label = QLabel("● Initializing...")
        self.status_label.setObjectName("StatusPill")
        header.addWidget(self.status_label)
        root.addWidget(header_frame)

        self.tabs = QTabWidget()
        root.addWidget(self.tabs)

        self._build_queue_tab()
        self._build_duplex_tab()
        self._build_printers_tab()
        self._build_license_tab()
        self._build_logs_tab()

        self._setup_tray()

        self.worker.status_changed.connect(self._on_status)
        self.worker.printers_updated.connect(self._on_printers)
        self.worker.jobs_updated.connect(self._on_jobs)
        self.worker.duplex_jobs_updated.connect(self._on_duplex_jobs)
        self.worker.log_message.connect(self._on_log)
        self.worker.update_available.connect(self._on_update_available)

    def _build_queue_tab(self) -> None:
        tab = QWidget()
        layout = QVBoxLayout(tab)
        self.jobs_table = QTableWidget(0, 5)
        self.jobs_table.setAlternatingRowColors(True)
        self.jobs_table.setEditTriggers(QTableWidget.NoEditTriggers)
        self.jobs_table.setHorizontalHeaderLabels(["Job UID", "Document", "Printer", "Status", "Spooler ID"])
        self.jobs_table.horizontalHeader().setSectionResizeMode(QHeaderView.Stretch)
        layout.addWidget(self.jobs_table)
        self.tabs.addTab(tab, "Print Queue & History")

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

        self.tabs.addTab(tab, "Manual Duplex")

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
        row.addWidget(QLabel("Fallback Printer:"))
        row.addWidget(self.default_printer_combo, 1)
        row.addWidget(save_btn)
        layout.addLayout(row)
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

        self.act_btn = QPushButton("Activate License")
        self.act_btn.clicked.connect(self._activate_license)

        deact_btn = QPushButton("Deactivate Device")
        deact_btn.setObjectName("DangerBtn")
        deact_btn.clicked.connect(self._deactivate_license)

        shortcut_btn = QPushButton("Create Desktop Shortcut")
        shortcut_btn.setObjectName("SecondaryBtn")
        shortcut_btn.clicked.connect(self._make_shortcut)

        update_btn = QPushButton("Check for Updates")
        update_btn.setObjectName("SecondaryBtn")
        update_btn.clicked.connect(self._manual_check_update)

        form.addRow("Server URL:", self.server_input)
        form.addRow("Device Name:", self.device_name_input)
        form.addRow("License Key:", self.key_input)
        form.addRow("", self.autostart_cb)

        btns = QHBoxLayout()
        btns.addWidget(self.act_btn)
        btns.addWidget(deact_btn)
        btns.addWidget(shortcut_btn)
        btns.addWidget(update_btn)
        form.addRow("", btns)
        self.tabs.addTab(tab, "License & Settings")

    def _build_logs_tab(self) -> None:
        tab = QWidget()
        layout = QVBoxLayout(tab)
        self.log_box = QTextEdit()
        self.log_box.setReadOnly(True)
        layout.addWidget(self.log_box)
        self.tabs.addTab(tab, "Activity Logs")

    def _setup_tray(self) -> None:
        self.tray = QSystemTrayIcon(self.app_icon, self)
        self.tray.setToolTip("EazyPrynt Agent")
        menu = QMenu()
        show_act = QAction("Open EazyPrynt Agent", self)
        show_act.triggered.connect(self._restore_window)
        quit_act = QAction("Exit Agent", self)
        quit_act.triggered.connect(QApplication.quit)
        menu.addAction(show_act)
        menu.addAction(quit_act)
        self.tray.setContextMenu(menu)
        self.tray.activated.connect(self._on_tray_activated)
        self.tray.show()

    def _restore_window(self) -> None:
        self.showNormal()
        self.activateWindow()

    def _on_tray_activated(self, reason) -> None:
        if reason == QSystemTrayIcon.DoubleClick:
            self._restore_window()

    def closeEvent(self, event) -> None:
        if self.tray.isVisible():
            event.ignore()
            self.hide()
            self.tray.showMessage("EazyPrynt Agent", "Running in background system tray.", QSystemTrayIcon.Information, 2000)
        else:
            super().closeEvent(event)

    def _toggle_autostart(self, checked: bool) -> None:
        self.config.auto_start = checked
        self.config.save()
        set_windows_autostart(checked)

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
                "Please use HTTPS (https://...) for remote PrintKaro servers. HTTP is allowed only for localhost.",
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
        self.act_btn.setEnabled(True)
        self.act_btn.setText("Activate License")
        shop_name = data.get("shop", {}).get("name", "Activated")
        self.shop_label.setText(f"EazyPrynt Agent  •  {shop_name}")
        self.worker.trigger_sync()
        QMessageBox.information(self, "Activated", f"Connected to {shop_name}! Syncing printers now...")

    def _manual_check_update(self) -> None:
        try:
            ver_data = self.api.check_version().get("data", {})
            latest = ver_data.get("latest_version", APP_VERSION)
            if is_newer_version(latest, APP_VERSION):
                self._on_update_available(ver_data)
            else:
                QMessageBox.information(self, "Up to Date", f"You are running the latest version (v{APP_VERSION}).")
        except Exception as exc:
            QMessageBox.warning(self, "Update Check Failed", str(exc))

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
        try:
            new_exe = download_and_verify_update(
                self.api,
                ver_data,
                trusted_public_keys=self.config.trusted_public_keys,
            )
            if apply_update_and_restart(new_exe):
                QApplication.quit()
            else:
                QMessageBox.information(self, "Downloaded", f"Update verified and saved to:\n{new_exe}")
        except Exception as exc:
            QMessageBox.critical(self, "Update Failed", str(exc))

    def _on_activate_failed(self, err: str) -> None:
        self.act_btn.setEnabled(True)
        self.act_btn.setText("Activate License")
        QMessageBox.critical(self, "Activation Failed", err)

    def _deactivate_license(self) -> None:
        self.license_mgr.deactivate()
        self.shop_label.setText("EazyPrynt Agent  •  Not Activated")
        QMessageBox.information(self, "Deactivated", "Device deactivated from license.")

    def _save_default_printer(self) -> None:
        self.config.default_printer = self.default_printer_combo.currentText()
        self.config.save()
        QMessageBox.information(self, "Saved", f"Fallback printer set to {self.config.default_printer}")

    def _on_status(self, text: str) -> None:
        self.status_label.setText(f"● {text}")
        if "Online" in text:
            self.status_label.setStyleSheet("background:#064e3b;color:#34d399;border:1px solid #059669;border-radius:12px;padding:5px 12px;font-weight:600;font-size:12px;")
        elif "Blocked" in text or "Offline" in text:
            self.status_label.setStyleSheet("background:#4c0519;color:#fda4af;border:1px solid #e11d48;border-radius:12px;padding:5px 12px;font-weight:600;font-size:12px;")

    def _on_printers(self, printers: list) -> None:
        self.printers_table.setRowCount(len(printers))
        current_items = [self.default_printer_combo.itemText(i) for i in range(self.default_printer_combo.count())]
        names = [p["name"] for p in printers]
        if names != current_items:
            self.default_printer_combo.clear()
            self.default_printer_combo.addItems(names)

        for r, p in enumerate(printers):
            self.printers_table.setItem(r, 0, QTableWidgetItem(p["name"]))
            self.printers_table.setItem(r, 1, QTableWidgetItem(p.get("driver_name", "")))
            self.printers_table.setItem(r, 2, QTableWidgetItem(p.get("status", "unknown")))
            self.printers_table.setItem(r, 3, QTableWidgetItem("Yes" if p.get("supports_color") else "No"))
            self.printers_table.setItem(r, 4, QTableWidgetItem("Yes" if p.get("supports_duplex") else "No"))

    def _on_jobs(self, jobs: list) -> None:
        self.jobs_table.setRowCount(len(jobs))
        for r, j in enumerate(jobs):
            self.jobs_table.setItem(r, 0, QTableWidgetItem(j.get("job_uid", "")))
            self.jobs_table.setItem(r, 1, QTableWidgetItem(j.get("document_name", "")))
            self.jobs_table.setItem(r, 2, QTableWidgetItem(j.get("printer_name", "")))
            self.jobs_table.setItem(r, 3, QTableWidgetItem(j.get("status", "")))
            self.jobs_table.setItem(r, 4, QTableWidgetItem(j.get("spooler_job_id", "")))

    def _on_log(self, msg: str) -> None:
        import html
        self.log_box.append(html.escape(str(msg)))

    def _on_duplex_jobs(self, jobs: list) -> None:
        self._duplex_jobs = jobs
        self.duplex_table.setRowCount(len(jobs))
        selected_row = -1
        for r, dj in enumerate(jobs):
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
        self._duplex_thread.succeeded.connect(lambda msg: (self._on_log(msg), QMessageBox.information(self, "Manual Duplex", msg)))
        self._duplex_thread.failed.connect(lambda err: (self._on_log(f"Duplex Error: {err}"), QMessageBox.critical(self, "Manual Duplex Error", err), self._refresh_duplex_controls()))
        self._duplex_thread.start()
