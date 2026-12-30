/*
 * Controller della pagina di ricerca (oc:8952). Legge lo stato dall'indirizzo, chiede i risultati alle
 * source registrate e disegna tab, gruppi del tab «Tutti», righe o card, filtri e pagine dentro lo scheletro
 * stampato da templates/search.php.
 *
 * Interfaccia pubblica: window.wmWpSearch.registerSource(id, { search(query, signal) }), dove
 *   query  = { text, rawText, page, perPage, filters, lang, map } (text ripulito per Elasticsearch con cleanQuery,
 *            rawText com'è stato scritto; map: la source ha la mappa ed è aperta la vista «Mappa», oc:9211: una source
 *            che di solito dà solo la pagina chiesta deve dare gli `ids` di tutti i risultati; le altre lo ignorano)
 *   search → Promise<{ total, items: Card[], facets?: FacetView[], summary?: string, ids?: string[] }>
 *   Card   = { id, title, url|null, typeKey, typeLabel, image: {src, alt, framing?}|null, code|null, meta: string[],
 *              badge: {key, label}|null }
 * Una source può permettere la selezione e lo scarico di più risultati (righe con la casella, «Seleziona tutti»,
 * barra della selezione) con `selection`:
 *   selection.summary(ids, lang) → string (es. «3 percorsi selezionati · 12,4 km»)
 *   selection.download(ids, format, signal, onProgress(done, total))
 *     → Promise<{ content, mime, name, count, missing: string[] }>
 * e `ids` nella risposta di search: tutti i risultati della ricerca, per «Seleziona tutti».
 * Una source può mostrare i risultati su una mappa (selettore Elenco | Mappa, vista nell'indirizzo) con `map`:
 *   map.collection(ids, lang, signal, onProgress(done, total, partial), selected)
 *     → Promise<{ collection: FeatureCollection, missing: string[] }>
 *   (selected: gli id scelti; la source li mette in primo piano, e la mappa si aggiorna quando la selezione cambia;
 *   partial(), se c'è, dà la FeatureCollection di quello che è già arrivato: la mappa la disegna mentre aspetta)
 *   map.card(id, lang) → Card|null: la card del riquadro che si apre al clic su un percorso o un punto della mappa
 *   map.points: true se sulla mappa ci sono punti e non percorsi (oc:9211): cambiano le frasi sotto la mappa
 * e `ids` nella risposta di search. La mappa è window.wmWpMap (includes/map.php, assets/dist/): pesa 800 KB e si carica
 * al primo passaggio alla vista mappa, dagli indirizzi in `config.map`.
 * Le source si registrano prima di DOMContentLoaded (script in fondo alla pagina, dopo questo).
 */
