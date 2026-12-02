from dataclasses import dataclass, asdict
from typing import Optional

try:
    import win32print
    HAS_WIN32 = True
except ImportError:
    win32print = None
    HAS_WIN32 = False


@dataclass
class PrinterInfo:
    name: str
    driver_name: str = ""
    port_name: str = ""
    is_default: bool = False
    status: str = "unknown"
    supports_color: bool = False
    supports_duplex: bool = False
    supported_paper_sizes: list[str] = None

    def __post_init__(self):
        if self.supported_paper_sizes is None:
            self.supported_paper_sizes = ["A4"]

    def to_api_dict(self) -> dict:
        return asdict(self)


class PrinterManager:
    @staticmethod
    def _map_status(raw_status: int, attributes: int = 0) -> str:
        if not HAS_WIN32:
            return "unknown"
        work_offline_attr = getattr(win32print, "PRINTER_ATTRIBUTE_WORK_OFFLINE", 0x400)
        if attributes & work_offline_attr:
            return "offline"
        offline_flags = (
            getattr(win32print, "PRINTER_STATUS_OFFLINE", 0x80)
            | getattr(win32print, "PRINTER_STATUS_NOT_AVAILABLE", 0x1000)
        )
        error_flags = (
            getattr(win32print, "PRINTER_STATUS_ERROR", 0x02)
            | getattr(win32print, "PRINTER_STATUS_PAPER_JAM", 0x08)
            | getattr(win32print, "PRINTER_STATUS_PAPER_OUT", 0x10)
            | getattr(win32print, "PRINTER_STATUS_NO_TONER", 0x40000)
        )
        if raw_status & offline_flags:
            return "offline"
        if raw_status & error_flags:
            return "error"
        return "online"

    def list_printers(self) -> list[PrinterInfo]:
        if not HAS_WIN32:
            return []

        default_name = ""
        try:
            default_name = win32print.GetDefaultPrinter()
        except Exception:
            pass

        flags = win32print.PRINTER_ENUM_LOCAL | win32print.PRINTER_ENUM_CONNECTIONS
        raw_list = win32print.EnumPrinters(flags, None, 2)
        printers: list[PrinterInfo] = []

        for info in raw_list:
            name = info.get("pPrinterName", "")
            driver = info.get("pDriverName", "")
            port = info.get("pPortName", "")
            status = self._map_status(info.get("Status", 0), info.get("Attributes", 0))
            devmode = info.get("pDevMode")

            supports_color = False
            supports_duplex = False
            if devmode is not None:
                try:
                    # DeviceCapabilities / DevMode checks
                    supports_color = getattr(devmode, "Color", 1) == 2
                    supports_duplex = getattr(devmode, "Duplex", 1) > 1
                except Exception:
                    pass

            printers.append(
                PrinterInfo(
                    name=name,
                    driver_name=driver,
                    port_name=port,
                    is_default=(name == default_name),
                    status=status,
                    supports_color=supports_color,
                    supports_duplex=supports_duplex,
                    supported_paper_sizes=["A4", "Letter", "Legal"],
                )
            )
        return printers

    def get_printer(self, name: str) -> Optional[PrinterInfo]:
        for p in self.list_printers():
            if p.name == name:
                return p
        return None
