# Boring Price Tracker

Automated local competitor price intelligence for service businesses.
Drop in a competitor URL, watch it scrape live, get a PDF every Monday.

## Run it

```bash
composer install        # Dompdf (for real PDFs)
php setup.php            # create the SQLite DB
php -S localhost:8000    # open http://localhost:8000
```

No API keys required to demo — it degrades gracefully (paste-HTML fallback,
mock PDF, file-based "email"). Add keys in `.env` to make it real.

## Two interfaces

**Web board** — drag-and-drop. Drop a competitor URL onto the board, watch the
live feed stream each stage (`Scraping` → `Extracting` → `Comparing` →
`Building report` → `Emailed`). Drag to reorder, drag to trash to remove.

**CLI** (`tracker`) — Unix philosophy. One subcommand per stage, clean text
output, composable via pipes:

```bash
php tracker add "Joes Gym" https://joesgym.com/pricing
php tracker list
php tracker scrape 3 | jq '.[].price'      # pipe it
php tracker pipeline 3                     # full run, stages to stderr, PDF to stdout
php tracker report                         # build + email
```

## How it works

Each pipeline stage is an independent module (`lib.php`) with a clean seam:

1. **Scraper** — ScrapingBee / ZenRows, plain-fetch fallback
2. **Extractor** — GPT-4o-mini → structured JSON, regex fallback
3. **Comparer** — diff vs last snapshot (▲ raised ▼ dropped NEW)
4. **Reporter** — Dompdf PDF, HTML fallback
5. **Mailer** — Resend, file fallback
6. **Billing** — Stripe Checkout + webhook

## Weekly automation

```bash
crontab:  0 8 * * 1 cd /path && php cron.php >> storage/cron.log 2>&1
```

Or `GET /cron.php?key=CRON_KEY`. Scrapes stale competitors, builds + emails
the report to every active subscriber.

## Tests

```bash
php test.php    # 27 binary assertions, zero dependencies
```

## Stack

PHP 8 (vanilla), jQuery, Alpine.js, Tachyons + Uno, SortableJS, SQLite, Dompdf.
No framework, no build step. One `index.php` is the whole app.
