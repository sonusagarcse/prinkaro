import sys
from pathlib import Path
from unittest.mock import MagicMock

import pymupdf
import pytest

AGENT_DIR = Path(__file__).resolve().parents[1]
if str(AGENT_DIR) not in sys.path:
    sys.path.insert(0, str(AGENT_DIR))

from duplex_engine import (
    ManualDuplexEngine,
    compute_odd_even_for_page_range,
    compute_odd_even_pages,
    extract_pass_pdf,
    generate_calibration_pdf,
)


def _make_numbered_pdf(path: Path, num_pages: int) -> Path:
    doc = pymupdf.open()
    for i in range(1, num_pages + 1):
        p = doc.new_page(width=595, height=842)
        p.insert_text((72, 100), f"TEST PAGE {i}")
    doc.save(str(path))
    doc.close()
    return path


@pytest.mark.parametrize(
    "total_pages,order,expected_odd,expected_even,expected_sheets",
    [
        (2, "normal", [1], [2], 1),
        (3, "normal", [1, 3], [2], 2),
        (6, "normal", [1, 3, 5], [2, 4, 6], 3),
        (6, "reverse", [1, 3, 5], [6, 4, 2], 3),
        (7, "normal", [1, 3, 5, 7], [2, 4, 6], 4),
        (7, "reverse", [1, 3, 5, 7], [6, 4, 2], 4),
        (10, "reverse", [1, 3, 5, 7, 9], [10, 8, 6, 4, 2], 5),
    ],
)
def test_compute_odd_even_pages(total_pages, order, expected_odd, expected_even, expected_sheets):
    odd, even, sheets = compute_odd_even_pages(total_pages, order)
    assert odd == expected_odd
    assert even == expected_even
    assert sheets == expected_sheets


@pytest.mark.parametrize("num_pages", [2, 3, 6, 7, 10])
def test_extract_pass_pdf_portrait_and_landscape(tmp_path: Path, num_pages: int):
    src = _make_numbered_pdf(tmp_path / f"src_{num_pages}.pdf", num_pages)
    odd, even, _ = compute_odd_even_pages(num_pages, "reverse")

    odd_pdf = extract_pass_pdf(src, tmp_path / "odd.pdf", odd, orientation="portrait")
    even_pdf = extract_pass_pdf(src, tmp_path / "even.pdf", even, orientation="landscape")

    d1 = pymupdf.open(str(odd_pdf))
    assert len(d1) == len(odd)
    assert f"TEST PAGE {odd[0]}" in d1[0].get_text()
    d1.close()

    d2 = pymupdf.open(str(even_pdf))
    assert len(d2) == len(even)
    assert f"TEST PAGE {even[0]}" in d2[0].get_text()
    assert d2[0].rect.width > d2[0].rect.height
    d2.close()


def test_generate_calibration_pdf(tmp_path: Path):
    cal_pdf = generate_calibration_pdf(tmp_path / "cal.pdf", printer_name="HP Test", page_count=4)
    doc = pymupdf.open(str(cal_pdf))
    assert len(doc) == 4
    assert "PAGE 1 of 4" in doc[0].get_text()
    assert "PAGE 4 of 4" in doc[3].get_text()
    doc.close()


def test_manual_duplex_engine_requires_operator_confirmation(tmp_path: Path):
    src = _make_numbered_pdf(tmp_path / "doc6.pdf", 6)
    mock_printer = MagicMock()
    mock_printer.print_document.return_value = "SPOOL-101"
    engine = ManualDuplexEngine(mock_printer)

    job = {
        "id": 42,
        "printer_name": "HP LaserJet",
        "odd_pages": [1, 3, 5],
        "even_pages": [6, 4, 2],
        "operator_confirmation": False,
        "configuration": {"copies": 1},
        "profile": {"even_page_order": "reverse", "page_orientation": "portrait"},
    }

    pass1_pdf, sid1 = engine.run_first_pass(job, src, tmp_path)
    assert pass1_pdf.exists()
    assert sid1 == "SPOOL-101"

    # Second pass without confirmation must fail
    with pytest.raises(PermissionError):
        engine.run_second_pass(job, src, tmp_path)

    # Confirm and run second pass
    job["operator_confirmation"] = True
    pass2_pdf, sid2 = engine.run_second_pass(job, src, tmp_path)
    assert pass2_pdf is not None and pass2_pdf.exists()
    assert sid2 == "SPOOL-101"
    assert mock_printer.print_document.call_count == 2


def test_manual_duplex_respects_selected_page_range(tmp_path: Path):
    odd, even, sheets = compute_odd_even_for_page_range(10, "3-6", "reverse")
    assert odd == [3, 5]
    assert even == [6, 4]
    assert sheets == 2

    src = _make_numbered_pdf(tmp_path / "doc10.pdf", 10)
    mock_printer = MagicMock()
    mock_printer.print_document.return_value = "SPOOL-202"
    engine = ManualDuplexEngine(mock_printer)

    job = {
        "id": 99,
        "printer_name": "HP LaserJet",
        "operator_confirmation": True,
        "configuration": {"copies": 1, "page_range": "3-6"},
        "profile": {"even_page_order": "reverse", "page_orientation": "portrait"},
    }

    pass1_pdf, _ = engine.run_first_pass(job, src, tmp_path)
    d1 = pymupdf.open(str(pass1_pdf))
    assert len(d1) == 2
    assert "TEST PAGE 3" in d1[0].get_text()
    assert "TEST PAGE 5" in d1[1].get_text()
    d1.close()

    pass2_pdf, _ = engine.run_second_pass(job, src, tmp_path)
    d2 = pymupdf.open(str(pass2_pdf))
    assert len(d2) == 2
    assert "TEST PAGE 6" in d2[0].get_text()
    assert "TEST PAGE 4" in d2[1].get_text()
    d2.close()

    for call in mock_printer.print_document.call_args_list:
        assert call.kwargs["configuration"]["page_range"] == "all"
