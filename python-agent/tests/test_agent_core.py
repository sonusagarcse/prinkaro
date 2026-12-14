import base64
import hashlib
from datetime import datetime, timedelta, timezone
from pathlib import Path
import sys
import time
from unittest.mock import MagicMock

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import ec
import pymupdf
import pytest

from agent_worker import AgentWorker
from api_client import ApiError, PrintKaroApiClient
from config import APP_VERSION, AgentConfig, is_allowed_server_url
from crypto_utils import canonical_json, public_key_fingerprint, verify_server_signature
from device_manager import DeviceKeyCorruptedError, DeviceManager
from duplex_engine import ManualDuplexEngine
from job_queue import LocalJobStore
from license_manager import LicenseManager, PrintAuthorizationError
from pdf_processor import PdfProcessor, PdfValidationError
from print_engine import PrintEngine, PrintEngineError
from printer_manager import PrinterInfo, PrinterManager
from updater import UpdateVerificationError, download_and_verify_update, is_newer_version


def _make_server_keypair():
    priv = ec.generate_private_key(ec.SECP256R1())
    pub_pem = priv.public_key().public_bytes(
        serialization.Encoding.PEM,
        serialization.PublicFormat.SubjectPublicKeyInfo,
    ).decode("utf-8").strip()
    return priv, {"pk-ecdsa-v1": pub_pem}


def _sign_payload(priv, payload: dict) -> dict:
    sig = priv.sign(canonical_json(payload), ec.ECDSA(hashes.SHA256()))
    out = dict(payload)
    out["signature"] = base64.b64encode(sig).decode("ascii")
    return out


def test_pdf_validation_and_page_range_and_strict_sha256(tmp_path: Path):
    pdf_path = tmp_path / "sample.pdf"
    doc = pymupdf.open()
    for _ in range(4):
        doc.new_page()
    doc.save(str(pdf_path))
    doc.close()

    assert PdfProcessor.validate_pdf(pdf_path) == 4
    assert PdfProcessor.parse_page_range("all", 4) == [0, 1, 2, 3]
    assert PdfProcessor.parse_page_range("1-2,4", 4) == [0, 1, 3]
    assert PdfProcessor.verify_sha256(pdf_path, "") is False
    expected = hashlib.sha256(pdf_path.read_bytes()).hexdigest()
    assert PdfProcessor.verify_sha256(pdf_path, expected) is True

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


def test_print_engine_duplex_edge_resolution_and_capability_guard(tmp_path: Path):
    from print_engine import PrintEngine, PrintEngineError
    from printer_manager import PrinterInfo

    assert PrintEngine.resolve_duplex_mode({"print_side": "single"}) == 1
    assert PrintEngine.resolve_duplex_mode({"print_side": "double"}) == 2
    assert PrintEngine.resolve_duplex_mode({"print_side": "double_long"}) == 2
    assert PrintEngine.resolve_duplex_mode({"print_side": "double", "duplex_edge": "long_edge"}) == 2
    assert PrintEngine.resolve_duplex_mode({"print_side": "double_short"}) == 3
    assert PrintEngine.resolve_duplex_mode({"print_side": "double", "duplex_edge": "short_edge"}) == 3

    mgr = MagicMock()
    mgr.list_printers.return_value = [
        PrinterInfo(name="SimplexOnly", status="online", supports_duplex=False),
    ]
    engine = PrintEngine(mgr)
    pdf = tmp_path / "sample.pdf"
    pdf.write_bytes(b"%PDF-1.4\n%%EOF")

    with pytest.raises(PrintEngineError, match="does not support automatic duplex"):
        engine.print_document(
            file_path=pdf,
            mime_type="application/pdf",
            printer_name="SimplexOnly",
            configuration={"print_side": "double", "duplex_edge": "short_edge"},
            copies=1,
        )


