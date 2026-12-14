from __future__ import annotations

import ctypes
import gc
import logging
from pathlib import Path
from typing import Callable, Optional

from pdf_processor import PdfProcessor
from printer_manager import PrinterManager

logger = logging.getLogger("printkaro.print_engine")

WIN32_IMPORT_ERROR: Optional[str] = None
try:
    import win32con
    import win32gui
    import win32print
    HAS_WIN32_UI = True
except ImportError as exc:
    win32con = None
    win32gui = None
    win32print = None
    HAS_WIN32_UI = False
    WIN32_IMPORT_ERROR = str(exc)
    logger.error("Failed to import pywin32 print modules: %s", exc)

try:
    import win32ui
except ImportError as exc:
    win32ui = None
    logger.warning("win32ui (MFC) unavailable (%s); using direct Win32 GDI wrapper.", exc)


class _DOCINFOW(ctypes.Structure):
    _fields_ = [
        ("cbSize", ctypes.c_int),
        ("lpszDocName", ctypes.c_wchar_p),
        ("lpszOutput", ctypes.c_wchar_p),
        ("lpszDatatype", ctypes.c_wchar_p),
        ("fwType", ctypes.c_uint32),
    ]


class _GdiPrinterDC:
    """Pure Win32 GDI printer DC wrapper (no MFC / mfc140u.dll dependency)."""

    _gdi32 = None

    @classmethod
    def _api(cls):
        if cls._gdi32 is None:
            gdi = ctypes.WinDLL("gdi32", use_last_error=True)
            gdi.GetDeviceCaps.argtypes = [ctypes.c_void_p, ctypes.c_int]
            gdi.GetDeviceCaps.restype = ctypes.c_int
            gdi.StartDocW.argtypes = [ctypes.c_void_p, ctypes.POINTER(_DOCINFOW)]
            gdi.StartDocW.restype = ctypes.c_int
            gdi.StartPage.argtypes = [ctypes.c_void_p]
            gdi.StartPage.restype = ctypes.c_int
            gdi.EndPage.argtypes = [ctypes.c_void_p]
            gdi.EndPage.restype = ctypes.c_int
            gdi.EndDoc.argtypes = [ctypes.c_void_p]
            gdi.EndDoc.restype = ctypes.c_int
            gdi.DeleteDC.argtypes = [ctypes.c_void_p]
            gdi.DeleteDC.restype = ctypes.c_int
            cls._gdi32 = gdi
        return cls._gdi32

    def __init__(self, hdc: int):
        if not hdc:
            raise PrintEngineError("Failed to create Windows printer device context.")
        self._hdc = int(hdc)

    def GetHandleOutput(self) -> int:
        return self._hdc

    def GetDeviceCaps(self, index: int) -> int:
        return int(self._api().GetDeviceCaps(ctypes.c_void_p(self._hdc), int(index)))

    def StartDoc(self, doc_name: str) -> int:
        di = _DOCINFOW(
            cbSize=ctypes.sizeof(_DOCINFOW),
            lpszDocName=str(doc_name or "EazyPrynt Job"),
            lpszOutput=None,
            lpszDatatype=None,
            fwType=0,
        )
        res = int(self._api().StartDocW(ctypes.c_void_p(self._hdc), ctypes.byref(di)))
        if res <= 0:
            raise PrintEngineError(f"GDI StartDoc failed (error {ctypes.get_last_error()}).")
        return res

    def StartPage(self) -> int:
        res = int(self._api().StartPage(ctypes.c_void_p(self._hdc)))
        if res <= 0:
            raise PrintEngineError(f"GDI StartPage failed (error {ctypes.get_last_error()}).")
        return res

    def EndPage(self) -> int:
        res = int(self._api().EndPage(ctypes.c_void_p(self._hdc)))
        if res <= 0:
            raise PrintEngineError(f"GDI EndPage failed (error {ctypes.get_last_error()}).")
        return res

    def EndDoc(self) -> int:
        res = int(self._api().EndDoc(ctypes.c_void_p(self._hdc)))
        if res <= 0:
            raise PrintEngineError(f"GDI EndDoc failed (error {ctypes.get_last_error()}).")
        return res

    def DeleteDC(self) -> None:
        if self._hdc:
            self._api().DeleteDC(ctypes.c_void_p(self._hdc))
            self._hdc = 0


