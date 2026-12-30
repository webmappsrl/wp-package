// Filtri della ricerca (assets/js/search.js, oc:9266): il filtro in uso resta lo stesso elemento della pagina, altrimenti
// VoiceOver riparte dalla cima. Prova lo script vero su un DOM finto: node --test tests/js/*.test.js
const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const { FakeElement } = require('./fake-dom.js');
const logic = require('../../assets/js/search-logic.js');

const SCRIPT = fs.readFileSync(path.join(__dirname, '../../assets/js/search.js'), 'utf8');

// Il DOM finto con quello che serve a costruire una pagina: figli da spostare, focus, `className`
class Node extends FakeElement {
  constructor(tag, document) {
    super();
    this.tagName = tag.toUpperCase();
    this.ownerDocument = document;
    this.dataset = {};
    this.style = { setProperty() {} };
  }

  get className() { return this.getAttribute('class') || ''; }
  set className(value) { this.setAttribute('class', value); }
  get classList() {
    const list = super.classList;
    return Object.assign(list, { add: (name) => list.toggle(name, true), remove: (name) => list.toggle(name, false) });
  }
  get textContent() { return this.children && this.children.length ? this.children.map((child) => child.textContent).join('') : this.text || ''; }
  set textContent(value) {
    (this.children || []).forEach((child) => { child.parentNode = null; });
    if (this.children) {
      this.children = [];
    }
    this.text = String(value);
  }
  get childNodes() { return this.children; }
  appendChild(child) { return this.insertBefore(child, null); }
  insertBefore(child, before) {
    if (child.parentNode) {
      child.parentNode.removeChild(child);
    }
    this.children.splice(before ? this.children.indexOf(before) : this.children.length, 0, child);
    child.parentNode = this;
    return child;
  }
  removeChild(child) {
    this.children = this.children.filter((item) => item !== child);
    child.parentNode = null;
    // Come nel browser: tolto dalla pagina l'elemento con il focus, il focus torna al body
    if (child.contains(this.ownerDocument.activeElement)) {
      this.ownerDocument.activeElement = null;
    }
    return child;
  }
  contains(other) {
    for (let node = other; node; node = node.parentNode) {
      if (node === this) {
        return true;
      }
    }
    return false;
  }
  focus() {
    this.ownerDocument.activeElement = this;
    this.dispatch('focusin');
  }
  scrollIntoView() {}
  matches(selector) {
    if (selector.includes(',')) {
      return selector.split(',').some((part) => this.matches(part.trim()));
    }
    const [, tag, rest] = selector.match(/^([a-z]*)(.*)$/);
    return (!tag || this.tagName === tag.toUpperCase()) && (!rest || super.matches(rest));
  }
}

const NAMES = ['tabs', 'panel', 'filters', 'facets', 'form', 'input', 'status', 'results', 'pager', 'search-label', 'active',
  'filters-open', 'filters-close', 'selection', 'selection-count', 'selection-status', 'selection-download', 'selection-clear',
  'view', 'map-view', 'map', 'map-note'];
const settle = () => new Promise((resolve) => setTimeout(resolve, 5));

