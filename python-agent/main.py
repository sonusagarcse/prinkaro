import ctypes
import sys
import threading
import time
from PySide6.QtCore import QTimer
from PySide6.QtWidgets import QApplication, QMessageBox

from agent_worker import AgentWorker
from api_client import PrintKaroApiClient
from config import (
    APP_VERSION,
    AgentConfig,
    create_desktop_shortcut,
    get_app_data_dir,
    set_windows_autostart,
)
from device_manager import DeviceManager
from job_queue import LocalJobStore
from license_manager import LicenseManager
from logger import get_logger
from print_engine import PrintEngine
from printer_manager import PrinterManager
from ui.main_window import MainWindow
from updater import (
    apply_update_and_restart,
    download_and_verify_update,
    is_newer_version,
    verify_update_manifest,
)


def _acquire_single_instance_mutex(wait_for_release: bool = False):
    """Prevent launching duplicate EazyPrynt Agent processes on the same Windows session."""
    if sys.platform != "win32":
        return None, True
    attempts = 24 if wait_for_release else 1
    try:
        kernel32 = ctypes.windll.kernel32
        for attempt in range(attempts):
            mutex = kernel32.CreateMutexW(None, False, "Local\\EazyPryntAgentSingleInstanceMutex")
            err = kernel32.GetLastError()
            if err != 183:  # Not ERROR_ALREADY_EXISTS
                return mutex, True
            if mutex:
                kernel32.CloseHandle(mutex)
            if attempt < attempts - 1:
                time.sleep(0.25)
        return None, False
    except Exception:
        return None, True


def _release_single_instance_mutex(mutex) -> None:
    if sys.platform == "win32" and mutex:
        try:
            ctypes.windll.kernel32.CloseHandle(mutex)
        except Exception:
            pass


def check_startup_update(api: PrintKaroApiClient, config: AgentConfig, logger) -> bool:
    """Check for a newer signed release before starting the agent. Returns True if restarting for update."""
    try:
        ver_data = api.check_version().get("data", {})
        latest = ver_data.get("latest_version", "")
        if not latest or not is_newer_version(latest, APP_VERSION):
            return False

        # Never accept unpinned bootstrap update keys if this device already holds a trust store
        if not config.trusted_public_keys:
            logger.info("Skipping unauthenticated startup update check before device activation establishes trust keys.")
            return False

        verify_update_manifest(ver_data, config.trusted_public_keys, APP_VERSION)
        notes = ver_data.get("release_notes", "")
        reply = QMessageBox.question(
            None,
            "Update Available",
            f"EazyPrynt Agent v{latest} is available (current: v{APP_VERSION}).\n\n{notes}\n\nDownload and install now?",
            QMessageBox.Yes | QMessageBox.No,
        )
        if reply != QMessageBox.Yes:
            return False

        new_exe = download_and_verify_update(
            api,
            ver_data,
            trusted_public_keys=config.trusted_public_keys,
        )
        if apply_update_and_restart(new_exe):
            return True
    except Exception as exc:
        logger.warning(f"Startup auto-update check skipped: {exc}")
    return False


def main() -> int:
    app_dir = get_app_data_dir()
    logger = get_logger(app_dir / "logs")
    config = AgentConfig.load()

    device_mgr = DeviceManager(config)
    device_mgr.ensure_device_uid()

    api = PrintKaroApiClient(
        base_url=config.server_url,
        device_uid=config.device_uid,
        device_token=config.device_token,
        enforce_https=True,
    )
    license_mgr = LicenseManager(config, api, device_mgr)
    printer_mgr = PrinterManager()
    print_engine = PrintEngine(printer_mgr, auth_guard=license_mgr.authorize_print_execution)
    job_store = LocalJobStore(app_dir / "jobs.db")

    qt_app = QApplication(sys.argv)
    qt_app.setStyle("Fusion")

    just_updated = "--updated" in sys.argv
    _instance_mutex, is_primary = _acquire_single_instance_mutex(wait_for_release=just_updated)
    if not is_primary:
        QMessageBox.information(
            None,
            "EazyPrynt Agent",
            "EazyPrynt Agent is already running in the system tray.",
        )
        return 0

    worker = AgentWorker(config, api, license_mgr, device_mgr, printer_mgr, print_engine, job_store, logger)
    window = MainWindow(config, api, license_mgr, printer_mgr, job_store, worker)

    # Enable Windows auto-start automatically on first packaged launch while respecting later manual opt-out
    if sys.platform == "win32" and getattr(sys, "frozen", False) and not config.autostart_initialized:
        try:
            if config.auto_start:
                set_windows_autostart(True)
            config.autostart_initialized = True
            config.save()
        except Exception as exc:
            logger.warning(f"Initial auto-start setup skipped: {exc}")

    # Auto-create Desktop shortcut on first run of packaged agent without blocking UI startup
    if sys.platform == "win32" and getattr(sys, "frozen", False) and not config.desktop_shortcut_created:
        def _ensure_first_run_shortcut() -> None:
            try:
                if create_desktop_shortcut():
                    config.desktop_shortcut_created = True
                    config.save()
            except Exception as exc:
                logger.warning(f"First-run desktop shortcut creation skipped: {exc}")

        threading.Thread(target=_ensure_first_run_shortcut, daemon=True, name="ep-shortcut").start()

    # Run signed update check asynchronously after UI loads so startup is never blocked by network latency
    if config.trusted_public_keys:
        from ui.main_window import UpdateCheckThread

        def _deferred_update_check() -> None:
            upd = UpdateCheckThread(api, config)
            upd.update_ready.connect(window._on_update_available)
            upd.failed.connect(lambda err: logger.warning(f"Deferred auto-update check skipped: {err}"))
            window._startup_update_thread = upd
            upd.start()

        QTimer.singleShot(2500, _deferred_update_check)

    worker.start()
    start_in_tray = ("--tray" in sys.argv) or ("--minimized" in sys.argv)
    if start_in_tray and config.start_minimized:
        window.hide()
        window.tray.showMessage(
            "EazyPrynt Agent",
            "Started automatically in background system tray.",
            window.tray.MessageIcon.Information,
            2500,
        )
    else:
        window.show()
        if just_updated and window.tray.isVisible():
            window.tray.showMessage(
                "EazyPrynt Agent Updated",
                f"Successfully updated and restarted (v{APP_VERSION}).",
                window.tray.MessageIcon.Information,
                3500,
            )

    exit_code = qt_app.exec()
    worker.stop()
    worker.wait(3000)
    _release_single_instance_mutex(_instance_mutex)
    return exit_code


if __name__ == "__main__":
    sys.exit(main())
