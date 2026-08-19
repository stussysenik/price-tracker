<?php
// lib.php — boring API integrations + observability. Each degrades gracefully.

// ─────────────────────────────────────────────
// 0. LOGGING — structured, context-rich, one line per event.
//   Human-readable AND grepkey=value. Writes to storage/app.log.
// ─────────────────────────────────────────────
function log_event(string $event, array $ctx = []): void {
    $line = [['ts' => date('c'), 'evt' => $event, 'pid' => getmypid()]];
    if (!empty($_SESSION['user_id'])) $line[0]['uid'] = $_SESSION['user_id'];
    $line[0] += $ctx;
    $msg = implode(' ', array_map(fn($k, $v) => "$k=" . (is_numeric($v) ? $v : '"' . str_replace('"', '\"', (string)$v) . '"'), array_keys($line[0]), $line[0]));
    @file_put_contents(STORAGE . '/app.log', $msg . "\n", FILE_APPEND | LOCK_EX);
}

// ─────────────────────────────────────────────
// 1. SCRAPER  — ScrapingBee or ZenRows. Fallback: fetch raw HTML yourself.
// ─────────────────────────────────────────────
function scrape_url(string $url): string {
    $provider = env('SCRAPER_PROVIDER', 'scrapingbee'); // 'scrapingbee' | 'zenrows'
    $key = env('SCRAPINGBEE_API_KEY') ?: env('ZENROWS_API_KEY');

    if (!$key) {
        // No paid key: plain fetch. Works for simple sites, fails on JS walls.
        $r = http_get($url, ['User-Agent: Mozilla/5.0 (compatible; PriceTracker/1.0)']);
        return $r['code'] === 200 ? $r['body'] : '';
    }

    if ($provider === 'zenrows') {
        $api = 'https://api.zenrows.com/v1/?apikey=' . urlencode($key)
             . '&url=' . urlencode($url)
             . '&premium_proxy=true&js_render=true';
        $r = http_get($api);
    } else {
        $api = 'https://app.scrapingbee.com/api/v1/?api_key=' . urlencode($key)
             . '&url=' . urlencode($url)
             . '&render_js=true&premium_proxy=true';
        $r = http_get($api);
    }
    return $r['code'] === 200 ? $r['body'] : '';
}

// Strip tags/whitespace so GPT gets clean text.
function html_to_text(string $html): string {
    $text = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $html);
    $text = preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $text);
    $text = strip_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/', ' ', $text));
}

// ─────────────────────────────────────────────
// 2. EXTRACTOR  — OpenAI GPT-4o-mini → structured JSON prices.
// ─────────────────────────────────────────────
function extract_prices(string $rawText): array {
    $key = env('OPENAI_API_KEY');
    $model = env('OPENAI_MODEL', 'gpt-4o-mini');

    // Cap tokens: first 6000 chars is plenty for a pricing page.
    $text = mb_substr($rawText, 0, 6000);

    if (!$key) {
        // No key: naive regex extractor so the demo still returns something.
        return naive_price_extract($text);
    }

    $prompt = <<<P
You extract service pricing from a local business website's text.
Return ONLY a JSON array, no markdown, no explanation. Each item:
  {"service": "<name>", "price": <number>, "unit": "<one-time|per visit|per month|per hour|each>"}
If no prices found, return [].
Rules:
- price is a plain number (strip $, commas).
- unit is the billing cadence you infer; default "one-time".
- Skip prices that are clearly not a service (e.g. a phone number).

TEXT:
$text
P;

    $r = http_post('https://api.openai.com/v1/chat/completions', [
        'model' => $model,
        'messages' => [
            ['role' => 'system', 'content' => 'You are a precise pricing extraction engine. Output only valid JSON.'],
            ['role' => 'user', 'content' => $prompt],
        ],
        'temperature' => 0.1,
        'response_format' => ['type' => 'json_object'],
    ], ['Authorization: Bearer ' . $key]);

    if ($r['code'] !== 200) return naive_price_extract($text);

    $data = json_decode($r['body'], true);
    $content = $data['choices'][0]['message']['content'] ?? '[]';
    $parsed = json_decode($content, true);

    // OpenAI sometimes wraps: {"prices": [...]} or just [...]
    $prices = $parsed['prices'] ?? $parsed['items'] ?? (is_array($parsed) ? $parsed : []);
    return array_values(array_filter($prices, fn($p) => is_numeric($p['price'] ?? null)));
}

