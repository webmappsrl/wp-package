// Test dei gruppi di punti della mappa (oc:9211): node --test tests/js/*.test.js
// map/src/clusters.js è un modulo ES senza OpenLayers: qui si prova il calcolo, il disegno si prova nel browser.
const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const { pathToFileURL } = require('node:url');

const load = () => import(pathToFileURL(path.join(__dirname, '..', '..', 'map/src/clusters.js')).href);
const point = (id, properties = {}) => ({ type: 'Feature', geometry: { type: 'Point', coordinates: [9, 40] }, properties: Object.assign({ id }, properties) });
const line = { type: 'Feature', geometry: { type: 'LineString', coordinates: [[9, 40], [9.1, 40.1]] }, properties: { id: 5 } };

test('splitClustered(): vanno nei gruppi solo i punti con cluster: true, il resto resta al componente', async () => {
  const { splitClustered } = await load();
  const grouped = point(1, { cluster: true });
  const numbered = point(2, { number: '3' });
  const lineAsking = { ...line, properties: { id: 6, cluster: true } };
  const { clustered, rest } = splitClustered({ type: 'FeatureCollection', features: [grouped, line, numbered, lineAsking] });
  assert.deepEqual(clustered.features, [grouped]);
  assert.deepEqual(rest.features, [line, numbered, lineAsking]);
});

test('splitClustered(): senza punti da raggruppare la mappa riceve lo stesso GeoJSON di prima', async () => {
  const { splitClustered } = await load();
  const geojson = { type: 'FeatureCollection', features: [line, point(2)] };
  assert.equal(splitClustered(geojson).rest, geojson);
  assert.deepEqual(splitClustered(geojson).clustered.features, []);
  assert.equal(splitClustered(null).rest, null);
  assert.deepEqual(splitClustered(null).clustered.features, []);
});

test('staysTogether(): vero se al massimo ingrandimento i punti stanno ancora entro la distanza dei gruppi', async () => {
  const { staysTogether, CLUSTER_DISTANCE } = await load();
  assert.equal(CLUSTER_DISTANCE, 60);
  assert.equal(staysTogether([100, 100, 100, 100], 0.5), true, 'stesse coordinate');
  assert.equal(staysTogether([0, 0, 30, 10], 0.5), true, '60 pixel');
  assert.equal(staysTogether([0, 0, 31, 10], 0.5), false, 'più di 60 pixel in orizzontale');
  assert.equal(staysTogether([0, 0, 10, 31], 0.5), false, 'più di 60 pixel in verticale');
});

test('clusterRadius(): cresce con il numero di punti, fra 14 e 24', async () => {
  const { clusterRadius } = await load();
  assert.equal(clusterRadius(2), 14);
  assert.equal(clusterRadius(5000), 24);
  const sizes = [2, 10, 50, 200, 954].map(clusterRadius);
  sizes.slice(1).forEach((radius, i) => assert.ok(radius > sizes[i], sizes.join(' ')));
});

test('framed(): inquadratura sui punti dentro il riquadro dell\'app; uno con le coordinate scambiate non la allarga', async () => {
  const { framed } = await load();
  const at = (id, coordinates) => ({ type: 'Feature', geometry: { type: 'Point', coordinates }, properties: { id } });
  const inside = at(1, [9.2, 40.5]);
  const swapped = at(2, [41.05, 9.2]);
  const bounds = [7.99, 38.77, 10.11, 41.3];
  assert.deepEqual(framed([inside, swapped], bounds), [inside]);
  assert.deepEqual(framed([swapped], bounds), [swapped], 'nessuno dentro: tutti');
  assert.deepEqual(framed([inside, swapped], undefined), [inside, swapped], 'senza riquadro: tutti');
  assert.deepEqual(framed([inside, swapped], []), [inside, swapped], 'riquadro vuoto: tutti');
});
