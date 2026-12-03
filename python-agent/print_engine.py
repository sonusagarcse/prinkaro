from pathlib import Path
from typing import Callable, Optional
import pymupdf
from PIL import Image, ImageWin

from pdf_processor import PdfProcessor
from printer_manager import PrinterManager

Image.MAX_IMAGE_PIXELS = 45_000_000  # Protect against image decompression bombs

try:
    import win32con
    import win32gui
    import win32print
    import win32ui
    HAS_WIN32_UI = True
except ImportError:
    win32con = None
    win32gui = None
    win32print = None
    win32ui = None
    HAS_WIN32_UI = False


class PrintEngineError(Exception):
    pass


class PrintEngine:
    MAX_COPIES = 200
    PAPER_MAP = {
        "A4": 9,      # DMPAPER_A4
        "A3": 8,      # DMPAPER_A3
        "Letter": 1,  # DMPAPER_LETTER
        "Legal": 5,   # DMPAPER_LEGAL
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

    def print_document(
        self,
        file_path: Path,
        mime_type: str,
        printer_name: Optional[str],
        configuration: dict,
        copies: int = 1,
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
            target = next((p for p in printers if p.name == printer_name), None)
            if target is None:
                # Refuse silent fallback to default printer when a specific target printer was requested
                raise PrintEngineError(f"Assigned printer '{printer_name}' not found on this machine.")
        else:
            target = next((p for p in printers if p.is_default), printers[0] if printers else None)

        if target is None:
            raise PrintEngineError("No Windows printer available on this machine.")

        if target.status in ("offline", "error"):
            raise PrintEngineError(f"Printer '{target.name}' is currently {target.status}.")

        if not HAS_WIN32_UI:
            raise PrintEngineError("pywin32 print spooler module is not available.")

        if mime_type == "application/pdf" or file_path.suffix.lower() == ".pdf":
            return self._print_pdf_gdi(file_path, target.name, configuration, safe_copies)
        return self._print_image_gdi(file_path, target.name, configuration, safe_copies)

    def _create_printer_dc(self, printer_name: str, configuration: dict):
        """Create a Windows GDI Printer DC with per-job DEVMODE (Orientation, PaperSize, Color, Duplex)."""
        try:
            handle = win32print.OpenPrinter(printer_name)
            try:
                info = win32print.GetPrinter(handle, 2)
                devmode = info.get("pDevMode")
                if devmode is not None:
                    paper_size = configuration.get("paper_size", "A4")
                    if paper_size in self.PAPER_MAP:
                        devmode.PaperSize = self.PAPER_MAP[paper_size]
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

                    side = configuration.get("print_side", "single")
                    devmode.Duplex = (
                        getattr(win32con, "DMDUP_VERTICAL", 2)
                        if side == "double"
                        else getattr(win32con, "DMDUP_SIMPLEX", 1)
                    )
                    devmode.Fields |= getattr(win32con, "DM_DUPLEX", 0x1000)

                    win32print.DocumentProperties(
                        0,
                        handle,
                        printer_name,
                        devmode,
                        devmode,
                        getattr(win32con, "DM_IN_BUFFER", 8) | getattr(win32con, "DM_OUT_BUFFER", 2),
                    )
                    raw_dc = win32gui.CreateDC("WINSPOOL", printer_name, devmode)
                    return win32ui.CreateDCFromHandle(raw_dc)
            finally:
                win32print.ClosePrinter(handle)
        except Exception:
            pass

        hdc = win32ui.CreateDC()
        hdc.CreatePrinterDC(printer_name)
        return hdc

    @staticmethod
    def _orient_image_for_dc(img: Image.Image, printable_w: int, printable_h: int, orientation: str) -> Image.Image:
        """Fallback rotation if a printer driver ignores DMORIENT_LANDSCAPE/PORTRAIT."""
        if orientation == "landscape" and printable_w < printable_h and img.width > img.height:
            return img.rotate(90, expand=True)
        if orientation == "portrait" and printable_w > printable_h and img.height > img.width:
            return img.rotate(90, expand=True)
        return img

    def _print_pdf_gdi(self, pdf_path: Path, printer_name: str, configuration: dict, copies: int) -> str:
        total_pages = PdfProcessor.validate_pdf(pdf_path)
        page_indices = PdfProcessor.parse_page_range(configuration.get("page_range", "all"), total_pages)
        orientation = configuration.get("orientation", "auto")

        doc = pymupdf.open(str(pdf_path))
        hdc = self._create_printer_dc(printer_name, configuration)

        printable_w = hdc.GetDeviceCaps(8)   # HORZRES
        printable_h = hdc.GetDeviceCaps(10)  # VERTRES

        hdc.StartDoc(pdf_path.name)
        try:
            for _ in range(max(1, copies)):
                for idx in page_indices:
                    page = doc.load_page(idx)
                    pix = page.get_pixmap(dpi=200)
                    img = Image.frombytes("RGB", [pix.width, pix.height], pix.samples)
                    if configuration.get("print_mode") in ("bw", "grayscale"):
                        img = img.convert("L").convert("RGB")
                    img = self._orient_image_for_dc(img, printable_w, printable_h, orientation)

                    hdc.StartPage()
                    dib = ImageWin.Dib(img)
                    scale = min(printable_w / img.width, printable_h / img.height)
                    w = int(img.width * scale)
                    h = int(img.height * scale)
                    x = (printable_w - w) // 2
                    y = (printable_h - h) // 2
                    dib.draw(hdc.GetHandleOutput(), (x, y, x + w, y + h))
                    hdc.EndPage()
            hdc.EndDoc()
        finally:
            hdc.DeleteDC()
            doc.close()

        return self._verify_spooler_submission(printer_name)

    def _print_image_gdi(self, image_path: Path, printer_name: str, configuration: dict, copies: int) -> str:
        orientation = configuration.get("orientation", "auto")
        img = Image.open(image_path).convert("RGB")
        if configuration.get("print_mode") in ("bw", "grayscale"):
            img = img.convert("L").convert("RGB")

        hdc = self._create_printer_dc(printer_name, configuration)

        printable_w = hdc.GetDeviceCaps(8)
        printable_h = hdc.GetDeviceCaps(10)
        img = self._orient_image_for_dc(img, printable_w, printable_h, orientation)

        hdc.StartDoc(image_path.name)
        try:
            for _ in range(max(1, copies)):
                hdc.StartPage()
                dib = ImageWin.Dib(img)
                scale = min(printable_w / img.width, printable_h / img.height)
                w = int(img.width * scale)
                h = int(img.height * scale)
                x = (printable_w - w) // 2
                y = (printable_h - h) // 2
                dib.draw(hdc.GetHandleOutput(), (x, y, x + w, y + h))
                hdc.EndPage()
            hdc.EndDoc()
        finally:
            hdc.DeleteDC()

        return self._verify_spooler_submission(printer_name)

    @staticmethod
    def _verify_spooler_submission(printer_name: str) -> str:
        try:
            handle = win32print.OpenPrinter(printer_name)
            try:
                jobs = win32print.EnumJobs(handle, 0, 10, 1)
                if jobs:
                    latest = jobs[-1]
                    status = latest.get("Status", 0)
                    err_mask = (
                        getattr(win32print, "JOB_STATUS_ERROR", 0x02)
                        | getattr(win32print, "JOB_STATUS_OFFLINE", 0x20)
                        | getattr(win32print, "JOB_STATUS_PAPEROUT", 0x40)
                    )
                    if status & err_mask:
                        raise PrintEngineError(f"Spooler flagged printer error (status={status}).")
                    return str(latest.get("JobId", "SPOOL-SUBMITTED"))
            finally:
                win32print.ClosePrinter(handle)
        except PrintEngineError:
            raise
        except Exception:
            pass
        return "SPOOL-SUBMITTED"