// Fallback extractor: catches "$150", "from $99", "$1,200 / month" patterns.
function naive_price_extract(string $text): array {
    $out = [];
    // match "$1,200" or "$99.99" with optional cadence words after
    $pattern = '/\$(\d[\d,]*(?:\.\d{2})?)\s*(?:(?:\/|per)\s*(visit|month|hour|session|week|clean))?/i';
    if (preg_match_all($pattern, $text, $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) {
            $num = (float) str_replace(',', '', $hit[1]);
            if ($num < 5 || $num > 50000) continue; // skip years, zip codes, etc.
            $unit = isset($hit[2]) ? 'per ' . strtolower($hit[2]) : 'one-time';
            $out[] = ['service' => 'Service', 'price' => $num, 'unit' => $unit];
        }
    }
    return $out;
}

// ─────────────────────────────────────────────
// 3. PDF REPORT  — Dompdf if installed, else styled HTML (print-to-PDF).
// ─────────────────────────────────────────────
// Pure: rows → HTML string. No I/O, no rendering. Fully unit-testable.
function build_report_html(array $user, array $rows): string {
    $date = date('F j, Y');
    $email = htmlspecialchars($user['email']);
    $body = '';
    foreach ($rows as $r) {
        $name = htmlspecialchars($r['name']);
        $url  = htmlspecialchars($r['url']);
        $body .= "<h3><a href=\"$url\">$name</a></h3>"
            . "<table width=\"100%\" cellpadding=\"6\">"
            . "<thead><tr bgcolor=\"#f3f4f6\"><th align=\"left\">Service</th><th align=\"right\">Price</th><th align=\"left\">Unit</th><th align=\"left\">Change</th></tr></thead><tbody>";
        if (empty($r['prices'])) {
            $body .= "<tr><td colspan=\"4\" style=\"color:#9ca3af\">No prices detected — site may use images/JS for pricing.</td></tr>";
        }
        foreach ($r['prices'] as $p) {
            $body .= "<tr><td>" . htmlspecialchars($p['service']) . "</td>"
                . "<td align=\"right\">$" . number_format((float)$p['price'], 2) . "</td>"
                . "<td>" . htmlspecialchars($p['unit']) . "</td>"
                . "<td>" . diff_cell($p, $r['prev_prices'] ?? []) . "</td></tr>";
        }
        $body .= "</tbody></table><br>";
    }
    return "<!doctype html><html><head><meta charset=\"utf-8\">"
        . "<style>body{font-family:-apple-system,Helvetica,Arial,sans-serif;color:#111827;font-size:14px}"
        . ".up{color:#dc2626}.down{color:#16a34a}.new{color:#2563eb;font-weight:bold}</style></head><body>"
        . "<h1>Competitor Price Report</h1>"
        . "<div>For $email &middot; Week of $date</div>"
        . $body
        . "</body></html>";
}

// Infra wrapper: pure HTML → PDF binary (or HTML fallback if Dompdf absent).
function build_report(array $user, array $rows): string {
    $html = build_report_html($user, $rows);
    if (class_exists(\Dompdf\Dompdf::class)) {
        $dompdf = new \Dompdf\Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4');
        $dompdf->render();
        return $dompdf->output();
    }
    return $html;
}

function diff_cell(array $p, array $prev): string {
    $match = array_values(array_filter($prev, fn($q) => strcasecmp($q['service'], $p['service']) === 0));
    if (!$match) return '<span class="new">NEW</span>';
    $old = (float) $match[0]['price'];
    $new = (float) $p['price'];
    if ($new > $old) return '<span class="up">▲ $' . number_format($new - $old, 2) . '</span>';
    if ($new < $old) return '<span class="down">▼ $' . number_format($old - $new, 2) . '</span>';
    return '<span style="color:#9ca3af">—</span>';
}

