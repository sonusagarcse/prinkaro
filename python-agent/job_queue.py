from contextlib import contextmanager
import sqlite3
import threading
from datetime import datetime, timedelta, timezone
from pathlib import Path


class LocalJobStore:
    def __init__(self, db_path: Path):
        self.db_path = db_path
        self.db_path.parent.mkdir(parents=True, exist_ok=True)
        self._dirty_lock = threading.Lock()
        self._dirty = True
        self._init_db()
        self.prune_old()

    def _mark_dirty(self) -> None:
        with self._dirty_lock:
            self._dirty = True

    def consume_dirty(self) -> bool:
        with self._dirty_lock:
            was_dirty = self._dirty
            self._dirty = False
            return was_dirty

    @contextmanager
    def _connect(self):
        conn = sqlite3.connect(self.db_path, timeout=10.0)
        try:
            conn.execute("PRAGMA journal_mode=WAL;")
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
                    updated_at TEXT,
                    print_number TEXT DEFAULT ''
                )
                """
            )
            cols = {row[1] for row in conn.execute("PRAGMA table_info(job_history)").fetchall()}
            if "print_number" not in cols:
                conn.execute("ALTER TABLE job_history ADD COLUMN print_number TEXT DEFAULT ''")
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
        print_number: str = "",
    ) -> None:
        now = datetime.now(timezone.utc).isoformat()
        with self._connect() as conn:
            conn.execute(
                """
                INSERT INTO job_history (job_id, job_uid, print_number, document_name, printer_name, status, spooler_job_id, error_message, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON CONFLICT(job_id) DO UPDATE SET
                    print_number = CASE WHEN excluded.print_number != '' THEN excluded.print_number ELSE job_history.print_number END,
                    status = excluded.status,
                    spooler_job_id = excluded.spooler_job_id,
                    error_message = excluded.error_message,
                    updated_at = excluded.updated_at
                """,
                (job_id, job_uid, print_number, document_name, printer_name, status, spooler_job_id, error_message, now),
            )
            conn.commit()
        self._mark_dirty()

    def mark_queued(self, job_id: int) -> None:
        now = datetime.now(timezone.utc).isoformat()
        with self._connect() as conn:
            conn.execute(
                "UPDATE job_history SET status = ?, error_message = '', updated_at = ? WHERE job_id = ?",
                ("QUEUED", now, int(job_id)),
            )
            conn.commit()
        self._mark_dirty()

    def list_recent(self, limit: int = 500, today_only: bool = True) -> list[dict]:
        with self._connect() as conn:
            conn.row_factory = sqlite3.Row
            rows = conn.execute(
                "SELECT * FROM job_history ORDER BY updated_at DESC LIMIT ?", (limit,)
            ).fetchall()
        items = [dict(r) for r in rows]
        if not today_only:
            return items
        local_today = datetime.now().astimezone().date()
        todays_items: list[dict] = []
        for item in items:
            raw_ts = str(item.get("updated_at") or "").strip()
            if not raw_ts:
                continue
            try:
                parsed = datetime.fromisoformat(raw_ts.replace("Z", "+00:00"))
                if parsed.tzinfo is None:
                    parsed = parsed.replace(tzinfo=timezone.utc)
                if parsed.astimezone().date() == local_today:
                    todays_items.append(item)
            except ValueError:
                continue
        return todays_items

    def prune_old(self, keep_days: int = 7) -> int:
        cutoff = (datetime.now(timezone.utc) - timedelta(days=max(1, keep_days))).isoformat()
        with self._connect() as conn:
            cur = conn.execute("DELETE FROM job_history WHERE updated_at < ?", (cutoff,))
            conn.commit()
            removed = int(cur.rowcount or 0)
        if removed > 0:
            self._mark_dirty()
        return removed
