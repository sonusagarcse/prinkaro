import time
from PySide6.QtCore import Qt, Signal
from PySide6.QtWidgets import (
    QDialog,
    QFrame,
    QHBoxLayout,
    QLabel,
    QProgressBar,
    QPushButton,
    QVBoxLayout,
)


def _format_bytes(num_bytes: int) -> str:
    if num_bytes <= 0:
        return "0 MB"
    mb = num_bytes / (1024 * 1024)
    if mb >= 1.0:
        return f"{mb:.1f} MB"
    kb = max(1.0, num_bytes / 1024)
    return f"{kb:.0f} KB"


class UpdateProgressDialog(QDialog):
    """Modal progress window showing live download, verification, and install status."""

    cancel_requested = Signal()
    retry_requested = Signal()

    def __init__(self, current_version: str, target_version: str, parent=None):
        super().__init__(parent)
        self.current_version = current_version
        self.target_version = target_version
        self._installing = False
        self._finished = False
        self._started_at = time.monotonic()

        self.setWindowTitle("Updating EazyPrynt Agent")
        self.setFixedWidth(450)
        self.setModal(True)
        self.setStyleSheet("QDialog { background-color: #FFFFFF; }")
        self.setWindowFlags(
            self.windowFlags()
            & ~Qt.WindowContextHelpButtonHint
        )

        root = QVBoxLayout(self)
        root.setContentsMargins(20, 18, 20, 18)
        root.setSpacing(14)

        # Header banner
        header = QFrame()
        header.setStyleSheet(
            "QFrame { background: qlineargradient(x1:0, y1:0, x2:1, y2:1, "
            "stop:0 #0B3B8C, stop:1 #1976FF); border-radius: 12px; }"
        )
        header_layout = QVBoxLayout(header)
        header_layout.setContentsMargins(16, 14, 16, 14)
        header_layout.setSpacing(4)

        title = QLabel("Updating EazyPrynt Agent")
        title.setStyleSheet("color: #FFFFFF; font-size: 15px; font-weight: 700; background: transparent;")
        subtitle = QLabel(f"Version v{current_version}  →  v{target_version}")
        subtitle.setStyleSheet("color: #DBEAFE; font-size: 12px; background: transparent;")
        header_layout.addWidget(title)
        header_layout.addWidget(subtitle)
        root.addWidget(header)

        # 3-Step Visual Pills
        steps_row = QHBoxLayout()
        steps_row.setSpacing(8)
        self.step1_pill = self._make_step_pill("1. Download")
        self.step2_pill = self._make_step_pill("2. Verify")
        self.step3_pill = self._make_step_pill("3. Install & Restart")
        steps_row.addWidget(self.step1_pill)
        steps_row.addWidget(self.step2_pill)
        steps_row.addWidget(self.step3_pill)
        root.addLayout(steps_row)

        # Status text
        self.status_label = QLabel("Preparing update...")
        self.status_label.setWordWrap(True)
        self.status_label.setStyleSheet("color: #0F172A; font-size: 13px; font-weight: 600;")
        root.addWidget(self.status_label)

        # Progress bar
        self.progress_bar = QProgressBar()
        self.progress_bar.setRange(0, 0)
        self.progress_bar.setTextVisible(False)
        self.progress_bar.setFixedHeight(12)
        self.progress_bar.setStyleSheet(
            "QProgressBar { background: #E2E8F0; border: none; border-radius: 6px; }"
            "QProgressBar::chunk { background: #1976FF; border-radius: 6px; }"
        )
        root.addWidget(self.progress_bar)

        # Stats row (MB + speed/percentage)
        stats_row = QHBoxLayout()
        self.size_label = QLabel("Connecting to update server...")
        self.size_label.setStyleSheet("color: #475569; font-size: 12px;")
        self.percent_label = QLabel("")
        self.percent_label.setAlignment(Qt.AlignRight | Qt.AlignVCenter)
        self.percent_label.setStyleSheet("color: #0B3B8C; font-size: 12px; font-weight: 700;")
        stats_row.addWidget(self.size_label)
        stats_row.addWidget(self.percent_label)
        root.addLayout(stats_row)

        # Error box (hidden by default)
        self.error_label = QLabel("")
        self.error_label.setWordWrap(True)
        self.error_label.setVisible(False)
        self.error_label.setStyleSheet(
            "background: #FEF2F2; color: #B91C1C; border: 1px solid #FECACA; "
            "border-radius: 8px; padding: 8px 10px; font-size: 12px;"
        )
        root.addWidget(self.error_label)

        # Action buttons
        btn_row = QHBoxLayout()
        btn_row.addStretch(1)

        self.retry_btn = QPushButton("Retry Update")
        self.retry_btn.setVisible(False)
        self.retry_btn.setStyleSheet(
            "QPushButton { background: #FF6A00; color: white; border: none; "
            "border-radius: 8px; padding: 7px 14px; font-weight: 600; }"
            "QPushButton:hover { background: #E55E00; }"
        )
        self.retry_btn.clicked.connect(self._handle_retry)

        self.cancel_btn = QPushButton("Cancel")
        self.cancel_btn.setStyleSheet(
            "QPushButton { background: #F1F5F9; color: #334155; border: 1px solid #CBD5E1; "
            "border-radius: 8px; padding: 7px 14px; font-weight: 600; }"
            "QPushButton:hover { background: #E2E8F0; }"
        )
        self.cancel_btn.clicked.connect(self._handle_cancel)

        btn_row.addWidget(self.retry_btn)
        btn_row.addWidget(self.cancel_btn)
        root.addLayout(btn_row)

        self._set_pill_state(self.step1_pill, "active")

    @staticmethod
    def _make_step_pill(text: str) -> QLabel:
        lbl = QLabel(text)
        lbl.setAlignment(Qt.AlignCenter)
        lbl.setStyleSheet(
            "background: #F1F5F9; color: #64748B; border: 1px solid #E2E8F0; "
            "border-radius: 8px; padding: 5px 8px; font-size: 11px; font-weight: 600;"
        )
        return lbl

    @staticmethod
    def _set_pill_state(pill: QLabel, state: str) -> None:
        if state == "active":
            pill.setStyleSheet(
                "background: #EFF6FF; color: #1D4ED8; border: 1px solid #93C5FD; "
                "border-radius: 8px; padding: 5px 8px; font-size: 11px; font-weight: 700;"
            )
        elif state == "done":
            pill.setStyleSheet(
                "background: #ECFDF5; color: #047857; border: 1px solid #6EE7B7; "
                "border-radius: 8px; padding: 5px 8px; font-size: 11px; font-weight: 700;"
            )
        else:
            pill.setStyleSheet(
                "background: #F1F5F9; color: #64748B; border: 1px solid #E2E8F0; "
                "border-radius: 8px; padding: 5px 8px; font-size: 11px; font-weight: 600;"
            )

    def reset_for_retry(self) -> None:
        self._installing = False
        self._finished = False
        self._started_at = time.monotonic()
        self.error_label.setVisible(False)
        self.retry_btn.setVisible(False)
        self.cancel_btn.setEnabled(True)
        self.cancel_btn.setText("Cancel")
        self.progress_bar.setRange(0, 0)
        self.status_label.setText("Connecting to update server...")
        self.size_label.setText("Preparing download...")
        self.percent_label.setText("")
        self._set_pill_state(self.step1_pill, "active")
        self._set_pill_state(self.step2_pill, "pending")
        self._set_pill_state(self.step3_pill, "pending")

    def set_stage(self, stage: str) -> None:
        if stage == "verifying_manifest":
            self.status_label.setText("Checking update manifest & signature...")
            self.progress_bar.setRange(0, 0)
        elif stage == "downloading":
            self._started_at = time.monotonic()
            self._set_pill_state(self.step1_pill, "active")
            self.status_label.setText(f"Downloading EazyPrynt Agent v{self.target_version}...")
        elif stage == "verifying_integrity":
            self._set_pill_state(self.step1_pill, "done")
            self._set_pill_state(self.step2_pill, "active")
            self.cancel_btn.setEnabled(False)
            self.progress_bar.setRange(0, 100)
            self.progress_bar.setValue(94)
            self.status_label.setText("Verifying SHA-256 security checksum...")
            self.percent_label.setText("94%")

    def update_progress(self, downloaded: int, total: int) -> None:
        elapsed = max(0.1, time.monotonic() - self._started_at)
        speed_mb = (downloaded / (1024 * 1024)) / elapsed
        speed_str = f"{speed_mb:.1f} MB/s" if speed_mb >= 0.1 else ""

        if total > 0:
            pct = min(90, max(1, int((downloaded / total) * 90)))
            self.progress_bar.setRange(0, 100)
            self.progress_bar.setValue(pct)
            self.size_label.setText(f"{_format_bytes(downloaded)} / {_format_bytes(total)}")
            self.percent_label.setText(f"{pct}%  {('• ' + speed_str) if speed_str else ''}".strip())
        else:
            self.progress_bar.setRange(0, 0)
            self.size_label.setText(f"{_format_bytes(downloaded)} downloaded")
            self.percent_label.setText(speed_str)

    def set_installing(self) -> None:
        self._installing = True
        self._set_pill_state(self.step1_pill, "done")
        self._set_pill_state(self.step2_pill, "done")
        self._set_pill_state(self.step3_pill, "active")
        self.cancel_btn.setEnabled(False)
        self.progress_bar.setRange(0, 100)
        self.progress_bar.setValue(100)
        self.status_label.setText("Installing update & restarting EazyPrynt Agent...")
        self.size_label.setText("Please wait 3–5 seconds. The app will reopen automatically.")
        self.percent_label.setText("100%")

    def set_completed_dev_mode(self, file_path: str) -> None:
        self._installing = False
        self._finished = True
        self._set_pill_state(self.step1_pill, "done")
        self._set_pill_state(self.step2_pill, "done")
        self._set_pill_state(self.step3_pill, "done")
        self.progress_bar.setRange(0, 100)
        self.progress_bar.setValue(100)
        self.status_label.setText("Update verified and downloaded!")
        self.size_label.setText(f"Saved to: {file_path}")
        self.percent_label.setText("100%")
        self.cancel_btn.setEnabled(True)
        self.cancel_btn.setText("Close")

    def set_error(self, message: str) -> None:
        self._installing = False
        self._finished = True
        self.progress_bar.setRange(0, 100)
        self.status_label.setText("Update could not be completed.")
        self.error_label.setText(message)
        self.error_label.setVisible(True)
        self.retry_btn.setVisible(True)
        self.cancel_btn.setEnabled(True)
        self.cancel_btn.setText("Close")

    def _handle_cancel(self) -> None:
        if self._finished:
            self.accept()
            return
        if self._installing:
            return
        self.cancel_btn.setEnabled(False)
        self.cancel_btn.setText("Cancelling...")
        self.status_label.setText("Cancelling update download...")
        self.cancel_requested.emit()

    def _handle_retry(self) -> None:
        self.reset_for_retry()
        self.retry_requested.emit()

    def closeEvent(self, event) -> None:
        if self._installing:
            event.ignore()
            return
        if not self._finished:
            self.cancel_requested.emit()
        super().closeEvent(event)
