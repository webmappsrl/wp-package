// Test della source «pois» (oc:9000): node --test tests/js/*.test.js
// source-pois.js è uno script del browser: gira in una finestra finta (vm) con un registerSource che tiene
// l'implementazione e un fetch finto per la rotta `wmwp/v1/pois`.
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const ROOT = path.join(__dirname, '..', '..');
const SCRIPT = path.join(ROOT, 'assets/js/source-pois.js');

function load(response, sourceOverrides = {}, configOverrides = {}) {
  const calls = [];
  const fetch = (url) => {
    calls.push(url);
    return Promise.resolve(response);
  };
  const registered = {};
  const source = Object.assign({ id: 'pois', endpoint: 'https://sito.example/wp-json/wmwp/v1/pois', facets: [{ key: 'tipo-poi' }] }, sourceOverrides);
  const window = {
    wmWpSearch: { config: Object.assign({ sources: [source] }, configOverrides), registerSource: (id, impl) => { registered[id] = impl; } }
  };
  vm.runInNewContext(fs.readFileSync(SCRIPT, 'utf8'), { window, fetch, URL, Promise, Error, Object, String, Array });
  return { impl: registered.pois, calls };
}

const query = (overrides = {}) => Object.assign({ text: 'nur', rawText: 'Nuraghe losa', filters: {}, lang: 'it', page: 2, perPage: 12 }, overrides);

test('search() chiede alla rotta testo, pagina, lingua e tipi, e restituisce la risposta', async () => {
  const body = { total: 1, items: [{ id: 1, title: 'Nuraghe' }], facets: [] };
  const { impl, calls } = load({ ok: true, status: 200, json: () => Promise.resolve(body) });
  const result = await impl.search(query({ filters: { 'tipo-poi': ['siti', 'fonti'] } }), null);
  assert.deepEqual(result, body);
  const url = new URL(calls[0]);
  assert.equal(url.searchParams.get('q'), 'Nuraghe losa');
  assert.equal(url.searchParams.get('page'), '2');
  assert.equal(url.searchParams.get('per_page'), '12');
  assert.equal(url.searchParams.get('lang'), 'it');
  assert.deepEqual(url.searchParams.getAll('poi_type[]'), ['siti', 'fonti']);
});

test('senza testo né filtri non manda q né poi_type', async () => {
  const { impl, calls } = load({ ok: true, status: 200, json: () => Promise.resolve({ total: 0, items: [] }) });
  await impl.search(query({ rawText: '', filters: {} }), null);
  const url = new URL(calls[0]);
  assert.equal(url.searchParams.has('q'), false);
  assert.equal(url.searchParams.has('poi_type[]'), false);
});

test('le altre faccette della source (luoghi) vanno alla rotta come filter[chiave][]', async () => {
  const { impl, calls } = load(
    { ok: true, status: 200, json: () => Promise.resolve({ total: 0, items: [], facets: [] }) },
    { facets: [{ key: 'tipo-poi' }, { key: 'provincia' }, { key: 'comune' }] }
  );
  await impl.search(query({ filters: { 'tipo-poi': ['siti'], provincia: ['Nuoro', 'Oristano'], altro: ['x'] } }), null);
  const url = new URL(calls[0]);
  assert.deepEqual(url.searchParams.getAll('poi_type[]'), ['siti']);
  assert.deepEqual(url.searchParams.getAll('filter[provincia][]'), ['Nuoro', 'Oristano']);
  assert.equal(url.searchParams.has('filter[comune][]'), false);
  assert.equal(url.searchParams.has('filter[altro][]'), false);
});

test('una risposta non ok (503) rifiuta la Promise', async () => {
  const { impl } = load({ ok: false, status: 503, json: () => Promise.resolve({ code: 'wmwp_poi_search_unavailable' }) });
  await assert.rejects(impl.search(query(), null), /503/);
});

test('nome della faccetta e tipo della card dalla source, che è nella lingua della pagina', async () => {
  const body = () => ({
    total: 1,
    items: [{ id: 1, title: 'Nuraghe', typeKey: 'poi', typeLabel: 'Point of interest' }],
    facets: [{ key: 'tipo-poi', label: 'Type', values: [] }]
  });
  const sourceOverrides = { facets: [{ key: 'tipo-poi', label: 'Tipo di punto di interesse' }], type_label: 'Punto di interesse' };
  const { impl } = load({ ok: true, status: 200, json: () => Promise.resolve(body()) }, sourceOverrides);
  const result = await impl.search(query(), null);
  assert.equal(result.facets[0].label, 'Tipo di punto di interesse');
  assert.equal(result.items[0].typeLabel, 'Punto di interesse');
  const plain = await load({ ok: true, status: 200, json: () => Promise.resolve(body()) }).impl.search(query(), null);
  assert.equal(plain.facets[0].label, 'Type');
  assert.equal(plain.items[0].typeLabel, 'Point of interest');
});