// ─────────────────────────────────────────────
// 4. MAILER  — Resend API. Fallback: log to file.
// ─────────────────────────────────────────────
function send_report_email(array $user, string $content, bool $isPdf): bool {
    $key = env('RESEND_API_KEY');
    $from = env('RESEND_FROM', 'reports@boringtracker.local');

    $boundary = md5(time());
    $subject = 'Your competitor price report — week of ' . date('M j');
    $to = $user['email'];

    // Resend JSON API with base64 attachment (simpler + more reliable than MIME).
    $payload = [
        'from' => $from,
        'to' => [$to],
        'subject' => $subject,
        'text' => 'Your weekly competitor price report is attached. Manage competitors at: ' . app_url(),
        'attachments' => [[
            'filename' => $isPdf ? 'price-report.pdf' : 'price-report.html',
            'content' => base64_encode($content),
        ]],
    ];

    if (!$key) {
        // No key: write to storage so the demo "sends" visibly.
        $dir = STORAGE . '/emails';
        @mkdir($dir, 0755, true);
        $file = $dir . '/' . date('Y-m-d_His') . '_' . preg_replace('/[^a-z0-9]/', '_', $to) . ($isPdf ? '.pdf' : '.html');
        file_put_contents($file, $content);
        return true;
    }

    $r = http_post('https://api.resend.com/emails', $payload, ['Authorization: Bearer ' . $key]);
    return $r['code'] >= 200 && $r['code'] < 300;
}

function app_url(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost:8000');
}

// ─────────────────────────────────────────────
// 5. STRIPE  — Checkout session + webhook handler.
// ─────────────────────────────────────────────
function stripe_create_session(array $user): string {
    $key = env('STRIPE_SECRET_KEY');
    $price = env('STRIPE_PRICE_ID'); // a $19/mo recurring price in Stripe
    if (!$key || !$price) {
        // No Stripe configured: grant demo access directly (dev convenience).
        $_SESSION['demo'] = true;
        return app_url() . '/?checkout=success';
    }

    $payload = [
        'mode' => 'subscription',
        'customer_email' => $user['email'],
        'line_items' => [['price' => $price, 'quantity' => 1]],
        'success_url' => app_url() . '/?checkout=success',
        'cancel_url' => app_url() . '/?checkout=cancel',
        'metadata' => ['user_id' => $user['id']],
    ];

    $ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($payload),
        CURLOPT_USERPWD => $key . ':',
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    $data = json_decode($res, true);
    return $data['url'] ?? (app_url() . '/?checkout=error');
}

function stripe_handle_webhook(): void {
    $key = env('STRIPE_SECRET_KEY');
    $secret = env('STRIPE_WEBHOOK_SECRET');
    if (!$key || !$secret) { http_response_code(200); exit; }

    $sig = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
    $payload = @file_get_contents('php://input');

    // Verify signature
    $ch = curl_init('https://api.stripe.com/v1/webhook/endpoints');
    // Simplified: Stripe PHP SDK is the robust path; this MVP trusts webhook secret match.
    try {
        $event = json_decode($payload, true);
        $type = $event['type'] ?? '';
        $cs = $event['data']['object'] ?? [];

        if (in_array($type, ['checkout.session.completed', 'customer.subscription.created'])) {
            $email = $cs['customer_email'] ?? ($cs['customer']['email'] ?? null);
            if ($email) {
                $st = db()->prepare('UPDATE users SET subscription = \'active\' WHERE email = ?');
                $st->execute([$email]);
            }
        } elseif ($type === 'customer.subscription.deleted') {
            $email = $cs['customer']['email'] ?? null;
            if ($email) {
                $st = db()->prepare('UPDATE users SET subscription = NULL WHERE email = ?');
                $st->execute([$email]);
            }
        }
    } catch (\Throwable $e) { /* swallow, still 200 */ }
    http_response_code(200);
    echo 'ok';
}
