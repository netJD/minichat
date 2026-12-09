<?php // Author: Jesus Daniel Goyo | License: MIT ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>MiniChat</title>
  <style>
    body { font-family: system-ui, sans-serif; background: #111; color: #eee; max-width: 780px; margin: 24px auto; padding: 0 16px; }
    .bar { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 12px; }
    select, button, input { padding: 8px 12px; border-radius: 6px; border: 1px solid #333; background: #1e1e1e; color: #fff; }
    button { cursor: pointer; background: #2563eb; border: none; }
    button.active { background: #dc2626; }
    button.secondary { background: #374151; }
    label.inline-check { display: inline-flex; align-items: center; gap: 6px; font-size: 0.85rem; color: #d1d5db; cursor: pointer; }
    #status { font-size: 0.9rem; color: #fbbf24; }
    #configPanel { display: none; border: 1px solid #2a2a2a; border-radius: 8px; padding: 14px; background: #171717; margin-bottom: 12px; }
    #configPanel.open { display: block; }
    .cfg-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; margin-bottom: 12px; }
    .cfg-field { display: flex; flex-direction: column; gap: 4px; }
    .cfg-field label { font-size: 0.8rem; color: #9ca3af; }
    .cfg-row { display: flex; gap: 6px; }
    .cfg-row input { flex: 1; min-width: 0; }
    #chat { border: 1px solid #2a2a2a; border-radius: 8px; padding: 12px; height: 380px; overflow-y: auto; background: #171717; margin-bottom: 12px; }
    .msg { margin: 8px 0; line-height: 1.45; white-space: pre-wrap; }
    .you { color: #93c5fd; }
    .ai { color: #86efac; }
    .footer { font-size: 0.8rem; color: #9ca3af; margin-top: 8px; }
  </style>
</head>
<body>
  <h2>MiniChat</h2>
  <div class="bar">
    <select id="modelSelect"></select>
    <select id="langSelect">
      <option value="en">English (UK)</option>
      <option value="es">Español (ES)</option>
    </select>
    <button id="voiceChatBtn" type="button">Voice Chat</button>
    <button id="configBtn" type="button" class="secondary">Config</button>
    <button id="clearBtn" type="button" class="secondary">Clear</button>
    <label class="inline-check" title="Automatically continue if a response stops early">
      <input id="autoContinueCheck" type="checkbox" checked />
      Auto-Continue
    </label>
    <span id="status">Idle</span>
  </div>

  <div id="configPanel">
    <div class="cfg-grid">
      <div class="cfg-field">
        <label for="sttEngineSelect">Speech-to-Text Engine</label>
        <select id="sttEngineSelect">
          <option value="whisper">Faster Whisper (Default)</option>
          <option value="vosk">Vosk Small (Instant)</option>
        </select>
      </div>

      <div class="cfg-field">
        <label for="whisperModelSelect">Whisper Model (Speed vs Accuracy)</label>
        <select id="whisperModelSelect">
          <option value="base">base (~1.7s - Fastest)</option>
          <option value="small">small (~5.7s - Higher accuracy)</option>
        </select>
      </div>

      <div class="cfg-field">
        <label for="audioOutInput">Audio Output (Speakers / HDMI / Headset)</label>
        <div class="cfg-row">
          <input id="audioOutInput" type="text" placeholder="plughw:0,0" />
          <select id="audioOutPreset" title="Quick output presets">
            <option value="">Preset...</option>
            <option value="plughw:0,0">plughw:0,0 (Analog Speakers)</option>
            <option value="plughw:0,3">plughw:0,3 (HDMI 0 Monitor)</option>
            <option value="plughw:1,0">plughw:1,0 (USB Headset)</option>
          </select>
        </div>
      </div>

      <div class="cfg-field">
        <label for="micInInput">Microphone Input Device</label>
        <div class="cfg-row">
          <input id="micInInput" type="text" placeholder="plughw:1,0" />
          <select id="micInPreset" title="Quick mic presets">
            <option value="">Preset...</option>
            <option value="plughw:1,0">plughw:1,0 (USB Headset Mic)</option>
            <option value="plughw:0,0">plughw:0,0 (Analog Input)</option>
          </select>
        </div>
      </div>

      <div class="cfg-field">
        <label for="speechThreshInput">Speech Threshold (RMS)</label>
        <input id="speechThreshInput" type="number" min="50" max="5000" step="25" />
      </div>

      <div class="cfg-field">
        <label for="silenceSecInput">Silence Pause (seconds)</label>
        <input id="silenceSecInput" type="number" min="0.4" max="5.0" step="0.1" />
      </div>

      <div class="cfg-field">
        <label for="ttsRateInput">Speech Rate (words/min)</label>
        <input id="ttsRateInput" type="number" min="90" max="320" step="5" />
      </div>

      <div class="cfg-field">
        <label for="maxTokensInput">Max Reply Tokens (num_predict)</label>
        <input id="maxTokensInput" type="number" min="32" max="16384" step="16" />
      </div>
    </div>

    <div class="bar" style="margin-bottom:0;">
      <button id="saveCfgBtn" type="button">Save Config</button>
      <button id="resetCfgBtn" type="button" class="secondary">Reset Defaults</button>
      <span id="cfgNote" style="font-size:0.85rem; color:#86efac;"></span>
    </div>
  </div>

  <div id="chat"></div>
  <form id="chatForm" class="bar">
    <input id="promptInput" type="text" placeholder="Type a message to MiniChat..." style="flex:1" />
    <button id="sendBtn" type="submit">Send</button>
  </form>
  <div class="footer">MiniChat by Jesus Daniel Goyo</div>

  <script>
    const CFG_KEY = "minichat_config_v1";
    const HISTORY_KEY = "minichat_history_v1";
    const MAX_AUTO_CONTINUES = 12;
    const OLLAMA_BASE = "http://" + (window.location.hostname || "127.0.0.1") + ":11434";

    const DEFAULT_CFG = {
      stt_engine: "whisper",
      whisper_model: "base",
      audio_out: "plughw:0,0",
      mic_in: "plughw:1,0",
      speech_threshold: 450,
      silence_seconds: 1.2,
      tts_rate: 175,
      max_tokens: 120
    };

    const modelSelect = document.getElementById("modelSelect");
    const langSelect = document.getElementById("langSelect");
    const chatEl = document.getElementById("chat");
    const formEl = document.getElementById("chatForm");
    const inputEl = document.getElementById("promptInput");
    const sendBtn = document.getElementById("sendBtn");
    const voiceChatBtn = document.getElementById("voiceChatBtn");
    const configBtn = document.getElementById("configBtn");
    const configPanel = document.getElementById("configPanel");
    const clearBtn = document.getElementById("clearBtn");
    const autoContinueCheck = document.getElementById("autoContinueCheck");
    const statusEl = document.getElementById("status");

    const sttEngineSelect = document.getElementById("sttEngineSelect");
    const whisperModelSelect = document.getElementById("whisperModelSelect");
    const audioOutInput = document.getElementById("audioOutInput");
    const audioOutPreset = document.getElementById("audioOutPreset");
    const micInInput = document.getElementById("micInInput");
    const micInPreset = document.getElementById("micInPreset");
    const speechThreshInput = document.getElementById("speechThreshInput");
    const silenceSecInput = document.getElementById("silenceSecInput");
    const ttsRateInput = document.getElementById("ttsRateInput");
    const maxTokensInput = document.getElementById("maxTokensInput");
    const saveCfgBtn = document.getElementById("saveCfgBtn");
    const resetCfgBtn = document.getElementById("resetCfgBtn");
    const cfgNoteEl = document.getElementById("cfgNote");

    function loadHistory() {
      try {
        const parsed = JSON.parse(localStorage.getItem(HISTORY_KEY) || "[]");
        return Array.isArray(parsed) ? parsed : [];
      } catch {
        return [];
      }
    }

    function saveHistory(items) {
      try {
        localStorage.setItem(HISTORY_KEY, JSON.stringify(items));
      } catch {}
    }

    let history = loadHistory();
    let pollTimer = null;
    let renderedCount = 0;
    let voiceActive = false;

    function loadConfig() {
      try {
        const saved = JSON.parse(localStorage.getItem(CFG_KEY) || "{}");
        return { ...DEFAULT_CFG, ...saved };
      } catch {
        return { ...DEFAULT_CFG };
      }
    }

    let cfg = loadConfig();

    function applyConfigToInputs(c) {
      sttEngineSelect.value = c.stt_engine === "vosk" ? "vosk" : "whisper";
      whisperModelSelect.value = c.whisper_model || "base";
      audioOutInput.value = c.audio_out;
      micInInput.value = c.mic_in;
      speechThreshInput.value = c.speech_threshold;
      silenceSecInput.value = c.silence_seconds;
      ttsRateInput.value = c.tts_rate;
      maxTokensInput.value = c.max_tokens;
    }

    function readConfigFromInputs() {
      return {
        stt_engine: sttEngineSelect.value === "vosk" ? "vosk" : "whisper",
        whisper_model: whisperModelSelect.value || "base",
        audio_out: (audioOutInput.value || DEFAULT_CFG.audio_out).trim(),
        mic_in: (micInInput.value || DEFAULT_CFG.mic_in).trim(),
        speech_threshold: Math.max(50, Number(speechThreshInput.value) || DEFAULT_CFG.speech_threshold),
        silence_seconds: Math.max(0.4, Number(silenceSecInput.value) || DEFAULT_CFG.silence_seconds),
        tts_rate: Math.max(90, Number(ttsRateInput.value) || DEFAULT_CFG.tts_rate),
        max_tokens: Math.max(32, Number(maxTokensInput.value) || DEFAULT_CFG.max_tokens)
      };
    }

    async function persistConfig(c) {
      try {
        localStorage.setItem(CFG_KEY, JSON.stringify(c));
      } catch {}
      try {
        await fetch("voice_proc.php?action=save_cfg", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify(c)
        });
      } catch {}
    }

    applyConfigToInputs(cfg);

    audioOutPreset.addEventListener("change", () => {
      if (audioOutPreset.value) {
        audioOutInput.value = audioOutPreset.value;
        audioOutPreset.value = "";
      }
    });

    micInPreset.addEventListener("change", () => {
      if (micInPreset.value) {
        micInInput.value = micInPreset.value;
        micInPreset.value = "";
      }
    });

    configBtn.addEventListener("click", () => {
      configPanel.classList.toggle("open");
      cfgNoteEl.textContent = "";
    });

    saveCfgBtn.addEventListener("click", async () => {
      cfg = readConfigFromInputs();
      applyConfigToInputs(cfg);
      await persistConfig(cfg);
      cfgNoteEl.textContent = "Saved (" + cfg.stt_engine + ":" + cfg.whisper_model + ", max_tokens: " + cfg.max_tokens + ")";
    });

    resetCfgBtn.addEventListener("click", async () => {
      cfg = { ...DEFAULT_CFG };
      applyConfigToInputs(cfg);
      await persistConfig(cfg);
      cfgNoteEl.textContent = "Reset to defaults";
    });

    function addLine(raw) {
      const div = document.createElement("div");
      if (raw.startsWith("You:")) {
        div.className = "msg you";
      } else if (raw.startsWith("AI:")) {
        div.className = "msg ai";
      } else {
        div.className = "msg";
      }
      div.textContent = raw;
      chatEl.appendChild(div);
      chatEl.scrollTop = chatEl.scrollHeight;
      return div;
    }

    function renderSavedHistory() {
      chatEl.innerHTML = "";
      history.forEach(item => {
        if (item.role === "user") {
          addLine("You: " + item.content);
        } else if (item.role === "assistant") {
          addLine("AI: " + item.content);
        }
      });
    }

    async function loadModels() {
      try {
        const res = await fetch(OLLAMA_BASE + "/api/tags");
        const data = await res.json();
        modelSelect.innerHTML = "";
        (data.models || []).forEach(m => {
          const opt = document.createElement("option");
          opt.value = m.name;
          opt.textContent = m.name;
          modelSelect.appendChild(opt);
        });
      } catch (e) {
        const fallback = document.createElement("option");
        fallback.value = "gemma3:1b";
        fallback.textContent = "gemma3:1b";
        modelSelect.appendChild(fallback);
      }
    }

    async function pollVoice() {
      try {
        const res = await fetch("voice_proc.php?action=poll&t=" + Date.now());
        const data = await res.json();
        statusEl.textContent = data.status || (data.running ? "Running..." : "Idle");

        const lines = data.lines || [];
        if (lines.length < renderedCount) {
          chatEl.innerHTML = "";
          renderedCount = 0;
        }
        for (let i = renderedCount; i < lines.length; i++) {
          addLine(lines[i]);
        }
        renderedCount = lines.length;

        if (!data.running && voiceActive) {
          stopVoiceUI(data.status || "Stopped");
        }
      } catch (e) {
        statusEl.textContent = "Poll error";
      }
    }

    function stopVoiceUI(label = "Idle") {
      voiceActive = false;
      voiceChatBtn.textContent = "Voice Chat";
      voiceChatBtn.classList.remove("active");
      statusEl.textContent = label;
      if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
      }
    }

    voiceChatBtn.addEventListener("click", async () => {
      if (!voiceActive) {
        cfg = readConfigFromInputs();
        await persistConfig(cfg);
        voiceActive = true;
        renderedCount = 0;
        chatEl.innerHTML = "";
        voiceChatBtn.textContent = "Stop Voice";
        voiceChatBtn.classList.add("active");
        statusEl.textContent = "Starting...";

        const params = new URLSearchParams({
          action: "start",
          lang: langSelect.value,
          model: modelSelect.value || "gemma3:1b",
          stt_engine: cfg.stt_engine,
          whisper_model: cfg.whisper_model,
          audio_out: cfg.audio_out,
          mic_in: cfg.mic_in,
          speech_threshold: String(cfg.speech_threshold),
          silence_seconds: String(cfg.silence_seconds),
          tts_rate: String(cfg.tts_rate),
          max_tokens: String(cfg.max_tokens)
        });
        await fetch("voice_proc.php?" + params.toString());
        await pollVoice();
        pollTimer = setInterval(pollVoice, 700);
      } else {
        await fetch("voice_proc.php?action=stop");
        stopVoiceUI("Idle");
      }
    });

    clearBtn.addEventListener("click", () => {
      history = [];
      saveHistory(history);
      renderedCount = 0;
      chatEl.innerHTML = "";
      statusEl.textContent = "Idle";
    });

    function cleanContinuationChunk(text, prevText) {
      return text;
      let out = text
        .replace(/^```[a-zA-Z0-9_-]*\r?\n?/, "")
        .replace(/\r?\n?```$/, "");

      const maxOverlap = Math.min(40, prevText.length, out.length);
      for (let len = maxOverlap; len >= 2; len--) {
        if (prevText.slice(-len) === out.slice(0, len)) {
          out = out.slice(len);
          break;
        }
      }
      return out;
    }

    function getCleanTail(text) {
      const slice = text.slice(-80);
      const boundary = Math.max(slice.lastIndexOf(" "), slice.lastIndexOf("\n"));
      return boundary > 10 ? slice.slice(boundary + 1) : slice;
    }

    async function streamOllamaPass(model, messages, aiDiv, fullReplySoFar, isContinuation) {
      let rawChunk = "";
      let displayChunk = "";
      let hitTokenCap = false;
      let streamError = null;

      try {
        const res = await fetch(OLLAMA_BASE + "/api/chat", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({
            model,
            stream: true,
            messages,
            options: { num_predict: Math.max(cfg.max_tokens, 4096), num_ctx: 8192 }
          })
        });

        if (!res.ok || !res.body) {
          throw new Error("HTTP " + res.status);
        }

        const reader = res.body.getReader();
        const decoder = new TextDecoder();
        let buf = "";

        while (true) {
          const { value, done } = await reader.read();
          if (done) break;
          buf += decoder.decode(value, { stream: true });
          const parts = buf.split("\n");
          buf = parts.pop() || "";

          for (const p of parts) {
            if (!p.trim()) continue;
            const j = JSON.parse(p);
            if (j.message && j.message.content) {
              rawChunk += j.message.content;
              displayChunk = isContinuation
                ? cleanContinuationChunk(rawChunk, fullReplySoFar)
                : rawChunk;
              aiDiv.textContent = "AI: " + (fullReplySoFar + displayChunk);
              chatEl.scrollTop = chatEl.scrollHeight;
            }
            if (j.done) {
              if (j.done_reason === "length") {
                hitTokenCap = true;
              }
            }
          }
        }
      } catch (err) {
        streamError = err;
      }

      const finalChunk = isContinuation
        ? cleanContinuationChunk(rawChunk, fullReplySoFar)
        : rawChunk;
      return { chunkReply: finalChunk, hitTokenCap, streamError };
    }

    formEl.addEventListener("submit", async e => {
      e.preventDefault();
      const text = inputEl.value.trim();
      if (!text) return;
      inputEl.value = "";
      sendBtn.disabled = true;

      const priorMessages = [...history];
      history.push({ role: "user", content: text });
      saveHistory(history);

      addLine("You: " + text);
      const aiDiv = addLine("AI: ...");
      const model = modelSelect.value || "gemma3:1b";

      let fullReply = "";
      let continuations = 0;
      statusEl.textContent = "Thinking...";

      while (true) {
        const isContinuation = continuations > 0;
        let turnMessages;

        if (!isContinuation) {
          turnMessages = [...priorMessages, { role: "user", content: text }];
        } else {
          turnMessages = [
            ...priorMessages,
            { role: "user", content: text },
            { role: "assistant", content: fullReply }
          ];
          statusEl.textContent = "Continuing (" + continuations + "/" + MAX_AUTO_CONTINUES + ")...";
        }

        const { chunkReply, hitTokenCap, streamError } = await streamOllamaPass(
          model,
          turnMessages,
          aiDiv,
          fullReply,
          isContinuation
        );

        if (chunkReply) {
          fullReply += chunkReply;
        }

        if (!fullReply.trim()) {
          aiDiv.textContent = streamError
            ? "AI: [Connection interrupted: " + streamError.message + "]"
            : "AI: [No response received]";
          break;
        }

        const shouldContinue =
          autoContinueCheck.checked &&
          continuations < MAX_AUTO_CONTINUES &&
          (hitTokenCap || Boolean(streamError)) &&
          Boolean(chunkReply && chunkReply.trim());

        if (!shouldContinue) {
          break;
        }

        continuations++;
      }

      history.push({ role: "assistant", content: fullReply.trim() });
      saveHistory(history);
      statusEl.textContent = "Idle";
      sendBtn.disabled = false;
      inputEl.focus();
    });

    renderSavedHistory();
    loadModels();
  </script>
</body>
</html>
