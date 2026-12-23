/*
 * Gruppi di punti vicini (oc:9211), la parte di calcolo: senza OpenLayers, così si prova con node --test
 * (tests/js/map-clusters.test.js). Il layer che li disegna sta in index.js.
 */

// Pixel entro cui due punti stanno nello stesso gruppo: la distanza della mappa delle app (map-core, CLUSTER_DISTANCE)
export const CLUSTER_DISTANCE = 60;

const RADIUS_MIN = 14;
const RADIUS_MAX = 24;

/**
 * Divide i punti da raggruppare (Point con `cluster: true` nelle properties) da tutto il resto, che disegna il
 * componente. Senza punti da raggruppare `rest` è lo stesso GeoJSON ricevuto.
 */
export function splitClustered(geojson) {
  const features = (geojson && geojson.features) || [];
  const grouped = (feature) => !!(feature && feature.properties && feature.properties.cluster === true
    && feature.geometry && feature.geometry.type === 'Point');
  const clustered = { type: 'FeatureCollection', features: features.filter(grouped) };
  return {
    clustered,
    rest: clustered.features.length ? { ...geojson, features: features.filter((feature) => !grouped(feature)) } : geojson
  };
}

/**
 * Vero se i punti di un gruppo restano insieme anche al massimo ingrandimento: avvicinare la mappa non li dividerebbe.
 * `extent` è il riquadro dei punti [minX, minY, maxX, maxY], `minResolution` la risoluzione più fine della vista.
 */
export function staysTogether(extent, minResolution) {
  return Math.max(extent[2] - extent[0], extent[3] - extent[1]) / minResolution <= CLUSTER_DISTANCE;
}

/** Raggio del cerchio di un gruppo, in pixel: cresce piano (logaritmo) e il numero ci sta sempre. */
export function clusterRadius(size) {
  return Math.min(RADIUS_MAX, RADIUS_MIN + Math.log2(Math.max(2, size) / 2));
}

/**
 * Punti su cui inquadrare la mappa: quelli dentro `bounds` ([ovest, sud, est, nord], il riquadro dell'app). Un punto con
 * latitudine e longitudine scambiate finisce in un altro continente, e da solo allargherebbe la vista fin lì. Senza
 * riquadro, o se dentro non ce n'è nessuno, tutti.
 */
export function framed(features, bounds) {
  if (!Array.isArray(bounds) || bounds.length !== 4) {
    return features;
  }
  const inside = features.filter(({ geometry: { coordinates: [lon, lat] } }) => lon >= bounds[0] && lat >= bounds[1]
    && lon <= bounds[2] && lat <= bounds[3]);
  return inside.length ? inside : features;
}