def test_device_key_protection_dpapi_persistence_and_corruption_detection(tmp_path: Path, monkeypatch):
    monkeypatch.setenv("LOCALAPPDATA", str(tmp_path))
    cfg = AgentConfig(device_uid="WIN-SEC-01", device_name="Counter 1")
    dev_mgr = DeviceManager(cfg)

    pub1 = dev_mgr.get_or_create_device_public_key()
    assert "BEGIN PUBLIC KEY" in pub1
    assert dev_mgr.key_bin_path().exists()
    # Plaintext device_key.json must never be created
    assert not (tmp_path / "PrintKaroAgent" / "device_key.json").exists()

    # Persisted across reloads/restarts
    pub2 = DeviceManager(AgentConfig.load()).get_or_create_device_public_key()
    assert pub1 == pub2

    # Challenge signing produces valid verifiable ECDSA signature
    sig_b64 = dev_mgr.sign_challenge("CHL-1", "raw-challenge", "WIN-SEC-01", "refresh_token")
    pub_obj = serialization.load_pem_public_key(pub1.encode("utf-8"))
    ch_hash = hashlib.sha256(b"raw-challenge").hexdigest()
    pub_obj.verify(
        base64.b64decode(sig_b64),
        f"CHL-1|{ch_hash}|WIN-SEC-01|refresh_token".encode("utf-8"),
        ec.ECDSA(hashes.SHA256()),
    )

    # Corrupted private key container raises DeviceKeyCorruptedError (no silent overwrite)
    dev_mgr.key_bin_path().write_bytes(b"DPAPI1:tampered")
    with pytest.raises(DeviceKeyCorruptedError):
        dev_mgr.get_or_create_device_public_key()


def test_signed_certificate_offline_lease_and_clock_rollback(tmp_path: Path, monkeypatch):
    monkeypatch.setenv("LOCALAPPDATA", str(tmp_path))
    priv, pub_keys = _make_server_keypair()

    cfg = AgentConfig(
        device_uid="WIN-TEST-1",
        device_token="tok_123",
        license_code="PK-2026-00001",
        trusted_public_keys=pub_keys,
    )
    dev_mgr = DeviceManager(cfg)
    pub_pem = dev_mgr.get_or_create_device_public_key()
    fp = public_key_fingerprint(pub_pem)

    now = datetime.now(timezone.utc)
    cfg.certificate = _sign_payload(priv, {
        "certificate_id": "CERT-1",
        "license_id": 1,
        "license_code": "PK-2026-00001",
        "shop_id": 1,
        "device_id": 1,
        "device_uid": "WIN-TEST-1",
        "device_public_key_fingerprint": fp,
        "plan_id": 1,
        "plan_version": 1,
        "issued_at": now.isoformat(),
        "expires_at": (now + timedelta(days=30)).isoformat(),
        "certificate_expires_at": (now + timedelta(days=15)).isoformat(),
        "license_status": "ACTIVE",
        "certificate_version": 2,
        "signing_key_id": "pk-ecdsa-v1",
    })
    cfg.offline_lease = _sign_payload(priv, {
        "lease_id": "LEASE-1",
        "license_id": 1,
        "license_code": "PK-2026-00001",
        "shop_id": 1,
        "device_id": 1,
        "device_uid": "WIN-TEST-1",
        "issued_at": now.isoformat(),
        "server_time": now.isoformat(),
        "expires_at": (now + timedelta(hours=12)).isoformat(),
        "license_expires_at": (now + timedelta(days=30)).isoformat(),
        "offline_grace_hours": 48,
        "signing_key_id": "pk-ecdsa-v1",
    })
    cfg.last_trusted_server_time = now.isoformat()
    cfg.last_monotonic_sec = time.monotonic()

    api = MagicMock()
    api.verify_license.side_effect = ApiError("Network down")

    mgr = LicenseManager(cfg, api, dev_mgr)
    valid, reason = mgr.verify_or_offline_grace()
    assert valid is True
    assert "Offline Grace" in reason

    # Tampering lease fails signature verification immediately
    cfg.offline_lease["expires_at"] = (now + timedelta(days=365)).isoformat()
    valid_tamper, msg_tamper = mgr.verify_or_offline_grace()
    assert valid_tamper is False
    assert "signature" in msg_tamper.lower()

    # Restore valid lease, simulate clock rollback (last server time 2 days in the future!)
    cfg.offline_lease = _sign_payload(priv, {
        "lease_id": "LEASE-1",
        "license_id": 1,
        "license_code": "PK-2026-00001",
        "shop_id": 1,
        "device_id": 1,
        "device_uid": "WIN-TEST-1",
        "issued_at": now.isoformat(),
        "server_time": (now + timedelta(days=2)).isoformat(),
        "expires_at": (now + timedelta(hours=48)).isoformat(),
        "license_expires_at": (now + timedelta(days=30)).isoformat(),
        "offline_grace_hours": 48,
        "signing_key_id": "pk-ecdsa-v1",
    })
    cfg.last_trusted_server_time = (now + timedelta(days=2)).isoformat()
    cfg.last_monotonic_sec = time.monotonic()
    valid_rb, msg_rb = mgr.verify_or_offline_grace()
    assert valid_rb is False
    assert "rollback" in msg_rb.lower()

    # Revoked or suspended response from server immediately blocks (403)
    cfg.last_trusted_server_time = now.isoformat()
    api.verify_license.side_effect = ApiError("Device is revoked.", status_code=403)
    valid_rev, _ = mgr.verify_or_offline_grace()
    assert valid_rev is False


