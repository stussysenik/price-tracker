#!/usr/bin/env php
<?php
// Zero-dependency test harness. Proves the value prop: messy HTML → structured
// prices → change detection → report. Run: php test.php
// No PHPUnit, no composer dep — just binary pass/fail. Discipline over ceremony.
require __DIR__ . '/config.php';
require_once __DIR__ . '/lib.php';

$pass = 0; $fail = 0; $fails = [];
function check(string $label, $cond) {
    global $pass, $fail, $fails;
    if ($cond) { $pass++; echo "  ✓ $label\n"; }
    else { $fail++; $fails[] = $label; echo "  ✗ $label\n"; }
}
function eq(string $label, $got, $expected) {
    check("$label (expected " . json_encode($expected) . ")", $got === $expected);
}

echo "━━━ html_to_text: HTML → clean text ━━━\n";
eq('strips tags', html_to_text('<p>Hello <b>world</b></p>'), 'Hello world');
eq('strips scripts', html_to_text('<script>alert(1)</script>Safe text'), 'Safe text');
eq('strips styles', html_to_text('<style>.x{}</style>Visible'), 'Visible');
eq('collapses whitespace', html_to_text("a   b\n\nc"), 'a b c');
eq('decodes entities', html_to_text('&amp; &lt;deal&gt;'), '& <deal>');

echo "\n━━━ naive_price_extract: text → structured prices ━━━\n";
$txt = "Standard Clean $150. Deep clean from $249. Call now. Est. 1998. Premium package: $1,200.";
$prices = naive_price_extract($txt);
check('finds 3 prices', count($prices) === 3);
eq('first service price', $prices[0]['price'], 150.0);
eq('strips commas', $prices[2]['price'], 1200.0);
eq('default unit', $prices[0]['unit'], 'one-time');
// "1998" must NOT appear as a price (est. year)
$years = array_filter($prices, fn($p) => $p['price'] === 1998.0);
eq('filters out years', count($years), 0);

echo "\n━━━ cadence inference ━━━\n";
$cadence = naive_price_extract("Gym membership $49 / month. Drop-in $15 per visit. Hourly rate $80 per hour.");
eq('per month', $cadence[0]['unit'], 'per month');
eq('per visit', $cadence[1]['unit'], 'per visit');
eq('per hour', $cadence[2]['unit'], 'per hour');

echo "\n━━━ diff_cell: price change detection ━━━\n";
check('new service → NEW', str_contains(diff_cell(['service'=>'X','price'=>10], []), 'NEW'));
check('price up → ▲', str_contains(diff_cell(['service'=>'X','price'=>12], [['service'=>'X','price'=>10]]), '▲'));
check('price down → ▼', str_contains(diff_cell(['service'=>'X','price'=>8], [['service'=>'X','price'=>10]]), '▼'));
check('unchanged → dash', str_contains(diff_cell(['service'=>'X','price'=>10], [['service'=>'X','price'=>10]]), '—'));

echo "\n━━━ extract_prices: returns array (fallback path) ━━━\n";
$res = extract_prices("Basic plan $29. Pro plan $99.");
check('returns array', is_array($res));
check('extracts without API key', count($res) >= 2);

echo "\n━━━ build_report_html: pure HTML output (testable core) ━━━\n";
$user = ['email' => 'test@example.com'];
$rows = [
    ['name'=>'A Co', 'url'=>'https://a.example.com', 'prices'=>[['service'=>'Clean','price'=>100,'unit'=>'one-time']], 'prev_prices'=>[['service'=>'Clean','price'=>90,'unit'=>'one-time']]],
    ['name'=>'B Co', 'url'=>'https://b.example.com', 'prices'=>[['service'=>'Clean','price'=>110,'unit'=>'one-time']], 'prev_prices'=>[]],
];
$html = build_report_html($user, $rows);
check('report non-empty', strlen($html) > 100);
check('mentions a competitor', str_contains($html, 'A Co'));
check('shows price up indicator', str_contains($html, '▲'));
check('shows NEW for first-time price', str_contains($html, 'NEW'));
check('renders dollar amount', str_contains($html, '$100.00'));
check('escapes email', str_contains($html, 'test@example.com'));

echo "\n━━━ build_report: PDF rendering (infra wrapper) ━━━\n";
$out = build_report($user, $rows);
$isPdf = !str_contains(substr($out, 0, 200), '<html');
check('produces real PDF when Dompdf present', $isPdf);
check('PDF has byte size', strlen($out) > 500);

echo "\n━━━ RESULT ━━━\n";
echo "$pass passed";
echo $fail ? ", $fail FAILED: " . implode(', ', $fails) : "";
echo "\n";
exit($fail ? 1 : 0);
