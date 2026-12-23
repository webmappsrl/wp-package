/*
 * Source «pois» della ricerca (oc:9000): punti di interesse dalla rotta REST `wmwp/v1/pois` del plugin.
 *
 * Testo, pagine e conteggi dei tipi e dei luoghi li calcola il server (la copia dei POI sta in un'opzione di WordPress): qui si
 * costruisce la richiesta e si restituisce la risposta, già nella forma attesa da search.js. Una risposta non ok
 * (es. 503 senza copia) rifiuta la Promise, così la pagina mostra l'errore e non «0 risultati».
 *
 * Vista «Mappa» (oc:9211), se il tema la accende (`map` della source, per la ricerca e per la griglia): la rotta con
 * `map=1` dà tutti i punti trovati con la posizione, e non solo la pagina aperta. Si chiede solo a mappa aperta
 * (`query.map`). I punti vicini li raggruppa la mappa (`cluster`, map/src/index.js).
 */
(function () {
  'use strict';

  var api = window.wmWpSearch;
  if (!api) {
    return;
  }
  var source = (api.config.sources || []).find(function (item) { return item.id === 'pois'; });
  if (!source) {
    return;
  }
  // Chiave della faccetta dei tipi nella risposta della rotta (WMWP_POI_SEARCH_FACET) e chiave del filtro dei tipi,
  // dalla prima faccetta della source (il tema la può cambiare, es. tipo-poi)
  var ROUTE_FACET = 'poi-type';
  // La faccetta dei tipi è la prima che non è un luogo (oc:9018): senza config.json la faccetta dei tipi dal config può
  // mancare, e la prima sarebbe un'area. Stessa regola di wmwp_poi_search_is_place() della rotta
  var isPlace = function (facet) {
    return !!(facet && (facet.param || facet.field === 'taxonomyWheres' || facet.field === 'layers'));
  };
  var typeFacet = (source.facets || []).find(function (facet) { return !isPlace(facet); }) || null;
  var facetKey = (typeFacet && typeFacet.key) || ROUTE_FACET;

  // Griglia dei POI (oc:9003): la prima ricerca usa la pagina che il server ha già disegnato
  var initial = api.config.grid ? api.config.initial || null : null;
  // Ultima risposta per la mappa: tornare alla mappa con gli stessi filtri non richiede di nuovo tutti i punti. `known`
  // ha le sue card, per id: posizione, nome e riquadro al clic
  var lastMap = { url: '', data: null };
  var known = new Map();
  // Senza un colore del tema, il rosso dei percorsi sulla mappa (track-map.js)
  var COLOR = (source.map_style && source.map_style.color) || '#DE1B0D';

  var map = source.map ? {
    // Per search.js: sulla mappa ci sono punti e non percorsi (cambiano le frasi sotto la mappa)
    points: true,
    collection: function (ids) {
      var missing = [];
      var features = [];
      ids.forEach(function (id) {
        var item = known.get(String(id));
        if (!item || !item.point) {
          missing.push(id);
          return;
        }
        features.push({
          type: 'Feature',
          geometry: { type: 'Point', coordinates: item.point },
          properties: { id: item.id, cluster: true, tooltip: item.title, pointFillColor: COLOR }
        });
      });
      return Promise.resolve({ collection: { type: 'FeatureCollection', features: features }, missing: missing });
    },
    card: function (id) { return known.get(String(id)) || null; }
  } : null;

  api.registerSource('pois', {
    search: function (query, signal) {
      if (initial) {
        var first = initial;
        initial = null;
        // È una pagina dell'elenco: con la mappa già aperta (?view=map) servono tutti i punti
        if (!query.map) {
          return Promise.resolve(first);
        }
      }
      if (!source.endpoint) {
        return Promise.reject(new Error('wp-package: POI endpoint not configured'));
      }
      var url = new URL(source.endpoint);
      if (query.rawText) {
        url.searchParams.set('q', query.rawText);
      }
      if (query.map) {
        url.searchParams.set('map', '1');
      } else {
        url.searchParams.set('page', String(query.page || 1));
        url.searchParams.set('per_page', String(query.perPage || 12));
      }
      url.searchParams.set('lang', query.lang || '');
      ((query.filters || {})[facetKey] || []).forEach(function (id) {
        url.searchParams.append('poi_type[]', id);
      });
      // Le altre faccette della source (luoghi: area, provincia, comune…) vanno alla rotta come filter[chiave][]; le aree
      // degli overlay (parametro condiviso, oc:9018) come layer[]
      (source.facets || []).filter(function (facet) { return facet !== typeFacet; }).forEach(function (facet) {
        ((query.filters || {})[facet.key] || []).forEach(function (id) {
          url.searchParams.append(facet.param ? facet.param + '[]' : 'filter[' + facet.key + '][]', id);
        });
      });
      if (query.map && lastMap.url === url.toString()) {
        return Promise.resolve(lastMap.data);
      }
      return fetch(url.toString(), { signal: signal, headers: { Accept: 'application/json' } }).then(function (response) {
        if (!response.ok) {
          throw new Error('HTTP ' + response.status);
        }
        return response.json();
      }).then(function (data) {
        // Nomi visibili dalla source, scritta nella lingua della pagina (il tema li può cambiare): la rotta REST non sa
        // in che lingua è la pagina che la chiama
        var labels = {};
        (source.facets || []).forEach(function (facet) {
          if (facet && facet.key && facet.label) {
            labels[facet.key] = facet.label;
          }
        });
        // La rotta usa la chiave del plugin: diventa quella della source, che il tema può cambiare
        (data.facets || []).forEach(function (facet) {
          if (ROUTE_FACET === facet.key) {
            facet.key = facetKey;
          }
          if (labels[facet.key]) {
            facet.label = labels[facet.key];
          }
        });
        if (source.type_label) {
          (data.items || []).forEach(function (item) {
            item.typeLabel = source.type_label;
          });
        }
        if (query.map) {
          known = new Map((data.items || []).map(function (item) { return [String(item.id), item]; }));
          data.ids = Array.from(known.keys());
          lastMap = { url: url.toString(), data: data };
        }
        return data;
      });
    },
    map: map
  });
})();
