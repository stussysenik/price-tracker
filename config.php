<?php
// Boring Price Tracker — config. Everything env-driven, zero hardcoded secrets.
session_start();

const __BASE__ = __DIR__;
const STORAGE = __BASE__ . '/storage';

// Composer autoloader (Dompdf). Safe no-op if vendor/ isn't installed yet.
if (is_file(__BASE__ . '/vendor/autoload.php')) {
    require_once __BASE__ . '/vendor/autoload.php';
}

// --- tiny .env loader (no dependency) ---
function env(string $key, $default = null) {
    static $cache = null;
    if ($cache === null) {
        $cache = is_file(__BASE__ . '/.env') ? parse_ini_file(__BASE__ . '/.env') : [];
        foreach ($_ENV as $k => $v) $cache[$k] ??= $v; // real env wins
    }
    return $cache[$key] ?? $_ENV[$key] ?? $default;
}

// --- SQLite (boring, zero-config, file-based) ---
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . STORAGE . '/tracker.db');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON;');
    }
    return $pdo;
}

// --- JSON response helper ---
function json($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

// --- require a logged-in user (passwordless, session-based) ---
function require_user(): array {
    if (empty($_SESSION['user_id'])) json(['error' => 'auth required'], 401);
    $u = db()->prepare('SELECT * FROM users WHERE id = ?');
    $u->execute([$_SESSION['user_id']]);
    $user = $u->fetch(PDO::FETCH_ASSOC);
    if (!$user) json(['error' => 'auth required'], 401);
    return $user;
}

// --- require an active subscriber (or demo mode) ---
function require_sub(array $user): void {
    if (($user['subscription'] ?? '') === 'active') return;
    if (!empty($_SESSION['demo'])) return; // demo bypasses paywall
    json(['error' => 'subscription required'], 402);
}

// --- lightweight HTTP client (curl, no dependency) ---
function http_post(string $url, $body, array $headers = []): array {
    $ch = curl_init($url);
    $headers[] = 'Content-Type: application/json';
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => is_string($body) ? $body : json_encode($body),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $res];
}

function http_get(string $url, array $headers = []): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 60,
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $res];
}