test('la chiave della faccetta della risposta diventa quella della source (il tema la può cambiare)', async () => {
  const body = { total: 0, items: [], facets: [{ key: 'poi-type', label: 'Type', values: [] }] };
  const { impl } = load({ ok: true, status: 200, json: () => Promise.resolve(body) }, { facets: [{ key: 'tipo-poi', label: 'Tipo' }] });
  const result = await impl.search(query(), null);
  assert.equal(result.facets[0].key, 'tipo-poi');
  assert.equal(result.facets[0].label, 'Tipo');
});

test('la chiave si cambia per nome, non per posizione: un\'altra faccetta della rotta resta com\'è', async () => {
  const body = { total: 0, items: [], facets: [{ key: 'altro', values: [] }, { key: 'poi-type', values: [] }] };
  const { impl } = load({ ok: true, status: 200, json: () => Promise.resolve(body) }, { facets: [{ key: 'tipo-poi' }] });
  const result = await impl.search(query(), null);
  assert.deepEqual(result.facets.map((facet) => facet.key), ['altro', 'tipo-poi']);
});

// oc:9018: le aree degli overlay vanno alla rotta come layer[] (il parametro delle app), non come filter[chiave][]
test('le faccette delle aree vanno alla rotta come layer[]', async () => {
  const { impl, calls } = load(
    { ok: true, status: 200, json: () => Promise.resolve({ total: 0, items: [], facets: [] }) },
    { facets: [{ key: 'tipo-poi' }, { key: 'area-1', param: 'layer', ids: ['3'] }, { key: 'area-2', param: 'layer', ids: ['50'] }] }
  );
  await impl.search(query({ filters: { 'area-1': ['3'], 'area-2': ['50'] } }), null);
  const url = new URL(calls[0]);
  assert.deepEqual(url.searchParams.getAll('layer[]'), ['3', '50']);
  assert.equal(url.searchParams.getAll('filter[area-1][]').length, 0);
});

// oc:9018: senza la faccetta dei tipi (config.json non scaricato) la prima faccetta è un'area, e non diventa i tipi
test('senza faccetta dei tipi, le aree non vanno alla rotta come poi_type[]', async () => {
  const { impl, calls } = load(
    { ok: true, status: 200, json: () => Promise.resolve({ total: 0, items: [], facets: [] }) },
    { facets: [{ key: 'area-1', param: 'layer', ids: ['3'], field: 'layers' }] }
  );
  await impl.search(query({ filters: { 'area-1': ['3'] } }), null);
  const url = new URL(calls[0]);
  assert.deepEqual(url.searchParams.getAll('poi_type[]'), []);
  assert.deepEqual(url.searchParams.getAll('layer[]'), ['3']);
});

// Griglia dei POI (oc:9003): la prima ricerca usa la pagina già disegnata dal server (config.initial), una volta sola
test('in modalità griglia la prima ricerca usa config.initial senza chiamare la rotta', async () => {
  const fs2 = require('node:fs');
  const calls = [];
  const fetch = (url) => { calls.push(url); return Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve({ total: 0, items: [] }) }); };
  const registered = {};
  const source = { id: 'pois', endpoint: 'https://sito.example/wp-json/wmwp/v1/pois', facets: [{ key: 'tipo-poi' }] };
  const initial = { total: 978, items: [], facets: [] };
  const window = { wmWpSearch: { config: { sources: [source], grid: true, initial }, registerSource: (id, impl) => { registered[id] = impl; } } };
  vm.runInNewContext(fs2.readFileSync(SCRIPT, 'utf8'), { window, fetch, URL, Promise, Error, Object, String, Array });
  assert.deepEqual(await registered.pois.search(query({ rawText: '' }), null), initial);
  assert.equal(calls.length, 0);
  await registered.pois.search(query({ rawText: '' }), null);
  assert.equal(calls.length, 1);
});

// Vista «Mappa» (oc:9211)
const mapBody = () => ({
  total: 3,
  items: [
    { id: 7, title: 'Nuraghe Losa', url: '/poi/7', point: [8.79, 40.11] },
    { id: 8, title: 'Fonte', url: '/poi/8', point: [9.1, 40.5] },
    { id: 9, title: 'Senza posizione', url: '/poi/9', point: null }
  ],
  facets: []
});
const answer = (body) => ({ ok: true, status: 200, json: () => Promise.resolve(body()) });
const plain = (value) => JSON.parse(JSON.stringify(value));

