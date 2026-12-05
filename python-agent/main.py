import sys
from PySide6.QtWidgets import QApplication, QMessageBox

from agent_worker import AgentWorker
from api_client import PrintKaroApiClient
from config import APP_VERSION, AgentConfig, get_app_data_dir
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


def check_startup_update(api: PrintKaroApiClient, config: AgentConfig, logger) -> bool:
    """Check for a newer signed release before starting the agent. Returns True if restarting for update."""
    try:
        ver_data = api.check_version().get("data", {})
        if ver_data.get("public_keys"):
            config.trusted_public_keys = ver_data["public_keys"]
            config.save()
        latest = ver_data.get("latest_version", "")
        if not latest or not is_newer_version(latest, APP_VERSION):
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
    )
    license_mgr = LicenseManager(config, api, device_mgr)
    printer_mgr = PrinterManager()
    print_engine = PrintEngine(printer_mgr, auth_guard=license_mgr.authorize_print_execution)
    job_store = LocalJobStore(app_dir / "jobs.db")

    qt_app = QApplication(sys.argv)
    qt_app.setStyle("Fusion")

    if check_startup_update(api, config, logger):
        return 0

    worker = AgentWorker(config, api, license_mgr, device_mgr, printer_mgr, print_engine, job_store, logger)
    window = MainWindow(config, api, license_mgr, printer_mgr, job_store, worker)

    worker.start()
    window.show()

    exit_code = qt_app.exec()
    worker.stop()
    worker.wait(3000)
    return exit_code


if __name__ == "__main__":
    sys.exit(main())
