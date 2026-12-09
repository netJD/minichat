# Author: Jesus Daniel Goyo | License: MIT
import sys
import os
import argparse

DEFAULT_VENV_PYTHON = "/home/jd-mini/venv/bin/python"
if os.path.exists(DEFAULT_VENV_PYTHON) and os.path.abspath(sys.executable) != os.path.abspath(DEFAULT_VENV_PYTHON):
    os.execv(DEFAULT_VENV_PYTHON, [DEFAULT_VENV_PYTHON, os.path.abspath(__file__)] + sys.argv[1:])

import collections
import json
import math
import shutil
import struct
import subprocess
import tempfile
import urllib.error
import urllib.request
import wave
from vosk import KaldiRecognizer, Model, SetLogLevel

SetLogLevel(-1)

DEVICE = "plughw:1,0"
AUDIO_OUT = "plughw:0,0"
RATE = 16000
CHANNELS = 1
SAMPLE_WIDTH = 2
CHUNK_MS = 100
CHUNK_SAMPLES = int(RATE * CHUNK_MS / 1000)
CHUNK_BYTES = CHUNK_SAMPLES * SAMPLE_WIDTH

SPEECH_THRESHOLD = 450
SILENCE_SECONDS = 1.2
PRE_ROLL_SECONDS = 0.4
MAX_UTTERANCE_SECONDS = 30

OLLAMA_URL = "http://127.0.0.1:11434/api/chat"
STATE_FILE = "/tmp/minichat_voice.state"
LOG_FILE = "/tmp/minichat_voice.log"


def set_state(status: str) -> None:
    with open(STATE_FILE, "w", encoding="utf-8") as f:
        f.write(status)


def log_line(line: str) -> None:
    with open(LOG_FILE, "a", encoding="utf-8") as f:
        f.write(line + "\n")


def rms_16le(pcm_bytes: bytes) -> float:
    count = len(pcm_bytes) // 2
    if count == 0:
        return 0.0
    samples = struct.unpack(f"<{count}h", pcm_bytes[: count * 2])
    return math.sqrt(sum(s * s for s in samples) / count)


def listen_until_pause(
    device: str = DEVICE,
    speech_threshold: float = SPEECH_THRESHOLD,
    silence_seconds: float = SILENCE_SECONDS,
) -> bytes:
    proc = subprocess.Popen(
        ["arecord", "-D", device, "-f", "S16_LE", "-r", str(RATE), "-c", str(CHANNELS), "-t", "raw"],
        stdout=subprocess.PIPE,
        stderr=subprocess.DEVNULL,
    )
    pre_roll = collections.deque(maxlen=max(1, int(PRE_ROLL_SECONDS * 1000 / CHUNK_MS)))
    voiced_chunks = []
    speaking = False
    silent_chunks = 0
    needed_silent = max(1, int(silence_seconds * 1000 / CHUNK_MS))
    max_chunks = int(MAX_UTTERANCE_SECONDS * 1000 / CHUNK_MS)
    total_chunks = 0

    try:
        while total_chunks < max_chunks:
            raw = proc.stdout.read(CHUNK_BYTES)
            if not raw or len(raw) < CHUNK_BYTES:
                break
            total_chunks += 1
            level = rms_16le(raw)

            if not speaking:
                pre_roll.append(raw)
                if level >= speech_threshold:
                    speaking = True
                    silent_chunks = 0
                    voiced_chunks.extend(pre_roll)
                    pre_roll.clear()
                    set_state("Speaking...")
            else:
                voiced_chunks.append(raw)
                if level < speech_threshold:
                    silent_chunks += 1
                    if silent_chunks >= needed_silent:
                        break
                else:
                    silent_chunks = 0
    finally:
        proc.terminate()
        try:
            proc.wait(timeout=1)
        except subprocess.TimeoutExpired:
            proc.kill()

    return b"".join(voiced_chunks)


def vosk_pcm_to_text(recognizer: KaldiRecognizer, pcm: bytes) -> str:
    recognizer.Reset()
    for i in range(0, len(pcm), 4000):
        recognizer.AcceptWaveform(pcm[i : i + 4000])
    result = json.loads(recognizer.FinalResult())
    return result.get("text", "").strip()


def whisper_pcm_to_text(whisper_model, pcm: bytes, lang_code: str) -> str:
    wav_path = None
    try:
        with tempfile.NamedTemporaryFile(suffix=".wav", delete=False) as tf:
            wav_path = tf.name
        with wave.open(wav_path, "wb") as wf:
            wf.setnchannels(CHANNELS)
            wf.setsampwidth(SAMPLE_WIDTH)
            wf.setframerate(RATE)
            wf.writeframes(pcm)
        segments, _ = whisper_model.transcribe(
            wav_path,
            language=lang_code,
            beam_size=1,
            vad_filter=True,
        )
        return " ".join(seg.text.strip() for seg in segments if seg.text.strip()).strip()
    finally:
        if wav_path and os.path.exists(wav_path):
            try:
                os.remove(wav_path)
            except OSError:
                pass