def test_centralized_print_authorization_guard_and_strict_printer(tmp_path: Path):
    pm = MagicMock(spec=PrinterManager)
    pm.list_printers.return_value = [
        PrinterInfo(name="HP Offline", status="offline", is_default=True),
        PrinterInfo(name="Canon Ready", status="online", is_default=False),
    ]

    denied_guard = MagicMock(side_effect=PrintAuthorizationError("License revoked"))
    engine = PrintEngine(pm, auth_guard=denied_guard)
    dummy = tmp_path / "a.pdf"
    doc = pymupdf.open()
    doc.new_page()
    doc.new_page()
    doc.save(str(dummy))
    doc.close()

    # Direct PrintEngine invocation blocked by centralized guard
    with pytest.raises(PrintAuthorizationError, match="revoked"):
        engine.print_document(dummy, "application/pdf", "Canon Ready", {}, copies=1)

    # Manual duplex also blocked by centralized guard BEFORE pass extraction
    duplex = ManualDuplexEngine(engine)
    with pytest.raises(PrintAuthorizationError):
        duplex.run_first_pass({"id": 1, "printer_name": "Canon Ready"}, dummy, tmp_path)

    # With passing guard: missing explicit printer fails instead of silently falling back to default
    engine.set_authorization_guard(lambda _: None)
    with pytest.raises(PrintEngineError, match="not found"):
        engine.print_document(dummy, "application/pdf", "NonExistentPrinter", {}, copies=1)


def test_path_sanitization_and_token_origin_protection(tmp_path: Path, monkeypatch):
    monkeypatch.setenv("LOCALAPPDATA", str(tmp_path))
    safe = AgentWorker.safe_filename("../../Windows/System32/evil.exe")
    assert ".." not in safe and "/" not in safe and "\\" not in safe

    api = PrintKaroApiClient("https://printkaro.in", "WIN-1", "secret-token")
    assert api._same_origin("https://printkaro.in/api/v1/agent/jobs/1/download") is True
    assert api._same_origin("https://evil.example.com/steal") is False
    assert is_allowed_server_url("http://remote-example.com") is False
    assert is_allowed_server_url("https://printkaro.in") is True


def test_signed_update_manifest_and_downgrade_protection(tmp_path: Path, monkeypatch):
    monkeypatch.setenv("LOCALAPPDATA", str(tmp_path))
    priv, pub_keys = _make_server_keypair()

    assert is_newer_version("1.2.0", APP_VERSION) is True
    assert is_newer_version("1.0.0", APP_VERSION) is False

    fake_exe = b"MZ-PRINTKARO-FAKE-BINARY"
    sha = hashlib.sha256(fake_exe).hexdigest()

    api = MagicMock()
    def mock_dl(url, dest):
        dest.write_bytes(fake_exe)
        return dest
    api.download_file.side_effect = mock_dl

    ver_data = {
        "latest_version": "1.2.0",
        "download_url": "https://printkaro.in/download/print-agent",
        "sha256": sha,
        "manifest": _sign_payload(priv, {
            "version": "1.2.0",
            "download_url": "https://printkaro.in/download/print-agent",
            "sha256": sha,
            "min_supported_version": "1.0.0",
            "issued_at": datetime.now(timezone.utc).isoformat(),
            "signing_key_id": "pk-ecdsa-v1",
        }),
        "public_keys": pub_keys,
    }

    target = download_and_verify_update(api, ver_data, trusted_public_keys=pub_keys)
    assert target.exists()

    # Tampered SHA or downgrade blocked
    ver_data["manifest"]["version"] = "0.9.0"
    with pytest.raises(UpdateVerificationError):
        download_and_verify_update(api, ver_data, trusted_public_keys=pub_keys)


def test_transfer_token_activation_sends_real_ecdsa_public_key(tmp_path: Path, monkeypatch):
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
    assert api.activate_transfer.called
    assert "BEGIN PUBLIC KEY" in dev_mgr.get_or_create_device_public_key()


