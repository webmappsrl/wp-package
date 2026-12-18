// Card della mappa delle aree (assets/js/area-map.js, oc:9190): foto originale, riserva, alt e crediti
// node --test tests/js/*.test.js
const test = require('node:test');
const assert = require('node:assert/strict');
const { FakeDocument, el, runScripts } = require('./fake-dom.js');

const ORIGINAL = 'https://img.test/media/1/Foto-originale.jpeg';
const THUMB = 'https://img.test/media/1/conversions/Foto-originale-thumbnail_400_200.jpg';

// I dati che il template mette nel JSON della mappa (`wmwp_area_map()`), una voce per area
const DATA = {
  1: { title: 'Nord', number: '12', word: 'percorsi', detail: '', description: 'Monti', status: 'Nord, 12 percorsi', link: '/carte/nord/', image: ORIGINAL, fallback: THUMB, alt: 'Il lago', alt_lang: 'it', author: 'Autore', credits: 'Ente' },
  2: { title: 'Sud', number: '3', word: 'percorsi', detail: '', description: 'Pianura', status: 'Sud, 3 percorsi', link: '/carte/sud/', image: null, fallback: null, alt: '', alt_lang: null, author: null, credits: null },
  3: { title: 'Ovest', number: '5', word: 'percorsi', detail: '', description: 'Costa', status: 'Ovest, 5 percorsi', link: '/carte/ovest/', image: THUMB, fallback: null, alt: '', alt_lang: null, author: null, credits: 'Solo ente' },
};

function page(imageState = {}) {
  const document = new FakeDocument();
  const data = el({ class: 'wmwp-area-map__data' });
  data.textContent = JSON.stringify(DATA);
  const image = el({ class: 'wmwp-area-map__card-image', 'data-wmwp-area-card': 'image', src: ORIGINAL, 'data-wmwp-fallback': THUMB, alt: 'Il lago' });
  Object.assign(image, imageState);
  const field = (name) => el({ 'data-wmwp-area-card': name });
  const creditsRoot = el({ class: 'wmwp-credits is-hidden' }, [
    el({ class: 'wmwp-credits__button', 'aria-expanded': 'false' }),
    el({ class: 'wmwp-credits__text' }, [
      el({ 'data-wmwp-credits': 'author' }, [el({ class: 'wmwp-credits__value' })]),
      el({ 'data-wmwp-credits': 'credits' }, [el({ class: 'wmwp-credits__value' })]),
    ]),
  ]);
  const card = el({ class: 'wmwp-area-map__card' }, [image, field('noimage'), field('title'), field('number'), field('word'), field('detail'), field('description'), field('link'), creditsRoot]);
  const areas = [1, 2, 3].map((id) => el({ 'data-wmwp-area': String(id), 'aria-pressed': 1 === id ? 'true' : 'false' }));
  const status = el({ class: 'wmwp-area-map__status' });
  document.append(el({ 'data-wmwp-area-map': '' }, [data, ...areas, card, status]));
  runScripts(document, ['photo-credits.js', 'area-map.js']);
  return { image, areas, card, status, creditsRoot };
}

test('scelta un\'area, la card mostra l\'originale con la miniatura di riserva, alt e lingua', () => {
  const { image, areas, status } = page();
  areas[1].dispatch('click');
  areas[0].dispatch('click');
  assert.equal(image.getAttribute('src'), ORIGINAL);
  assert.equal(image.getAttribute('data-wmwp-fallback'), THUMB);
  assert.equal(image.alt, 'Il lago');
  assert.equal(image.getAttribute('lang'), 'it');
  assert.equal(image.hidden, false);
  assert.equal(areas[0].getAttribute('aria-pressed'), 'true');
  assert.equal(status.textContent, 'Nord, 12 percorsi');
});

test('se l\'originale non si carica, la card torna alla miniatura una volta sola', () => {
  const { image } = page();
  image.dispatch('error');
  assert.equal(image.getAttribute('src'), THUMB);
  // La miniatura che fallisce a sua volta non fa ripartire il giro
  image.dispatch('error');
  assert.equal(image.getAttribute('src'), THUMB);
});

test('l\'errore arrivato prima dello script porta subito alla miniatura', () => {
  const { image } = page({ complete: true, naturalWidth: 0, currentSrc: ORIGINAL });
  assert.equal(image.getAttribute('src'), THUMB);
});

test('area senza foto: niente src, niente riserva, immagine nascosta e crediti nascosti', () => {
  const { image, areas, card, creditsRoot } = page();
  areas[1].dispatch('click');
  assert.equal(image.hasAttribute('src'), false);
  assert.equal(image.hasAttribute('data-wmwp-fallback'), false);
  assert.equal(image.alt, '');
  assert.equal(image.hasAttribute('lang'), false);
  assert.equal(image.hidden, true);
  assert.equal(card.querySelector('[data-wmwp-area-card="noimage"]').hidden, false);
  assert.equal(creditsRoot.hidden, true);
});

test('area con la sola miniatura: nessuna riserva, l\'errore non cambia la foto', () => {
  const { image, areas } = page();
  areas[2].dispatch('click');
  assert.equal(image.getAttribute('src'), THUMB);
  assert.equal(image.hasAttribute('data-wmwp-fallback'), false);
  image.dispatch('error');
  assert.equal(image.getAttribute('src'), THUMB);
});

test('cambiando area il pulsante «Credits foto» prende i crediti nuovi e si richiude', () => {
  const { areas, creditsRoot } = page();
  areas[0].dispatch('click');
  creditsRoot.querySelector('.wmwp-credits__button').dispatch('click');
  assert.equal(creditsRoot.classList.contains('is-hidden'), false);
  areas[2].dispatch('click');
  const [author, value] = creditsRoot.querySelectorAll('[data-wmwp-credits]');
  assert.equal(author.hidden, true);
  assert.equal(value.querySelector('.wmwp-credits__value').textContent, 'Solo ente');
  assert.equal(creditsRoot.hidden, false);
  assert.equal(creditsRoot.classList.contains('is-hidden'), true);
});

test('Spazio sceglie l\'area, un altro tasto no', () => {
  const { areas, status } = page();
  areas[2].dispatch('keydown', { key: 'Enter' });
  assert.equal(areas[2].getAttribute('aria-pressed'), 'false');
  const event = areas[2].dispatch('keydown', { key: ' ' });
  assert.equal(event.defaultPrevented, true);
  assert.equal(areas[2].getAttribute('aria-pressed'), 'true');
  assert.equal(status.textContent, 'Ovest, 5 percorsi');
});
