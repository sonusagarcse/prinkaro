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
    is_virtual: bool = False
    is_network: bool = False
    low_toner: bool = False

    def __post_init__(self):
        if self.supported_paper_sizes is None:
            self.supported_paper_sizes = ["A4"]
        if self.supported_resolutions is None:
            self.supported_resolutions = []

    def to_api_dict(self) -> dict:
        return asdict(self)


class PrinterManager:
    VIRTUAL_PRINTER_KEYWORDS = (
        "onenote",
        "microsoft print to pdf",
        "microsoft xps document writer",
        "fax",
        "adobe pdf",
        "foxit",
        "cutepdf",
        "nitro pdf",
        "send to onenote",
    )

    @classmethod
    def is_virtual_printer(cls, name: str, driver: str = "", port: str = "") -> bool:
        haystack = f"{name} {driver} {port}".lower()
        return any(kw in haystack for kw in cls.VIRTUAL_PRINTER_KEYWORDS)

    @classmethod
    def is_network_printer(cls, name: str, driver: str = "", port: str = "", attributes: int = 0) -> bool:
        n = str(name or "").strip()
        p = str(port or "").strip().lower()
        d = str(driver or "").strip().lower()
        net_attr = getattr(win32print, "PRINTER_ATTRIBUTE_NETWORK", 0x10) if HAS_WIN32 else 0x10
        if attributes & net_attr:
            return True
        if n.startswith("\\\\") or "\\\\" in p:
            return True
        net_port_prefixes = ("ip_", "wsd", "tcp", "cnmf", "http", "https", "ipp", "lpr", "epnet", "bjnp")
        if any(p.startswith(pref) or pref in p for pref in net_port_prefixes):
            return True
        # Match raw IPv4 address in port (e.g. 192.168.1.50 or 10.0.0.5:9100)
        import re
        if re.search(r"\b\d{1,3}(?:\.\d{1,3}){3}\b", p):
            return True
        if "network" in n.lower() or "wsd" in d:
            return True
        return False

    @staticmethod
    def _has_low_toner(raw_status: int) -> bool:
        if not HAS_WIN32:
            return False
        toner_low = getattr(win32print, "PRINTER_STATUS_TONER_LOW", 0x20000)
        no_toner = getattr(win32print, "PRINTER_STATUS_NO_TONER", 0x40000)
        return bool(raw_status & (toner_low | no_toner))

    @staticmethod
    def _map_status(raw_status: int, attributes: int = 0, is_network: bool = False) -> str:
        if not HAS_WIN32:
            return "unknown"
        work_offline_attr = getattr(win32print, "PRINTER_ATTRIBUTE_WORK_OFFLINE", 0x400)
        if attributes & work_offline_attr:
            return "offline"
        if is_network:
            # LAN/WSD printers frequently emit transient offline/not-available/bypass-paper-out flags
            # during sleep or SNMP timeouts even while spooler accepts print jobs cleanly.
            return "online"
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

    def list_printers(self, skip_virtual: bool = False) -> list[PrinterInfo]:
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
            attrs = int(info.get("Attributes", 0) or 0)
            if skip_virtual and self.is_virtual_printer(name, driver, port):
                continue
            is_network = self.is_network_printer(name, driver, port, attrs)
            status = self._map_status(info.get("Status", 0), attrs, is_network=is_network)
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
                elif devmode is not None and (getattr(devmode, "Fields", 0) & 0x800):
                    supports_color = getattr(devmode, "Color", 1) == 2
            except Exception:
                pass

            try:
                raw_papers = win32print.DeviceCapabilities(name, port, dc_papernames)
                if isinstance(raw_papers, (list, tuple)) and raw_papers:
                    canonical = ["A4", "A3", "A5", "Letter", "Legal", "Executive", "B4", "B5", "Statement", "4x6", "5x7"]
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
                    is_virtual=self.is_virtual_printer(name, driver, port),
                    is_network=is_network,
                    low_toner=self._has_low_toner(int(info.get("Status", 0) or 0)),
                )
            )
        # Keep physical printers before virtual printers so fallback selection defaults to real hardware
        printers.sort(key=lambda p: (1 if p.is_virtual else 0, 0 if p.is_default else 1, p.name.lower()))
        return printers

    @staticmethod
    def match_printer_by_name(printers: list[PrinterInfo], name: str) -> Optional[PrinterInfo]:
        if not name:
            return None
        for p in printers:
            if p.name == name:
                return p
        target_low = name.strip().lower()
        for p in printers:
            if p.name.strip().lower() == target_low:
                return p
        # Shared UNC printer leaf match: \\HOST\PrinterName <-> PrinterName
        target_leaf = target_low.rsplit("\\", 1)[-1].strip()
        leaf_matches = [p for p in printers if p.name.strip().lower().rsplit("\\", 1)[-1].strip() == target_leaf]
        if len(leaf_matches) == 1:
            return leaf_matches[0]
        return None

    def get_printer(self, name: str) -> Optional[PrinterInfo]:
        return self.match_printer_by_name(self.list_printers(), name)

    def resolve_paper_size_id(self, printer_name: str, port_name: str, requested_size: str) -> Optional[int]:
        """Look up the Windows DEVMODE PaperSize ID from the driver capabilities (handles 4x6, 5x7, etc.)."""
        if not HAS_WIN32 or not requested_size:
            return None
        target = requested_size.strip().lower()
        dc_papernames = getattr(win32print, "DC_PAPERNAMES", 16)
        dc_papers = getattr(win32print, "DC_PAPERS", 2)
        try:
            names = win32print.DeviceCapabilities(printer_name, port_name, dc_papernames)
            ids = win32print.DeviceCapabilities(printer_name, port_name, dc_papers)
            if isinstance(names, (list, tuple)) and isinstance(ids, (list, tuple)):
                for pname, pid in zip(names, ids):
                    if target in str(pname).strip().lower():
                        return int(pid)
        except Exception:
            pass
        return None

    def inspect_spooler_job(self, printer_name: str, spooler_job_id: str, doc_title: str = "", is_network: bool = False) -> tuple[str, str]:
        """Return (state, reason) for a spooled job: 'active', 'completed', or 'error'."""
        if not HAS_WIN32 or not printer_name:
            return "completed", ""
        try:
            handle = win32print.OpenPrinter(printer_name)
            try:
                jobs = win32print.EnumJobs(handle, 0, 25, 1)
            finally:
                win32print.ClosePrinter(handle)

            matched = None
            for job in jobs or []:
                if spooler_job_id and str(job.get("JobId", "")) == str(spooler_job_id):
                    matched = job
                    break
                if doc_title and str(job.get("pDocument", "")) == doc_title:
                    matched = job
                    break

            if matched is None:
                return "completed", ""

            status = int(matched.get("Status", 0) or 0)
            if is_network:
                # On LAN/shared printers, OFFLINE / PAPEROUT can appear transiently while waking up
                err_flags = (
                    getattr(win32print, "JOB_STATUS_ERROR", 0x02)
                    | getattr(win32print, "JOB_STATUS_USER_INTERVENTION", 0x400)
                )
            else:
                err_flags = (
                    getattr(win32print, "JOB_STATUS_ERROR", 0x02)
                    | getattr(win32print, "JOB_STATUS_OFFLINE", 0x20)
                    | getattr(win32print, "JOB_STATUS_PAPEROUT", 0x40)
                    | getattr(win32print, "JOB_STATUS_USER_INTERVENTION", 0x400)
                )
            if status & err_flags:
                return "error", f"Windows Spooler reported printer error (status={status})."
            if status & getattr(win32print, "JOB_STATUS_DELETED", 0x100):
                return "error", "Print job was deleted from Windows Spooler."
            return "active", ""
        except Exception:
            return "completed", ""
