# MiniChat

A lightweight, 100% offline 2-way voice and text chat assistant built for older or modest Linux hardware (tested on a Mid-2011 Mac mini running Linux with CPU-only inference). It combines a browser control panel (Apache + PHP) with a Python voice loop, Ollama for local LLMs, `faster-whisper` (`int8`) or Vosk for Speech-to-Text (STT), and `espeak-ng` / `espeak` for Text-to-Speech (TTS).

Created by **Jesus Daniel Goyo**.

## Features

* **Two-way voice loop (`web_voice_loop.py`):** Captures microphone input via ALSA (`arecord`), detects speech vs. silence using RMS energy thresholds and silence timeouts, transcribes speech, queries Ollama, and speaks responses back via `aplay`.
* **Configurable STT engines & models:** Switch between `faster-whisper` (`base` default, `small` option) and `vosk` (instant fallback) in the UI config panel or CLI arguments.
* **Custom Ollama model support:** Select any installed Ollama model (such as `gemma3:1b`, `llama3.2:3b`, or custom Modelfile personas) and tune token limits and speech rate.
* **Simple web dashboard (`web/index.php` + `web/voice_proc.php`):** Start/stop voice chat, monitor live state (`Waiting for speech...`, `Transcribing...`, `Thinking...`, `Speaking...`), and send text prompts with streaming responses.

## CPU Benchmarks (`int8`, ~4s Test Clip)

Measured on a CPU-only Mid-2011 Mac mini using `faster-whisper` with `compute_type="int8"` and `beam_size=1`:

| Model | Approximate Speed | Notes |
| :--- | :--- | :--- |
| `base` | `~1.72s` | Default fast option for snappy back-and-forth voice chat |
| `small` | `~5.65s - 6.27s` | Higher accuracy option selectable in Config |
| `medium` | `~18.0s - 18.7s` | Slower on older CPU hardware |
| `large-v3` | `~36.49s` | High accuracy, too slow for live voice loops on modest CPUs |

## Repository Structure

* `LICENSE` — MIT License.
* `.gitignore` — Ignored build, virtual environment, and runtime temporary files.
* `README.md` — Setup guide, architecture overview, and benchmark notes.
* `web_voice_loop.py` — Main Python voice assistant loop (RMS silence detection, `faster-whisper` / Vosk STT, Ollama client, `espeak-ng` TTS).
* `web/index.php` — Browser UI, configuration panel, and streaming text chat client.
* `web/voice_proc.php` — PHP backend to start/stop the background Python loop, poll status/logs, and persist config (`/tmp/minichat_cfg.json`).

## Installation & Setup

### 1. Clone the repository
```bash
git clone [https://github.com/](https://github.com/)<your-username>/minichat.git
cd minichat
```

### 2. Install system packages (Ubuntu / Debian / Linux Mint)
```bash
sudo apt update
sudo apt install -y apache2 php libapache2-mod-php alsa-utils espeak-ng python3-venv
```

### 3. Set up the Python virtual environment
By default, `web_voice_loop.py` looks for `/home/jd-mini/venv/bin/python` and falls back to the current Python interpreter if that path does not exist:
```bash
python3 -m venv ~/.venvs/minichat
~/.venvs/minichat/bin/pip install --upgrade pip
~/.venvs/minichat/bin/pip install faster-whisper vosk
```

### 4. Install and start Ollama
Install Ollama, start the service (`http://127.0.0.1:11434`), and pull a model:
```bash
ollama pull gemma3:1b
# Optional alternative:
ollama pull llama3.2:3b
```

### 5. Deploy the web UI to Apache
```bash
sudo mkdir -p /var/www/html/minichat
sudo cp web/index.php web/voice_proc.php /var/www/html/minichat/
sudo chown -R www-data:www-data /var/www/html/minichat
sudo systemctl restart apache2
```

### 6. Check your audio devices & configure paths
List your ALSA capture and playback devices:
```bash
arecord -l
aplay -l
```
Update `voice_proc.php` if your `web_voice_loop.py` or virtual environment is in a different directory, and set your preferred input/output devices (such as `plughw:1,0` and `plughw:0,0`) in the **Config** panel inside the web UI.

## Usage

1. Open `http://<server-ip>/minichat/` (or `http://127.0.0.1/minichat/`) in your browser.
2. Choose your Ollama model and language (`en` or `es`).
3. Optionally open **Config** to switch between `faster-whisper` (`base` or `small`) and `vosk`, adjust speech/silence thresholds, or set ALSA audio devices, then click **Save Config**.
4. Click **Voice Chat** to start hands-free voice turns, or type into the message box at the bottom for text chat.

## Author

Created by **Jesus Daniel Goyo**.