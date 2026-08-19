#!/usr/bin/env php
<?php
// cron.php — run weekly (Mon 8am). Generates + emails a report for every active subscriber.
//   crontab:  0 8 * * 1 cd /path/to/price-tracker && php cron.php >> storage/cron.log 2>&1
//   Or hit via HTTP: php -S then GET /cron.php?key=CRON_KEY  (key guards it from randoms).

require __DIR__ . '/config.php';
require_once __DIR__ . '/lib.php';

// Guard: require the cron key if run over HTTP.
$envKey = env('CRON_KEY');
if ($envKey && php_sapi_name() !== 'cli') {
    if (($_GET['key'] ?? '') !== $envKey) { http_response_code(403); exit('forbidden'); }
}

$started = date('Y-m-d H:i:s');
echo "[$started] starting weekly run\n";

// Active subscribers only. (Demo users excluded — subscription IS NULL and not demo.)
$users = db()->query("SELECT * FROM users WHERE subscription = 'active'")->fetchAll(PDO::FETCH_ASSOC);
echo "  " . count($users) . " active subscriber(s)\n";

$ok = 0;
foreach ($users as $user) {
    $comps = db()->prepare('SELECT * FROM competitors WHERE user_id = ? ORDER BY name');
    $comps->execute([$user['id']]);
    $comps = $comps->fetchAll(PDO::FETCH_ASSOC);
    if (!$comps) { echo "  - {$user['email']}: no competitors, skip\n"; continue; }

    // Scrape any competitor without a snapshot in the last 6 days.
    $latest = db()->prepare('SELECT MAX(scraped_at) FROM snapshots WHERE competitor_id = ?');
    $rows = [];
    $snapQ = db()->prepare('SELECT prices_json FROM snapshots WHERE competitor_id = ? ORDER BY scraped_at DESC LIMIT 1');
    $prevQ = db()->prepare('SELECT prices_json FROM snapshots WHERE competitor_id = ? ORDER BY scraped_at DESC LIMIT 1 OFFSET 1');
    $insS = db()->prepare('INSERT INTO snapshots (competitor_id, prices_json) VALUES (?, ?)');

    foreach ($comps as $c) {
        $latest->execute([$c['id']]);
        $last = $latest->fetchColumn();
        $stale = !$last || (new DateTime($last))->diff(new DateTime())->days > 6;

        if ($stale) {
            $html = scrape_url($c['url']);
            if ($html) {
                $prices = extract_prices(html_to_text($html));
                $insS->execute([$c['id'], json_encode($prices)]);
                log_event('cron_scrape', ['user_email' => $user['email'], 'competitor' => $c['name'], 'prices_found' => count($prices)]);
            }
        }
        $snapQ->execute([$c['id']]);
        $prices = json_decode($snapQ->fetchColumn() ?: '[]', true);
        $prevQ->execute([$c['id']]);
        $pprices = json_decode($prevQ->fetchColumn() ?: '[]', true);
        $rows[] = ['name' => $c['name'], 'url' => $c['url'], 'prices' => $prices, 'prev_prices' => $pprices];
    }

    $content = build_report($user, $rows);
    $isPdf = !str_contains(substr($content, 0, 200), '<html');
    $sent = send_report_email($user, $content, $isPdf);
    log_event('cron_report', ['user_email' => $user['email'], 'competitors' => count($rows), 'emailed' => $sent]);
    echo "  - {$user['email']}: report " . ($sent ? "sent ✓" : "FAILED ✗") . "\n";
    $ok += $sent ? 1 : 0;
}

log_event('cron_done', ['subscribers' => count($users), 'emailed' => $ok]);
echo "[$started] done — $ok/" . count($users) . " emailed\n";