def test_network_printer_detection_status_tolerance_and_name_matching(monkeypatch):
    import printer_manager as pm

    assert pm.PrinterManager.is_network_printer("Canon iR-ADV 6275", "Canon Driver", "WSD-123456") is True
    assert pm.PrinterManager.is_network_printer("Epson L8050", "EPSON", "IP_192.168.1.50") is True
    assert pm.PrinterManager.is_network_printer(r"\\COUNTER-PC\HP LaserJet", "HP", r"\\COUNTER-PC\HP") is True
    assert pm.PrinterManager.is_network_printer("EPSON L805 Series", "EPSON", "USB001") is False

    # USB printers stay strict on offline/paper-out flags; LAN printers stay online unless WORK_OFFLINE attribute is set
    assert pm.PrinterManager._map_status(0x80, attributes=0, is_network=False) == "offline"
    assert pm.PrinterManager._map_status(0x10, attributes=0, is_network=False) == "error"
    assert pm.PrinterManager._map_status(0x80 | 0x1000 | 0x10, attributes=0, is_network=True) == "online"
    assert pm.PrinterManager._map_status(0, attributes=0x400, is_network=True) == "offline"

    printers = [
        PrinterInfo(name="USB Printer", port_name="USB001", is_network=False),
        PrinterInfo(name=r"\\SHOP-PC\Canon iR-ADV 6275", port_name="WSD-99", is_network=True),
    ]
    assert pm.PrinterManager.match_printer_by_name(printers, "canon ir-adv 6275") is printers[1]
    assert pm.PrinterManager.match_printer_by_name(printers, r"\\shop-pc\CANON iR-ADV 6275") is printers[1]
    assert pm.PrinterManager.match_printer_by_name(printers, "Missing Printer") is None


def test_network_spooler_verification_ignores_transient_offline_but_fails_real_error(monkeypatch):
    import print_engine as pe

    fake_win32 = MagicMock()
    fake_win32.OpenPrinter.return_value = 123
    fake_win32.JOB_STATUS_ERROR = 0x02
    fake_win32.JOB_STATUS_OFFLINE = 0x20
    fake_win32.JOB_STATUS_PAPEROUT = 0x40

    # Transient JOB_STATUS_OFFLINE (0x20) on LAN printer should be accepted so spooler wakes printer
    fake_win32.EnumJobs.return_value = [{"JobId": 55, "pDocument": "EazyPrynt-TEST", "Status": 0x20}]
    monkeypatch.setattr(pe, "win32print", fake_win32)

    assert pe.PrintEngine._verify_spooler_submission(r"\\PC\Canon", "EazyPrynt-TEST", is_network=True) == "55"
    with pytest.raises(pe.PrintEngineError, match="Spooler flagged printer error"):
        pe.PrintEngine._verify_spooler_submission("USB Printer", "EazyPrynt-TEST", is_network=False)

    # Real JOB_STATUS_ERROR (0x02) must still fail on network printer too
    fake_win32.EnumJobs.return_value = [{"JobId": 56, "pDocument": "EazyPrynt-TEST", "Status": 0x02}]
    with pytest.raises(pe.PrintEngineError, match="Spooler flagged printer error"):
        pe.PrintEngine._verify_spooler_submission(r"\\PC\Canon", "EazyPrynt-TEST", is_network=True)


def test_print_engine_dc_falls_back_cleanly_to_raw_winspool_dc(monkeypatch):
    import print_engine as pe

    mgr = MagicMock()
    engine = pe.PrintEngine(mgr)

    fake_win32print = MagicMock()
    fake_win32print.OpenPrinter.side_effect = RuntimeError("Access denied on network RPC DEVMODE")
    fake_win32ui = MagicMock()
    fake_win32ui.CreateDC.return_value.CreatePrinterDC.side_effect = RuntimeError("MFC CreatePrinterDC failed")
    fake_win32ui.CreateDCFromHandle.side_effect = RuntimeError("MFC handle wrap unavailable")
    fake_win32gui = MagicMock()
    fake_win32gui.CreateDC.return_value = 987654

    monkeypatch.setattr(pe, "win32print", fake_win32print)
    monkeypatch.setattr(pe, "win32ui", fake_win32ui)
    monkeypatch.setattr(pe, "win32gui", fake_win32gui)

    dc = engine._create_printer_dc(r"\\SHOP-PC\Canon", "WSD-123", {"paper_size": "A4"})
    assert isinstance(dc, pe._GdiPrinterDC)
    assert dc.GetHandleOutput() == 987654
    fake_win32gui.CreateDC.assert_called_once_with("WINSPOOL", r"\\SHOP-PC\Canon", None)


def test_mask_license_key_exposes_only_last_4_digits():
    from config import mask_license_key

    assert mask_license_key("PKR-ABCD-EFGH-1234") == "***-****-****-1234"
    assert mask_license_key("PK-2026-00099") == "**-****-*0099"
    assert mask_license_key("12345678") == "****5678"
    assert mask_license_key("") == ""
    assert AgentConfig().desktop_shortcut_created is False
