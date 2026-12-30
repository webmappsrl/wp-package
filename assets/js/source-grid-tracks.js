/*
 * Source delle griglie di percorsi (oc:9003): i percorsi di un layer, o di un elenco dato dal tema (oc:9263), dalla rotta
 * REST `wmwp/v1/tracks` del plugin, che filtra, conta e pagina sulla copia delle tracce del server. La griglia è la
 * ricerca in modalità griglia (search.js con `config.grid`): una source sola, senza tab.
 *
 * I filtri vanno alla rotta con gli stessi parametri dell'indirizzo della pagina (chiave della faccetta, valori separati
 * da virgola; le aree degli overlay nel parametro condiviso, es. `layer`), il testo in `q`. La prima ricerca usa il risultato che il
 * server ha già disegnato nella pagina (`config.initial`), così la pagina non chiama la rotta per ripetere lo stesso.
 *
 * Vista «Mappa» (oc:9211), se il tema la accende (`map` di `wmwp_grid_config` → `source.tracks_url`): la rotta con
 * `map=1` dà le card di tutti i percorsi trovati, e non solo della pagina aperta. Si chiede solo a mappa aperta
 * (`query.map`): chi resta sull'elenco non scarica niente in più. La mappa è quella della ricerca (wmWpTrackMap.source);
 * selezione e scarico restano della ricerca, e qui non si registrano.
 */
(function () {
  'use strict';

  var api = window.wmWpSearch;
  if (!api) {
    return;
  }
  var source = (api.config.sources || []).find(function (item) { return item.id === 'grid'; });
  if (!source) {
    return;
  }
  var initial = api.config.initial || null;
  // Risposte per indirizzo, al massimo RESPONSE_LIMIT (si toglie quella usata meno di recente): passare dall'elenco alla
  // mappa e ritorno, o rimettere un filtro, non richiede gli stessi percorsi due volte
  var responses = new Map();
  var RESPONSE_LIMIT = 6;
  // Card dei percorsi arrivati per la mappa, per id: nomi delle linee e riquadro al clic
  var known = new Map();

  function remember(url, entry) {
    responses.delete(url);
    responses.set(url, entry);
    while (responses.size > RESPONSE_LIMIT) {
      responses.delete(responses.keys().next().value);
    }
  }

  function requestUrl(query) {
    var url = new URL(source.endpoint);
    url.searchParams.set('grid', source.grid);
    // Griglia fissata su un'area di un overlay (oc:9120)
    if (source.area) {
      url.searchParams.set('grid_area', String(source.area));
    }
    url.searchParams.set('lang', query.lang || '');
    // Testo cercato: lo ripulisce e lo cerca il server con l'API dello shard, come la ricerca unica (oc:9003)
    if (query.rawText) {
      url.searchParams.set('q', query.rawText);
    }
    // La mappa ha tutti i percorsi, qualunque sia la pagina dell'elenco
    if (query.map) {
      url.searchParams.set('map', '1');
    } else {
      url.searchParams.set('pg', String(query.page || 1));
    }
    var shared = {};
    (source.facets || []).forEach(function (facet) {
      var values = (query.filters || {})[facet.key] || [];
      if (!values.length) {
        return;
      }
      if (facet.param) {
        shared[facet.param] = (shared[facet.param] || []).concat(values);
      } else {
        url.searchParams.set(facet.key, values.join(','));
      }
    });
    Object.keys(shared).forEach(function (param) {
      url.searchParams.set(param, shared[param].join(','));
    });
    return url.toString();
  }

  // Una richiesta annullata o fallita non resta in memoria: la ricerca dopo la rifà
  function load(url, map, signal) {
    var promise = fetch(url, { signal: signal, headers: { Accept: 'application/json' } }).then(function (response) {
      if (!response.ok) {
        throw new Error('HTTP ' + response.status);
      }
      return response.json();
    }).then(function (result) {
      if (!map) {
        return result;
      }
      var items = result.items || [];
      items.forEach(function (item) { known.set(String(item.id), item); });
      return Object.assign({}, result, { ids: items.map(function (item) { return String(item.id); }) });
    });
    var entry = { promise: promise, signal: signal, done: false };
    remember(url, entry);
    promise.then(
      function () { entry.done = true; },
      function () {
        if (responses.get(url) === entry) {
          responses.delete(url);
        }
      }
    );
    return promise;
  }

  var M = window.wmWpTrackMap;
  var map = source.tracks_url && window.wmWpTrackApi && M ? M.source({
    api: window.wmWpTrackApi.create(source.tracks_url),
    style: source.map_style,
    layerColors: api.config.map && api.config.map.layer_colors,
    info: function (id) {
      var item = known.get(String(id));
      return item ? { name: item.title, code: item.code || '', url: item.url } : null;
    },
    card: function (id) { return known.get(String(id)) || null; }
  }) : null;

  api.registerSource('grid', {
    search: function (query, signal) {
      var url = requestUrl(query);
      var first = initial;
      initial = null;
      // Il risultato del server è una pagina dell'elenco: con la mappa già aperta (?view=map) servono tutti i percorsi
      if (first && !query.map) {
        remember(url, { promise: Promise.resolve(first), signal: null, done: true });
      }
      var cached = responses.get(url);
      if (cached && (cached.done || !cached.signal || !cached.signal.aborted)) {
        remember(url, cached);
        return cached.promise;
      }
      return load(url, !!query.map, signal);
    },
    map: map
  });
})();
