import base64
import ctypes
import ctypes.wintypes
import hashlib
import json
import sys
from typing import Any, Optional

from cryptography.exceptions import InvalidSignature
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import ec

DPAPI_ENTROPY = b"PrintKaro-Agent-Key-v2"


class DATA_BLOB(ctypes.Structure):
    _fields_ = [
        ("cbData", ctypes.wintypes.DWORD),
        ("pbData", ctypes.POINTER(ctypes.c_byte)),
    ]


def canonical_json(payload: dict[str, Any]) -> bytes:
    """Deterministic compact JSON matching PHP LicenseCryptoService::canonicalJson()."""
    copy = {k: v for k, v in payload.items() if k != "signature"}
    return json.dumps(
        copy,
        sort_keys=True,
        separators=(",", ":"),
        ensure_ascii=False,
    ).encode("utf-8")


def public_key_fingerprint(public_pem: str) -> str:
    return hashlib.sha256(public_pem.strip().encode("utf-8")).hexdigest()


def verify_server_signature(
    payload: dict[str, Any],
    signature_b64: Optional[str],
    trusted_public_keys: dict[str, str],
    key_id: Optional[str] = None,
) -> bool:
    if not payload or not signature_b64 or not trusted_public_keys:
        return False

    target_key_id = key_id or str(payload.get("signing_key_id") or "")
    pem = trusted_public_keys.get(target_key_id)
    if not pem:
        return False

    try:
        pub = serialization.load_pem_public_key(pem.encode("utf-8"))
        sig = base64.b64decode(signature_b64, validate=True)
        if not sig:
            return False
        data = canonical_json(payload)
        if isinstance(pub, ec.EllipticCurvePublicKey):
            pub.verify(sig, data, ec.ECDSA(hashes.SHA256()))
            return True
    except (ValueError, TypeError, InvalidSignature):
        return False
    return False


def dpapi_available() -> bool:
    return sys.platform == "win32" and hasattr(ctypes, "windll")


def dpapi_protect(plaintext: bytes, entropy: bytes = DPAPI_ENTROPY) -> bytes:
    if not dpapi_available():
        raise RuntimeError("Windows DPAPI is not available on this platform.")

    crypt32 = ctypes.windll.crypt32
    kernel32 = ctypes.windll.kernel32

    in_buf = ctypes.create_string_buffer(plaintext, len(plaintext))
    ent_buf = ctypes.create_string_buffer(entropy, len(entropy))
    in_blob = DATA_BLOB(len(plaintext), ctypes.cast(in_buf, ctypes.POINTER(ctypes.c_byte)))
    ent_blob = DATA_BLOB(len(entropy), ctypes.cast(ent_buf, ctypes.POINTER(ctypes.c_byte)))
    out_blob = DATA_BLOB()

    if not crypt32.CryptProtectData(
        ctypes.byref(in_blob),
        "PrintKaroAgentSecret",
        ctypes.byref(ent_blob),
        None,
        None,
        0x01,  # CRYPTPROTECT_UI_FORBIDDEN
        ctypes.byref(out_blob),
    ):
        raise OSError("CryptProtectData failed.")

    try:
        return ctypes.string_at(out_blob.pbData, out_blob.cbData)
    finally:
        kernel32.LocalFree(out_blob.pbData)


def dpapi_unprotect(ciphertext: bytes, entropy: bytes = DPAPI_ENTROPY) -> bytes:
    if not dpapi_available():
        raise RuntimeError("Windows DPAPI is not available on this platform.")

    crypt32 = ctypes.windll.crypt32
    kernel32 = ctypes.windll.kernel32

    in_buf = ctypes.create_string_buffer(ciphertext, len(ciphertext))
    ent_buf = ctypes.create_string_buffer(entropy, len(entropy))
    in_blob = DATA_BLOB(len(ciphertext), ctypes.cast(in_buf, ctypes.POINTER(ctypes.c_byte)))
    ent_blob = DATA_BLOB(len(entropy), ctypes.cast(ent_buf, ctypes.POINTER(ctypes.c_byte)))
    out_blob = DATA_BLOB()

    if not crypt32.CryptUnprotectData(
        ctypes.byref(in_blob),
        None,
        ctypes.byref(ent_blob),
        None,
        None,
        0x01,  # CRYPTPROTECT_UI_FORBIDDEN
        ctypes.byref(out_blob),
    ):
        raise OSError("CryptUnprotectData failed — key belongs to a different machine or user.")

    try:
        return ctypes.string_at(out_blob.pbData, out_blob.cbData)
    finally:
        kernel32.LocalFree(out_blob.pbData)
