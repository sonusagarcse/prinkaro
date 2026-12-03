import sys
from PySide6.QtWidgets import QApplication

from agent_worker import AgentWorker
from api_client import PrintKaroApiClient
from config import AgentConfig, get_app_data_dir
from device_manager import DeviceManager
from job_queue import LocalJobStore
from license_manager import LicenseManager
from logger import get_logger
from print_engine import PrintEngine
from printer_manager import PrinterManager
from ui.main_window import MainWindow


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
