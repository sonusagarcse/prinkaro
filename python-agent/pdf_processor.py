import hashlib
from pathlib import Path


class PdfValidationError(Exception):
    pass


class PdfProcessor:
    @staticmethod
    def verify_sha256(file_path: Path, expected_hash: str) -> bool:
        if not expected_hash or len(expected_hash.strip()) != 64:
            return False
        sha = hashlib.sha256()
        with open(file_path, "rb") as f:
            for chunk in iter(lambda: f.read(65536), b""):
                sha.update(chunk)
        return sha.hexdigest().lower() == expected_hash.strip().lower()

    @staticmethod
    def validate_pdf(file_path: Path) -> int:
        if not file_path.exists() or file_path.stat().st_size == 0:
            raise PdfValidationError("Downloaded PDF file is empty or missing.")
        try:
            import pymupdf
            doc = pymupdf.open(str(file_path))
            page_count = doc.page_count
            doc.close()
            if page_count < 1:
                raise PdfValidationError("PDF contains zero pages.")
            return page_count
        except PdfValidationError:
            raise
        except Exception as exc:
            raise PdfValidationError(f"Corrupted or unreadable PDF: {exc}") from exc

    @staticmethod
    def parse_page_range(page_range: str, total_pages: int) -> list[int]:
        raw = (page_range or "all").strip().lower()
        if raw in ("", "all"):
            return list(range(total_pages))

        indices: set[int] = set()
        for part in raw.split(","):
            part = part.strip()
            if not part:
                continue
            if "-" in part:
                a, b = part.split("-", 1)
                start, end = int(a), int(b)
                if start < 1 or end > total_pages or start > end:
                    raise PdfValidationError(f"Invalid page range {part} for {total_pages} pages.")
                for p in range(start - 1, end):
                    indices.add(p)
            else:
                p = int(part)
                if p < 1 or p > total_pages:
                    raise PdfValidationError(f"Page {p} out of bounds (1-{total_pages}).")
                indices.add(p - 1)
        return sorted(indices)
