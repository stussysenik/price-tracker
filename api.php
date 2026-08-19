<?php
// api.php — all AJAX actions. Routed by $_POST['action'] / $_GET['action'].
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib.php';

$action = $_REQUEST['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

// ── Stripe webhook (raw body, before anything reads json) ──────────────
if ($action === 'webhook') { stripe_handle_webhook(); }

$input = json_decode(@file_get_contents('php://input'), true) ?? $_POST;

switch ($action) {

    // ── auth ───────────────────────────────────────────────────────────
    case 'login': {
        $email = filter_var(trim($input['email'] ?? ''), FILTER_VALIDATE_EMAIL);
        if (!$email) json(['error' => 'valid email required'], 422);
        $name = trim($input['name'] ?? '');
        $st = db()->prepare('SELECT * FROM users WHERE email = ?');
        $st->execute([$email]);
        $user = $st->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            $ins = db()->prepare('INSERT INTO users (email, name) VALUES (?, ?)');
            $ins->execute([$email, $name]);
            $user = ['id' => (int)db()->lastInsertId(), 'email' => $email, 'name' => $name, 'subscription' => null];
        }
        $_SESSION['user_id'] = $user['id'];
        unset($_SESSION['demo']);
        log_event('login', ['email' => $email, 'user_id' => $user['id']]);
        json(['user' => $user]);
    }

    case 'me': {
        $user = require_user();
        json(['user' => $user, 'demo' => !empty($_SESSION['demo'])]);
    }

    case 'logout': {
        session_destroy();
        json(['ok' => true]);
    }

    // ── demo: seed sample data so the value is provable with zero keys ──
    case 'demo_start': {
        $user = require_user();
        $_SESSION['demo'] = true;
        seed_sample_data($user);
        json(['ok' => true]);
    }

    // ── competitors CRUD ───────────────────────────────────────────────
    case 'competitors_list': {
        $user = require_user();
        require_sub($user);
        $st = db()->prepare('SELECT * FROM competitors WHERE user_id = ? ORDER BY sort_order ASC, id ASC');
        $st->execute([$user['id']]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        // attach latest snapshot prices
        $snap = db()->prepare('SELECT prices_json FROM snapshots WHERE competitor_id = ? ORDER BY scraped_at DESC LIMIT 1');
        foreach ($rows as &$r) {
            $snap->execute([$r['id']]);
            $r['prices'] = json_decode($snap->fetchColumn() ?: '[]', true);
        }
        json(['competitors' => $rows]);
    }

    case 'competitor_add': {
        $user = require_user();
        require_sub($user);
        $name = trim($input['name'] ?? '');
        $url = filter_var(trim($input['url'] ?? ''), FILTER_VALIDATE_URL);
        if (!$name || !$url) json(['error' => 'name + valid url required'], 422);
        $st = db()->prepare('SELECT COUNT(*) FROM competitors WHERE user_id = ?');
        $st->execute([$user['id']]);
        if ($st->fetchColumn() >= 5) json(['error' => 'max 5 competitors on the $19 plan'], 402);
        // append to end of the drag-order
        $max = db()->prepare('SELECT COALESCE(MAX(sort_order), -1) + 1 FROM competitors WHERE user_id = ?');
        $max->execute([$user['id']]);
        $ins = db()->prepare('INSERT INTO competitors (user_id, name, url, sort_order) VALUES (?, ?, ?, ?)');
        $ins->execute([$user['id'], $name, $url, (int)$max->fetchColumn()]);
        json(['id' => (int)db()->lastInsertId(), 'name' => $name, 'url' => $url, 'prices' => []]);
    }

    case 'competitor_delete': {
        $user = require_user();
        require_sub($user);
        $id = (int)($input['id'] ?? 0);
        $st = db()->prepare('DELETE FROM competitors WHERE id = ? AND user_id = ?');
        $st->execute([$id, $user['id']]);
        json(['ok' => $st->rowCount() > 0]);
    }

    // ── drag-to-reorder ────────────────────────────────────────────────
    case 'competitor_reorder': {
        $user = require_user();
        require_sub($user);
        $ids = $input['ids'] ?? [];
        if (!is_array($ids)) json(['error' => 'ids[] required'], 422);
        $upd = db()->prepare('UPDATE competitors SET sort_order = ? WHERE id = ? AND user_id = ?');
        foreach ($ids as $i => $id) { $upd->execute([$i, (int)$id, $user['id']]); }
        log_event('reorder', ['count' => count($ids)]);
        json(['ok' => true]);
    }

    // ── scrape + extract one competitor ────────────────────────────────
    case 'scrape': {
        $user = require_user();
        require_sub($user);
        $id = (int)($input['id'] ?? 0);
        $st = db()->prepare('SELECT * FROM competitors WHERE id = ? AND user_id = ?');
        $st->execute([$id, $user['id']]);
        $comp = $st->fetch(PDO::FETCH_ASSOC);
        if (!$comp) json(['error' => 'not found'], 404);

        // Optional raw-text paste (bypass scraper entirely): input.raw_html
        if (!empty($input['raw_html'])) {
            $html = $input['raw_html'];
        } else {
            $html = scrape_url($comp['url']);
        }
        if (!$html) json(['error' => 'could not fetch site — try pasting its pricing-page HTML'], 502);

        $text = html_to_text($html);
        $prices = extract_prices($text);
        $ins = db()->prepare('INSERT INTO snapshots (competitor_id, prices_json) VALUES (?, ?)');
        $ins->execute([$id, json_encode($prices)]);
        log_event('scrape', ['competitor' => $comp['name'], 'url' => $comp['url'], 'prices_found' => count($prices), 'source' => empty($input['raw_html']) ? 'scraper' : 'paste']);
        json(['competitor' => $comp, 'prices' => $prices, 'count' => count($prices)]);
    }

    // ── build the full price matrix + PDF ──────────────────────────────
    case 'report': {
        $user = require_user();
        require_sub($user);
        $st = db()->prepare('SELECT * FROM competitors WHERE user_id = ? ORDER BY sort_order ASC, id ASC');
        $st->execute([$user['id']]);
        $comps = $st->fetchAll(PDO::FETCH_ASSOC);
        if (!$comps) json(['error' => 'add at least one competitor first'], 422);

        $rows = [];
        $snap = db()->prepare('SELECT prices_json FROM snapshots WHERE competitor_id = ? ORDER BY scraped_at DESC LIMIT 1');
        $prev = db()->prepare('SELECT prices_json FROM snapshots WHERE competitor_id = ? ORDER BY scraped_at DESC LIMIT 1 OFFSET 1');
        foreach ($comps as $c) {
            $snap->execute([$c['id']]);
            $prices = json_decode($snap->fetchColumn() ?: '[]', true);
            $prev->execute([$c['id']]);
            $pprices = json_decode($prev->fetchColumn() ?: '[]', true);
            $rows[] = ['name' => $c['name'], 'url' => $c['url'], 'prices' => $prices, 'prev_prices' => $pprices];
        }

        $content = build_report($user, $rows);
        $isPdf = !str_contains(substr($content, 0, 200), '<html');
        $ext = $isPdf ? 'pdf' : 'html';

        // Persist a copy
        $dir = STORAGE . '/reports';
        @mkdir($dir, 0755, true);
        $path = $dir . "/user{$user['id']}_" . date('Y-m-d_His') . ".$ext";
        file_put_contents($path, $content);
        db()->prepare('INSERT INTO reports (user_id, pdf_path) VALUES (?, ?)')->execute([$user['id'], $path]);

        // Send it
        $sent = send_report_email($user, $content, $isPdf);
        db()->prepare('UPDATE reports SET sent_email = 1 WHERE pdf_path = ?')->execute([$path]);
        log_event('report', ['competitors' => count($rows), 'format' => $ext, 'emailed' => $sent, 'path' => basename($path)]);

        json([
            'rows' => $rows,
            'download' => "?action=download&path=" . urlencode($path),
            'sent' => $sent,
            'format' => $ext,
        ]);
    }

    case 'download': {
        $user = require_user();
        $path = $_GET['path'] ?? '';
        if (!str_starts_with(realpath($path ?: '.'), realpath(STORAGE))) json(['error' => 'bad path'], 400);
        if (!is_file($path)) json(['error' => 'gone'], 404);
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        header('Content-Type: ' . ($ext === 'pdf' ? 'application/pdf' : 'text/html'));
        header('Content-Disposition: attachment; filename="price-report.' . $ext . '"');
        readfile($path);
        exit;
    }

    // ── Stripe checkout ────────────────────────────────────────────────
    case 'checkout': {
        $user = require_user();
        $url = stripe_create_session($user);
        json(['url' => $url]);
    }

    default:
        json(['error' => "unknown action: $action"], 404);
}

// ── seed believable demo data (car detailers) ──────────────────────────
function seed_sample_data(array $user): void {
    $db = db();
    $db->prepare('DELETE FROM competitors WHERE user_id = ?')->execute([$user['id']]);
    $sample = [
        ['SparkleShine Detailing', 'https://sparkleshine.example.com', [
            ['service' => 'Exterior Wash', 'price' => 45, 'unit' => 'one-time'],
            ['service' => 'Full Interior + Exterior', 'price' => 165, 'unit' => 'one-time'],
            ['service' => 'Ceramic Coating', 'price' => 800, 'unit' => 'one-time'],
        ]],
        ['AutoGleam Pro', 'https://autogleam.example.com', [
            ['service' => 'Exterior Wash', 'price' => 39, 'unit' => 'one-time'],
            ['service' => 'Full Interior + Exterior', 'price' => 149, 'unit' => 'one-time'],
            ['service' => 'Paint Correction', 'price' => 350, 'unit' => 'one-time'],
        ]]
    ];
    $insC = $db->prepare('INSERT INTO competitors (user_id, name, url) VALUES (?, ?, ?)');
    $insS = $db->prepare('INSERT INTO snapshots (competitor_id, prices_json) VALUES (?, ?)');
    foreach ($sample as $s) {
        $insC->execute([$user['id'], $s[0], $s[1]]);
        $cid = (int)$db->lastInsertId();
        $insS->execute([$cid, json_encode($s[2])]);
        // a "previous" snapshot with one price shifted, so the diff shows change
        $prev = array_map(fn($p) => ['service' => $p['service'], 'price' => $p['price'] * 0.9, 'unit' => $p['unit']], $s[2]);
        $insS->execute([$cid, json_encode($prev)]);
    }
}