// Una griglia con due filtri di sette voci e uno slider; `answer(query)` dà i filtri di ogni ricerca
async function page(answer) {
  const document = { readyState: 'complete', activeElement: null, addEventListener() {} };
  document.createElement = (tag) => new Node(tag, document);
  document.createTextNode = (text) => { const node = new Node('text', document); node.text = text; return node; };
  document.createDocumentFragment = () => new Node('fragment', document);
  const root = new Node('div', document);
  NAMES.forEach((name) => {
    const node = root.appendChild(new Node('div', document));
    node.setAttribute('data-wmwp', name);
    node.value = '';
  });
  document.querySelector = (selector) => ('[data-wmwp="search"]' === selector ? root : null);
  document.getElementById = () => null;
  document.documentElement = new Node('html', document);
  document.body = new Node('body', document);
  const facets = ['stato', 'area'].map((key) => ({ key, label: key })).concat([{ key: 'km', label: 'km', type: 'slider' }]);
  const listeners = {};
  const window = {
    wmWpSearchLogic: logic,
    wmWpSearchConfig: {
      grid: true, collapsible_facets: true, lang: 'it', params: { q: 'q', tab: 'tab', page: 'pg', view: 'view', map: 'map' },
      sources: [{ id: 'tracks', slug: 'tracks', label: 'Percorsi', layout: 'cards', per_page: 12, facets, nouns: { one: '%s percorso', other: '%s percorsi' } }],
    },
    location: { pathname: '/sentieri/', search: '', hash: '' },
    history: { pushState() {}, replaceState() {} },
    addEventListener: (type, listener) => { listeners[type] = listener; },
    getComputedStyle: () => ({ position: 'static' }),
    requestAnimationFrame: (callback) => callback(),
  };
  // setTimeout senza attese: lo slider applica il valore dopo SLIDER_SETTLE_MS
  const context = { window, document, Promise, Intl, Object, String, Number, Array, Error, AbortController, clearTimeout, console, setTimeout: (callback) => setTimeout(callback, 0) };
  vm.runInNewContext(SCRIPT, context);
  window.wmWpSearch.registerSource('tracks', { search: (query) => Promise.resolve({ total: 0, items: [], facets: answer(query) }) });
  await settle();
  const list = root.querySelector('[data-wmwp="facets"]');
  const facet = (key) => list.children.find((node) => node.children[0].textContent === key);
  return {
    document,
    facet,
    // «Indietro» del browser: cambia l'indirizzo e la ricerca riparte
    back: async (search) => {
      window.location.search = search;
      listeners.popstate();
      await settle();
    },
    choose: async (box) => {
      box.checked = !box.checked;
      box.dispatch('change');
      await settle();
    },
    keys: () => list.children.map((node) => node.children[0].textContent),
    opener: (key) => facet(key).querySelector('.wmwp-facet__toggle'),
    more: (key) => facet(key).querySelector('.wmwp-facet__more'),
    rows: (key) => facet(key).querySelectorAll('.wmwp-facet__value'),
    boxes: (key) => facet(key).querySelectorAll('input'),
  };
}

const values = (query, key, count, size = 7) => Array.from({ length: size }, (_, index) => {
  const id = key + index;
  return { id, label: id, count, selected: ((query.filters || {})[key] || []).includes(id) };
});
const full = (query) => {
  const count = Object.keys(query.filters || {}).length ? 3 : 9;
  return [
    { key: 'stato', values: values(query, 'stato', count) },
    { key: 'area', values: values(query, 'area', count) },
    { key: 'km', type: 'slider', available: true, min: 0, max: 20, step: 1, units: 'km', value: ((query.filters || {}).km || [])[0] },
  ];
};
// Gli elementi si confrontano con `===`: assert.equal, quando fallisce, stampa tutto il DOM finto e non finisce più
const visible = (rows) => rows.filter((row) => !row.hidden).length;

test('aprire un filtro e «Mostra di più» non sostituiscono il pulsante premuto', async () => {
  const p = await page(full);
  const opener = p.opener('area');
  const more = p.more('area');
  opener.dispatch('click');
  assert.ok(p.opener('area') === opener);
  assert.equal(opener.getAttribute('aria-expanded'), 'true');
  assert.equal(p.facet('area').children[1].hidden, false);
  assert.equal(more.hidden, false);
  assert.equal(visible(p.rows('area')), 5);
  more.dispatch('click');
  assert.ok(p.more('area') === more);
  assert.equal(more.getAttribute('aria-expanded'), 'true');
  assert.equal(visible(p.rows('area')), 7);
  more.dispatch('click');
  assert.equal(visible(p.rows('area')), 5);
  opener.dispatch('click');
  assert.equal(opener.getAttribute('aria-expanded'), 'false');
  assert.equal(more.hidden, true);
});

