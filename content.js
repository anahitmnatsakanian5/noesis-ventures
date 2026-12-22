/* content.js: hydrates static pages from the JSON API.
   Static markup stays as the fallback when the API or database is unavailable.
   All DOM is built with createElement/textContent; no innerHTML with data. */
(function () {
  'use strict';

  function el(tag, attrs, text) {
    var n = document.createElement(tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (k) {
        if (attrs[k] === null || attrs[k] === undefined || attrs[k] === false) return;
        n.setAttribute(k, attrs[k] === true ? '' : attrs[k]);
      });
    }
    if (text !== undefined && text !== null) n.textContent = text;
    return n;
  }

  function fetchJSON(url) {
    var ctrl = typeof AbortController === 'function' ? new AbortController() : null;
    var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, 8000) : null;
    return fetch(url, { headers: { Accept: 'application/json' }, signal: ctrl ? ctrl.signal : undefined })
      .then(function (res) {
        if (timer) clearTimeout(timer);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
      });
  }

  function isHttps(u) { return typeof u === 'string' && /^https:\/\//i.test(u); }
  function isHttp(u) { return typeof u === 'string' && /^https?:\/\//i.test(u); }
  function isExternal(u) { return isHttp(u); }
  function upper(s) { return String(s || '').toUpperCase(); }

  function articleLinkAttrs(url) {
    return isExternal(url) ? { href: url, target: '_blank', rel: 'noopener noreferrer' } : { href: url };
  }

  /* ---------------- Portfolio ---------------- */
  function renderPortfolio(companies) {
    var grid = document.querySelector('.portfolio-grid');
    if (!grid) return;
    var cards = document.createDocumentFragment();
    var modals = document.createDocumentFragment();

    companies.forEach(function (c) {
      var card = el('article', { class: 'company-card reveal is-visible', id: c.slug });
      card.dataset.sector = c.sector || '';
      card.dataset.stage = c.stage || '';
      card.dataset.year = c.year_invested ? String(c.year_invested) : '';

      var logo = el('div', { class: 'company-logo' });
      if (c.logo) logo.appendChild(el('img', { loading: 'lazy', decoding: 'async', src: c.logo, alt: c.name + ' logo' }));
      card.appendChild(logo);

      var h3 = el('h3');
      h3.appendChild(el('span', { class: 'company-name-link' }, upper(c.name)));
      card.appendChild(h3);

      card.appendChild(el('p', null, c.description || c.short_description || ''));
      card.appendChild(el('button', { type: 'button', class: 'company-learn', 'data-open-modal': c.slug }, 'Learn more'));
      cards.appendChild(card);

      var backdrop = el('div', { class: 'modal-backdrop', 'data-modal-id': c.slug });
      var win = el('div', { class: 'modal-window' });
      win.appendChild(el('button', { class: 'modal-close', type: 'button', 'data-close-modal': true, 'aria-label': 'Close' }, '×'));
      var mh = el('h3');
      mh.appendChild(el('span', { class: 'modal-name-link' }, upper(c.name)));
      win.appendChild(mh);
      win.appendChild(el('p', null, c.description || c.short_description || ''));

      var facts = [];
      if (c.sector) facts.push(['Sector', c.sector]);
      if (c.stage) facts.push(['Stage', c.stage]);
      var loc = [c.hq_city, c.hq_country].filter(Boolean).join(', ');
      if (loc) facts.push(['Headquarters', loc]);
      if (c.year_invested) facts.push(['Invested', String(c.year_invested)]);
      if (c.year_founded) facts.push(['Founded', String(c.year_founded)]);
      if (facts.length) {
        var dl = el('dl', { class: 'modal-facts' });
        facts.forEach(function (f) {
          dl.appendChild(el('dt', null, f[0]));
          dl.appendChild(el('dd', null, f[1]));
        });
        win.appendChild(dl);
      }
      if (isHttp(c.website)) {
        win.appendChild(el('p', null)).appendChild(el('a', { href: c.website, target: '_blank', rel: 'noopener noreferrer' }, 'Visit website'));
      }
      backdrop.appendChild(win);
      modals.appendChild(backdrop);
    });

    grid.replaceChildren(cards);
    document.querySelectorAll('.modal-backdrop[data-modal-id]').forEach(function (m) { m.remove(); });
    document.body.appendChild(modals);
    if (typeof window.initModals === 'function') window.initModals();

    buildFilters(grid, companies);
    buildMap(companies);

    if (location.hash.length > 1) {
      var target = document.getElementById(decodeURIComponent(location.hash.slice(1)));
      if (target) target.scrollIntoView();
    }
  }

  function buildFilters(grid, companies) {
    var section = grid.parentNode;
    // rebuild when the cards are replaced by database data
    var oldBar = document.getElementById('portfolioFilters');
    if (oldBar) oldBar.remove();
    var oldEmpty = section.querySelector('.filter-empty');
    if (oldEmpty) oldEmpty.remove();
    function uniq(fn) {
      var seen = {};
      companies.forEach(function (c) { var v = fn(c); if (v) seen[v] = true; });
      return Object.keys(seen);
    }
    var sectors = uniq(function (c) { return c.sector; }).sort();
    var stageOrder = ['Pre-seed', 'Seed', 'Series A', 'Series B', 'Series C'];
    var stages = uniq(function (c) { return c.stage; }).sort(function (a, b) {
      var ia = stageOrder.indexOf(a), ib = stageOrder.indexOf(b);
      return (ia < 0 ? 99 : ia) - (ib < 0 ? 99 : ib) || a.localeCompare(b);
    });
    var years = uniq(function (c) { return c.year_invested ? String(c.year_invested) : ''; }).sort().reverse();

    var form = el('form', { id: 'portfolioFilters', class: 'filter-bar', role: 'search', 'aria-label': 'Filter portfolio companies' });
    var selects = {};
    function addSelect(key, label, values) {
      if (!values.length) return;
      var wrap = el('div', { class: 'filter-field' });
      var id = 'filter-' + key;
      wrap.appendChild(el('label', { for: id }, label));
      var sel = el('select', { id: id });
      sel.appendChild(el('option', { value: '' }, 'All'));
      values.forEach(function (v) { sel.appendChild(el('option', { value: v }, v)); });
      wrap.appendChild(sel);
      form.appendChild(wrap);
      selects[key] = sel;
      sel.addEventListener('change', apply);
    }
    addSelect('sector', 'Sector', sectors);
    addSelect('stage', 'Stage', stages);
    addSelect('year', 'Year invested', years);

    var reset = el('button', { type: 'button', class: 'filter-reset' }, 'Reset');
    form.appendChild(reset);
    var count = el('p', { class: 'filter-count', role: 'status', 'aria-live': 'polite' });
    form.appendChild(count);
    form.addEventListener('submit', function (e) { e.preventDefault(); });
    reset.addEventListener('click', function () {
      Object.keys(selects).forEach(function (k) { selects[k].value = ''; });
      apply();
    });

    var empty = el('p', { class: 'filter-empty', hidden: true }, 'No companies match these filters.');

    function apply() {
      var shown = 0;
      grid.querySelectorAll('.company-card').forEach(function (card) {
        var ok = (!selects.sector || !selects.sector.value || card.dataset.sector === selects.sector.value) &&
                 (!selects.stage || !selects.stage.value || card.dataset.stage === selects.stage.value) &&
                 (!selects.year || !selects.year.value || card.dataset.year === selects.year.value);
        card.hidden = !ok;
        if (ok) shown++;
      });
      count.textContent = shown + (shown === 1 ? ' company' : ' companies');
      empty.hidden = shown !== 0;
    }

    section.insertBefore(form, grid);
    section.appendChild(empty);
    apply();
  }

  function buildMap(companies) {
    var section = document.getElementById('where-we-invest');
    if (!section) return;
    var located = companies.filter(function (c) {
      return typeof c.latitude === 'number' && typeof c.longitude === 'number' &&
             isFinite(c.latitude) && isFinite(c.longitude);
    });
    if (!located.length) return;

    // Plain list of cities: always available, also the fallback if the map fails.
    var list = document.getElementById('mapCities');
    if (list) {
      list.replaceChildren();
      located.forEach(function (c) {
        var li = el('li');
        li.appendChild(el('a', { href: '#' + c.slug }, c.name));
        var place = [c.hq_city, c.hq_country].filter(Boolean).join(', ');
        if (place) li.appendChild(document.createTextNode(' — ' + place));
        list.appendChild(li);
      });
    }
    section.hidden = false;

    var mapEl = document.getElementById('investMap');
    if (!mapEl) return;

    function fail() { mapEl.hidden = true; var n = section.querySelector('.map-note'); if (n) n.hidden = false; }

    function init() {
      if (!window.L) return fail();
      try {
        var map = window.L.map(mapEl, { scrollWheelZoom: false }).setView([30, 0], 2);
        var layer = window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
          maxZoom: 18,
          attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);
        var errors = 0;
        layer.on('tileerror', function () { errors++; if (errors > 6) fail(); });
        var pts = [];
        located.forEach(function (c) {
          var pop = el('div', { class: 'map-popup' });
          pop.appendChild(el('strong', null, c.name));
          var place = [c.hq_city, c.hq_country].filter(Boolean).join(', ');
          if (place) pop.appendChild(el('div', null, place));
          if (c.sector) pop.appendChild(el('div', null, c.sector));
          pop.appendChild(el('a', { href: '#' + c.slug }, 'View company'));
          window.L.marker([c.latitude, c.longitude], { title: c.name, alt: c.name }).addTo(map).bindPopup(pop);
          pts.push([c.latitude, c.longitude]);
        });
        if (pts.length > 1) map.fitBounds(pts, { padding: [40, 40], maxZoom: 6 });
        else map.setView(pts[0], 5);
      } catch (e) { fail(); }
    }

    if (window.L) return init();
    var css = el('link', { rel: 'stylesheet', href: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css' });
    document.head.appendChild(css);
    var js = el('script', { src: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js' });
    js.onload = init;
    js.onerror = fail;
    document.head.appendChild(js);
  }

  /* ---------------- Team ---------------- */
  function renderTeam(members) {
    var grid = document.querySelector('.team-grid');
    if (!grid) return;
    var frag = document.createDocumentFragment();
    members.forEach(function (m) {
      var card = el('article', { class: 'person-card reveal is-visible' });
      var photo = el('div', { class: 'person-photo' });
      if (m.photo) photo.appendChild(el('img', { loading: 'lazy', decoding: 'async', src: m.photo, alt: m.name }));
      card.appendChild(photo);
      card.appendChild(el('h3', null, upper(m.name)));
      card.appendChild(el('p', { class: 'person-role' }, upper(m.role)));
      card.appendChild(el('p', { class: 'person-bio' }, m.bio || ''));
      if (isHttps(m.linkedin_url)) {
        var a = el('a', { class: 'person-linkedin', href: m.linkedin_url, target: '_blank', rel: 'noopener noreferrer', 'aria-label': m.name + ' on LinkedIn' });
        a.appendChild(el('img', { src: 'Pictures/LinkedIn_purple.png', alt: '' }));
        card.appendChild(a);
      }
      frag.appendChild(card);
    });
    grid.replaceChildren(frag);
  }

  /* ---------------- News ---------------- */
  function renderNews(articles) {
    var inner = document.querySelector('.news-articles-inner');
    if (!inner) return;
    var frag = document.createDocumentFragment();
    articles.forEach(function (a) {
      var attrs = articleLinkAttrs(a.url);
      var card = el('article', { class: 'news-card reveal is-visible' });
      if (a.image) {
        var il = el('a', Object.assign({ class: 'news-image-link' }, attrs));
        il.setAttribute('aria-hidden', 'true');
        il.setAttribute('tabindex', '-1');
        il.appendChild(el('img', { loading: 'lazy', decoding: 'async', src: a.image, alt: '' }));
        card.appendChild(il);
      }
      var h3 = el('h3');
      h3.appendChild(el('a', Object.assign({ class: 'news-title-link' }, attrs), upper(a.title)));
      card.appendChild(h3);
      if (a.summary) card.appendChild(el('p', { class: 'news-summary' }, a.summary));
      frag.appendChild(card);
    });
    inner.replaceChildren(frag);
  }

  /* ---------------- Home ---------------- */
  function hydrateHome() {
    var featured = document.querySelector('.home-featured [data-hydrate="featured"]');
    var team = document.querySelector('.home-team [data-hydrate="team"]');
    var news = document.querySelector('.home-news [data-hydrate="news"]');

    if (featured) {
      fetchJSON('api/portfolio.php').then(function (d) {
        var list = (d && d.companies || []).slice(0, 6);
        if (!list.length) return;
        var frag = document.createDocumentFragment();
        list.forEach(function (c) {
          var a = el('a', { class: 'featured-card reveal is-visible', href: 'portfolio.html#' + c.slug });
          var logo = el('span', { class: 'featured-logo' });
          if (c.logo) logo.appendChild(el('img', { loading: 'lazy', decoding: 'async', src: c.logo, alt: c.name + ' logo' }));
          a.appendChild(logo);
          a.appendChild(el('h4', null, upper(c.name)));
          a.appendChild(el('p', null, c.short_description || ''));
          frag.appendChild(a);
        });
        featured.replaceChildren(frag);
      }).catch(function () {});
    }
    if (team) {
      fetchJSON('api/team.php').then(function (d) {
        var list = (d && d.members || []).slice(0, 4);
        if (!list.length) return;
        var frag = document.createDocumentFragment();
        list.forEach(function (m) {
          var c = el('div', { class: 'team-preview-card reveal is-visible' });
          if (m.photo) c.appendChild(el('img', { loading: 'lazy', decoding: 'async', src: m.photo, alt: m.name }));
          c.appendChild(el('h4', null, upper(m.name)));
          c.appendChild(el('p', null, upper(m.role)));
          frag.appendChild(c);
        });
        team.replaceChildren(frag);
      }).catch(function () {});
    }
    if (news) {
      fetchJSON('api/articles.php?limit=2').then(function (d) {
        var list = (d && d.articles || []).slice(0, 2);
        if (!list.length) return;
        var frag = document.createDocumentFragment();
        list.forEach(function (a) {
          var card = el('a', Object.assign({ class: 'news-preview-card reveal is-visible' }, articleLinkAttrs(a.url)));
          if (a.image) card.appendChild(el('img', { loading: 'lazy', decoding: 'async', src: a.image, alt: '' }));
          card.appendChild(el('h4', null, upper(a.title)));
          frag.appendChild(card);
        });
        news.replaceChildren(frag);
      }).catch(function () {});
    }
  }

  function start() {
    var staticGrid = document.querySelector('.portfolio-grid');
    if (staticGrid) {
      // filters work on the built-in cards right away; database data replaces them if available
      var staticCompanies = Array.prototype.map.call(staticGrid.querySelectorAll('.company-card'), function (card) {
        return { sector: card.dataset.sector || '', stage: card.dataset.stage || '', year_invested: card.dataset.year || '' };
      });
      if (staticCompanies.length) buildFilters(staticGrid, staticCompanies);
      // map data from the built-in cards, used when the database is not available
      var staticMapData = Array.prototype.map.call(staticGrid.querySelectorAll('.company-card[data-lat]'), function (card) {
        return {
          slug: card.id, name: card.dataset.name || card.id, hq_city: card.dataset.city || '', hq_country: card.dataset.country || '',
          sector: card.dataset.sector || '', latitude: parseFloat(card.dataset.lat), longitude: parseFloat(card.dataset.lng)
        };
      });
      fetchJSON('api/portfolio.php').then(function (d) {
        if (d && d.companies && d.companies.length) renderPortfolio(d.companies);
        else buildMap(staticMapData);
      }).catch(function () { buildMap(staticMapData); });
    }
    if (document.querySelector('.team-grid')) {
      fetchJSON('api/team.php').then(function (d) {
        if (d && d.members && d.members.length) renderTeam(d.members);
      }).catch(function () {});
    }
    if (document.querySelector('.news-articles-inner')) {
      fetchJSON('api/articles.php').then(function (d) {
        if (d && d.articles && d.articles.length) renderNews(d.articles);
      }).catch(function () {});
    }
    hydrateHome();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
