# Boring Price Tracker — Spec

*One minimalist essentialist version. Built like a tight product team (IA + writer + engineering) shipped it. No dummy forms, no half-measures.*

## The core experience

A **mission-control board**. You drag competitor cards in. Dropping one triggers its scrape. A live activity feed shows the pipeline generating in real time — *"Scraping [name]… extracting… 3 prices found… comparing… report emailed ✓"*. The system is alive, not a static page.

## Interaction paradigm (most important)

**Drag-and-drop is the product.** Not decoration — the primary way you do everything:
- **Drag a competitor onto the board** to add it. The drop *is* the action — no form, no save button. Drop → watch it scrape.
- **Drag to reorder** by priority.
- **Drag a card off / to trash** to remove it.

Everything flows from dragging. The board is the whole product.

## The live feed

A streaming activity log (the "generating" you feel) that shows each pipeline stage as it happens:
1. Scraping → 2. Extracting prices → 3. Comparing vs last week → 4. Building report → 5. Emailed ✓

Each event is a line that appears in real time. Color-coded: blue=working, green=done, red=failed. This is what makes it feel alive.

## The report

Clean one-page PDF, auto-emailed every Monday. One column per competitor, one row per service. Price changes highlighted: ▲ raised, ▼ dropped, NEW added. No noise — just "who changed what."

## B2B positioning

Built for local service business owners (gyms, detailers, cleaners, plumbers). One flat price, $19/mo, no free tier. Charge immediately to validate. The copy speaks to them like a sharp peer, not a landing-page bot.

## The copy IS the experience

Every sentence a user reads is load-bearing. Sharp, specific, zero AI fluff. No "revolutionize your business" — concrete nouns, real examples, short sentences. The text is the product surface.

## Modularity (How Big Things Get Done)

Each pipeline stage is an independent module with a clean seam:
- Scraper (ScrapingBee/ZenRows, paste fallback)
- Extractor (GPT-4o-mini, regex fallback)
- Comparer (diff vs last snapshot)
- Reporter (PDF via Dompdf, HTML fallback)
- Mailer (Resend, file fallback)
- Billing (Stripe, demo bypass)

Each works alone, degrades gracefully, is independently testable.

## Done means

- Drag a competitor in → watch it scrape live → see prices appear → report generates → email sent. All visible, all alive.
- Copy is sharp enough to paste as your own.
- 27+ tests pass. Real PDF generates. Real order persists.
- One clean board view. Nothing dummy.