test('mappa spenta nella source: nessuna mappa registrata', () => {
  assert.equal(load(answer(mapBody)).impl.map, null);
  assert.equal(load(answer(mapBody), { map: false }).impl.map, null);
});

test('mappa aperta: chiede tutti i punti con map=1, con gli stessi filtri e senza pagina, e dà gli id', async () => {
  const { impl, calls } = load(answer(mapBody), { map: true });
  const result = await impl.search(query({ map: true, filters: { 'tipo-poi': ['siti'] } }), null);
  const url = new URL(calls[0]);
  assert.equal(url.searchParams.get('map'), '1');
  assert.equal(url.searchParams.has('page'), false);
  assert.equal(url.searchParams.has('per_page'), false);
  assert.equal(url.searchParams.get('q'), 'Nuraghe losa');
  assert.deepEqual(url.searchParams.getAll('poi_type[]'), ['siti']);
  assert.deepEqual(plain(result.ids), ['7', '8', '9']);
});

test('elenco: niente map=1 né id, anche con la mappa accesa nella source', async () => {
  const { impl, calls } = load(answer(mapBody), { map: true });
  const result = await impl.search(query(), null);
  assert.equal(new URL(calls[0]).searchParams.has('map'), false);
  assert.equal(new URL(calls[0]).searchParams.get('page'), '2');
  assert.equal(result.ids, undefined);
});

test('mappa: un punto raggruppabile per POI, con nome e colore del tema; quelli senza posizione in missing', async () => {
  const { impl } = load(answer(mapBody), { map: true, map_style: { color: '#B7127F' }, type_label: 'Punto di interesse' });
  const { ids } = await impl.search(query({ map: true }), null);
  assert.equal(impl.map.points, true);
  const { collection, missing } = plain(await impl.map.collection(ids));
  assert.deepEqual(missing, ['9']);
  assert.deepEqual(collection.features.map((feature) => feature.geometry), [
    { type: 'Point', coordinates: [8.79, 40.11] },
    { type: 'Point', coordinates: [9.1, 40.5] }
  ]);
  const { id, cluster, tooltip, pointFillColor } = collection.features[0].properties;
  assert.deepEqual({ id, cluster, tooltip, pointFillColor }, { id: 7, cluster: true, tooltip: 'Nuraghe Losa', pointFillColor: '#B7127F' });
  assert.equal(impl.map.card(8).title, 'Fonte');
  assert.equal(impl.map.card('8').typeLabel, 'Punto di interesse');
  assert.equal(impl.map.card(99), null);
});

test('mappa: i punti di una ricerca di prima non restano fra quelli di adesso', async () => {
  const bodies = [mapBody(), { total: 1, items: [mapBody().items[1]], facets: [] }];
  const { impl } = load({ ok: true, status: 200, json: () => Promise.resolve(bodies.shift()) }, { map: true });
  await impl.search(query({ map: true }), null);
  const { ids } = await impl.search(query({ map: true, rawText: 'fonte' }), null);
  assert.deepEqual(plain(await impl.map.collection(ids)).collection.features.map((feature) => feature.properties.id), [8]);
});

test('griglia aperta con ?view=map: il risultato del server è di una pagina sola, i punti si chiedono tutti', async () => {
  const initial = { total: 3, items: [{ id: 7, title: 'Nuraghe Losa' }], facets: [] };
  const onMap = load(answer(mapBody), { map: true }, { grid: true, initial });
  assert.equal((await onMap.impl.search(query({ map: true }), null)).items.length, 3);
  assert.equal(onMap.calls.length, 1);
  const onList = load(answer(mapBody), { map: true }, { grid: true, initial });
  assert.equal(await onList.impl.search(query(), null), initial);
  assert.equal(onList.calls.length, 0);
});

test('elenco, mappa, elenco, mappa con gli stessi filtri: i punti della mappa si chiedono una volta sola', async () => {
  const { impl, calls } = load(answer(mapBody), { map: true });
  const maps = () => calls.filter((url) => new URL(url).searchParams.has('map')).length;
  await impl.search(query(), null);
  const first = await impl.search(query({ map: true }), null);
  await impl.search(query(), null);
  assert.equal(await impl.search(query({ map: true, page: 5 }), null), first);
  assert.equal(maps(), 1);
  await impl.search(query({ map: true, rawText: 'fonte' }), null);
  assert.equal(maps(), 2, 'un altro testo si chiede');
});
