from __future__ import annotations

from pathlib import Path
from typing import Any, Optional

from pdf_processor import PdfProcessor


def compute_odd_even_pages(total_pages: int, even_page_order: str = "normal") -> tuple[list[int], list[int], int]:
    """Return (odd_pages_1based, even_pages_1based, total_sheets)."""
    if total_pages < 1:
        return [], [], 0

    odd_pages = [p for p in range(1, total_pages + 1) if p % 2 == 1]
    even_pages = [p for p in range(1, total_pages + 1) if p % 2 == 0]
    if even_page_order == "reverse":
        even_pages.reverse()

    total_sheets = (total_pages + 1) // 2
    return odd_pages, even_pages, total_sheets


def compute_odd_even_for_page_range(
    total_pages: int,
    page_range: str = "all",
    even_page_order: str = "normal",
) -> tuple[list[int], list[int], int]:
    """Return (odd_pages_1based, even_pages_1based, total_sheets) restricted to the selected page_range."""
    if total_pages < 1:
        return [], [], 0

    indices = PdfProcessor.parse_page_range(page_range or "all", total_pages)
    selected = [idx + 1 for idx in indices]
    odd_pages = selected[0::2]
    even_pages = selected[1::2]
    if even_page_order == "reverse":
        even_pages.reverse()

    total_sheets = (len(selected) + 1) // 2
    return odd_pages, even_pages, total_sheets


def extract_pass_pdf(
    source_pdf: Path,
    output_pdf: Path,
    pages_1based: list[Optional[int]],
    orientation: str = "portrait",
) -> Path:
    """Create a temporary PDF containing only `pages_1based` (None = blank alignment page) in exact orientation."""
    if not pages_1based or all(p is None for p in pages_1based):
        raise ValueError("Cannot create pass PDF with zero printable pages.")

    output_pdf.parent.mkdir(parents=True, exist_ok=True)
    import pymupdf

    src = pymupdf.open(str(source_pdf))
    out = pymupdf.open()
    try:
        total = len(src)
        first_rect = src[0].rect if total > 0 else pymupdf.Rect(0, 0, 595, 842)
        for p_num in pages_1based:
            if p_num is None:
                w, h = first_rect.width, first_rect.height
                if orientation == "landscape" and w < h:
                    w, h = h, w
                elif orientation == "portrait" and w > h:
                    w, h = h, w
                out.new_page(width=w, height=h)
                continue

            idx = p_num - 1
            if idx < 0 or idx >= total:
                raise IndexError(f"Page {p_num} out of bounds for {total}-page PDF.")
            out.insert_pdf(src, from_page=idx, to_page=idx)
            new_page = out[-1]
            rect = new_page.rect
            if orientation == "landscape" and rect.width < rect.height:
                new_page.set_rotation((new_page.rotation + 90) % 360)
            elif orientation == "portrait" and rect.width > rect.height:
                new_page.set_rotation((new_page.rotation + 90) % 360)

        out.save(str(output_pdf))
    finally:
        out.close()
        src.close()

    return output_pdf


def generate_calibration_pdf(output_pdf: Path, printer_name: str = "Printer", page_count: int = 4) -> Path:
    """Generate a numbered calibration PDF with TOP/BOTTOM and PASS 1/2 alignment indicators."""
    output_pdf.parent.mkdir(parents=True, exist_ok=True)
    import pymupdf

    doc = pymupdf.open()
    try:
        for page_num in range(1, page_count + 1):
            page = doc.new_page(width=595, height=842)
            pass_label = "FIRST PASS (ODD)" if page_num % 2 == 1 else "SECOND PASS (EVEN)"
            sheet_num = (page_num + 1) // 2
            side_label = "FRONT" if page_num % 2 == 1 else "BACK"

            page.insert_text((50, 50), "TOP EDGE  ^  ^  ^", fontsize=14, color=(0.1, 0.2, 0.7))
            page.insert_text((50, 100), f"EAZYPRYNT DUPLEX CALIBRATION - {printer_name}", fontsize=15)
            page.insert_text((50, 140), f"PAGE {page_num} of {page_count}  |  SHEET {sheet_num} ({side_label})", fontsize=16)
            page.insert_text((50, 175), f"Expected: {pass_label}", fontsize=13, color=(0.2, 0.2, 0.2))
            page.insert_text((210, 420), f"[ PAGE {page_num} CENTER ]", fontsize=18)
            page.insert_text((50, 795), "BOTTOM EDGE  v  v  v", fontsize=14, color=(0.7, 0.1, 0.1))

        doc.save(str(output_pdf))
    finally:
        doc.close()

    return output_pdf