test('una voce scelta resta la stessa casella: cambiano i numeri, gli altri filtri si rifanno nello stesso ordine', async () => {
  const p = await page(full);
  p.opener('area').dispatch('click');
  const box = p.boxes('area')[1];
  const other = p.facet('stato');
  // Senza focus sulla casella, come un clic in Safari o con VoiceOver
  await p.choose(box);
  assert.ok(p.boxes('area')[1] === box);
  assert.equal(box.checked, true);
  assert.match(p.rows('area')[0].textContent, /3 percorsi/);
  assert.ok(p.facet('stato') !== other);
  assert.deepEqual(p.keys(), ['stato', 'area', 'km']);
  assert.ok(p.document.activeElement === box);
});

test('un cursore mosso resta lo stesso campo', async () => {
  const p = await page(full);
  const high = p.boxes('km')[1];
  high.focus();
  high.value = '15';
  high.dispatch('input');
  high.dispatch('change');
  await settle();
  await settle();
  assert.ok(p.boxes('km')[1] === high);
  assert.ok(p.document.activeElement === high);
});

test('un cursore mosso con il focus rimasto su un altro filtro prende lui il focus', async () => {
  const p = await page(full);
  await p.choose(p.boxes('stato')[0]);
  const high = p.boxes('km')[1];
  high.value = '15';
  high.dispatch('input');
  high.dispatch('change');
  await settle();
  await settle();
  assert.ok(p.boxes('km')[1] === high);
  assert.ok(p.document.activeElement === high);
});

test('se le voci del filtro in uso cambiano, il filtro si ridisegna con quelle nuove', async () => {
  const p = await page((query) => {
    const size = Object.keys(query.filters || {}).length ? 2 : 7;
    return [{ key: 'stato', values: values(query, 'stato', 4, size) }];
  });
  const box = p.boxes('stato')[0];
  await p.choose(box);
  assert.equal(p.rows('stato').length, 2);
  assert.equal(p.boxes('stato')[0].checked, true);
  assert.ok(p.document.activeElement === p.boxes('stato')[0]);
});

test('due scelte in due filtri: resta sempre quello della scelta, anche con il focus rimasto sull\'altro', async () => {
  const p = await page(full);
  const first = p.boxes('stato')[0];
  await p.choose(first);
  assert.ok(p.document.activeElement === first);
  const second = p.boxes('area')[0];
  await p.choose(second);
  assert.ok(p.boxes('area')[0] === second);
  assert.equal(second.checked, true);
  assert.equal(p.boxes('stato')[0].checked, true);
  assert.ok(p.document.activeElement === second);
});

test('aprire un altro filtro prima della risposta: resta quello aperto, con il focus', async () => {
  const p = await page(full);
  const box = p.boxes('stato')[0];
  box.focus();
  box.checked = true;
  box.dispatch('change');
  const opener = p.opener('area');
  opener.dispatch('click');
  await settle();
  assert.ok(p.opener('area') === opener);
  assert.equal(opener.getAttribute('aria-expanded'), 'true');
  assert.ok(p.document.activeElement === opener);
});

test('una voce scelta tornando indietro si vede, anche oltre le prime e con il filtro chiuso', async () => {
  const p = await page(full);
  p.opener('area').focus();
  await p.back('?area=area6');
  assert.equal(p.boxes('area')[6].checked, true);
  assert.equal(p.rows('area')[6].hidden, false);
  assert.equal(p.opener('area').getAttribute('aria-expanded'), 'true');
});

test('uno slider che non serve più sparisce, anche se è l\'ultimo filtro usato', async () => {
  let available = true;
  const p = await page((query) => full(query).map((view) => ('slider' === view.type ? Object.assign(view, { available }) : view)));
  p.boxes('km')[1].focus();
  available = false;
  await p.back('?q=monte');
  assert.deepEqual(p.keys(), ['stato', 'area']);
});