class PrintEngineError(Exception):
    pass


class PrintEngine:
    MAX_COPIES = 200
    PAPER_MAP = {
        "A4": 9,          # DMPAPER_A4
        "A3": 8,          # DMPAPER_A3
        "A5": 11,         # DMPAPER_A5
        "Letter": 1,      # DMPAPER_LETTER
        "Legal": 5,       # DMPAPER_LEGAL
        "Executive": 7,   # DMPAPER_EXECUTIVE
        "Statement": 6,   # DMPAPER_STATEMENT
        "B4": 12,         # DMPAPER_B4
        "B5": 13,         # DMPAPER_B5
        "4x6": 266,       # Common photo 4x6 fallback; driver DC_PAPERS takes precedence
        "5x7": 267,       # Common photo 5x7 fallback; driver DC_PAPERS takes precedence
    }

    def __init__(
        self,
        printer_manager: PrinterManager,
        auth_guard: Optional[Callable[[Optional[str]], None]] = None,
    ):
        self.printer_manager = printer_manager
        self.auth_guard = auth_guard

    def set_authorization_guard(self, auth_guard: Callable[[Optional[str]], None]) -> None:
        self.auth_guard = auth_guard

    @staticmethod
    def _trim_process_memory() -> None:
        """Collect freed print buffers and trim Windows working-set RAM after heavy jobs."""
        gc.collect()
        try:
            ctypes.windll.kernel32.SetProcessWorkingSetSize(
                ctypes.c_void_p(-1),
                ctypes.c_size_t(-1),
                ctypes.c_size_t(-1),
            )
        except Exception:
            pass

    @staticmethod
    def resolve_duplex_mode(configuration: dict) -> int:
        """Return Windows DEVMODE Duplex constant: 1=Simplex, 2=Long Edge (Vertical), 3=Short Edge (Horizontal)."""
        side = str(configuration.get("print_side", "single") or "single").lower()
        edge = str(configuration.get("duplex_edge") or "").lower()

        if side == "double_short" or (side == "double" and edge == "short_edge"):
            return getattr(win32con, "DMDUP_HORIZONTAL", 3) if win32con else 3
        if side in ("double", "double_long"):
            return getattr(win32con, "DMDUP_VERTICAL", 2) if win32con else 2
        return getattr(win32con, "DMDUP_SIMPLEX", 1) if win32con else 1

    def print_document(
        self,
        file_path: Path,
        mime_type: str,
        printer_name: Optional[str],
        configuration: dict,
        copies: int = 1,
        job_uid: str = "",
    ) -> str:
        # Enforce centralized authorization guard before any spooler execution path
        if self.auth_guard is not None:
            self.auth_guard(printer_name)

        safe_copies = int(copies or 1)
        if safe_copies < 1 or safe_copies > self.MAX_COPIES:
            raise PrintEngineError(f"Requested copy count ({safe_copies}) exceeds allowed bounds (1-{self.MAX_COPIES}).")

        printers = self.printer_manager.list_printers()
        target = None
        if printer_name:
            target = PrinterManager.match_printer_by_name(printers, printer_name)
            if target is None:
                # Refuse silent fallback to default printer when a specific target printer was requested
                raise PrintEngineError(f"Assigned printer '{printer_name}' not found on this machine.")
        else:
            target = next((p for p in printers if p.is_default), printers[0] if printers else None)

        if target is None:
            raise PrintEngineError("No Windows printer available on this machine.")

        is_network = bool(
            getattr(target, "is_network", False)
            or self.printer_manager.is_network_printer(target.name, target.driver_name, target.port_name)
        )

        if target.status in ("offline", "error"):
            raise PrintEngineError(f"Printer '{target.name}' is currently {target.status}.")

        duplex_mode = self.resolve_duplex_mode(configuration)
        if duplex_mode > 1 and not target.supports_duplex:
            raise PrintEngineError(
                f"Printer '{target.name}' does not support automatic duplex printing."
            )

        if not HAS_WIN32_UI:
            detail = f" ({WIN32_IMPORT_ERROR})" if WIN32_IMPORT_ERROR else ""
            raise PrintEngineError(f"pywin32 print spooler module is not available{detail}.")

        doc_title = f"EazyPrynt-{job_uid}" if job_uid else file_path.name
        if mime_type == "application/pdf" or file_path.suffix.lower() == ".pdf":
            return self._print_pdf_gdi(file_path, target.name, target.port_name, configuration, safe_copies, doc_title, is_network=is_network)
        return self._print_image_gdi(file_path, target.name, target.port_name, configuration, safe_copies, doc_title, is_network=is_network)

    @staticmethod
    def _wrap_raw_dc(raw_dc: int):
        if not raw_dc:
            return None
        if win32ui is not None:
            try:
                return win32ui.CreateDCFromHandle(raw_dc)
            except Exception:
                pass
        return _GdiPrinterDC(raw_dc)

    def _create_printer_dc(self, printer_name: str, port_name: str, configuration: dict):
        """Create a Windows GDI Printer DC with per-job DEVMODE and safe multi-tier LAN fallbacks."""
        # Tier 1: Apply explicit DEVMODE (PaperSize, Orientation, Color, Duplex)
        try:
            open_defaults = None
            use_access = getattr(win32print, "PRINTER_ACCESS_USE", None)
            if use_access is not None:
                open_defaults = {"DesiredAccess": use_access}
            try:
                handle = win32print.OpenPrinter(printer_name, open_defaults) if open_defaults else win32print.OpenPrinter(printer_name)
            except Exception:
                handle = win32print.OpenPrinter(printer_name)

            try:
                info = win32print.GetPrinter(handle, 2)
                devmode = info.get("pDevMode")
                if devmode is not None:
                    paper_size = str(configuration.get("paper_size", "A4") or "A4")
                    driver_paper_id = self.printer_manager.resolve_paper_size_id(printer_name, port_name, paper_size)
                    resolved_paper_id = driver_paper_id or self.PAPER_MAP.get(paper_size)
                    if resolved_paper_id:
                        devmode.PaperSize = resolved_paper_id
                        devmode.Fields |= getattr(win32con, "DM_PAPERSIZE", 0x2)

                    orientation = configuration.get("orientation", "auto")
                    if orientation == "landscape":
                        devmode.Orientation = getattr(win32con, "DMORIENT_LANDSCAPE", 2)
                        devmode.Fields |= getattr(win32con, "DM_ORIENTATION", 0x1)
                    elif orientation == "portrait":
                        devmode.Orientation = getattr(win32con, "DMORIENT_PORTRAIT", 1)
                        devmode.Fields |= getattr(win32con, "DM_ORIENTATION", 0x1)

                    mode = configuration.get("print_mode", "bw")
                    devmode.Color = (
                        getattr(win32con, "DMCOLOR_COLOR", 2)
                        if mode == "color"
                        else getattr(win32con, "DMCOLOR_MONOCHROME", 1)
                    )
                    devmode.Fields |= getattr(win32con, "DM_COLOR", 0x800)

                    duplex_val = self.resolve_duplex_mode(configuration)
                    devmode.Duplex = duplex_val
                    devmode.Fields |= getattr(win32con, "DM_DUPLEX", 0x1000)

                    try:
                        win32print.DocumentProperties(
                            0,
                            handle,
                            printer_name,
                            devmode,
                            devmode,
                            getattr(win32con, "DM_IN_BUFFER", 8) | getattr(win32con, "DM_OUT_BUFFER", 2),
                        )
                    except Exception as dp_exc:
                        logger.warning("DocumentProperties skipped on '%s' (%s); using raw devmode.", printer_name, dp_exc)

                    logger.info(
                        "Applied DEVMODE for printer=%s paper=%s orientation=%s mode=%s duplex=%s",
                        printer_name,
                        paper_size,
                        orientation,
                        mode,
                        duplex_val,
                    )
                    raw_dc = win32gui.CreateDC("WINSPOOL", printer_name, devmode)
                    wrapped = self._wrap_raw_dc(raw_dc)
                    if wrapped is not None:
                        return wrapped
            finally:
                win32print.ClosePrinter(handle)
        except Exception as exc:
            logger.warning("Tier-1 DEVMODE DC failed on '%s', trying default printer DC: %s", printer_name, exc)

        # Tier 2a: Default MFC printer DC (no custom DEVMODE write)
        if win32ui is not None:
            try:
                hdc = win32ui.CreateDC()
                hdc.CreatePrinterDC(printer_name)
                return hdc
            except Exception as exc:
                logger.warning("Tier-2a win32ui CreatePrinterDC failed on '%s': %s", printer_name, exc)

        # Tier 2b: win32gui CreateDC with None devmode
        try:
            raw_dc = win32gui.CreateDC("WINSPOOL", printer_name, None)
            wrapped = self._wrap_raw_dc(raw_dc)
            if wrapped is not None:
                return wrapped
        except Exception as exc:
            logger.warning("Tier-2b win32gui CreateDC(None) failed on '%s': %s", printer_name, exc)

        # Tier 2c: Direct gdi32 CreateDCW fallback (bypasses pywin32 marshaling on exotic LAN drivers)
        try:
            gdi = ctypes.WinDLL("gdi32", use_last_error=True)
            gdi.CreateDCW.argtypes = [ctypes.c_wchar_p, ctypes.c_wchar_p, ctypes.c_wchar_p, ctypes.c_void_p]
            gdi.CreateDCW.restype = ctypes.c_void_p
            raw_dc = gdi.CreateDCW("WINSPOOL", printer_name, None, None)
            if raw_dc:
                return _GdiPrinterDC(int(raw_dc))
        except Exception as exc:
            logger.warning("Tier-2c gdi32 CreateDCW fallback failed on '%s': %s", printer_name, exc)

        raise PrintEngineError(f"Unable to open Windows print device context for '{printer_name}'.")

    @staticmethod
    def _orient_image_for_dc(img: Image.Image, printable_w: int, printable_h: int, orientation: str) -> Image.Image:
        """Fallback rotation if a printer driver ignores DMORIENT_LANDSCAPE/PORTRAIT or for mixed-orientation PDFs."""
        if orientation == "landscape" and printable_w < printable_h and img.width > img.height:
            return img.rotate(90, expand=True)
        if orientation == "portrait" and printable_w > printable_h and img.height > img.width:
            return img.rotate(90, expand=True)
        if orientation in ("auto", "mixed"):
            if printable_h > printable_w and img.width > img.height:
                return img.rotate(90, expand=True)
            if printable_w > printable_h and img.height > img.width:
                return img.rotate(90, expand=True)
        return img

    @staticmethod
    def _compute_draw_rect(
        img_w: int,
        img_h: int,
        printable_w: int,
        printable_h: int,
        scaling: str,
        source_dpi: float,
        dc_dpi_x: float,
        dc_dpi_y: float,
    ) -> tuple[int, int, int, int]:
        scale_fit = min(printable_w / max(1, img_w), printable_h / max(1, img_h))
        if scaling == "actual_size" and source_dpi > 0 and dc_dpi_x > 0 and dc_dpi_y > 0:
            w_actual = int(round((img_w / source_dpi) * dc_dpi_x))
            h_actual = int(round((img_h / source_dpi) * dc_dpi_y))
            if w_actual <= printable_w and h_actual <= printable_h:
                w, h = max(1, w_actual), max(1, h_actual)
            else:
                w, h = max(1, int(img_w * scale_fit)), max(1, int(img_h * scale_fit))
        else:
            w, h = max(1, int(img_w * scale_fit)), max(1, int(img_h * scale_fit))
        x = (printable_w - w) // 2
        y = (printable_h - h) // 2
        return x, y, w, h

    def _print_pdf_gdi(
        self,
        pdf_path: Path,
        printer_name: str,
        port_name: str,
        configuration: dict,
        copies: int,
        doc_title: str = "",
        is_network: bool = False,
    ) -> str:
        import pymupdf
        from PIL import Image, ImageWin
        Image.MAX_IMAGE_PIXELS = 45_000_000  # Protect against image decompression bombs

        total_pages = PdfProcessor.validate_pdf(pdf_path)
        page_indices = PdfProcessor.parse_page_range(configuration.get("page_range", "all"), total_pages)
        from PIL import Image, ImageWin
        Image.MAX_IMAGE_PIXELS = 45_000_000  # Protect against image decompression bombs

        orientation = configuration.get("orientation", "auto")
        scaling = str(configuration.get("scaling", "fit_to_page") or "fit_to_page")

        doc = pymupdf.open(str(pdf_path))
        hdc = self._create_printer_dc(printer_name, port_name, configuration)

        printable_w = hdc.GetDeviceCaps(8)   # HORZRES
        printable_h = hdc.GetDeviceCaps(10)  # VERTRES
        dc_dpi_x = float(hdc.GetDeviceCaps(88) or 300)  # LOGPIXELSX
        dc_dpi_y = float(hdc.GetDeviceCaps(90) or 300)  # LOGPIXELSY

        total_pages_to_print = len(page_indices) * max(1, copies)
        if total_pages_to_print > 40:
            render_dpi = 120
        elif total_pages_to_print > 15:
            render_dpi = 150
        else:
            render_dpi = 200
        hdc.StartDoc(doc_title or pdf_path.name)
        pages_drawn = 0
        try:
            for _ in range(max(1, copies)):
                for idx in page_indices:
                    page = doc.load_page(idx)
                    pix = page.get_pixmap(dpi=render_dpi, alpha=False)
                    img = Image.frombytes("RGB", [pix.width, pix.height], pix.samples)
                    del pix
                    if configuration.get("print_mode") in ("bw", "grayscale"):
                        img = img.convert("L").convert("RGB")
                    img = self._orient_image_for_dc(img, printable_w, printable_h, orientation)

                    hdc.StartPage()
                    dib = ImageWin.Dib(img)
                    x, y, w, h = self._compute_draw_rect(
                        img.width, img.height, printable_w, printable_h, scaling, float(render_dpi), dc_dpi_x, dc_dpi_y
                    )
                    dib.draw(hdc.GetHandleOutput(), (x, y, x + w, y + h))
                    hdc.EndPage()
                    del dib, img
                    pages_drawn += 1
                    if pages_drawn % 10 == 0:
                        gc.collect()
            hdc.EndDoc()
        finally:
            hdc.DeleteDC()
            doc.close()
            self._trim_process_memory()

        return self._verify_spooler_submission(printer_name, doc_title or pdf_path.name, is_network=is_network)

    def _print_image_gdi(
        self,
        image_path: Path,
        printer_name: str,
        port_name: str,
        configuration: dict,
        copies: int,
        doc_title: str = "",
        is_network: bool = False,
    ) -> str:
        from PIL import Image, ImageWin
        Image.MAX_IMAGE_PIXELS = 45_000_000  # Protect against image decompression bombs

        orientation = configuration.get("orientation", "auto")
        scaling = str(configuration.get("scaling", "fit_to_page") or "fit_to_page")
        with Image.open(image_path) as src_img:
            dpi_info = src_img.info.get("dpi")
            src_dpi = float(dpi_info[0]) if isinstance(dpi_info, (tuple, list)) and dpi_info and dpi_info[0] else 300.0
            img = src_img.convert("RGB")
        if configuration.get("print_mode") in ("bw", "grayscale"):
            img = img.convert("L").convert("RGB")

        hdc = self._create_printer_dc(printer_name, port_name, configuration)

        printable_w = hdc.GetDeviceCaps(8)
        printable_h = hdc.GetDeviceCaps(10)
        dc_dpi_x = float(hdc.GetDeviceCaps(88) or 300)
        dc_dpi_y = float(hdc.GetDeviceCaps(90) or 300)
        img = self._orient_image_for_dc(img, printable_w, printable_h, orientation)

        hdc.StartDoc(doc_title or image_path.name)
        try:
            dib = ImageWin.Dib(img)
            x, y, w, h = self._compute_draw_rect(
                img.width, img.height, printable_w, printable_h, scaling, src_dpi, dc_dpi_x, dc_dpi_y
            )
            for _ in range(max(1, copies)):
                hdc.StartPage()
                dib.draw(hdc.GetHandleOutput(), (x, y, x + w, y + h))
                hdc.EndPage()
            del dib
            hdc.EndDoc()
        finally:
            hdc.DeleteDC()
            del img
            self._trim_process_memory()

        return self._verify_spooler_submission(printer_name, doc_title or image_path.name, is_network=is_network)

    def print_diagnostic_test_page(self, printer_name: str) -> str:
        """Render and submit a clean local diagnostic test page to verify printer GDI driver connectivity."""
        from datetime import datetime
        from PIL import Image, ImageDraw
        from config import APP_VERSION, get_app_data_dir

        temp_dir = (get_app_data_dir() / "temp").resolve()
        temp_dir.mkdir(parents=True, exist_ok=True)
        test_png = temp_dir / "eazyprynt_test_page.png"

        img = Image.new("RGB", (1240, 1754), (255, 255, 255))
        draw = ImageDraw.Draw(img)
        draw.rectangle([(40, 40), (1200, 1714)], outline=(11, 59, 140), width=6)
        draw.rectangle([(40, 40), (1200, 170)], fill=(11, 59, 140))
        draw.text((80, 90), f"EazyPrynt Agent v{APP_VERSION} - Diagnostic Print Test", fill=(255, 255, 255))
        draw.text((80, 230), f"Printer: {printer_name}", fill=(15, 23, 42))
        draw.text((80, 280), f"Timestamp: {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}", fill=(71, 85, 105))
        draw.rectangle([(80, 360), (300, 440)], fill=(0, 174, 239))
        draw.rectangle([(320, 360), (540, 440)], fill=(236, 0, 140))
        draw.rectangle([(560, 360), (780, 440)], fill=(255, 242, 0))
        draw.rectangle([(800, 360), (1020, 440)], fill=(15, 23, 42))
        draw.text((80, 480), "CMYK / Color & Border Alignment Verification OK.", fill=(15, 23, 42))
        img.save(test_png, format="PNG")
        try:
            return self.print_document(
                file_path=test_png,
                mime_type="image/png",
                printer_name=printer_name,
                configuration={"paper_size": "A4", "print_mode": "color", "print_side": "single", "orientation": "portrait"},
                copies=1,
                job_uid="TESTPAGE",
            )
        finally:
            test_png.unlink(missing_ok=True)

    @staticmethod
    def _verify_spooler_submission(printer_name: str, doc_title: str = "", is_network: bool = False) -> str:
        try:
            handle = win32print.OpenPrinter(printer_name)
            try:
                jobs = win32print.EnumJobs(handle, 0, 25, 1)
                if jobs:
                    target_job = None
                    if doc_title:
                        for j in reversed(jobs):
                            if str(j.get("pDocument", "")) == doc_title:
                                target_job = j
                                break
                    if target_job is None:
                        target_job = jobs[-1]
                    status = target_job.get("Status", 0)
                    if is_network:
                        err_mask = getattr(win32print, "JOB_STATUS_ERROR", 0x02)
                    else:
                        err_mask = (
                            getattr(win32print, "JOB_STATUS_ERROR", 0x02)
                            | getattr(win32print, "JOB_STATUS_OFFLINE", 0x20)
                            | getattr(win32print, "JOB_STATUS_PAPEROUT", 0x40)
                        )
                    if status & err_mask:
                        raise PrintEngineError(f"Spooler flagged printer error (status={status}).")
                    return str(target_job.get("JobId", "SPOOL-SUBMITTED"))
            finally:
                win32print.ClosePrinter(handle)
        except PrintEngineError:
            raise
        except Exception:
            pass
        return "SPOOL-SUBMITTED"
