<?php
// stream.php — Server-Sent Events live pipeline. Runs scrape→extract→compare→
// report→email for one competitor and streams each stage as it happens.
// This is what makes the system feel alive instead of a dead form.
//
// GET/POST id=<competitor_id>
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib.php';

$user = require_user();
session_write_close(); // release the lock so other requests run during the stream

// ── SSE headers + kill every buffer ────────────────────────────────────
header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-transform');
header('X-Accel-Buffering: no');          // nginx
header('Connection: keep-alive');
@ini_set('zlib.output_compression', '0');
@ini_set('output_buffering', '0');
@ini_set('implicit_flush', '1');
while (ob_get_level() > 0) { ob_end_clean(); }
ob_implicit_flush(1);
// padding for proxies that buffer the first bytes
echo ':' . str_repeat(' ', 2048) . "\n\n";
flush();

function sse(string $event, array $data): void {
    echo "event: $event\n";
    echo "data: " . json_encode($data, JSON_UNESCAPED_SLASHES) . "\n\n";
    flush();
}

// ── load the one competitor ────────────────────────────────────────────
$id = (int)($_REQUEST['id'] ?? 0);
$st = db()->prepare('SELECT * FROM competitors WHERE id = ? AND user_id = ?');
$st->execute([$id, $user['id']]);
$comp = $st->fetch(PDO::FETCH_ASSOC);
if (!$comp) { sse('error', ['msg' => 'competitor not found']); exit; }

ignore_user_abort(true);
set_time_limit(120);
log_event('pipeline_start', ['competitor' => $comp['name']]);
sse('stage', ['step' => 1, 'label' => 'Scraping ' . $comp['name'] . '…']);

// ── 1. scrape ──────────────────────────────────────────────────────────
$html = $_REQUEST['raw_html'] ?? '';          // paste fallback (real sites block scrapers)
if (!$html) $html = scrape_url($comp['url']);
if (!$html && !empty($_SESSION['demo'])) {    // demo mode: inject sample HTML so the live pipeline completes
    $html = demo_html_for($comp['name']);
}
if (!$html) {
    sse('error', ['step' => 1, 'msg' => 'Could not reach ' . $comp['url'] . ' — paste its pricing-page HTML to continue.']);
    log_event('pipeline_fail', ['competitor' => $comp['name'], 'at' => 'scrape']);
    exit;
}
sse('stage', ['step' => 2, 'label' => 'Extracting prices…']);

// ── 2. extract ─────────────────────────────────────────────────────────
$text = html_to_text($html);
$prices = extract_prices($text);
$ins = db()->prepare('INSERT INTO snapshots (competitor_id, prices_json) VALUES (?, ?)');
$ins->execute([$id, json_encode($prices)]);
sse('prices', ['id' => $id, 'prices' => $prices, 'count' => count($prices)]);
sse('stage', ['step' => 3, 'label' => 'Comparing vs last week…']);

// ── 3. build the full comparison (all competitors) ─────────────────────
$all = db()->prepare('SELECT * FROM competitors WHERE user_id = ? ORDER BY sort_order ASC, id ASC');
$all->execute([$user['id']]);
$all = $all->fetchAll(PDO::FETCH_ASSOC);
$rows = [];
$last = db()->prepare('SELECT prices_json FROM snapshots WHERE competitor_id = ? ORDER BY scraped_at DESC LIMIT 1');
$prev = db()->prepare('SELECT prices_json FROM snapshots WHERE competitor_id = ? ORDER BY scraped_at DESC LIMIT 1 OFFSET 1');
foreach ($all as $c) {
    $last->execute([$c['id']]);  $lp = json_decode($last->fetchColumn() ?: '[]', true);
    $prev->execute([$c['id']]);  $pp = json_decode($prev->fetchColumn() ?: '[]', true);
    $rows[] = ['name' => $c['name'], 'url' => $c['url'], 'prices' => $lp, 'prev_prices' => $pp];
}
sse('stage', ['step' => 4, 'label' => 'Building report…']);

// ── 4. report + email ──────────────────────────────────────────────────
$content = build_report($user, $rows);
$isPdf = !str_contains(substr($content, 0, 200), '<html');
$dir = STORAGE . '/reports'; @mkdir($dir, 0755, true);
$path = $dir . "/user{$user['id']}_" . date('Y-m-d_His') . ($isPdf ? '.pdf' : '.html');
file_put_contents($path, $content);
db()->prepare('INSERT INTO reports (user_id, pdf_path) VALUES (?, ?)')->execute([$user['id'], $path]);
$sent = send_report_email($user, $content, $isPdf);
db()->prepare('UPDATE reports SET sent_email = 1 WHERE pdf_path = ?')->execute([$path]);

sse('stage', ['step' => 5, 'label' => $sent ? 'Report emailed ✓' : 'Report saved (email offline)']);
log_event('pipeline_done', ['competitor' => $comp['name'], 'prices' => count($prices), 'emailed' => $sent]);
sse('done', ['download' => '?action=download&path=' . urlencode($path), 'format' => $isPdf ? 'pdf' : 'html']);

// Demo-only: believable pricing-page HTML so the live pipeline completes visually.
function demo_html_for(string $name): string {
    $samples = [
        'SparkleShine Detailing' => '<h1>Pricing</h1><p>Exterior Wash $45</p><p>Full Interior + Exterior $165</p><p>Ceramic Coating $800</p>',
        'AutoGleam Pro' => '<h1>Our Rates</h1><ul><li>Exterior Wash — $39</li><li>Full Interior + Exterior — $149</li><li>Paint Correction — $350</li></ul>',
    ];
    return $samples[$name] ?? '<h1>Services</h1><p>Basic Service $75</p><p>Premium Service $199</p>';
}
