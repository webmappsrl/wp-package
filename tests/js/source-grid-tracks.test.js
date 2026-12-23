// Test della source delle griglie di percorsi (oc:9003): node --test tests/js/*.test.js
// source-grid-tracks.js gira in una finestra finta (vm), come source-pois.js, con un fetch finto per `wmwp/v1/tracks`.
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const SCRIPT = path.join(__dirname, '..', '..', 'assets/js/source-grid-tracks.js');
const TrackApi = require(path.join(__dirname, '..', '..', 'assets/js/track-api.js'));
const TRACKS_URL = 'https://shard.example/api/ec/track/multiple';
// `api/ec/track/multiple` finto: una traccia per id
const tracksFetch = (url) => {
  const features = new URL(url).searchParams.get('ids').split(',').map((id) => ({ type: 'Feature', geometry: { type: 'LineString', coordinates: [[9, 40], [9.1, 40.1]] }, properties: { id: Number(id), ref: 'R' + id, layers: [11] } }));
  return Promise.resolve({ ok: true, json: () => Promise.resolve({ type: 'FeatureCollection', features }) });
};

function load(response, initial, extra) {
  const calls = [];
  // Con una funzione la risposta dipende dalla chiamata (errore, annullamento)
  const fetch = (url, options) => {
    calls.push(url);
    return Promise.resolve(typeof response === 'function' ? response(url, options) : response);
  };
  const registered = {};
  const source = {
    id: 'grid',
    endpoint: 'https://sito.example/wp-json/wmwp/v1/tracks',
    grid: 'sentieri',
    facets: [{ key: 'activity' }, { key: 'track_distance', type: 'slider' }, { key: 'area-1', param: 'layer', ids: ['3', '50'] }]
  };
  Object.assign(source, extra || {});
  const window = {
    wmWpSearch: { config: { sources: [source], initial: initial || null, map: { layer_colors: [{ id: 11, color: '#16497B' }] } }, registerSource: (id, impl) => { registered[id] = impl; } },
    wmWpTrackApi: { create: (url) => TrackApi.create(url, { fetch: tracksFetch }) },
    wmWpTrackMap: require(path.join(__dirname, '..', '..', 'assets/js/track-map.js'))
  };
  vm.runInNewContext(fs.readFileSync(SCRIPT, 'utf8'), { window, fetch, URL, Promise, Map, Error, Object, String, Array, JSON });
  return { impl: registered.grid, calls };
}

const query = (overrides = {}) => Object.assign({ rawText: '', filters: {}, lang: 'en', page: 2, perPage: 9 }, overrides);
const ok = (body) => ({ ok: true, status: 200, json: () => Promise.resolve(body) });

test('search() chiede alla rotta griglia, lingua, pagina e filtri con i parametri dell\'indirizzo', async () => {
  const body = { total: 1, items: [{ id: 1 }], facets: [] };
  const { impl, calls } = load(ok(body));
  const result = await impl.search(query({ filters: { activity: ['mtb', 'horse'], track_distance: ['-10'], 'area-1': ['50'] } }), null);
  assert.deepEqual(result, body);
  const url = new URL(calls[0]);
  assert.equal(url.searchParams.get('grid'), 'sentieri');
  assert.equal(url.searchParams.get('lang'), 'en');
  assert.equal(url.searchParams.get('pg'), '2');
  assert.equal(url.searchParams.get('activity'), 'mtb,horse');
  assert.equal(url.searchParams.get('track_distance'), '-10');
  assert.equal(url.searchParams.get('layer'), '50');
});

test('la prima ricerca usa il risultato già disegnato dal server, senza chiamare la rotta', async () => {
  const initial = { total: 27, items: [], facets: [] };
  const { impl, calls } = load(ok({ total: 0, items: [] }), initial);
  assert.deepEqual(await impl.search(query(), null), initial);
  assert.equal(calls.length, 0);
  // La stessa ricerca (oc:9211): il risultato è in memoria. Una diversa va alla rotta
  assert.deepEqual(await impl.search(query(), null), initial);
  assert.equal(calls.length, 0);
  await impl.search(query({ page: 3 }), null);
  assert.equal(calls.length, 1);
});

test('una risposta non ok rifiuta la Promise (la pagina mostra l\'errore, non «0 risultati»)', async () => {
  const { impl } = load({ ok: false, status: 503, json: () => Promise.resolve({}) });
  await assert.rejects(impl.search(query(), null));
});

test('con un testo search() lo manda alla rotta come q, così com\'è scritto (lo ripulisce il server)', async () => {
  const { impl, calls } = load(ok({ total: 0, items: [], facets: [] }));
  await impl.search(query({ rawText: 'Monte Albo', text: 'Monte Albo' }), null);
  assert.equal(new URL(calls[0]).searchParams.get('q'), 'Monte Albo');
  await impl.search(query({ rawText: '', text: '' }), null);
  assert.equal(new URL(calls[1]).searchParams.get('q'), null);
});

test('griglia fissata su un\'area (oc:9120): l\'area va alla rotta come grid_area, senza area il parametro non c\'è', async () => {
  const fixed = load(ok({ total: 0, items: [], facets: [] }), null, { area: 11 });
  await fixed.impl.search(query(), null);
  assert.equal(new URL(fixed.calls[0]).searchParams.get('grid_area'), '11');
  const free = load(ok({ total: 0, items: [], facets: [] }));
  await free.impl.search(query(), null);
  assert.equal(new URL(free.calls[0]).searchParams.get('grid_area'), null);
});