(function () {
  'use strict';

  var config = window.wmWpSearchConfig || { params: { q: 'q', tab: 'tab', page: 'pg', view: 'view', map: 'map' }, sources: [], lang: 'en' };
  var L = window.wmWpSearchLogic;
  var i18n = (window.wp && window.wp.i18n) || {};
  var __ = i18n.__ || function (text) { return text; };
  var sprintf = function (format) {
    var args = Array.prototype.slice.call(arguments, 1);
    return i18n.sprintf ? i18n.sprintf.apply(null, [format].concat(args)) : format.replace('%s', args[0]);
  };
  var _n = i18n._n || function (single, plural, number) { return number === 1 ? single : plural; };
  var DEBOUNCE_MS = 400;
  // Uno slider applica il filtro quando il valore si ferma: da tastiera ogni freccia è un `change` (oc:9003)
  var SLIDER_SETTLE_MS = 600;
  var SOFT_LIMIT = 5;
  var OVERVIEW_LIMIT = 40;
  // Tempo massimo di una source, poi va in errore: un'API lenta non tiene la pagina in attesa per sempre
  var TIMEOUT_MS = config.timeout_ms || 15000;

  var impls = {};
  var sources = config.sources || [];
  // Chiavi dei filtri per l'indirizzo; una faccetta con un parametro condiviso (`param`, oc:9018) entra con `param` e
  // `ids`, così parseState() e stateToSearch() la leggono e la scrivono in quel parametro
  var facetKeys = [];
  var seenKeys = {};
  sources.forEach(function (source) {
    (source.facets || []).forEach(function (facet) {
      if (seenKeys[facet.key]) {
        return;
      }
      seenKeys[facet.key] = true;
      facetKeys.push(facet.param ? { key: facet.key, param: facet.param, ids: facet.ids || [] } : facet.key);
    });
  });

  window.wmWpSearch = {
    config: config,
    registerSource: function (id, impl) {
      if (impl && typeof impl.search === 'function') {
        impls[id] = impl;
      }
    }
  };

  var dom = {};
  var state = { text: '', tab: '', page: 1, filters: {}, map: false };
  var controller = null;
  var overviews = new Map();
  var typingTimer = null;
  // Vero mentre si scrive una ricerca che ha già il suo passo nella cronologia
  var typingEntry = false;
  // Vero se dopo il prossimo disegno dei tab il focus va sul tab attivo
  var focusTab = false;
  var expandedFacets = {};
  // Filtri aperti o chiusi a mano (config.collapsible_facets): senza una scelta, aperto solo il filtro con una voce scelta
  var openFacets = {};
  var lastStatus = '';
  var statusTail = null;
  var defaultLabel = '';
  var filtersLabel = '';
  // Posizione dell'etichetta appena tolta: dopo il ridisegno il focus va sull'etichetta che ha preso il suo posto
  var focusChip = null;
  // Casella appena cambiata: i filtri si ridisegnano, e chi usa la tastiera deve restare su quella casella
  var focusFacet = null;
  // Selezione per source: id scelti, nell'ordine della scelta. Resta cambiando testo, filtri e tab, finché non si
  // toglie («Deseleziona tutto»); non sta nell'indirizzo, che resta quello della ricerca.
  var selected = {};
  // Source del tab aperto, se permette la selezione; tutti i risultati della ricerca aperta; scarico in corso
  var selectionSource = null;
  var searchIds = [];
  var downloading = null;
  var FORMAT_LABELS = { gpx: 'GPX', kml: 'KML', geojson: 'GeoJSON' };
  // Mappa dei risultati: caricamento del file della mappa, mappa montata (una sola, aggiornata a ogni ricerca), Map di
  // OpenLayers per ridimensionarla quando torna visibile, richiesta delle tracce in corso
  var mapLoader = null;
  var mapInstance = null;
  var olMap = null;
  var mapRun = null;
  // Source e risultati della mappa aperta: quando cambia la selezione la mappa si ridisegna con gli stessi risultati
  var mapSource = null;
  var mapIds = [];
  var MAP_HEIGHT = 420;

  function q(name) {
    return dom.root.querySelector('[data-wmwp="' + name + '"]');
  }

  function activeSources() {
    return sources.filter(function (source) { return impls[source.id]; });
  }

  function sourceBySlug(slug) {
    return activeSources().find(function (source) { return source.slug === slug; }) || null;
  }

  function filtersFor(source) {
    var picked = {};
    (source.facets || []).forEach(function (facet) {
      if (state.filters[facet.key] && state.filters[facet.key].length) {
        picked[facet.key] = state.filters[facet.key].slice();
      }
    });
    return picked;
  }

  function hasFilters(source) {
    return Object.keys(filtersFor(source)).length > 0;
  }

  // Una ricerca vera: un testo (non fatto di soli caratteri speciali) o almeno un filtro. Senza, i risultati sono tutto
  // il catalogo e «Seleziona tutti» non si mostra (Rubens, 10/11); con un filtro sì, anche senza testo: è il caso
  // d'uso del resoconto del 12/08, § 4.3, «selezionare un comune e scaricare in un'unica operazione tutti i sentieri»
  function hasQuery(source) {
    return !!L.cleanQuery(state.text) || hasFilters(source);
  }

  function formatNumber(n) {
    return new Intl.NumberFormat(config.lang).format(n);
  }

  function countText(source, n) {
    return L.countLabel(n, source.nouns || { one: '%s', other: '%s' }, config.lang);
  }

  function isAbort(error) {
    return error && error.name === 'AbortError';
  }

  function selectable(source) {
    var impl = source && impls[source.id];
    return !!(impl && impl.selection && typeof impl.selection.download === 'function' && typeof impl.selection.summary === 'function');
  }

  function selectedFor(source) {
    return (source && selected[source.id]) || [];
  }

  // --- indirizzo -------------------------------------------------------------------------------------

  function writeUrl(push) {
    // Modalità griglia (oc:9003): una source sola, il tab non va nell'indirizzo
    var written = config.grid ? Object.assign({}, state, { tab: '' }) : state;
    var url = window.location.pathname + L.stateToSearch(written, config.params, facetKeys) + window.location.hash;
    if (push) {
      window.history.pushState(null, '', url);
    } else {
      window.history.replaceState(null, '', url);
    }
  }

  function readUrl() {
    state = L.parseState(window.location.search, config.params, facetKeys);
    if (state.tab && !sourceBySlug(state.tab)) {
      state.tab = '';
    }
    if (config.grid) {
      state.tab = (activeSources()[0] || {}).slug || '';
    }
    // Slider: valore in ordine, e un valore malformato non è un filtro attivo (oc:9003)
    activeSources().forEach(function (source) {
      (source.facets || []).forEach(function (facet) {
        if (facet.type === 'slider' && state.filters[facet.key]) {
          var value = L.sliderValue(facet, state.filters[facet.key][0]);
          if (value) {
            state.filters[facet.key] = [value];
          } else {
            delete state.filters[facet.key];
          }
        }
      });
    });
    dom.input.value = state.text;
  }

  // --- dati --------------------------------------------------------------------------------------------

  // Testo da passare alle source: ripulito per Elasticsearch, e com'è stato scritto per le altre. Un testo
  // fatto solo di caratteri speciali vale come nessun testo per tutte le source.
  function queryFor(source, text, page, perPage, filters, map) {
    var clean = L.cleanQuery(text);
    return { text: clean, rawText: clean ? text : '', page: page, perPage: perPage, filters: filters, lang: config.lang, map: !!map };
  }

  // Una ricerca di una source con il suo tempo massimo: scaduto, la richiesta si annulla e la source va in
  // errore («—»), così una source lenta non tiene la pagina in attesa per sempre. L'annullamento della
  // ricerca intera (testo cambiato) passa invece come AbortError e non disegna niente.
  function searchSource(source, query, signal) {
    var local = new AbortController();
    var onAbort = function () { local.abort(); };
    signal.addEventListener('abort', onAbort);
    var timer = setTimeout(function () { local.abort(); }, TIMEOUT_MS);
    var done = function () {
      clearTimeout(timer);
      signal.removeEventListener('abort', onAbort);
    };
    return impls[source.id].search(query, local.signal).then(
      function (result) {
        done();
        return result;
      },
      function (error) {
        done();
        if (signal.aborted) {
          throw error;
        }
        throw isAbort(error) ? new Error('wp-package: timeout of source ' + source.id) : error;
      }
    );
  }

  // Totale e prime card di una source per un testo: servono al tab «Tutti» e ai numeri dei tab, che
  // dipendono solo dal testo. In memoria solo le risposte riuscite: dopo un errore, la ricerca successiva
  // con lo stesso testo riprova.
  function overviewFor(source, text, signal) {
    var key = source.id + '\n' + text;
    var cached = overviews.get(key);
    if (cached && (cached.done || !cached.signal.aborted)) {
      return cached.promise;
    }
    var promise = searchSource(source, queryFor(source, text, 1, source.preview || 4, {}), signal).then(
      function (result) { return { source: source, total: result.total, items: result.items || [], error: null }; },
      function (error) {
        if (isAbort(error) && signal.aborted) {
          throw error;
        }
        return { source: source, total: null, items: [], error: error };
      }
    );
    var entry = { promise: promise, signal: signal, done: false };
    overviews.set(key, entry);
    // Al massimo OVERVIEW_LIMIT ricerche in memoria: si tolgono le più vecchie
    while (overviews.size > OVERVIEW_LIMIT) {
      overviews.delete(overviews.keys().next().value);
    }
    promise.then(
      function (group) {
        if (group.error) {
          if (overviews.get(key) === entry) {
            overviews.delete(key);
          }
        } else {
          entry.done = true;
        }
      },
      function () {
        if (overviews.get(key) === entry) {
          overviews.delete(key);
        }
      }
    );
    return promise;
  }

  function setBusy(busy) {
    dom.results.setAttribute('aria-busy', busy ? 'true' : 'false');
    dom.root.classList.toggle('is-loading', busy);
    // Il focus va ai risultati solo alla fine della run che lo ha chiesto: una run interrotta da un'altra (un filtro
    // cambiato mentre la pagina arriva) non lo sposta più
    if (!busy && focusAfterRun && focusAfterRun === controller) {
      focusAfterRun = null;
      // Al frame dopo: lo screen reader deve vedere aria-busy già false, se no annuncia i risultati «occupati»
      window.requestAnimationFrame(function () { window.requestAnimationFrame(focusResults); });
    }
  }

  // Ogni source parte subito e per conto suo: il tab aperto non aspetta i numeri degli altri tab, e il tab
  // «Tutti» disegna ogni gruppo quando arriva la sua risposta.
  function run() {
    if (controller) {
      controller.abort();
    }
    controller = new AbortController();
    var signal = controller.signal;
    var text = state.text;
    var active = sourceBySlug(state.tab);
    var list = activeSources();
    var groups = {};
    var remaining = list.length;
    var sections = null;
    setBusy(true);
    if (!config.grid) {
      renderTabs(groups);
    }
    renderChrome(active);

    // In modalità griglia non ci sono tab né il riepilogo «Tutti»: solo la ricerca della source
    (config.grid ? [] : list).forEach(function (source) {
      overviewFor(source, text, signal).then(function (group) {
        if (signal.aborted) {
          return;
        }
        groups[source.id] = group;
        remaining--;
        renderTabs(groups);
        if (!active) {
          sections = renderGroup(sections, groups, group, remaining === 0);
          if (remaining === 0) {
            setBusy(false);
          }
        }
      }, function () {});
    });

    if (!active) {
      if (!list.length) {
        sections = renderGroup(sections, groups, null, true);
        setBusy(false);
      }
      return;
    }
    var query = queryFor(active, text, state.page, active.per_page || 12, filtersFor(active), state.map && mappable(active));
    searchSource(active, query, signal).then(
      function (result) {
        if (!signal.aborted) {
          renderSource(active, result, null);
          setBusy(false);
        }
      },
      function (error) {
        if (!signal.aborted && !isAbort(error)) {
          renderSource(active, null, error);
          setBusy(false);
        }
      }
    );
  }

  // --- disegno -----------------------------------------------------------------------------------------

  // Il numero iniziale in grassetto, come il totale della tavola 2 («<b>28</b> sentieri · 179,5 km complessivi»); il
  // testo letto dagli screen reader resta la frase intera
  // Con la stessa frase di prima (un filtro che non cambia il totale) uno screen reader non riannuncia niente: si
  // aggiunge o si toglie un carattere invisibile in fondo, così la zona role="status" cambia e la frase si rilegge
  function setStatus(text) {
    if (text === lastStatus) {
      // Un nodo solo in coda, che alterna vuoto e carattere invisibile: il testo cambia e lo screen reader lo rilegge
      if (text) {
        if (!statusTail || statusTail.parentNode !== dom.status) {
          statusTail = dom.status.appendChild(document.createTextNode(''));
        }
        statusTail.nodeValue = statusTail.nodeValue ? '' : '\u200b';
      }
      return;
    }
    lastStatus = text;
    dom.status.textContent = '';
    var match = /^(\d[\d.,\u00a0\u202f]*)(.*)$/.exec(text);
    if (match) {
      var number = document.createElement('b');
      number.textContent = match[1];
      dom.status.appendChild(number);
      dom.status.appendChild(document.createTextNode(match[2]));
    } else {
      dom.status.textContent = text;
    }
  }

  // I tab si creano una volta e poi si aggiornano: chi li usa da tastiera non perde il focus mentre
  // arrivano i numeri. «…» = in attesa, «—» = errore.
  function renderTabs(groups) {
    var entries = [{ slug: '', label: __('All', 'wp-package'), group: null }].concat(activeSources().map(function (source) {
      return { slug: source.slug, label: source.label, group: groups[source.id], counted: true };
    }));
    if (dom.tabs.children.length !== entries.length) {
      dom.tabs.textContent = '';
      entries.forEach(function (entry) {
        var tab = document.createElement('button');
        tab.type = 'button';
        tab.className = 'wmwp-search__tab';
        tab.id = 'wmwp-tab-' + (entry.slug || 'all');
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-controls', 'wmwp-panel');
        tab.dataset.slug = entry.slug;
        tab.appendChild(document.createTextNode(entry.label));
        if (entry.counted) {
          var count = document.createElement('span');
          count.className = 'wmwp-search__tab-count';
          tab.appendChild(count);
        }
        dom.tabs.appendChild(tab);
      });
    }
    entries.forEach(function (entry, index) {
      var tab = dom.tabs.children[index];
      var selected = entry.slug === state.tab;
      tab.classList.toggle('is-active', selected);
      tab.setAttribute('aria-selected', selected ? 'true' : 'false');
      tab.tabIndex = selected ? 0 : -1;
      var count = tab.querySelector('.wmwp-search__tab-count');
      if (count) {
        var group = entry.group;
        count.textContent = ' (' + (!group ? '…' : group.error ? '—' : formatNumber(group.total)) + ')';
      }
    });
    dom.panel.setAttribute('aria-labelledby', 'wmwp-tab-' + (state.tab || 'all'));
    if (focusTab) {
      focusTab = false;
      document.getElementById('wmwp-tab-' + (state.tab || 'all')).focus();
    }
  }

  function fill(template, item, layout, source) {
    var node = document.importNode(template.content, true).firstElementChild;
    var part = function (name) { return node.querySelector('[data-wmwp="' + name + '"]'); };
    if (item.typeKey) {
      node.classList.add((layout === 'rows' ? 'wmwp-row--type-' : 'wmwp-card--type-') + item.typeKey);
    }
    var select = part('select');
    if (select) {
      if (selectable(source)) {
        var id = String(item.id);
        select.value = id;
        select.checked = selectedFor(source).indexOf(id) !== -1;
        node.classList.toggle('is-selected', select.checked);
        /* translators: %s: code and name of the result (e.g. C 104 A Andala Segura) */
        select.setAttribute('aria-label', sprintf(__('Select %s', 'wp-package'), [item.code, item.title].filter(Boolean).join(' ')));
        select.addEventListener('change', function () {
          setSelected(source, [id], select.checked);
        });
      } else {
        (select.closest('.wmwp-row__select') || select).remove();
      }
    }
    var link = part('link');
    if (link) {
      if (item.url) {
        link.setAttribute('href', item.url);
      } else {
        link.removeAttribute('href');
      }
    }
    var image = part('image');
    if (image) {
      if (item.image && item.image.src) {
        image.src = item.image.src;
        image.alt = item.image.alt || '';
        var framing = L.imageFramingStyle(item.image.framing);
        if (framing) {
          image.style.cssText = framing;
        }
      } else {
        (image.closest('.wmwp-card__media') || image).remove();
      }
    }
    // `lang` sul testo che ripiega su un'altra lingua (titleLang e metaLang della card; oc:9000)
    var setText = function (name, value, textLang) {
      var element = part(name);
      if (!element) {
        return;
      }
      if (value) {
        element.textContent = value;
        var lang = L.langFor(textLang, config.lang);
        if (lang) {
          element.setAttribute('lang', lang);
        }
      } else {
        element.remove();
      }
    };
    setText('type', item.typeLabel);
    setText('code', item.code);
    setText('title', item.title, item.titleLang);
    setText('meta', (item.meta || []).filter(Boolean).join(' · '), item.metaLang);
    var badge = part('badge');
    if (badge) {
      if (item.badge && item.badge.label) {
        badge.textContent = item.badge.label;
        badge.classList.add('wmwp-badge--' + item.badge.key);
      } else {
        badge.remove();
      }
    }
    return node;
  }

  function list(items, layout, source) {
    var ul = document.createElement('ul');
    ul.className = 'wmwp-search__list wmwp-search__list--' + layout + (selectable(source) ? ' is-selectable' : '');
    var template = document.getElementById(layout === 'rows' ? 'wmwp-row' : 'wmwp-card');
    items.forEach(function (item) { ul.appendChild(fill(template, item, layout, source)); });
    return ul;
  }

  // --- selezione ---------------------------------------------------------------------------------------

  // Sceglie o toglie degli id e aggiorna caselle, «Seleziona tutti» e barra senza ridisegnare l'elenco: chi usa
  // la tastiera resta sulla casella
  // quiet: la selezione arriva dalla mappa (pulsante del riquadro): la mappa cambia solo i colori, senza reinquadrare e
  // senza chiudere il riquadro
  function setSelected(source, ids, on, quiet) {
    var list = selectedFor(source).filter(function (id) { return ids.indexOf(id) === -1; });
    if (on) {
      list = list.concat(ids);
    }
    selected[source.id] = list;
    syncSelection();
    refreshMap(quiet);
  }

  function syncSelection() {
    var chosen = selectedFor(selectionSource);
    Array.prototype.forEach.call(dom.results.querySelectorAll('input[data-wmwp="select"]'), function (input) {
      input.checked = chosen.indexOf(input.value) !== -1;
      var row = input.closest('.wmwp-row');
      if (row) {
        row.classList.toggle('is-selected', input.checked);
      }
    });
    var all = dom.results.querySelector('[data-wmwp="select-all"]');
    if (all) {
      var count = searchIds.filter(function (id) { return chosen.indexOf(id) !== -1; }).length;
      all.checked = count > 0 && count === searchIds.length;
      all.indeterminate = count > 0 && count < searchIds.length;
    }
    renderSelection();
  }

  // «Seleziona tutti i N percorsi della ricerca»: tutta la ricerca, non solo la pagina (wireframe, tavola 2)
  function selectAllControl(source, ids) {
    var label = document.createElement('label');
    label.className = 'wmwp-search__select-all';
    var input = document.createElement('input');
    input.type = 'checkbox';
    input.dataset.wmwp = 'select-all';
    input.addEventListener('change', function () { setSelected(source, ids, input.checked); });
    label.appendChild(input);
    var text = document.createElement('span');
    if (ids.length === 1) {
      /* translators: %s: number and type of results (e.g. 1 trail) */
      text.textContent = sprintf(__('Select %s in this search', 'wp-package'), countText(source, 1));
    } else {
      /* translators: %s: number and type of results (e.g. 42 trails) */
      text.textContent = sprintf(__('Select all %s in this search', 'wp-package'), countText(source, ids.length));
    }
    label.appendChild(text);
    return label;
  }

  function currentFormat() {
    var radio = dom.selection.querySelector('input[name="wmwp-format"]:checked');
    return radio ? radio.value : 'gpx';
  }

  // Barra in fondo: riepilogo, «Deseleziona tutto», formato e «Scarica N percorsi in GPX». Solo nel tab di una source
  // che permette la selezione e con almeno un risultato scelto.
  // Con la barra della selezione fissa in fondo (dal tema), lo scorrimento tiene libero il suo spazio: il campo che
  // prende il focus con Tab non finisce sotto la barra (WCAG 2.4.11, tecnica C43: scroll-padding). L'altezza della
  // barra resta nella variabile CSS --wmwp-selection-height di <html> (0px senza barra), per gli elementi fissi del
  // tema che la barra coprirebbe (es. il pulsante «torna su»)
  function syncSelectionSpace() {
    var root = document.documentElement;
    var fixed = !dom.selection.hidden && /fixed|sticky/.test(window.getComputedStyle(dom.selection).position);
    var height = fixed ? Math.ceil(dom.selection.getBoundingClientRect().height) : 0;
    // 12px: il `bottom` della barra nel tema; 16px: il contorno del focus (3px, 2px fuori dall'elemento) e un po' d'aria
    root.style.scrollPaddingBottom = fixed ? (height + 12 + 16) + 'px' : '';
    root.style.setProperty('--wmwp-selection-height', height + 'px');
  }

  function renderSelection() {
    var source = selectionSource;
    var ids = selectedFor(source);
    dom.selection.hidden = !ids.length;
    dom.root.classList.toggle('has-selection', ids.length > 0);
    if (!ids.length) {
      syncSelectionSpace();
      return;
    }
    if (source.selection_label) {
      dom.selection.setAttribute('aria-label', source.selection_label);
    }
    // «<b>3 percorsi selezionati</b> · 22,6 km · +1.744 m», come nella tavola 2
    var parts = impls[source.id].selection.summary(ids, config.lang).split(' · ');
    dom.selectionCount.textContent = '';
    var count = document.createElement('b');
    count.textContent = parts[0];
    dom.selectionCount.appendChild(count);
    if (parts.length > 1) {
      dom.selectionCount.appendChild(document.createTextNode(' · ' + parts.slice(1).join(' · ')));
    }
    /* translators: 1: number and type of results (e.g. 3 trails), 2: file format (e.g. GPX) */
    dom.selectionDownload.textContent = sprintf(__('Download %1$s as %2$s', 'wp-package'), countText(source, ids.length), FORMAT_LABELS[currentFormat()]);
    syncSelectionSpace();
  }

  function setSelectionStatus(text) {
    dom.selectionStatus.textContent = text;
  }

  function saveFile(file) {
    var url = URL.createObjectURL(new Blob([file.content], { type: file.mime }));
    var link = document.createElement('a');
    link.href = url;
    link.download = file.name;
    link.hidden = true;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(function () { URL.revokeObjectURL(url); }, 10000);
  }

  // Un file con tutti i risultati scelti, nel formato scelto. Mentre si prepara il pulsante non riparte e la barra
  // dice a che punto è; alla fine dice quanti percorsi ci sono e quali sono rimasti fuori perché senza tracciato.
  function startDownload() {
    var source = selectionSource;
    var ids = selectedFor(source).slice();
    if (!source || !ids.length || downloading) {
      return;
    }
    var format = currentFormat();
    var progress = function (done, total) {
      /* translators: 1: results ready, 2: number and type of results (e.g. 769 trails) */
      setSelectionStatus(sprintf(__('Preparing the file: %1$s of %2$s', 'wp-package'), formatNumber(Math.min(done, total)), countText(source, total)));
    };
    downloading = new AbortController();
    dom.selectionDownload.setAttribute('aria-disabled', 'true');
    dom.root.classList.add('is-downloading');
    progress(0, ids.length);
    impls[source.id].selection.download(ids, format, downloading.signal, progress).then(
      function (file) {
        if (!file.count) {
          setSelectionStatus(__('None of the selected results has a route.', 'wp-package'));
          return;
        }
        saveFile(file);
        /* translators: 1: number and type of results (e.g. 3 trails), 2: file format (e.g. GPX) */
        var text = sprintf(__('File ready: %1$s as %2$s.', 'wp-package'), countText(source, file.count), FORMAT_LABELS[format]);
        if (file.missing && file.missing.length) {
          /* translators: %s: number and type of results (e.g. 2 trails) */
          text += ' ' + sprintf(__('Not included because they have no route: %s.', 'wp-package'), countText(source, file.missing.length));
        }
        setSelectionStatus(text);
      },
      function (error) {
        if (!isAbort(error)) {
          setSelectionStatus(__('The download did not work. Please try again.', 'wp-package'));
        }
      }
    ).then(function () {
      downloading = null;
      dom.selectionDownload.removeAttribute('aria-disabled');
      dom.root.classList.remove('is-downloading');
    });
  }

  function clearSelection() {
    if (!selectionSource) {
      return;
    }
    if (downloading) {
      downloading.abort();
    }
    selected[selectionSource.id] = [];
    setSelectionStatus('');
    syncSelection();
    refreshMap();
    var all = dom.results.querySelector('[data-wmwp="select-all"]');
    (all || dom.input).focus();
  }

  function message(text, withClear) {
    var box = document.createElement('div');
    box.className = 'wmwp-search__message';
    var p = document.createElement('p');
    p.textContent = text;
    box.appendChild(p);
    if (withClear) {
      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'wmwp-search__clear';
      button.textContent = __('Remove all filters', 'wp-package');
      button.addEventListener('click', clearFilters);
      box.appendChild(button);
    }
    return box;
  }

  function noResultsText() {
    if (!state.text) {
      return __('No results.', 'wp-package');
    }
    /* translators: %s: the searched text */
    return sprintf(__('No results for “%s”. Check the spelling or try a shorter text.', 'wp-package'), state.text);
  }

  function fillGroup(section, group) {
    var source = group.source;
    section.textContent = '';
    section.hidden = !group.error && !group.total;
    var title = document.createElement('h2');
    title.className = 'wmwp-search__group-title';
    /* translators: 1: result type (e.g. Trails), 2: number of results */
    title.textContent = group.error ? source.label : sprintf(__('%1$s: %2$s', 'wp-package'), source.label, formatNumber(group.total));
    section.appendChild(title);
    if (group.error) {
      section.appendChild(message(__('These results are not available right now. Please try again later.', 'wp-package'), false));
      return;
    }
    section.appendChild(list(group.items.slice(0, source.preview || 4), 'cards', null));
    if (group.total > (source.preview || 4)) {
      var more = document.createElement('button');
      more.type = 'button';
      more.className = 'wmwp-search__more';
      /* translators: %s: number and type of results (e.g. 42 trails) */
      more.textContent = sprintf(__('See all: %s', 'wp-package'), countText(source, group.total));
      more.addEventListener('click', function () { goToTab(source.slug); });
      section.appendChild(more);
    }
  }

  // Tab «Tutti»: alla prima risposta i risultati vecchi lasciano il posto a una sezione per source; ogni
  // sezione si riempie quando arriva la sua. Lo stato si scrive una volta, quando sono arrivate tutte.
  function renderGroup(sections, groups, group, complete) {
    if (!sections) {
      sections = {};
      dom.results.textContent = '';
      dom.pager.textContent = '';
      dom.pager.hidden = true;
      activeSources().forEach(function (source) {
        var section = document.createElement('section');
        section.className = 'wmwp-search__group wmwp-search__group--' + source.slug;
        var wait = document.createElement('p');
        wait.className = 'wmwp-search__group-wait';
        wait.textContent = source.label + ' …';
        section.appendChild(wait);
        dom.results.appendChild(section);
        sections[source.id] = section;
      });
    }
    if (group) {
      fillGroup(sections[group.source.id], group);
    }
    if (!complete) {
      return sections;
    }
    var parts = [];
    var shown = 0;
    activeSources().forEach(function (source) {
      var item = groups[source.id];
      if (item && (item.error || item.total > 0)) {
        shown++;
      }
      if (item && !item.error && item.total > 0) {
        parts.push(countText(source, item.total));
      }
    });
    if (!shown) {
      dom.results.appendChild(message(noResultsText(), false));
      setStatus(noResultsText());
    } else if (!parts.length) {
      // Solo source in errore e le altre senza risultati: il gruppo in errore lo dice, la riga di stato pure
      setStatus(__('These results are not available right now. Please try again later.', 'wp-package'));
    } else {
      setStatus(parts.join(' · '));
    }
    return sections;
  }

  // --- mappa dei risultati ---------------------------------------------------------------------------

  function mappable(source) {
    return !!(source && impls[source.id] && impls[source.id].map && config.map && config.map.script);
  }

  // Il file della mappa (script e stile) si carica una volta sola, al primo bisogno
  function loadMap() {
    if (window.wmWpMap) {
      return Promise.resolve(window.wmWpMap);
    }
    if (!mapLoader) {
      mapLoader = new Promise(function (resolve, reject) {
        if (config.map.style) {
          var link = document.createElement('link');
          link.rel = 'stylesheet';
          link.href = config.map.style;
          document.head.appendChild(link);
        }
        var script = document.createElement('script');
        script.src = config.map.script;
        script.async = true;
        script.onload = function () {
          if (window.wmWpMap) {
            resolve(window.wmWpMap);
          } else {
            mapLoader = null;
            reject(new Error('wp-package: map not loaded'));
          }
        };
        script.onerror = function () {
          mapLoader = null;
          script.remove();
          reject(new Error('wp-package: map not loaded'));
        };
        document.head.appendChild(script);
      });
    }
    return mapLoader;
  }

  function setMapNote(text) {
    dom.mapNote.textContent = text;
    dom.mapNote.hidden = !text;
  }

  // Riquadro al clic su un percorso o un punto: la card del risultato (template wmwp-card), con i dati già in memoria. Il clic sulla
  // mappa non apre il percorso: prima le informazioni essenziali, poi il dettaglio (resoconto del 12/08, § 4.2), che si
  // raggiunge dalla card con l'indirizzo per id di `link_template` (oc:8969). Più card, una sotto l'altra, per i punti
  // che stanno nello stesso posto (oc:9211)
  function mapPopup(properties, stacked) {
    var impl = mapSource && impls[mapSource.id];
    var items = impl && impl.map && typeof impl.map.card === 'function'
      ? stacked.map(function (one) { return impl.map.card(one.id, config.lang); }).filter(Boolean)
      : [];
    var template = document.getElementById('wmwp-card');
    if (!items.length || !template) {
      return null;
    }
    var box = document.createElement('div');
    var list = document.createElement('ul');
    list.className = 'wmwp-map-popup__cards';
    items.forEach(function (item) { list.appendChild(fill(template, item, 'cards', mapSource)); });
    box.appendChild(list);
    // Pulsante per scegliere il percorso per lo scarico senza tornare all'elenco: la scelta è esplicita, il clic sulla
    // mappa da solo non seleziona (Rubens, 10/11)
    if (selectable(mapSource)) {
      var source = mapSource;
      var id = String(items[0].id);
      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'wmwp-map-popup__select';
      var show = function () {
        var on = selectedFor(source).indexOf(id) !== -1;
        button.setAttribute('aria-pressed', on ? 'true' : 'false');
        button.textContent = on ? __('Remove from selection', 'wp-package') : __('Add to selection', 'wp-package');
      };
      show();
      button.addEventListener('click', function () {
        setSelected(source, [id], selectedFor(source).indexOf(id) === -1, true);
        show();
      });
      box.appendChild(button);
    }
    return box;
  }

  // Le tracce di tutti i risultati della ricerca sulla mappa, inquadrata sul riquadro che li contiene. Mentre arrivano
  // la mappa disegna quelle già arrivate senza cambiare inquadratura: la prima volta subito, così la ricerca di prima
  // non resta sulla mappa mentre il totale è già quello nuovo, poi al massimo ogni 600 ms; alla fine inquadra tutto una
  // volta sola. Una ricerca nuova annulla le richieste di quella prima.
  function showMap(source, ids, quiet) {
    if (mapRun) {
      mapRun.abort();
    }
    mapRun = new AbortController();
    var signal = mapRun.signal;
    mapSource = source;
    mapIds = ids;
    dom.mapView.hidden = false;
    dom.mapView.setAttribute('aria-busy', 'true');
    if (olMap) {
      olMap.updateSize();
    }
    var points = !!impls[source.id].map.points;
    var partial = null;
    var lastDraw = 0;
    var draw = function (now) {
      if (signal.aborted || !mapInstance || !partial) {
        return;
      }
      if (!now && lastDraw && Date.now() - lastDraw < 600) {
        return;
      }
      lastDraw = Date.now();
      mapInstance.update(partial(), { keepView: true, keepPopup: !!quiet });
      partial = null;
    };
    var progress = function (done, total, current) {
      if (signal.aborted) {
        return;
      }
      if (points) {
        setMapNote(__('Loading the map', 'wp-package'));
      } else {
        /* translators: 1: routes loaded so far, 2: routes to load */
        setMapNote(sprintf(__('Loading the routes: %1$s of %2$s', 'wp-package'), formatNumber(done), formatNumber(total)));
      }
      if (current) {
        partial = current;
        draw(false);
      }
    };
    progress(0, ids.length);
    var ready = loadMap().then(function (lib) {
      if (!signal.aborted && !mapInstance) {
        mapInstance = lib.mount(dom.map, {
          geojson: null,
          height: MAP_HEIGHT,
          popup: mapPopup,
          onReady: function (event) { olMap = event.map; },
          tiles: config.map.tiles && config.map.tiles.url ? config.map.tiles : null,
          bounds: config.map.bounds,
          fullScreen: true,
          labels: {
            zoomIn: __('Zoom in on the map', 'wp-package'),
            zoomOut: __('Zoom out of the map', 'wp-package'),
            fullScreen: __('Show the map full screen', 'wp-package'),
            exitFullScreen: __('Exit full screen', 'wp-package'),
            closePopup: __('Close', 'wp-package'),
            keyboard: __('Map: arrow keys to move it, + and − to zoom in and out', 'wp-package')
          }
        });
      }
      draw(true);
      return lib;
    });
    var chosen = selectedFor(source);
    Promise.all([ready, impls[source.id].map.collection(ids, config.lang, signal, progress, chosen)]).then(function (out) {
      if (signal.aborted) {
        return;
      }
      var data = out[1];
      var outside = mapInstance.update(data.collection, quiet ? { keepView: true, keepPopup: true } : {});
      dom.mapView.setAttribute('aria-busy', 'false');
      var features = data.collection.features;
      var inFocus = features.filter(function (feature) { return !feature.properties.context; }).length;
      var note = __('Framed on the area that contains all the results', 'wp-package');
      if (quiet) {
        // Selezione dalla mappa: la vista non è cambiata, quindi la nota non parla di inquadratura
        /* translators: %s: selected results, e.g. 3 trails selected */
        note = inFocus && inFocus < features.length ? sprintf(__('%s. The other results are dashed.', 'wp-package'), L.countLabel(inFocus, source.selected || source.nouns, config.lang)) : '';
      } else if (inFocus && inFocus < features.length) {
        /* translators: %s: selected results, e.g. 3 trails selected */
        note = sprintf(__('Framed on the selection: %s. The other results are dashed.', 'wp-package'), L.countLabel(inFocus, source.selected || source.nouns, config.lang));
      } else if (outside) {
        // Punti lontani dal riquadro dell'app, di solito per coordinate sbagliate: ci sono, ma non si vedono
        /* translators: %s: number of results, e.g. 1 point of interest */
        note = sprintf(__('Framed on the results. Out of view: %s.', 'wp-package'), countText(source, outside));
      }
      if (data.missing.length) {
        /* translators: %s: number of results, e.g. 3 trails */
        var absent = __('Not on the map because they have no route: %s.', 'wp-package');
        if (points) {
          /* translators: %s: number of results, e.g. 3 points of interest */
          absent = __('Not on the map because they have no position: %s.', 'wp-package');
        }
        note = [note, sprintf(absent, countText(source, data.missing.length))].filter(Boolean).join(' · ');
      }
      setMapNote(note);
    }, function (error) {
      if (signal.aborted || isAbort(error)) {
        return;
      }
      dom.mapView.setAttribute('aria-busy', 'false');
      setMapNote(__('The map is not available right now. Please try again later.', 'wp-package'));
    });
  }

  function hideMap() {
    if (mapRun) {
      mapRun.abort();
      mapRun = null;
    }
    mapSource = null;
    mapIds = [];
    dom.mapView.hidden = true;
  }

  // Selezione cambiata con la mappa aperta («Seleziona tutti», «Deseleziona tutto»): le tracce sono già in memoria
  function refreshMap(quiet) {
    if (mapSource && !dom.mapView.hidden) {
      showMap(mapSource, mapIds, quiet);
    }
  }

  // Selettore Elenco | Mappa: visibile nei tab la cui source ha la mappa
  function renderView(active) {
    var withMap = mappable(active);
    dom.view.hidden = !withMap;
    Array.prototype.forEach.call(dom.view.querySelectorAll('button[data-view]'), function (button) {
      var on = (button.dataset.view === 'map') === (withMap && state.map);
      button.setAttribute('aria-pressed', on ? 'true' : 'false');
      button.classList.toggle('is-active', on);
    });
    // Anche passando a un'altra scheda con la mappa: quella di prima smette di caricarsi e non resta sotto i risultati nuovi
    if (!withMap || !state.map || (mapSource && mapSource !== active)) {
      hideMap();
    }
  }

  function setView(map) {
    if (state.map === map) {
      return;
    }
    typingEntry = false;
    state.map = map;
    writeUrl(true);
    run();
  }

  function renderSource(source, result, error) {
    dom.results.textContent = '';
    dom.pager.textContent = '';
    dom.pager.hidden = true;
    searchIds = [];
    if (error) {
      hideMap();
      dom.results.appendChild(message(__('These results are not available right now. Please try again later.', 'wp-package'), false));
      dom.facets.textContent = '';
      // senza filtri da mostrare, niente chip né «Filtri (2)» davanti a una colonna vuota
      renderActive(null, []);
      setStatus(__('These results are not available right now. Please try again later.', 'wp-package'));
      return;
    }
    renderFacets(source, result.facets || []);
    renderActive(source, result.facets || []);
    var pages = Math.max(1, Math.ceil(result.total / (source.per_page || 12)));
    if (state.page > pages) {
      state.page = pages;
      writeUrl(false);
    }
    var onMap = state.map && mappable(source) && Array.isArray(result.ids);
    if (!result.total) {
      hideMap();
      dom.results.appendChild(message(noResultsText(), hasFilters(source)));
    } else {
      if (selectable(source) && Array.isArray(result.ids) && result.ids.length) {
        searchIds = result.ids.map(String);
        if (hasQuery(source)) {
          dom.results.appendChild(selectAllControl(source, searchIds));
        }
      }
      if (onMap) {
        // Vista mappa: al posto di elenco e pagine, come nella tavola 2; «Seleziona tutti» e la barra restano
        showMap(source, result.ids.map(String));
      } else {
        hideMap();
        dom.results.appendChild(list(result.items || [], source.layout === 'rows' ? 'rows' : 'cards', source));
        renderPager(pages);
      }
    }
    setStatus(result.summary || (result.total ? countText(source, result.total) : noResultsText()));
    syncSelection();
  }

  // --- slider (oc:9003) --------------------------------------------------------------------------------
  // Faccetta `type: slider` di MAP.filters: due input range nativi (minimo e massimo), come wm-core nelle app. Estremi
  // aperti: un cursore al suo estremo non pone limiti da quel lato (L.sliderBounds). Il valore va nell'indirizzo come
  // «<min>-<max>», con un lato vuoto se aperto. Si applica quando il valore si ferma (SLIDER_SETTLE_MS): una voce di
  // cronologia e un annuncio del numero dei risultati, non uno per ogni passo.

  // Valore leggibile: «5 km», «1 h 30 min»; per lo screen reader i minuti diventano «1 ora e 30 minuti»
  function unitText(view, number, spoken) {
    if (view.units === 'min') {
      if (!spoken) {
        // «15 h», non «15 h 0 min» (la card dice «15 h 0 min» come wp-geohub: lì resta)
        return number >= 60 && number % 60 === 0 ? (number / 60) + ' h' : L.formatDuration(number, config.lang);
      }
      var hours = Math.floor(number / 60);
      var minutes = Math.round(number % 60);
      /* translators: %s: number of hours */
      var h = hours ? sprintf(_n('%s hour', '%s hours', hours, 'wp-package'), formatNumber(hours)) : '';
      /* translators: %s: number of minutes */
      var m = minutes || !hours ? sprintf(_n('%s minute', '%s minutes', minutes, 'wp-package'), formatNumber(minutes)) : '';
      /* translators: 1: hours, 2: minutes (e.g. 1 hour and 30 minutes) */
      return h && m ? sprintf(__('%1$s and %2$s', 'wp-package'), h, m) : h || m;
    }
    return formatNumber(number) + (view.units ? ' ' + view.units : '');
  }

  // Testo del filtro attivo: «fino a 10 km», «da 4 km», «da 4 a 10 km»
  function sliderText(view, value) {
    var bounds = L.sliderBounds(view, value);
    if (bounds.min !== null && bounds.max !== null) {
      /* translators: 1: lower value, 2: upper value (e.g. 4 km, 10 km) */
      return sprintf(__('from %1$s to %2$s', 'wp-package'), unitText(view, bounds.min), unitText(view, bounds.max));
    }
    if (bounds.max !== null) {
      /* translators: %s: upper value (e.g. 10 km) */
      return sprintf(__('up to %s', 'wp-package'), unitText(view, bounds.max));
    }
    if (bounds.min !== null) {
      /* translators: %s: lower value (e.g. 4 km) */
      return sprintf(__('from %s', 'wp-package'), unitText(view, bounds.min));
    }
    return value;
  }

  var sliderTimers = {};

  function renderSlider(source, view, facet, place) {
    // Senza percorsi con il valore lo slider non c'è (oc:9003), a meno che l'indirizzo non abbia già un suo filtro
    if (view.disabled || (!view.available && !view.value)) {
      return;
    }
    var top = L.lastStep(view);
    var bounds = L.sliderBounds(view, view.value);
    var fieldset = document.createElement('fieldset');
    fieldset.className = 'wmwp-facet wmwp-facet--slider';
    var legend = document.createElement('legend');
    legend.className = 'wmwp-facet__title';
    legend.textContent = view.label || facet.label || view.key;
    var legendLang = L.langFor(facet.label_lang, config.lang);
    if (legendLang) {
      legend.setAttribute('lang', legendLang);
    }
    fieldset.appendChild(legend);
    var box = document.createElement('div');
    box.className = 'wmwp-slider';
    var idBase = 'wmwp-slider-' + String(view.key).replace(/[^A-Za-z0-9_-]/g, '-');
    // Si apre e chiude dal titolo come gli altri filtri (config.collapsible_facets): aperto se ha un valore
    if (config.collapsible_facets) {
      var open = Object.prototype.hasOwnProperty.call(openFacets, view.key) ? openFacets[view.key] : !!view.value;
      box.id = idBase;
      box.hidden = !open;
      fieldset.classList.toggle('is-open', open);
      var title = legend.textContent;
      legend.textContent = '';
      var opener = document.createElement('button');
      opener.type = 'button';
      opener.className = 'wmwp-facet__toggle';
      opener.setAttribute('aria-expanded', open ? 'true' : 'false');
      opener.setAttribute('aria-controls', box.id);
      var titleText = document.createElement('span');
      titleText.className = 'wmwp-facet__title-text';
      titleText.textContent = title;
      var chevron = document.createElement('span');
      chevron.className = 'wmwp-facet__chevron';
      chevron.setAttribute('aria-hidden', 'true');
      opener.appendChild(titleText);
      opener.appendChild(chevron);
      opener.addEventListener('click', function () {
        openFacets[view.key] = !open;
        open = !open;
        box.hidden = !open;
        fieldset.classList.toggle('is-open', open);
        opener.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
      legend.appendChild(opener);
    }
    var make = function (which, value) {
      var row = document.createElement('div');
      row.className = 'wmwp-slider__row';
      var label = document.createElement('label');
      label.className = 'wmwp-slider__label';
      label.htmlFor = idBase + '-' + which;
      label.textContent = which === 'min' ? __('Minimum', 'wp-package') : __('Maximum', 'wp-package');
      var input = document.createElement('input');
      input.type = 'range';
      input.id = idBase + '-' + which;
      input.className = 'wmwp-slider__input';
      input.min = String(view.min);
      input.max = String(top);
      input.step = String(view.step);
      input.value = String(value);
      var output = document.createElement('span');
      output.className = 'wmwp-slider__value';
      output.setAttribute('aria-hidden', 'true');
      row.appendChild(label);
      row.appendChild(input);
      row.appendChild(output);
      box.appendChild(row);
      return { input: input, output: output };
    };
    var low = make('min', bounds.min === null ? view.min : bounds.min);
    var high = make('max', bounds.max === null ? top : bounds.max);
    // Un cursore al suo estremo non pone limiti: lo dice anche il testo («28 km+», «nessun massimo»)
    var sync = function () {
      var a = Number(low.input.value);
      var b = Number(high.input.value);
      low.output.textContent = unitText(view, a);
      low.input.setAttribute('aria-valuetext', a > Number(view.min) ? unitText(view, a, true) : __('No minimum', 'wp-package'));
      high.output.textContent = unitText(view, b) + (b < top ? '' : '+');
      high.input.setAttribute('aria-valuetext', b < top ? unitText(view, b, true) : __('No maximum', 'wp-package'));
      // Riempimento del binario fino al cursore, per i browser senza ::-moz-range-progress (il tema lo usa con --wmwp-fill)
      [low, high].forEach(function (part) {
        var span = top - Number(view.min);
        var fill = span > 0 ? (Number(part.input.value) - Number(view.min)) / span * 100 : 0;
        part.input.style.setProperty('--wmwp-fill', fill + '%');
      });
    };
    var apply = function () {
      var a = Number(low.input.value);
      var b = Number(high.input.value);
      var value = (a > Number(view.min) ? String(a) : '') + '-' + (b < top ? String(b) : '');
      typingEntry = false;
      if (value === '-') {
        delete state.filters[view.key];
      } else {
        state.filters[view.key] = [value];
      }
      state.page = 1;
      writeUrl(true);
      run();
    };
    [low, high].forEach(function (part) {
      part.input.addEventListener('input', function () {
        // I due cursori non si incrociano: chi si muove spinge l'altro
        if (Number(low.input.value) > Number(high.input.value)) {
          (part === low ? high : low).input.value = part.input.value;
        }
        sync();
      });
      part.input.addEventListener('change', function () {
        clearTimeout(sliderTimers[view.key]);
        sliderTimers[view.key] = setTimeout(function () {
          // Il focus torna su chi lo ha adesso, non sul cursore mosso: l'utente può essere passato all'altro cursore
          // o a un altro filtro durante l'attesa
          var current = document.activeElement;
          if (current && dom.facets.contains(current)) {
            if (current.id) {
              focusSlider = current.id;
            } else if (current.name && current.type === 'checkbox') {
              focusFacet = { key: current.name, id: current.value };
            }
          }
          apply();
        }, SLIDER_SETTLE_MS);
      });
    });
    sync();
    fieldset.appendChild(box);
    place(fieldset);
    // I cursori sono già dove li ha messi l'utente: se la risposta dice altro, o lo slider non serve più, si ridisegna
    trackFacet(source, view.key, fieldset, function (next) {
      var wanted = L.sliderBounds(next, next.value);
      return !next.disabled && !!(next.available || next.value) &&
        next.min === view.min && L.lastStep(next) === top && next.step === view.step &&
        Number(low.input.value) === Number(wanted.min === null ? next.min : wanted.min) &&
        Number(high.input.value) === Number(wanted.max === null ? top : wanted.max);
    });
  }

  var focusSlider = null;
  // Filtri disegnati, per chiave: { source, fieldset, update(view) → true se il filtro si è aggiornato sul posto }
  var drawnFacets = {};
  // Ultimo filtro usato. Non basta guardare il focus: in Safari un clic (e VoiceOver) può non spostarlo sul campo, e resta
  // sul filtro usato prima
  var usedFacet = null;
  // Pulsante o campo usato per ultimo: riceve il focus se quello di prima sta in un filtro che si ridisegna
  var usedControl = null;

  function trackFacet(source, key, fieldset, update) {
    drawnFacets[key] = { source: source, fieldset: fieldset, update: update };
    // In cattura: il filtro in uso è già noto quando parte la ricerca della voce scelta
    ['focusin', 'click', 'change'].forEach(function (type) {
      fieldset.addEventListener(type, function (event) {
        usedFacet = key;
        usedControl = event.target.closest('button, input') || usedControl;
      }, true);
    });
  }

  // Il filtro in uso resta lo stesso elemento della pagina e si aggiornano solo i numeri: se venisse ridisegnato con gli
  // altri, VoiceOver ripartirebbe dalla cima della pagina a ogni scelta, anche con il focus rimesso sul campo (oc:9266)
  function keepFacetInUse(source, views) {
    var key = usedFacet;
    var drawn = key ? drawnFacets[key] : null;
    var next = views.filter(function (view) { return view.key === key; })[0];
    var kept = drawn && next && drawn.source === source && drawn.fieldset.parentNode === dom.facets && drawn.update(next);
    drawnFacets = {};
    if (kept) {
      drawnFacets[key] = drawn;
    }
    return kept ? { key: key, fieldset: drawn.fieldset } : null;
  }

  function renderFacets(source, views) {
    var hadFocus = dom.facets.contains(document.activeElement);
    var kept = keepFacetInUse(source, views);
    Array.prototype.slice.call(dom.facets.childNodes).forEach(function (node) {
      if (!kept || node !== kept.fieldset) {
        dom.facets.removeChild(node);
      }
    });
    // Gli altri filtri si mettono prima o dopo quello rimasto, che non si sposta
    var before = kept ? kept.fieldset : null;
    var place = function (fieldset) { dom.facets.insertBefore(fieldset, before); };
    var configs = {};
    (source.facets || []).forEach(function (facet) { configs[facet.key] = facet; });
    views.forEach(function (view) {
      if (kept && view.key === kept.key) {
        before = null;
        return;
      }
      var facet = configs[view.key] || {};
      if (view.type === 'slider') {
        renderSlider(source, view, facet, place);
        return;
      }
      var fieldset = document.createElement('fieldset');
      fieldset.className = 'wmwp-facet' + (view.disabled ? ' is-disabled' : '');
      var legend = document.createElement('legend');
      legend.className = 'wmwp-facet__title';
      legend.textContent = view.label || facet.label || view.key;
      // Nome della famiglia in un'altra lingua (dal config.json, oc:9018): `lang` (WCAG 3.1.2)
      var legendLang = L.langFor(facet.label_lang, config.lang);
      if (legendLang) {
        legend.setAttribute('lang', legendLang);
      }
      fieldset.appendChild(legend);
      if (view.disabled) {
        fieldset.disabled = true;
        if (facet.help) {
          var help = document.createElement('p');
          help.className = 'wmwp-facet__help';
          help.textContent = facet.help;
          fieldset.appendChild(help);
        }
        place(fieldset);
        return;
      }
      if (!view.values.length) {
        return;
      }
      var expanded = !!expandedFacets[view.key];
      var ul = document.createElement('ul');
      ul.className = 'wmwp-facet__values';
      // Filtri che si aprono e chiudono (config.collapsible_facets, oc:9000): il titolo diventa un pulsante con
      // aria-expanded che mostra o nasconde le voci; all'apertura della pagina è aperto solo il filtro con una voce scelta
      var open = true;
      var setOpen = null;
      if (config.collapsible_facets) {
        open = Object.prototype.hasOwnProperty.call(openFacets, view.key)
          ? openFacets[view.key]
          : view.values.some(function (value) { return value.selected; });
        ul.id = 'wmwp-facet-' + String(view.key).replace(/[^A-Za-z0-9_-]/g, '-');
        ul.hidden = !open;
        fieldset.classList.toggle('is-open', open);
        var title = legend.textContent;
        legend.textContent = '';
        var opener = document.createElement('button');
        opener.type = 'button';
        opener.className = 'wmwp-facet__toggle';
        opener.setAttribute('aria-expanded', open ? 'true' : 'false');
        opener.setAttribute('aria-controls', ul.id);
        var titleText = document.createElement('span');
        titleText.className = 'wmwp-facet__title-text';
        titleText.textContent = title;
        var chevron = document.createElement('span');
        chevron.className = 'wmwp-facet__chevron';
        chevron.setAttribute('aria-hidden', 'true');
        opener.appendChild(titleText);
        opener.appendChild(chevron);
        // Si apre e si chiude sul posto: ridisegnando i filtri il pulsante premuto spariva e VoiceOver ripartiva dalla cima
        // della pagina, anche con il focus rimesso sul pulsante nuovo (oc:9266)
        setOpen = function (value) {
          open = value;
          ul.hidden = !open;
          if (toggle) {
            toggle.hidden = !open;
          }
          fieldset.classList.toggle('is-open', open);
          opener.setAttribute('aria-expanded', open ? 'true' : 'false');
        };
        opener.addEventListener('click', function () {
          openFacets[view.key] = !open;
          setOpen(!open);
        });
        legend.appendChild(opener);
      }
      var rows = [];
      // Voci oltre le prime, che «Mostra di più» fa vedere; una voce scelta si vede sempre
      var showRows = function () {
        rows.forEach(function (row, index) {
          row.item.hidden = index >= SOFT_LIMIT && !expanded && !row.input.checked;
        });
      };
      view.values.forEach(function (value) {
        var li = document.createElement('li');
        li.className = 'wmwp-facet__value';
        var label = document.createElement('label');
        var input = document.createElement('input');
        input.type = 'checkbox';
        input.name = view.key;
        input.value = value.id;
        input.checked = value.selected;
        input.addEventListener('change', function () {
          focusFacet = { key: view.key, id: value.id };
          toggleFilter(view.key, value.id, input.checked);
        });
        var name = document.createElement('span');
        name.className = 'wmwp-facet__label';
        name.textContent = value.label;
        var valueLang = L.langFor(value.lang, config.lang);
        if (valueLang) {
          name.setAttribute('lang', valueLang);
        }
        // Il numero si vede da solo; lo screen reader legge «Sentiero, 34 percorsi» invece di «Sentiero34»
        var count = document.createElement('span');
        count.className = 'wmwp-facet__count';
        count.setAttribute('aria-hidden', 'true');
        count.textContent = formatNumber(value.count);
        var spoken = document.createElement('span');
        spoken.className = 'screen-reader-text';
        spoken.textContent = ', ' + countText(source, value.count);
        label.appendChild(input);
        label.appendChild(name);
        label.appendChild(count);
        label.appendChild(spoken);
        li.appendChild(label);
        ul.appendChild(li);
        rows.push({ id: value.id, item: li, input: input, count: count, spoken: spoken });
      });
      showRows();
      fieldset.appendChild(ul);
      var toggle = null;
      if (rows.some(function (row, index) { return index >= SOFT_LIMIT && !row.input.checked; })) {
        toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'wmwp-facet__more';
        toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        toggle.textContent = expanded ? __('Show less', 'wp-package') : __('Show more', 'wp-package');
        toggle.addEventListener('click', function () {
          expanded = !expanded;
          expandedFacets[view.key] = expanded;
          showRows();
          toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
          toggle.textContent = expanded ? __('Show less', 'wp-package') : __('Show more', 'wp-package');
        });
        toggle.hidden = !open;
        fieldset.appendChild(toggle);
      }
      place(fieldset);
      trackFacet(source, view.key, fieldset, function (next) {
        var same = !next.disabled && next.values.length === rows.length &&
          next.values.every(function (value, index) { return value.id === rows[index].id; });
        if (!same) {
          return false;
        }
        next.values.forEach(function (value, index) {
          rows[index].input.checked = value.selected;
          rows[index].count.textContent = formatNumber(value.count);
          rows[index].spoken.textContent = ', ' + countText(source, value.count);
          // Scelta con «indietro»: si vede. Una voce appena tolta invece resta dov'è, sotto chi la sta usando
          if (value.selected) {
            rows[index].item.hidden = false;
          }
        });
        if (setOpen && !open && !Object.prototype.hasOwnProperty.call(openFacets, view.key) &&
          next.values.some(function (value) { return value.selected; })) {
          setOpen(true);
        }
        return true;
      });
    });
    if (focusSlider) {
      var sliderInput = document.getElementById(focusSlider);
      focusSlider = null;
      if (sliderInput) {
        sliderInput.focus();
      }
    }
    // Il focus torna sulla voce scelta, se intanto l'utente non è passato a un altro filtro
    if (focusFacet && focusFacet.key !== usedFacet) {
      focusFacet = null;
    }
    if (focusFacet) {
      var target = Array.prototype.find.call(dom.facets.querySelectorAll('input'), function (input) {
        return input.name === focusFacet.key && input.value === focusFacet.id;
      });
      focusFacet = null;
      if (target) {
        target.focus();
      }
    }
    if (hadFocus && kept && !dom.facets.contains(document.activeElement) && usedControl && kept.fieldset.contains(usedControl)) {
      usedControl.focus();
    }
  }

  function renderPager(pages) {
    if (pages <= 1) {
      return;
    }
    dom.pager.hidden = false;
    var add = function (label, page, current, aria) {
      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'wmwp-search__page' + (current ? ' is-current' : '');
      button.textContent = label;
      if (aria) {
        button.setAttribute('aria-label', aria);
      }
      if (current) {
        button.setAttribute('aria-current', 'page');
      }
      button.addEventListener('click', function () { goToPage(page); });
      dom.pager.appendChild(button);
    };
    if (state.page > 1) {
      add('‹', state.page - 1, false, __('Previous page', 'wp-package'));
    }
    var first = Math.max(1, Math.min(state.page - 2, pages - 4));
    var last = Math.min(pages, first + 4);
    for (var page = first; page <= last; page++) {
      /* translators: %s: page number */
      add(formatNumber(page), page, page === state.page, sprintf(__('Page %s', 'wp-package'), formatNumber(page)));
    }
    if (state.page < pages) {
      add('›', state.page + 1, false, __('Next page', 'wp-package'));
    }
  }

  // Filtri attivi sopra i risultati: un'etichetta per ogni valore scelto, che con un clic lo toglie, e «Togli tutti i
  // filtri». Si vedono anche con il pannello dei filtri chiuso (sotto 1024px), dove il pulsante dice quanti sono.
  function renderActive(source, views) {
    dom.active.textContent = '';
    var chosen = [];
    (source ? source.facets || [] : []).forEach(function (facet) {
      var view = views.find(function (item) { return item.key === facet.key; });
      (state.filters[facet.key] || []).forEach(function (id) {
        var value = view && view.values ? view.values.find(function (item) { return item.id === id; }) : null;
        var label = value ? value.label : (view && view.type === 'slider' ? sliderText(view, id) : id);
        chosen.push({ key: facet.key, id: id, facet: (view && view.label) || facet.label || facet.key, label: label });
      });
    });
    dom.active.hidden = !chosen.length;
    dom.openFilters.textContent = chosen.length ? filtersLabel + ' (' + formatNumber(chosen.length) + ')' : filtersLabel;
    if (!chosen.length) {
      if (focusChip !== null) {
        focusChip = null;
        focusStart();
      }
      return;
    }
    var title = document.createElement('span');
    title.className = 'wmwp-search__active-title';
    title.textContent = __('Active filters:', 'wp-package');
    dom.active.appendChild(title);
    var ul = document.createElement('ul');
    ul.className = 'wmwp-search__chips';
    chosen.forEach(function (item, index) {
      var li = document.createElement('li');
      var chip = document.createElement('button');
      chip.type = 'button';
      chip.className = 'wmwp-chip';
      /* translators: 1: filter name (e.g. Activity), 2: filter value (e.g. Mountain bike) */
      chip.setAttribute('aria-label', sprintf(__('Remove filter %1$s: %2$s', 'wp-package'), item.facet, item.label));
      chip.appendChild(document.createTextNode(item.label));
      var x = document.createElement('span');
      x.className = 'wmwp-chip__x';
      x.setAttribute('aria-hidden', 'true');
      x.textContent = '✕';
      chip.appendChild(x);
      chip.addEventListener('click', function () {
        focusChip = index;
        toggleFilter(item.key, item.id, false);
      });
      li.appendChild(chip);
      ul.appendChild(li);
    });
    dom.active.appendChild(ul);
    var clear = document.createElement('button');
    clear.type = 'button';
    clear.className = 'wmwp-search__clear-all';
    clear.textContent = __('Remove all filters', 'wp-package');
    clear.addEventListener('click', clearFilters);
    dom.active.appendChild(clear);
    if (focusChip !== null) {
      var chips = ul.querySelectorAll('.wmwp-chip');
      chips[Math.min(focusChip, chips.length - 1)].focus();
      focusChip = null;
    }
  }

  // Parti che dipendono dal tab: colonna dei filtri e testi del campo.
  function renderChrome(active) {
    selectionSource = selectable(active) ? active : null;
    renderSelection();
    renderView(active);
    var withFacets = !!(active && active.facets && active.facets.length);
    dom.filters.hidden = !withFacets;
    dom.openFilters.hidden = !withFacets;
    if (!withFacets) {
      closeFilters(false);
      dom.facets.textContent = '';
      renderActive(null, []);
    }
    dom.root.classList.toggle('has-filters', withFacets);
    dom.label.textContent = (active && active.search_label) || defaultLabel;
    if (active && active.placeholder) {
      dom.input.setAttribute('placeholder', active.placeholder);
    } else {
      dom.input.removeAttribute('placeholder');
    }
  }

  // --- azioni ------------------------------------------------------------------------------------------

  function focusResults() {
    dom.results.setAttribute('tabindex', '-1');
    dom.results.focus({ preventScroll: true });
    dom.results.scrollIntoView({ block: 'start' });
  }

  // Il focus va ai risultati quando quelli nuovi sono disegnati, non al clic: con una source sul server (rotta REST)
  // lo screen reader leggeva la pagina di prima, «occupata» (oc:9003, prova con VoiceOver). È il controller della run
  // che lo ha chiesto
  var focusAfterRun = null;

  // Cambiando tab i filtri si tolgono: valgono per la source del tab in cui si sono scelti («Validazione» c'è solo per
  // i percorsi), e così «Vedi tutti: 37 percorsi» apre davvero 37 percorsi. «Indietro» ritrova la ricerca filtrata
  // (Rubens, 10/11, review interna di wp-package, punto 13a)
  function goToTab(slug) {
    typingEntry = false;
    state.tab = slug;
    state.page = 1;
    state.filters = {};
    writeUrl(true);
    focusTab = true;
    run();
  }

  function goToPage(page) {
    typingEntry = false;
    state.page = page;
    writeUrl(true);
    run();
    focusAfterRun = controller;
  }

  function toggleFilter(key, id, on) {
    typingEntry = false;
    var values = (state.filters[key] || []).filter(function (value) { return value !== id; });
    if (on) {
      values.push(id);
    }
    if (values.length) {
      state.filters[key] = values;
    } else {
      delete state.filters[key];
    }
    state.page = 1;
    writeUrl(true);
    run();
  }

  // Dove va il focus quando sparisce l'elemento che lo aveva (filtri tolti): il campo di testo, o i risultati se il
  // campo è nascosto (oc:9003: il focus finiva sul body)
  function focusStart() {
    if (dom.form.hidden) {
      focusAfterRun = controller;
    } else {
      dom.input.focus();
    }
  }

  function clearFilters() {
    typingEntry = false;
    var active = sourceBySlug(state.tab);
    (active ? active.facets || [] : []).forEach(function (facet) { delete state.filters[facet.key]; });
    state.page = 1;
    writeUrl(true);
    run();
    focusStart();
  }

  // Testo cercato. Quello che si scrive di seguito è un passo della cronologia: la prima pausa crea il passo
  // (pushState), le pause successive e l'Invio lo aggiornano (replaceState); dopo l'Invio, o un cambio di filtro, tab,
  // pagina o vista, il testo successivo ne crea un altro. Così «Indietro» torna alla ricerca precedente, non a ogni
  // parola scritta a metà.
  function setText(text, done) {
    if (text !== state.text) {
      state.text = text;
      state.page = 1;
      writeUrl(!typingEntry);
      typingEntry = true;
      run();
    }
    if (done) {
      typingEntry = false;
    }
  }

  // Sotto la soglia del tema i filtri sono un pannello a schermo intero: un dialog, con il focus che resta dentro
  // finché non si chiude (pulsante, Esc)
  function openFilters() {
    dom.root.classList.add('filters-open');
    dom.openFilters.setAttribute('aria-expanded', 'true');
    dom.filters.setAttribute('role', 'dialog');
    dom.filters.setAttribute('aria-modal', 'true');
    dom.filters.setAttribute('aria-labelledby', 'wmwp-filters-title');
    var first = dom.filters.querySelector('input:not([disabled]), button');
    if (first) {
      first.focus();
    }
  }

  function closeFilters(returnFocus) {
    if (!dom.root.classList.contains('filters-open')) {
      return;
    }
    dom.root.classList.remove('filters-open');
    dom.openFilters.setAttribute('aria-expanded', 'false');
    dom.filters.removeAttribute('role');
    dom.filters.removeAttribute('aria-modal');
    dom.filters.removeAttribute('aria-labelledby');
    if (returnFocus) {
      dom.openFilters.focus();
    }
  }

  function onTabsKey(event) {
    var tabs = Array.prototype.slice.call(dom.tabs.querySelectorAll('[role="tab"]'));
    var index = tabs.indexOf(document.activeElement);
    if (index === -1) {
      return;
    }
    var next = null;
    if (event.key === 'ArrowRight') {
      next = tabs[(index + 1) % tabs.length];
    } else if (event.key === 'ArrowLeft') {
      next = tabs[(index - 1 + tabs.length) % tabs.length];
    } else if (event.key === 'Home') {
      next = tabs[0];
    } else if (event.key === 'End') {
      next = tabs[tabs.length - 1];
    }
    if (next) {
      event.preventDefault();
      goToTab(next.dataset.slug);
    }
  }

  function init() {
    dom.root = document.querySelector('[data-wmwp="search"]');
    if (!dom.root || !L) {
      return;
    }
    ['tabs', 'panel', 'filters', 'facets', 'form', 'input', 'status', 'results', 'pager'].forEach(function (name) {
      dom[name] = q(name);
    });
    dom.label = q('search-label');
    dom.active = q('active');
    dom.openFilters = q('filters-open');
    dom.closeFilters = q('filters-close');
    dom.selection = q('selection');
    dom.selectionCount = q('selection-count');
    dom.selectionStatus = q('selection-status');
    dom.selectionDownload = q('selection-download');
    dom.view = q('view');
    dom.mapView = q('map-view');
    dom.map = q('map');
    dom.mapNote = q('map-note');
    defaultLabel = dom.label.textContent;
    filtersLabel = dom.openFilters.textContent;

    q('selection-clear').addEventListener('click', clearSelection);
    dom.view.addEventListener('click', function (event) {
      var button = event.target.closest('button[data-view]');
      if (button) {
        setView(button.dataset.view === 'map');
      }
    });
    dom.selectionDownload.addEventListener('click', startDownload);
    dom.selection.addEventListener('change', function (event) {
      if (event.target.name === 'wmwp-format') {
        renderSelection();
      }
    });

    dom.form.addEventListener('submit', function (event) {
      event.preventDefault();
      clearTimeout(typingTimer);
      setText(dom.input.value.trim(), true);
    });
    dom.input.addEventListener('input', function () {
      clearTimeout(typingTimer);
      typingTimer = setTimeout(function () { setText(dom.input.value.trim(), false); }, DEBOUNCE_MS);
    });
    dom.tabs.addEventListener('click', function (event) {
      var tab = event.target.closest('[role="tab"]');
      if (tab && tab.dataset.slug !== state.tab) {
        goToTab(tab.dataset.slug);
      }
    });
    dom.tabs.addEventListener('keydown', onTabsKey);
    dom.openFilters.addEventListener('click', openFilters);
    dom.closeFilters.addEventListener('click', function () { closeFilters(true); });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        closeFilters(true);
      } else if (event.key === 'Tab' && dom.root.classList.contains('filters-open')) {
        var focusable = Array.prototype.slice.call(dom.filters.querySelectorAll('button, input:not([disabled])'))
          .filter(function (element) { return element.offsetParent !== null; });
        if (!focusable.length) {
          return;
        }
        var first = focusable[0];
        var last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus();
        }
      }
    });
    // L'altezza della barra cambia con la larghezza (su un telefono va su più righe) e con l'avanzamento dello scarico
    window.addEventListener('resize', syncSelectionSpace);
    if (window.ResizeObserver) {
      new window.ResizeObserver(syncSelectionSpace).observe(dom.selection);
    }
    window.addEventListener('popstate', function () {
      // La voce ripristinata non è quella che si sta scrivendo: il prossimo testo apre una voce nuova
      clearTimeout(typingTimer);
      typingEntry = false;
      readUrl();
      run();
    });

    readUrl();
    run();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    setTimeout(init, 0);
  }
})();
