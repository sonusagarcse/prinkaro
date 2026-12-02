import sqlite3
from datetime import datetime, timezone
from pathlib import Path


class LocalJobStore:
    def __init__(self, db_path: Path):
        self.db_path = db_path
        self.db_path.parent.mkdir(parents=True, exist_ok=True)
        self._init_db()

    def _connect(self) -> sqlite3.Connection:
        return sqlite3.connect(self.db_path)

    def _init_db(self) -> None:
        with self._connect() as conn:
            conn.execute(
                """
                CREATE TABLE IF NOT EXISTS job_history (
                    job_id INTEGER PRIMARY KEY,
                    job_uid TEXT UNIQUE,
                    document_name TEXT,
                    printer_name TEXT,
                    status TEXT,
                    spooler_job_id TEXT,
                    error_message TEXT,
                    updated_at TEXT
                )
                """
            )
            conn.commit()

    def has_processed(self, job_id: int) -> bool:
        with self._connect() as conn:
            row = conn.execute(
                "SELECT status FROM job_history WHERE job_id = ?", (job_id,)
            ).fetchone()
            return row is not None and row[0] in ("SUBMITTED_TO_SPOOLER", "COMPLETED")

    def upsert_job(
        self,
        job_id: int,
        job_uid: str,
        document_name: str,
        printer_name: str,
        status: str,
        spooler_job_id: str = "",
        error_message: str = "",
    ) -> None:
        now = datetime.now(timezone.utc).isoformat()
        with self._connect() as conn:
            conn.execute(
                """
                INSERT INTO job_history (job_id, job_uid, document_name, printer_name, status, spooler_job_id, error_message, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON CONFLICT(job_id) DO UPDATE SET
                    status = excluded.status,
                    spooler_job_id = excluded.spooler_job_id,
                    error_message = excluded.error_message,
                    updated_at = excluded.updated_at
                """,
                (job_id, job_uid, document_name, printer_name, status, spooler_job_id, error_message, now),
            )
            conn.commit()

    def list_recent(self, limit: int = 50) -> list[dict]:
        with self._connect() as conn:
            conn.row_factory = sqlite3.Row
            rows = conn.execute(
                "SELECT * FROM job_history ORDER BY updated_at DESC LIMIT ?", (limit,)
            ).fetchall()
            return [dict(r) for r in rows]
