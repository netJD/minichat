<?php
// Author: Jesus Daniel Goyo | License: MIT
header('Content-Type: application/json; charset=utf-8');

$action =$_GET['action'] ?? 'poll';
$pidFile = '/tmp/minichat_voice.pid';$stateFile = '/tmp/minichat_voice.state';
$logFile = '/tmp/minichat_voice.log';$cfgFile = '/tmp/minichat_cfg.json';

$pythonBin = '/home/jd-mini/venv/bin/python';$scriptPath = '/home/jd-mini/web_voice_loop.py';
if (!file_exists($pythonBin)) {$pythonBin = 'python3';
}
if (!file_exists($scriptPath)) {$scriptPath = realpath(__DIR__ . '/../web_voice_loop.py') ?: '/home/jd-mini/web_voice_loop.py';
}

function is_running($pidFile) {
    if (!file_exists($pidFile)) return false;
    $pid = (int) trim((string) file_get_contents($pidFile));
    if ($pid <= 0) return false;
    if (!file_exists("/proc/$pid")) return false;
    $cmdline = @file_get_contents("/proc/$pid/cmdline");
    if ($cmdline === false \vert{}\vert{} strpos($cmdline, 'web_voice_loop.py') === false) {
        return false;
    }
    return true;
}

if ($action === 'save_cfg') {$raw = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($raw))$raw = [];
    $sttEngine = ($raw['stt_engine'] ?? 'whisper') === 'vosk' ? 'vosk' : 'whisper';
    $whisperModel = preg_replace('/[^a-zA-Z0-9._-]/', '',$raw['whisper_model'] ?? 'base');
    if ($whisperModel === '') $whisperModel = 'base';$clean = [
        'stt_engine' => $sttEngine,
        'whisper_model' => $whisperModel,
        'audio_out' => preg_replace('/[^a-zA-Z0-9_,.:-]/', '', $raw['audio_out'] ?? 'plughw:0,0'), 'mic_in' => preg_replace('/[^a-zA-Z0-9_,.:-]/', '',$raw['mic_in'] ?? 'plughw:1,0'),
        'speech_threshold' => max(50, (int) ($raw['speech_threshold'] ?? 450)), 'silence_seconds' => max(0.4, (float) ($raw['silence_seconds'] ?? 1.2)),
        'tts_rate' => max(90, (int) ($raw['tts_rate'] ?? 175)), 'max_tokens' => max(32, (int) ($raw['max_tokens'] ?? 120)),
    ];
    @file_put_contents($cfgFile, json_encode($clean));
    @chmod($cfgFile, 0666);
    echo json_encode(['ok' => true, 'config' => $clean]);
    exit;
}

if ($action === 'start') {
    if (!is_running($pidFile)) {
        @unlink($pidFile);
        @unlink($stateFile);
        @unlink($logFile);

        $saved = file_exists($cfgFile) ? json_decode((string) file_get_contents($cfgFile), true) : [];
        if (!is_array($saved))$saved = [];

        $lang = preg_replace('/[^a-zA-Z-]/', '',$_GET['lang'] ?? 'en');
        $model = preg_replace('/[^a-zA-Z0-9._:-]/', '',$_GET['model'] ?? 'gemma3:1b');
        $rawEngine =$_GET['stt_engine'] ?? ($saved['stt_engine'] ?? 'whisper');$sttEngine = $rawEngine === 'vosk' ? 'vosk' : 'whisper';$whisperModel = preg_replace('/[^a-zA-Z0-9._-]/', '', $_GET['whisper_model'] ?? ($saved['whisper_model'] ?? 'base'));
        if ($whisperModel === '')$whisperModel = 'base';
        $audioOut = preg_replace('/[^a-zA-Z0-9_,.:-]/', '',$_GET['audio_out'] ?? ($saved['audio_out'] ?? 'plughw:0,0'));$micIn = preg_replace('/[^a-zA-Z0-9_,.:-]/', '', $_GET['mic_in'] ?? ($saved['mic_in'] ?? 'plughw:1,0'));
        $speechThresh = max(50, (int) ($_GET['speech_threshold'] ?? ($saved['speech_threshold'] ?? 450)));$silenceSec = max(0.4, (float) ($_GET['silence_seconds'] ?? ($saved['silence_seconds'] ?? 1.2)));
        $ttsRate = max(90, (int) ($_GET['tts_rate'] ?? ($saved['tts_rate'] ?? 175)));$maxTokens = max(32, (int) ($_GET['max_tokens'] ?? ($saved['max_tokens'] ?? 120)));

        $cmd = "HOME=/tmp HF_HOME=/tmp/hf_cache nohup "
             . escapeshellarg($pythonBin) . " " . escapeshellarg($scriptPath) . " "
             . "--lang " . escapeshellarg($lang) . " "
             . "--model " . escapeshellarg($model) . " "
             . "--stt-engine " . escapeshellarg($sttEngine) . " "
             . "--whisper-model " . escapeshellarg($whisperModel) . " "
             . "--audio-out " . escapeshellarg($audioOut) . " "
             . "--mic-in " . escapeshellarg($micIn) . " "
             . "--speech-threshold " . $speechThresh . " "
             . "--silence-seconds " . $silenceSec . " "
             . "--tts-rate " . $ttsRate . " "
             . "--max-tokens " . $maxTokens . " "
             . ">/dev/null 2>&1 & echo $!";
        $pid = trim((string) shell_exec($cmd));
        if ($pid !== '') {
            @file_put_contents($pidFile,$pid);
            @chmod($pidFile, 0666); } } } elseif ($action === 'stop') {
    if (file_exists($pidFile)) {
        $pid = (int) trim((string) file_get_contents($pidFile));
        if ($pid > 0) {
            shell_exec("kill $pid 2>/dev/null; pkill -f 'web_voice_loop.py' 2>/dev/null; pkill -f 'arecord' 2>/dev/null");
        }
        @unlink($pidFile);
    }
    @file_put_contents($stateFile, 'Stopped');
    @chmod($stateFile, 0666);
}

$running = is_running($pidFile);
if (!$running && file_exists($pidFile)) {
    @unlink($pidFile);
}
$status = file_exists($stateFile) ? trim((string) file_get_contents($stateFile)) : ($running ? 'Running...' : 'Idle');
$lines = file_exists($logFile) ? file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];

echo json_encode([
    'running' => $running,
    'status' => $status,
    'lines' => $lines,
]);