class ManualDuplexEngine:
    """Executes two-pass manual duplex printing with strict operator confirmation before Pass 2."""

    def __init__(self, print_engine: Any):
        self.print_engine = print_engine

    def run_first_pass(self, job_data: dict[str, Any], source_pdf: Path, work_dir: Path) -> tuple[Path, str]:
        guard = getattr(self.print_engine, "auth_guard", None)
        if callable(guard):
            guard(job_data.get("printer_name"))

        profile = job_data.get("profile") or {}
        orientation = profile.get("paper_orientation") or profile.get("page_orientation") or "portrait"
        config = dict(job_data.get("configuration") or {})
        odd_pages = job_data.get("odd_pages") or []
        if not odd_pages:
            import pymupdf

            doc = pymupdf.open(str(source_pdf))
            total_pages = len(doc)
            doc.close()
            odd_pages, _, _ = compute_odd_even_for_page_range(
                total_pages,
                config.get("page_range", "all"),
                profile.get("even_page_order", "normal"),
            )

        copies = max(1, int(config.get("copies") or job_data.get("copies") or 1))
        collated_odd_pages = list(odd_pages) * copies

        safe_duplex_id = int(job_data["id"])
        pass1_pdf = (work_dir / f"duplex_{safe_duplex_id}_pass1_odd.pdf").resolve()
        if not pass1_pdf.is_relative_to(work_dir.resolve()):
            raise RuntimeError("Unsafe duplex Pass 1 output path.")
        extract_pass_pdf(source_pdf, pass1_pdf, collated_odd_pages, orientation=orientation)

        config["print_side"] = "single"
        config["orientation"] = orientation
        config["page_range"] = "all"

        spooler_id = self.print_engine.print_document(
            file_path=pass1_pdf,
            mime_type="application/pdf",
            printer_name=job_data.get("printer_name"),
            configuration=config,
            copies=1,
        )
        return pass1_pdf, spooler_id

    def run_second_pass(self, job_data: dict[str, Any], source_pdf: Path, work_dir: Path) -> tuple[Optional[Path], Optional[str]]:
        guard = getattr(self.print_engine, "auth_guard", None)
        if callable(guard):
            guard(job_data.get("printer_name"))

        if not job_data.get("operator_confirmation"):
            raise PermissionError("Cannot execute Second Pass without operator paper-reinsertion confirmation.")

        profile = job_data.get("profile") or {}
        orientation = profile.get("paper_orientation") or profile.get("page_orientation") or "portrait"
        even_order = profile.get("even_page_order", "normal")
        config = dict(job_data.get("configuration") or {})
        copies = max(1, int(config.get("copies") or job_data.get("copies") or 1))

        import pymupdf

        doc = pymupdf.open(str(source_pdf))
        total_pages = len(doc)
        doc.close()
        odd_pages, even_pages, _ = compute_odd_even_for_page_range(
            total_pages,
            config.get("page_range", "all"),
            even_order,
        )

        if not even_pages:
            return None, "NO_EVEN_PAGES"

        # Align Pass 2 backs to Pass 1 sheets when selected page count is odd
        padded_even: list[Optional[int]] = list(even_pages)
        has_trailing_blank_sheet = len(odd_pages) > len(even_pages)
        if even_order == "reverse":
            if has_trailing_blank_sheet:
                padded_even = [None] + padded_even
            collated_even_pages = padded_even * copies
        else:
            if has_trailing_blank_sheet and copies > 1:
                collated_even_pages = (padded_even + [None]) * (copies - 1) + padded_even
            else:
                collated_even_pages = padded_even * copies

        safe_duplex_id = int(job_data["id"])
        pass2_pdf = (work_dir / f"duplex_{safe_duplex_id}_pass2_even.pdf").resolve()
        if not pass2_pdf.is_relative_to(work_dir.resolve()):
            raise RuntimeError("Unsafe duplex Pass 2 output path.")
        extract_pass_pdf(source_pdf, pass2_pdf, collated_even_pages, orientation=orientation)

        config["print_side"] = "single"
        config["orientation"] = orientation
        config["page_range"] = "all"

        spooler_id = self.print_engine.print_document(
            file_path=pass2_pdf,
            mime_type="application/pdf",
            printer_name=job_data.get("printer_name"),
            configuration=config,
            copies=1,
        )
        return pass2_pdf, spooler_id