// --- vista mappa (oc:9211) ---------------------------------------------------------------------------
const CARDS = [
  { id: 5, title: 'Monte Corrasi', code: 'B 405', url: '/percorso/5', meta: [] },
  { id: 7, title: 'Tiscali', code: null, url: null, meta: [] }
];
const cards = () => ok({ total: 2, items: CARDS, facets: [] });

test('la mappa c\'è solo con tracks_url; selezione e scarico mai', () => {
  const on = load(cards(), null, { tracks_url: TRACKS_URL }).impl;
  assert.equal(typeof on.map.collection, 'function');
  assert.equal(typeof on.map.card, 'function');
  assert.equal(on.selection, undefined);
  assert.equal(load(cards(), null, { tracks_url: '' }).impl.map, null);
  assert.equal(load(cards()).impl.map, null);
});

test('in vista mappa la rotta dà tutti i percorsi: map=1, senza pagina, con gli stessi filtri; ids per la mappa', async () => {
  const { impl, calls } = load(cards(), null, { tracks_url: TRACKS_URL, area: 11 });
  const result = await impl.search(query({ map: true, page: 4, rawText: 'monte', filters: { activity: ['mtb'] } }), null);
  const params = new URL(calls[0]).searchParams;
  assert.equal(params.get('map'), '1');
  assert.equal(params.get('pg'), null);
  assert.equal(params.get('activity'), 'mtb');
  assert.equal(params.get('q'), 'monte');
  assert.equal(params.get('grid_area'), '11');
  assert.deepEqual(Array.from(result.ids), ['5', '7']);
  assert.equal(result.total, 2);
});

test('in elenco niente map nella richiesta e niente ids nella risposta', async () => {
  const { impl, calls } = load(cards(), null, { tracks_url: TRACKS_URL });
  const result = await impl.search(query(), null);
  assert.equal(new URL(calls[0]).searchParams.get('map'), null);
  assert.equal('ids' in result, false);
});

test('pagina aperta con ?view=map: il risultato del server è di una pagina sola, i percorsi si chiedono tutti', async () => {
  const { impl, calls } = load(cards(), { total: 27, items: [], facets: [] }, { tracks_url: TRACKS_URL });
  const result = await impl.search(query({ map: true }), null);
  assert.equal(calls.length, 1);
  assert.deepEqual(Array.from(result.ids), ['5', '7']);
});

test('elenco, mappa, elenco, mappa con gli stessi filtri: una richiesta sola oltre alla pagina del server', async () => {
  const initial = { total: 2, items: CARDS, facets: [] };
  const { impl, calls } = load(cards(), initial, { tracks_url: TRACKS_URL });
  assert.deepEqual(await impl.search(query(), null), initial);
  await impl.search(query({ map: true }), null);
  assert.deepEqual(await impl.search(query(), null), initial);
  await impl.search(query({ map: true, page: 3 }), null);
  assert.equal(calls.length, 1);
});

test('una risposta fallita o annullata non resta in memoria', async () => {
  let failing = true;
  const { impl, calls } = load(() => (failing ? { ok: false, status: 503, json: () => Promise.resolve({}) } : cards()), null, { tracks_url: TRACKS_URL });
  await assert.rejects(impl.search(query({ map: true }), null));
  failing = false;
  assert.equal((await impl.search(query({ map: true }), null)).total, 2);
  assert.equal(calls.length, 2);

  // Annullata mentre è in volo: chi chiede dopo la rifà, invece di ricevere l'annullamento dell'altra
  const controller = new AbortController();
  let call = 0;
  const pending = load((url, options) => {
    call += 1;
    return call === 1
      ? new Promise((resolve, reject) => options.signal.addEventListener('abort', () => reject(Object.assign(new Error('aborted'), { name: 'AbortError' }))))
      : cards();
  }, null, { tracks_url: TRACKS_URL });
  const first = pending.impl.search(query({ map: true }), controller.signal);
  controller.abort();
  const second = pending.impl.search(query({ map: true }), new AbortController().signal);
  await assert.rejects(first, { name: 'AbortError' });
  assert.equal((await second).total, 2);
  assert.equal(pending.calls.length, 2);
});

test('la memoria tiene sei ricerche, poi toglie la meno recente', async () => {
  const { impl, calls } = load(cards());
  for (const page of [1, 2, 3, 4, 5, 6]) {
    await impl.search(query({ page }), null);
  }
  await impl.search(query({ page: 1 }), null);
  assert.equal(calls.length, 6);
  await impl.search(query({ page: 7 }), null);
  await impl.search(query({ page: 2 }), null);
  assert.equal(calls.length, 8, 'la 2 era la meno recente ed è uscita');
});

test('mappa: nome, codice e indirizzo dalle card della rotta; il riquadro al clic mostra la stessa card', async () => {
  const { impl } = load(cards(), null, { tracks_url: TRACKS_URL });
  const { ids } = await impl.search(query({ map: true }), null);
  const { collection, missing } = await impl.map.collection(ids, 'en', null, null, []);
  assert.equal(missing.length, 0);
  assert.equal(collection.features[0].properties.tooltip, 'B 405 · Monte Corrasi');
  assert.equal(collection.features[0].properties.url, '/percorso/5');
  assert.equal(collection.features[0].properties.strokeColor, '#16497B');
  assert.deepEqual(impl.map.card(5, 'en'), CARDS[0]);
  assert.equal(impl.map.card(999, 'en'), null);
});
