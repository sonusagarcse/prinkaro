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
    supported_resolutions: list[str] = None
    max_dpi: Optional[int] = None

    def __post_init__(self):
        if self.supported_paper_sizes is None:
            self.supported_paper_sizes = ["A4"]
        if self.supported_resolutions is None:
            self.supported_resolutions = []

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
            supported_paper_sizes = ["A4", "Letter", "Legal"]
            supported_resolutions: list[str] = []
            max_dpi: Optional[int] = None

            if devmode is not None:
                try:
                    supports_color = getattr(devmode, "Color", 1) == 2
                    supports_duplex = getattr(devmode, "Duplex", 1) > 1
                except Exception:
                    pass

            # Query driver-level DeviceCapabilities (wingdi.h constants)
            dc_duplex = getattr(win32print, "DC_DUPLEX", 7)
            dc_color = getattr(win32print, "DC_COLORDEVICE", 32)
            dc_papernames = getattr(win32print, "DC_PAPERNAMES", 16)
            dc_resolutions = getattr(win32print, "DC_ENUMRESOLUTIONS", 13)

            try:
                dup_cap = win32print.DeviceCapabilities(name, port, dc_duplex)
                if isinstance(dup_cap, int) and dup_cap >= 0:
                    supports_duplex = dup_cap > 0
            except Exception:
                pass

            try:
                col_cap = win32print.DeviceCapabilities(name, port, dc_color)
                if isinstance(col_cap, int) and col_cap >= 0:
                    supports_color = col_cap > 0
            except Exception:
                pass

            try:
                raw_papers = win32print.DeviceCapabilities(name, port, dc_papernames)
                if isinstance(raw_papers, (list, tuple)) and raw_papers:
                    canonical = ["A4", "A3", "A5", "Letter", "Legal", "Executive", "B4", "B5", "4x6", "5x7"]
                    found: list[str] = []
                    joined = [str(p).strip() for p in raw_papers if p]
                    for c in canonical:
                        if any(c.lower() in p.lower() for p in joined):
                            found.append(c)
                    if found:
                        supported_paper_sizes = found
            except Exception:
                pass

            try:
                raw_res = win32print.DeviceCapabilities(name, port, dc_resolutions)
                if isinstance(raw_res, (list, tuple)) and raw_res:
                    dpis: list[int] = []
                    for item in raw_res:
                        if isinstance(item, (list, tuple)) and len(item) >= 2:
                            rx, ry = int(item[0]), int(item[1])
                            if rx > 0 and ry > 0:
                                supported_resolutions.append(f"{rx}x{ry}")
                                dpis.append(max(rx, ry))
                    if dpis:
                        max_dpi = max(dpis)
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
                    supported_paper_sizes=supported_paper_sizes,
                    supported_resolutions=supported_resolutions,
                    max_dpi=max_dpi,
                )
            )
        return printers

    def get_printer(self, name: str) -> Optional[PrinterInfo]:
        for p in self.list_printers():
            if p.name == name:
                return p
        return None
