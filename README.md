# Boring Price Tracker

PHP competitor price tracker that streams each scrape stage live and mails a PDF every Monday.

**Reviewed 2026-11-27** · 2026-08-19 → 2026-08-19 · 7 commits

- **What it is** — Single-`index.php` app with a drag board, a `tracker` CLI and an SSE-fed pipeline.
- **Focus** — Local competitor price intelligence with no framework and no build step.
- **Learning outcome** — Drop a URL on the board and watch stages stream, or pipe CLI subcommands into your own report.
- **Innovation** — Five stages drive both the board's SSE events and one-subcommand-per-stage CLI tools, with fallbacks at every external boundary: paste-HTML, mock PDF, file-based email.
- **Build** — one-day build, 7 commits

## Screenshots / evidence

No captured visual surface — no screenshots committed.

## Run

```bash
composer install
php setup.php
php -S localhost:8000
php tracker add "Joes Gym" https://joesgym.com/pricing
php tracker list
php tracker scrape 3 | jq '.[].price'
php tracker pipeline 3
php tracker report
php test.php
crontab:  0 8 * * 1 cd /path && php cron.php >> storage/cron.log 2>&1
```

## Details

`GET /cron.php?key=CRON_KEY` triggers the same weekly run. `php test.php` carries 27 binary assertions; stages are scraper, extractor, comparer, reporter, mailer and billing.
