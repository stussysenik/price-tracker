<?php
// index.php — landing + dashboard in one Alpine SPA. No build step.
require __DIR__ . '/config.php';
$isLoggedIn = !empty($_SESSION['user_id']);
$checkout = $_GET['checkout'] ?? '';
?>
<!doctype html>
<html lang="en" class="bg-white">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Boring Price Tracker — never lose a customer to a competitor's surprise sale</title>
  <meta name="description" content="Weekly competitor price reports for local service businesses. $19/mo. Scrapes, extracts, and emails you a clean PDF every Monday.">

  <!-- Tachyons (utility-first) + Uno runtime -->
  <link rel="stylesheet" href="https://unpkg.com/tachyons@4.12.0/css/tachyons.min.css">
  <script src="https://unpkg.com/@unocss/runtime"></script>
  <script>
    // Uno config: Tachyons-like defaults + a brand accent
    window.__unocss = { theme: { colors: { brand: '#2563eb', accent: '#16a34a' } } };
  </script>

  <!-- jQuery + Alpine (defer keeps Alpine happy) + SortableJS for drag-to-reorder -->
  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
  <script defer src="https://unpkg.com/alpinejs@3.14.1/dist/cdn.min.js"></script>

  <style>
    [x-cloak] { display: none !important; }
    body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Helvetica, Arial, sans-serif; }
    .price-up { color: #dc2626; } .price-down { color: #16a34a; } .price-new { color: #2563eb; font-weight: 600; }
  </style>
</head>
<body class="bg-near-white">

<!-- ═══════════════════════════════════════════════════════════════════
     ALPINE ROOT — one store drives the whole app
     ═══════════════════════════════════════════════════════════════════ -->
<div x-data="tracker()" x-init="init()" x-cloak class="min-vh-100 flex flex-column">

  <!-- nav -->
  <nav class="bg-white bb b--light-gray flex items-center justify-between ph4 pv3">
    <a href="/" class="f3 fw7 black no-underline flex items-center gap-2">
      <span class="bg-brand white br-100 dib tc" style="width:28px;height:28px;line-height:28px">📊</span>
      <span class="underline-hover">Boring Price Tracker</span>
    </a>
    <div class="flex items-center gap3">
      <template x-if="user">
        <span class="f6 gray flex items-center gap2">
          <span x-text="user.email"></span>
          <span x-show="demo" class="bg-light-yellow ph2 pv1 br2 fw6">DEMO</span>
          <button @click="logout()" class="link dim gray underline pointer bg-transparent bn">logout</button>
        </span>
      </template>
    </div>
  </nav>

  <!-- ── LANDING (logged out) ───────────────────────────────────────── -->
  <template x-if="!user">
    <div>
      <!-- hero -->
      <section class="pv5 ph4 tc mw8 center">
        <p class="f6 fw7 brand tracked ttu mb3">Local competitor intelligence · $19/mo · No free tier</p>
        <h1 class="f1 fw8 lh-title mb3 measure center">Know your competitors' prices before your customers do.</h1>
        <p class="f4 gray measure center lh-copy mb4">
          Every Monday we scrape up to 5 local competitor websites, extract their prices with AI,
          and email you a one-page PDF that flags exactly who raised, dropped, or added a price.
          Built for gyms, detailers, cleaners, and plumbers who are tired of guessing.
        </p>
        <form @submit.prevent="login()" class="flex flex-wrap justify-center gap2 mw6 center">
          <input type="email" x-model="email" required placeholder="you@yourbusiness.com"
                 class="input-reset ba b--light-gray pa3 br2 flex-grow-1" style="min-width:240px">
          <button class="bg-brand white bn pa3 br2 fw7 pointer hover-bg-dark-blue" :disabled="loading">
            <span x-text="loading ? '…' : 'Start my reports →'"></span>
          </button>
        </form>
        <button @click="login(true)" class="mt3 link dim gray underline f6 pointer bg-transparent bn">
          or try the demo with sample data (no email needed)
        </button>
      </section>

      <!-- how it works -->
      <section class="pv5 ph4 mw8 center">
        <h2 class="tc fw7 mb4">How it works</h2>
        <div class="flex flex-wrap justify-center gap4">
          <template x-for="(step,i) in howto" :key="i">
            <div class="bg-white br3 pa4 shadow-4" style="flex:1;min-width:200px;max-width:240px">
              <div class="f3 fw8 brand mb2" x-text="i+1"></div>
              <h3 class="fw7 mb1" x-text="step.t"></h3>
              <p class="f6 gray lh-copy" x-text="step.d"></p>
            </div>
          </template>
        </div>
      </section>

      <!-- pricing -->
      <section class="pv5 ph4 mw6 center tc">
        <div class="bg-white br3 pa5 shadow-4 ba b--brand">
          <p class="f6 gray ttu fw7 tracked">Simple pricing</p>
          <div class="flex items-baseline justify-center gap2 mb3">
            <span class="f-65 fw8">$19</span><span class="f4 gray">/month</span>
          </div>
          <ul class="list pl0 f6 lh-copy gray tl mb4">
            <li class="mb2">✓ Track up to 5 local competitors</li>
            <li class="mb2">✓ AI price extraction (GPT-4o-mini)</li>
            <li class="mb2">✓ PDF report emailed every Monday</li>
            <li class="mb2">✓ Price-change highlighting (▲ new, ▼ dropped)</li>
            <li>✓ Cancel anytime</li>
          </ul>
          <p class="f7 gray">No free tier. Charge immediately to validate. <span class="italic">— the levels.io way</span></p>
        </div>
      </section>
    </div>
  </template>

  <!-- ── DASHBOARD (logged in) ──────────────────────────────────────── -->
  <template x-if="user">
    <main class="flex-grow-1 ph4 pv5 mw8 center w-100">

      <!-- paywall (no subscription, not demo) -->
      <div x-show="user && user.subscription !== 'active' && !demo" class="bg-white br3 pa5 shadow-4 tc">
        <h2 class="fw7 mb2">Unlock your dashboard</h2>
        <p class="gray mb4">One flat price. No tiers, no usage fees.</p>
        <div class="flex items-baseline justify-center gap2 mb4">
          <span class="f2 fw8">$19</span><span class="gray">/month</span>
        </div>
        <button @click="checkout()" class="bg-brand white bn pa3 br2 fw7 pointer f4">
          Subscribe with Stripe →
        </button>
        <button @click="demoStart()" class="db center mt3 link dim gray underline f7 pointer bg-transparent bn">
          or preview with sample data first
        </button>
      </div>

      <!-- active dashboard -->
      <div x-show="user && (user.subscription === 'active' || demo)">
        <div class="flex items-center justify-between mb4 flex-wrap gap3">
          <div>
            <h2 class="fw8 mb1">Your competitors</h2>
            <p class="gray f6 m0" x-text="competitors.length + '/5 tracked'"></p>
          </div>
          <div class="flex gap2">
            <button @click="runAll()" :disabled="loading || !competitors.length"
                    class="bg-accent white bn pa2 br2 fw7 pointer dim">
              <span x-text="loading ? 'Scraping…' : '↻ Refresh prices'"></span>
            </button>
            <button @click="buildReport()" :disabled="loading || !competitors.length"
                    class="bg-brand white bn pa2 br2 fw7 pointer dim">
              <span x-text="loading ? 'Building…' : '📄 Email my report'"></span>
            </button>
          </div>
        </div>

        <!-- add competitor -->
        <div class="bg-white br3 pa4 shadow-4 mb4" x-show="competitors.length < 5">
          <h3 class="fw7 mb3 f5">Add a competitor</h3>
          <form @submit.prevent="addCompetitor()" class="flex flex-wrap gap2">
            <input type="text" x-model="form.name" placeholder="e.g. Joe's Gym" required
                   class="input-reset ba b--light-gray pa2 br2" style="min-width:180px;flex:1">
            <input type="url" x-model="form.url" placeholder="https://joesgym.com/pricing" required
                   class="input-reset ba b--light-gray pa2 br2" style="min-width:240px;flex:2">
            <button class="bg-dark-gray white bn pa2 br2 fw7 pointer">Add</button>
          </form>
          <details class="mt3 f6 gray">
            <summary class="pointer underline">Site blocks scrapers? Paste its HTML</summary>
            <textarea x-model="form.raw_html" rows="3" placeholder="<html>…pricing page HTML…</html>"
                      class="input-reset ba b--light-gray pa2 br2 mt2 w-100"></textarea>
          </details>
        </div>

        <!-- empty state -->
        <div x-show="!competitors.length" class="bg-white br3 pa5 shadow-4 tc">
          <p class="gray">No competitors yet. Add one above, or <button @click="demoStart()" class="link brand underline pointer bg-transparent bn">load sample data</button> to see it in action.</p>
        </div>

        <!-- competitor cards (drag to reorder — the core interaction) -->
        <p x-show="competitors.length > 1" class="f7 gray mb2 m0">↕ Drag the ⋮⋮ handle to reorder competitors by priority.</p>
        <div id="competitor-cards" class="flex flex-wrap gap3 mb5">
          <template x-for="c in competitors" :key="c.id">
            <div :data-id="c.id" class="bg-white br3 pa4 shadow-4" style="flex:1;min-width:280px;max-width:380px">
              <div class="flex items-start justify-between mb2">
                <div class="flex items-start gap2">
                  <span class="dib mt1 f5 gray grab cursor-move" title="drag to reorder">⋮⋮</span>
                  <div>
                    <h3 class="fw7 mb0" x-text="c.name"></h3>
                    <a :href="c.url" target="_blank" class="f6 gray underline" x-text="c.url"></a>
                  </div>
                </div>
                <button @click="removeCompetitor(c.id)" class="link dim red pointer bg-transparent bn f6" title="remove">✕</button>
              </div>
              <table class="f6 w-100 mt2 collapse" x-show="c.prices && c.prices.length">
                <tbody>
                  <template x-for="p in c.prices" :key="p.service">
                    <tr>
                      <td class="pv1" x-text="p.service"></td>
                      <td class="pv1 tr" x-text="'$' + Number(p.price).toFixed(2)"></td>
                      <td class="pv1 gray pl2" x-text="p.unit"></td>
                    </tr>
                  </template>
                </tbody>
              </table>
              <p x-show="!c.prices || !c.prices.length" class="f6 gray i">No prices yet — hit Refresh.</p>
            </div>
          </template>
        </div>

        <!-- report matrix -->
        <div x-show="reportRows.length" class="bg-white br3 pa4 shadow-4">
          <h3 class="fw7 mb3">Latest price comparison</h3>
          <div class="overflow-x-auto">
            <table class="f6 w-100 collapse">
              <thead>
                <tr class="bb b--light-gray">
                  <th class="tl pv2">Service</th>
                  <template x-for="r in reportRows" :key="r.name">
                    <th class="tr pv2" x-text="r.name"></th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <template x-for="row in matrix" :key="row.service">
                  <tr class="bb b--near-white">
                    <td class="pv2 fw6" x-text="row.service"></td>
                    <template x-for="r in reportRows" :key="r.name">
                      <td class="pv2 tr" x-html="row.cells[r.name]"></td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
          <p x-show="lastSent" class="f7 gray mt3" x-text="lastSent"></p>
        </div>
      </div>
    </main>
  </template>

  <!-- toast -->
  <div x-show="toast" x-transition class="fixed bottom-2 left-1-2 bg-dark-gray white pa3 br3 shadow-4 f6 z-999"
       style="transform:translateX(-50%)" x-text="toast"></div>

  <footer class="tc f7 gray pv4">Boring software that makes money. Built with PHP, jQuery, Alpine, Tachyons.</footer>
</div>

<script>
function tracker() {
  return {
    user: null, demo: false, loading: false, email: '',
    competitors: [], reportRows: [], lastSent: '', toast: '',
    form: { name: '', url: '', raw_html: '' }, sortable: null,
    howto: [
      { t: 'Add competitors', d: 'Paste up to 5 local rival websites. Their pricing pages — not their homepage.' },
      { t: 'We scrape weekly', d: 'Monday morning we fetch each page through a residential proxy so you never get blocked.' },
      { t: 'AI extracts prices', d: 'GPT-4o-mini reads the messy HTML and returns clean service → price pairs.' },
      { t: 'You get a PDF', d: 'A one-page report in your inbox flags exactly who raised, dropped, or added a price.' },
    ],

    async init() {
      const r = await this.api('me');
      if (r.user) { this.user = r.user; this.demo = r.demo; await this.loadCompetitors(); }
    },

    async login(demo) {
      this.loading = true;
      const email = demo ? 'demo_' + Date.now() + '@boring.test' : this.email;
      const r = await this.api('login', { email, name: '' });
      this.loading = false;
      if (r.error) return this.flash(r.error);
      this.user = r.user;
      if (demo) return this.demoStart();
      this.flash('Welcome — add your first competitor');
    },

    async logout() { await this.api('logout'); this.user = null; this.competitors = []; location.reload(); },

    async demoStart() {
      this.loading = true;
      await this.api('demo_start');
      this.demo = true;
      await this.loadCompetitors();
      this.loading = false;
      this.flash('Demo loaded — sample car-detailing data');
    },

    async loadCompetitors() {
      const r = await this.api('competitors_list');
      this.competitors = r.competitors || [];
      this.$nextTick(() => this.initSortable());
    },

    // Drag-to-reorder: the core interaction. Read order from DOM after a drag,
    // reorder our array to match, persist it. Re-init because Alpine re-renders.
    initSortable() {
      const el = document.getElementById('competitor-cards');
      if (!el) return;
      if (this.sortable) this.sortable.destroy();
      this.sortable = Sortable.create(el, {
        handle: '.grab',
        animation: 150,
        ghostClass: 'bg-light-blue',
        onEnd: () => {
          const ids = [...el.querySelectorAll('[data-id]')].map(n => parseInt(n.dataset.id));
          const byId = Object.fromEntries(this.competitors.map(c => [c.id, c]));
          this.competitors = ids.map(id => byId[id]).filter(Boolean);
          this.api('competitor_reorder', { ids });
        },
      });
    },

    async addCompetitor() {
      const r = await this.api('competitor_add', { name: this.form.name, url: this.form.url });
      if (r.error) return this.flash(r.error);
      this.competitors.push({ ...r, prices: [] });
      this.form = { name: '', url: '', raw_html: '' };
      this.$nextTick(() => this.initSortable());
    },

    async removeCompetitor(id) {
      await this.api('competitor_delete', { id });
      this.competitors = this.competitors.filter(c => c.id !== id);
      this.$nextTick(() => this.initSortable());
    },

    async runAll() {
      this.loading = true;
      for (const c of this.competitors) {
        const r = await this.api('scrape', { id: c.id, raw_html: this.form.raw_html });
        if (r.prices) c.prices = r.prices;
      }
      this.loading = false;
      this.flash('Prices refreshed');
    },

    async buildReport() {
      this.loading = true;
      const r = await this.api('report');
      this.loading = false;
      if (r.error) return this.flash(r.error);
      this.reportRows = r.rows;
      this.lastSent = '✓ Report emailed to ' + this.user.email + ' (' + r.format + ')';
      this.flash('Report sent — check your inbox');
    },

    async checkout() {
      const r = await this.api('checkout');
      if (r.url) location.href = r.url;
    },

    // build a comparison matrix from reportRows
    get matrix() {
      const services = [...new Set(this.reportRows.flatMap(r => r.prices.map(p => p.service)))];
      return services.map(service => {
        const cells = {};
        this.reportRows.forEach(r => {
          const hit = r.prices.find(p => p.service === service);
          const prev = (r.prev_prices || []).find(p => p.service === service);
          if (!hit) { cells[r.name] = '<span class="gray">—</span>'; return; }
          let tag = '';
          if (prev) {
            const diff = hit.price - prev.price;
            if (diff > 0) tag = ' <span class="price-up">▲</span>';
            else if (diff < 0) tag = ' <span class="price-down">▼</span>';
          } else tag = ' <span class="price-new">NEW</span>';
          cells[r.name] = '$' + Number(hit.price).toFixed(2) + tag;
        });
        return { service, cells };
      });
    },

    // ── helpers ───────────────────────────────────────────────────────
    async api(action, data = {}) {
      const r = await $.ajax({
        url: 'api.php', method: 'POST', dataType: 'json',
        data: { action, ...data },
      }).catch(e => e.responseJSON || { error: 'network error' });
      return r;
    },
    flash(msg) { this.toast = msg; setTimeout(() => this.toast = '', 3200); },
  };
}
</script>
</body>
</html>
