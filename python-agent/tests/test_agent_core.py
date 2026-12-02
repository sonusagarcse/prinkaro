from datetime import datetime, timedelta, timezone
from pathlib import Path
from unittest.mock import MagicMock
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

import pymupdf
import pytest

from config import AgentConfig
from device_manager import DeviceManager
from job_queue import LocalJobStore
from license_manager import LicenseManager
from pdf_processor import PdfProcessor, PdfValidationError
from print_engine import PrintEngine, PrintEngineError
from printer_manager import PrinterInfo, PrinterManager


def test_pdf_validation_and_page_range(tmp_path: Path):
    pdf_path = tmp_path / "sample.pdf"
    doc = pymupdf.open()
    for _ in range(4):
        doc.new_page()
    doc.save(str(pdf_path))
    doc.close()

    assert PdfProcessor.validate_pdf(pdf_path) == 4
    assert PdfProcessor.parse_page_range("all", 4) == [0, 1, 2, 3]
    assert PdfProcessor.parse_page_range("1-2,4", 4) == [0, 1, 3]

    with pytest.raises(PdfValidationError):
        PdfProcessor.parse_page_range("1-10", 4)


def test_corrupted_pdf_raises_validation_error(tmp_path: Path):
    bad_pdf = tmp_path / "bad.pdf"
    bad_pdf.write_bytes(b"not a real pdf")
    with pytest.raises(PdfValidationError):
        PdfProcessor.validate_pdf(bad_pdf)


def test_local_job_store_prevents_duplicates(tmp_path: Path):
    store = LocalJobStore(tmp_path / "jobs.db")
    assert not store.has_processed(101)

    store.upsert_job(101, "PJ-101", "doc.pdf", "HP", "SUBMITTED_TO_SPOOLER", spooler_job_id="77")
    assert store.has_processed(101)
    recent = store.list_recent()
    assert len(recent) == 1
    assert recent[0]["spooler_job_id"] == "77"


def test_license_offline_grace_and_expiry(tmp_path: Path):
    cfg = AgentConfig(
        device_uid="WIN-TEST-1",
        device_token="tok_123",
        offline_grace_until=(datetime.now(timezone.utc) + timedelta(hours=12)).isoformat(),
    )
    api = MagicMock()
    from api_client import ApiError
    api.verify_license.side_effect = ApiError("Network down")

    mgr = LicenseManager(cfg, api, DeviceManager(cfg))
    valid, reason = mgr.verify_or_offline_grace()
    assert valid is True
    assert "Offline Grace" in reason

    cfg.offline_grace_until = (datetime.now(timezone.utc) - timedelta(hours=1)).isoformat()
    valid2, _ = mgr.verify_or_offline_grace()
    assert valid2 is False


def test_print_engine_rejects_offline_printer(tmp_path: Path):
    pm = MagicMock(spec=PrinterManager)
    pm.list_printers.return_value = [
        PrinterInfo(name="HP Offline", status="offline", is_default=True)
    ]
    engine = PrintEngine(pm)
    dummy = tmp_path / "a.pdf"
    dummy.write_bytes(b"%PDF-1.4")

    with pytest.raises(PrintEngineError, match="offline"):
        engine.print_document(dummy, "application/pdf", "HP Offline", {}, copies=1)


def test_updater_version_comparison():
    from updater import is_newer_version
    assert is_newer_version("1.0.2", "1.0.1") is True
    assert is_newer_version("1.1.0", "1.0.9") is True
    assert is_newer_version("1.0.1", "1.0.1") is False
    assert is_newer_version("1.0.0", "1.0.1") is False


def test_transfer_token_activation_and_device_public_key(tmp_path: Path, monkeypatch):
    monkeypatch.setenv("LOCALAPPDATA", str(tmp_path))
    cfg = AgentConfig(device_name="NEW-COUNTER-PC")
    api = MagicMock()
    api.activate_transfer.return_value = {
        "data": {
            "device_token": "dev_tok_transferred",
            "offline_grace_until": (datetime.now(timezone.utc) + timedelta(hours=48)).isoformat(),
            "license": {"license_code": "PK-2026-00001"},
            "shop": {"name": "Transfer Cafe"},
        }
    }

    dev_mgr = DeviceManager(cfg)
    mgr = LicenseManager(cfg, api, dev_mgr)
    res = mgr.activate("PKT-ABCD1234EFGH5678")

    assert res["device_token"] == "dev_tok_transferred"
    assert cfg.device_token == "dev_tok_transferred"
    assert cfg.shop_name == "Transfer Cafe"
    assert api.activate_transfer.called
    assert len(dev_mgr.get_or_create_device_public_key()) == 64
