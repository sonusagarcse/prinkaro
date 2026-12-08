import os
import queue
import re
import subprocess
import sys
import threading
from typing import Optional


class HindiVoiceNotifier:
    """Offline non-blocking Windows Hindi/Hinglish voice alert notifier."""

    def __init__(self) -> None:
        self._queue: queue.Queue[tuple[str, str]] = queue.Queue(maxsize=10)
        self._started = False
        self._lock = threading.Lock()

    def _ensure_worker(self) -> None:
        with self._lock:
            if self._started:
                return
            t = threading.Thread(target=self._run_loop, name="ep-hindi-voice", daemon=True)
            t.start()
            self._started = True

    @staticmethod
    def format_amount_hindi_devanagari(amount: float) -> str:
        rupees = int(round(float(amount or 0)))
        return f"{rupees} रुपये"

    @staticmethod
    def format_print_code_spoken(print_code: str) -> str:
        clean = re.sub(r"[^A-Za-z0-9]", "", str(print_code or ""))
        if not clean:
            return ""
        # Space characters/digits cleanly so TTS reads every character clearly (e.g. P K 4 5 1 2 9 0)
        return " ".join(list(clean))

    @classmethod
    def build_cash_messages(cls, amount: float, print_code: str, extra_count: int = 0) -> tuple[str, str]:
        """Return (hindi_devanagari_text, indian_phonetic_hindi_text)."""
        rupees = int(round(float(amount or 0)))
        spoken_code = cls.format_print_code_spoken(print_code)

        hindi_text = f"नया कैश ऑर्डर आया है। राशि {rupees} रुपये।"
        if spoken_code:
            hindi_text += f" प्रिंट कोड {spoken_code} है।"
        if extra_count > 0:
            hindi_text += f" कुल {extra_count + 1} ऑर्डर पेंडिंग हैं।"

        hinglish_text = f"Naya cash order aaya hai. Amount {rupees} rupees."
        if spoken_code:
            hinglish_text += f" Print code {spoken_code}."
        if extra_count > 0:
            hinglish_text += f" Total {extra_count + 1} cash orders pending."

        return hindi_text, hinglish_text

    def speak_cash_order(self, amount: float, print_code: str, extra_count: int = 0) -> None:
        hindi_text, hinglish_text = self.build_cash_messages(amount, print_code, extra_count)
        self._ensure_worker()
        try:
            self._queue.put_nowait((hindi_text, hinglish_text))
        except queue.Full:
            pass

    @staticmethod
    def _play_chime() -> None:
        if sys.platform == "win32":
            try:
                import winsound
                winsound.MessageBeep(winsound.MB_ICONASTERISK)
            except Exception:
                pass

    @staticmethod
    def _speak_windows_sapi(hindi_text: str, hinglish_text: str) -> None:
        if sys.platform != "win32":
            return

        ps_script = (
            "Add-Type -AssemblyName System.Speech;"
            "$s = New-Object System.Speech.Synthesis.SpeechSynthesizer;"
            "$s.Volume = 100;"
            "$s.Rate = -1;"
            "$voices = $s.GetInstalledVoices() | Where-Object { $_.Enabled };"
            "$hi = $voices | Where-Object { $_.VoiceInfo.Culture.Name -like 'hi*' } | Select-Object -First 1;"
            "if ($hi) {"
            "  $s.SelectVoice($hi.VoiceInfo.Name);"
            "  $s.Speak($env:EP_TTS_HI);"
            "} else {"
            "  $in = $voices | Where-Object { $_.VoiceInfo.Culture.Name -eq 'en-IN' } | Select-Object -First 1;"
            "  if ($in) { $s.SelectVoice($in.VoiceInfo.Name); }"
            "  $s.Speak($env:EP_TTS_EN);"
            "}"
        )

        env = os.environ.copy()
        env["EP_TTS_HI"] = hindi_text
        env["EP_TTS_EN"] = hinglish_text
        try:
            subprocess.run(
                ["powershell", "-NoProfile", "-WindowStyle", "Hidden", "-Command", ps_script],
                env=env,
                capture_output=True,
                timeout=12,
                creationflags=0x08000000,
            )
        except Exception:
            pass

    def _run_loop(self) -> None:
        while True:
            hindi_text, hinglish_text = self._queue.get()
            try:
                self._play_chime()
                self._speak_windows_sapi(hindi_text, hinglish_text)
            except Exception:
                pass
            finally:
                self._queue.task_done()
