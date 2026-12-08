from contextlib import contextmanager
import sqlite3
from datetime import datetime, timedelta, timezone
from pathlib import Path


class LocalJobStore:
    def __init__(self, db_path: Path):
        self.db_path = db_path
        self.db_path.parent.mkdir(parents=True, exist_ok=True)
        self._init_db()
        self.prune_old()

    @contextmanager
    def _connect(self):
        conn = sqlite3.connect(self.db_path)
        try:
            yield conn
        finally:
            conn.close()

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

    def mark_queued(self, job_id: int) -> None:
        now = datetime.now(timezone.utc).isoformat()
        with self._connect() as conn:
            conn.execute(
                "UPDATE job_history SET status = ?, error_message = '', updated_at = ? WHERE job_id = ?",
                ("QUEUED", now, int(job_id)),
            )
            conn.commit()

    def list_recent(self, limit: int = 50) -> list[dict]:
        with self._connect() as conn:
            conn.row_factory = sqlite3.Row
            rows = conn.execute(
                "SELECT * FROM job_history ORDER BY updated_at DESC LIMIT ?", (limit,)
            ).fetchall()
            return [dict(r) for r in rows]

    def prune_old(self, keep_days: int = 7) -> int:
        cutoff = (datetime.now(timezone.utc) - timedelta(days=max(1, keep_days))).isoformat()
        with self._connect() as conn:
            cur = conn.execute("DELETE FROM job_history WHERE updated_at < ?", (cutoff,))
            conn.commit()
            return int(cur.rowcount or 0)