def speak(text: str, audio_out: str = AUDIO_OUT, rate: int = 175) -> None:
    if not text:
        return
    tts_cmd = shutil.which("espeak-ng") or shutil.which("espeak")
    if not tts_cmd:
        return
    wav_path = None
    try:
        with tempfile.NamedTemporaryFile(suffix=".wav", delete=False) as tf:
            wav_path = tf.name
        subprocess.run(
            [tts_cmd, "-s", str(rate), "-w", wav_path, text],
            check=True,
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
        )
        subprocess.run(
            ["aplay", "-D", audio_out, "-q", wav_path],
            check=True,
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
        )
    except Exception:
        pass
    finally:
        if wav_path and os.path.exists(wav_path):
            try:
                os.remove(wav_path)
            except OSError:
                pass


def ask_ollama(
    model_name: str,
    system_prompt: str,
    history: list[dict],
    user_text: str,
    max_tokens: int = 120,
) -> str:
    messages = [{"role": "system", "content": system_prompt}] + history[-6:] + [
        {"role": "user", "content": user_text}
    ]
    payload = {
        "model": model_name,
        "messages": messages,
        "stream": False,
        "options": {
            "num_ctx": 2048,
            "num_predict": max_tokens,
            "temperature": 0.7,
        },
    }
    req = urllib.request.Request(
        OLLAMA_URL,
        data=json.dumps(payload).encode("utf-8"),
        headers={"Content-Type": "application/json"},
        method="POST",
    )
    with urllib.request.urlopen(req, timeout=60) as resp:
        data = json.loads(resp.read().decode("utf-8"))
    return data.get("message", {}).get("content", "").strip()


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--lang", default="en")
    parser.add_argument("--model", default="gemma3:1b")
    parser.add_argument("--stt-engine", choices=["whisper", "vosk"], default="whisper")
    parser.add_argument("--whisper-model", default="base")
    parser.add_argument("--audio-out", default=AUDIO_OUT)
    parser.add_argument("--mic-in", default=DEVICE)
    parser.add_argument("--speech-threshold", type=float, default=SPEECH_THRESHOLD)
    parser.add_argument("--silence-seconds", type=float, default=SILENCE_SECONDS)
    parser.add_argument("--tts-rate", type=int, default=175)
    parser.add_argument("--max-tokens", type=int, default=120)
    args = parser.parse_args()

    is_es = args.lang.lower().startswith("es")
    lang_code = "es" if is_es else "en"
    if args.model.strip().lower().startswith("jarvis"):
        system_prompt = (
            "Tu nombre es Jarvis. Eres un asistente eficiente centrado en automatización y tareas del sistema. "
            "Responde en español corto y natural, sin markdown ni emojis."
            if is_es
            else "Your name is Jarvis, an efficient voice assistant focused on automation and system tasks. "
            "Always answer that your name is Jarvis when asked. Reply in short, natural spoken sentences without markdown or emojis."
        )
    else:
        system_prompt = (
            "Eres un asistente de voz útil y breve. Responde en español natural y corto, sin markdown ni emojis."
            if is_es
            else "You are a helpful, concise offline voice assistant. Reply in short, natural spoken sentences without markdown, bullet points, or emojis."
        )

    recognizer = None
    whisper_model = None

    if args.stt_engine == "whisper":
        set_state(f"Loading Whisper ({args.whisper_model})...")
        from faster_whisper import WhisperModel

        whisper_model = WhisperModel(args.whisper_model, device="cpu", compute_type="int8")
    else:
        vosk_path = (
            "/home/jd-mini/models/vosk-model-small-es-0.42"
            if is_es
            else "/home/jd-mini/models/vosk-model-small-en-gb-0.15"
        )
        if not os.path.isdir(vosk_path):
            set_state(f"Model missing: {vosk_path}")
            raise FileNotFoundError(f"Vosk model not found at {vosk_path}")
        vosk_model = Model(vosk_path)
        recognizer = KaldiRecognizer(vosk_model, RATE)

    history: list[dict] = []

    open(LOG_FILE, "w", encoding="utf-8").close()
    set_state("Waiting for speech...")

    while True:
        try:
            set_state("Waiting for speech...")
            pcm = listen_until_pause(
                device=args.mic_in,
                speech_threshold=args.speech_threshold,
                silence_seconds=args.silence_seconds,
            )
            if not pcm:
                continue

            set_state("Transcribing...")
            if args.stt_engine == "whisper" and whisper_model is not None:
                user_text = whisper_pcm_to_text(whisper_model, pcm, lang_code)
            elif recognizer is not None:
                user_text = vosk_pcm_to_text(recognizer, pcm)
            else:
                user_text = ""

            if not user_text:
                continue

            log_line(f"You: {user_text}")

            if user_text.strip().lower() in ["exit", "quit", "stop", "salir"]:
                reply = "Adiós." if is_es else "Goodbye."
                log_line(f"AI: {reply}")
                set_state("Speaking...")
                speak(reply, audio_out=args.audio_out, rate=args.tts_rate)
                break

            set_state("Thinking...")
            reply = ask_ollama(args.model, system_prompt, history, user_text, max_tokens=args.max_tokens)
            if not reply:
                reply = "No he recibido respuesta." if is_es else "I did not get a response back."

            log_line(f"AI: {reply}")
            history.append({"role": "user", "content": user_text})
            history.append({"role": "assistant", "content": reply})
            set_state("Speaking...")
            speak(reply, audio_out=args.audio_out, rate=args.tts_rate)

        except urllib.error.URLError as e:
            set_state(f"Ollama error: {e}")
        except KeyboardInterrupt:
            break

    set_state("Stopped")


if __name__ == "__main__":
    main()