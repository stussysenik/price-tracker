<?php
// index.php — landing + drag-board dashboard in one Alpine SPA. No build step.
require __DIR__ . '/config.php';
?>
<!doctype html>
<html lang="en" class="bg-white">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Boring Price Tracker — know your competitors' prices before your customers do</title>
  <meta name="description" content="Weekly competitor price reports for local service businesses. Drop in a URL, watch us scrape it live, get a PDF every Monday. $19/mo.">

  <link rel="stylesheet" href="https://unpkg.com/tachyons@4.12.0/css/tachyons.min.css">
  <script src="https://unpkg.com/@unocss/runtime"></script>
  <script>
    window.__unocss = { theme: { colors: { brand: '#2563eb', accent: '#16a34a' } } };
  </script>

  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
  <script defer src="https://unpkg.com/alpinejs@3.14.1/dist/cdn.min.js"></script>

  <style>
    [x-cloak] { display: none !important; }
    body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Helvetica, Arial, sans-serif; }
    .price-up { color: #dc2626; } .price-down { color: #16a34a; } .price-new { color: #2563eb; font-weight: 600; }
    .grab { user-select: none; }
    .transition { transition: all .15s ease; }
  </style>
</head>
<body class="bg-near-white">

<div x-data="tracker()" x-init="init()" x-cloak class="min-vh-100 flex flex-column">

  <!-- nav -->
  <nav class="bg-white bb b--light-gray flex items-center justify-between ph4 pv3">
    <a href="/" class="f3 fw7 black no-underline flex items-center gap-2">
      <span class="bg-brand white br-100 dib tc" style="width:28px;height:28px;line-height:28px;font-size:14px">&#x1F4CA;</span>
      <span>Boring Price Tracker</span>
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
      <section class="pv5 ph4 tc mw8 center">
        <p class="f6 fw7 brand tracked ttu mb3">Local competitor intelligence &middot; $19/mo &middot; No free tier</p>
        <h1 class="f1 fw8 lh-title mb3 measure center">Know your competitors' prices before your customers do.</h1>
        <p class="f4 gray measure center lh-copy mb4">
          Drop in a competitor URL. We scrape it, extract every price with AI, and email you a one-page PDF
          each Monday that flags exactly who raised, dropped, or added a price. Built for gyms, detailers,
          cleaners, and plumbers who are tired of guessing.
        </p>
        <form @submit.prevent="login()" class="flex flex-wrap justify-center gap2 mw6 center">
          <input type="email" x-model="email" required placeholder="you@yourbusiness.com"
                 class="input-reset ba b--light-gray pa3 br2 flex-grow-1" style="min-width:240px">
          <button class="bg-brand white bn pa3 br2 fw7 pointer" :disabled="loading">
            <span x-text="loading ? '…' : 'Start my reports →'"></span>
          </button>
        </form>
        <button @click="login(true)" class="mt3 link dim gray underline f6 pointer bg-transparent bn">
          or try the demo with sample data (no email needed)
        </button>
      </section>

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

      <section class="pv5 ph4 mw6 center tc">
        <div class="bg-white br3 pa5 shadow-4 ba b--brand">
          <p class="f6 gray ttu fw7 tracked">Simple pricing</p>
          <div class="flex items-baseline justify-center gap2 mb3">
            <span class="f-65 fw8">$19</span><span class="f4 gray">/month</span>
          </div>
          <ul class="list pl0 f6 lh-copy gray tl mb4">
            <li class="mb2">&check; Track up to 5 local competitors</li>
            <li class="mb2">&check; AI price extraction (GPT-4o-mini)</li>
            <li class="mb2">&check; PDF report emailed every Monday</li>
            <li class="mb2">&check; Price-change highlighting as it happens</li>
            <li>&check; Cancel anytime</li>
          </ul>
          <p class="f7 gray">No free tier. Charge immediately to validate.</p>
        </div>
      </section>
    </div>
  </template>

  <!-- ── DASHBOARD (logged in) ──────────────────────────────────────── -->
  <template x-if="user">
    <main class="flex-grow-1 ph4 pv5 mw8 center w-100">

      <!-- paywall -->
      <div x-show="user.subscription !== 'active' && !demo" class="bg-white br3 pa5 shadow-4 tc">
        <h2 class="fw7 mb2">Unlock your board</h2>
        <p class="gray mb4">One flat price. No tiers, no usage fees.</p>
        <div class="flex items-baseline justify-center gap2 mb4">
          <span class="f2 fw8">$19</span><span class="f4 gray">/month</span>
        </div>
        <button @click="checkout()" class="bg-brand white bn pa3 br2 fw7 pointer f4">
          Subscribe with Stripe →
        </button>
        <button @click="demoStart()" class="db center mt3 link dim gray underline f7 pointer bg-transparent bn">
          or preview with sample data first
        </button>
      </div>

      <!-- active board -->
      <div x-show="user.subscription === 'active' || demo">

        <!-- drop zone: drag/paste a URL here to add + scrape it live -->
        <div x-show="competitors.length < 5"
             @dragover.prevent="dragOver = true"
             @dragleave="dragOver = false"
             @drop.prevent="onDrop($event)"
             :class="dragOver ? 'bg-light-blue b--blue' : 'bg-near-white b--light-gray'"
             class="br3 pa4 mb4 tc ba b--dashed transition">
          <p class="f5 fw7 mb1 m0">Drop a competitor URL here</p>
          <p class="f7 gray m0">or paste one below. We scrape it the moment it lands.</p>
          <form @submit.prevent="addFromDrop()" class="flex flex-wrap justify-center gap2 mt3">
            <input type="text" x-model="form.name" placeholder="Name - e.g. Joes Gym" required
                   class="input-reset ba b--light-gray pa2 br2" style="min-width:160px;flex:1">
            <input type="url" x-model="form.url" placeholder="https://joesgym.com/pricing" required
                   class="input-reset ba b--light-gray pa2 br2" style="min-width:220px;flex:2">
            <button class="bg-brand white bn pa2 br2 fw7 pointer">Add + scrape</button>
          </form>
        </div>

        <!-- live activity feed: the system talking while it generates -->
        <div x-show="feed.length" class="bg-white br3 pa4 shadow-4 mb4">
          <h3 class="fw7 f5 mb2 m0">Live</h3>
          <div class="f6 lh-copy">
            <template x-for="(line, i) in feed" :key="i">
              <div class="pv1"
                   :class="line.kind === 'done' ? 'brand fw7' : line.kind === 'error' ? 'red' : 'gray'">
                <span x-text="line.icon + ' ' + line.text"></span>
              </div>
            </template>
          </div>
        </div>

        <!-- empty state -->
        <div x-show="!competitors.length" class="bg-white br3 pa5 shadow-4 tc">
          <p class="gray">No competitors yet. Drop a URL above, or
            <button @click="demoStart()" class="link brand underline pointer bg-transparent bn">load sample data</button>
            to watch the board come alive.</p>
        </div>

        <!-- competitor cards: drag handle to reorder, drag to trash to remove -->
        <div x-show="competitors.length">
          <div class="flex items-center justify-between mb2">
            <p class="f7 gray m0">&#x2195; Drag to reorder by priority</p>
            <div id="trash" class="f7 gray br2 ph2 pv1 ba b--dashed b--light-gray">&#x1F5D1; drop here to remove</div>
          </div>
          <div id="competitor-cards" class="flex flex-wrap gap3 mb5">
            <template x-for="c in competitors" :key="c.id">
              <div :data-id="c.id"
                   :class="c.scraping ? 'b--blue' : ''"
                   class="bg-white br3 pa4 shadow-4 ba b--transparent" style="flex:1;min-width:260px;max-width:360px">
                <div class="flex items-start justify-between mb2">
                  <div class="flex items-start gap2">
                    <span class="dib mt1 f5 gray grab cursor-move" title="drag to reorder">&#x22EE;</span>
                    <div>
                      <h3 class="fw7 mb0" x-text="c.name"></h3>
                      <a :href="c.url" target="_blank" class="f6 gray underline" x-text="c.url"></a>
                    </div>
                  </div>
                  <span x-show="c.scraping" class="f7 brand fw7">&#9679;</span>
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
                <p x-show="!c.prices || !c.prices.length" class="f6 gray i m0">
                  <span x-text="c.scraping ? 'Scraping…' : 'No prices yet.'"></span>
                </p>
              </div>
            </template>
          </div>
        </div>

        <!-- price comparison matrix -->
        <div x-show="reportRows.length" class="bg-white br3 pa4 shadow-4">
          <h3 class="fw7 mb3">Price comparison</h3>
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
    user: null, demo: false, loading: false, email: '', dragOver: false,
    competitors: [], reportRows: [], feed: [], toast: '',
    form: { name: '', url: '' }, sortable: null,
    howto: [
      { t: 'Drop in a URL', d: 'Paste or drag a competitor pricing page onto the board. Their pricing page, not their homepage.' },
      { t: 'We scrape it live', d: 'The moment it lands we fetch the page through a residential proxy so you never get blocked.' },
      { t: 'AI extracts prices', d: 'GPT-4o-mini reads the messy HTML and returns clean service to price pairs.' },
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
      this.flash('Welcome. Drop in your first competitor.');
    },

    async logout() { await this.api('logout'); this.user = null; this.competitors = []; location.reload(); },

    async demoStart() {
      this.loading = true;
      await this.api('demo_start');
      this.demo = true;
      await this.loadCompetitors();
      this.loading = false;
      this.flash('Demo loaded. Watch the board scrape them live.');
    },

    async loadCompetitors() {
      const r = await this.api('competitors_list');
      this.competitors = (r.competitors || []).map(c => ({ ...c, scraping: false }));
      this.$nextTick(() => this.initSortable());
    },

    // ── drag-and-drop: the core interaction ─────────────────────────────
    onDrop(e) {
      this.dragOver = false;
      const url = e.dataTransfer.getData('text/uri-list') || e.dataTransfer.getData('text/plain');
      if (url) { this.form.url = url.trim(); this.form.name = this.guessName(url); }
    },

    addFromDrop() {
      if (!this.form.name || !this.form.url) return;
      this.addCompetitor(this.form.name, this.form.url);
      this.form = { name: '', url: '' };
    },

    guessName(url) {
      try { return new URL(url).hostname.replace(/^www\./, '').split('.')[0]; }
      catch { return ''; }
    },

    async addCompetitor(name, url) {
      const r = await this.api('competitor_add', { name, url });
      if (r.error) return this.flash(r.error);
      const card = { ...r, prices: [], scraping: true };
      this.competitors.push(card);
      this.$nextTick(() => this.initSortable());
      this.runStream(r.id);   // drop => watch it scrape live
    },

    async removeCompetitor(id) {
      await this.api('competitor_delete', { id });
      this.competitors = this.competitors.filter(c => c.id !== id);
      this.$nextTick(() => this.initSortable());
    },

    // SSE live pipeline: open stream.php and render each stage into the feed
    runStream(id) {
      this.feed = [];
      const es = new EventSource('stream.php?id=' + id);
      es.addEventListener('stage', e => { const d = JSON.parse(e.data); this.feed.push({ icon: '&#x23F1;', text: d.label, kind: 'stage' }); });
      es.addEventListener('prices', e => {
        const d = JSON.parse(e.data);
        const card = this.competitors.find(c => c.id === d.id);
        if (card) { card.prices = d.prices; card.scraping = false; }
      });
      es.addEventListener('done', e => {
        const d = JSON.parse(e.data);
        this.feed.push({ icon: '&#x2713;', text: 'Report emailed. Done.', kind: 'done' });
        this.loadReport();
        es.close();
      });
      es.addEventListener('error', e => {
        const d = JSON.parse(e.data);
        const card = this.competitors.find(c => c.id === id);
        if (card) card.scraping = false;
        this.feed.push({ icon: '&#x26A0;', text: d.msg || 'Failed', kind: 'error' });
        es.close();
      });
    },

    async loadReport() {
      const r = await this.api('report');
      if (!r.error) this.reportRows = r.rows;
    },

    // SortableJS: drag handle to reorder, drag card to trash to remove
    initSortable() {
      const el = document.getElementById('competitor-cards');
      const trash = document.getElementById('trash');
      if (!el) return;
      if (this.sortable) this.sortable.destroy();
      const self = this;
      const opts = {
        handle: '.grab', animation: 150, ghostClass: 'bg-light-blue',
        group: { name: 'competitors', pull: false, put: true },
        onEnd(evt) {
          if (evt.to === trash) { self.removeCompetitor(parseInt(evt.item.dataset.id)); return; }
          const ids = [...el.querySelectorAll('[data-id]')].map(n => parseInt(n.dataset.id));
          const byId = Object.fromEntries(self.competitors.map(c => [c.id, c]));
          self.competitors = ids.map(id => byId[id]).filter(Boolean);
          self.api('competitor_reorder', { ids });
        },
      };
      this.sortable = Sortable.create(el, opts);
      if (trash) Sortable.create(trash, { group: 'competitors', animation: 150 });
    },

    async checkout() {
      const r = await this.api('checkout');
      if (r.url) location.href = r.url;
    },

    // comparison matrix from reportRows
    get matrix() {
      const services = [...new Set(this.reportRows.flatMap(r => r.prices.map(p => p.service)))];
      return services.map(service => {
        const cells = {};
        this.reportRows.forEach(r => {
          const hit = r.prices.find(p => p.service === service);
          const prev = (r.prev_prices || []).find(p => p.service === service);
          if (!hit) { cells[r.name] = '<span class="gray">-</span>'; return; }
          let tag = '';
          if (prev) {
            const diff = hit.price - prev.price;
            if (diff > 0) tag = ' <span class="price-up">&#9650;</span>';
            else if (diff < 0) tag = ' <span class="price-down">&#9660;</span>';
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
