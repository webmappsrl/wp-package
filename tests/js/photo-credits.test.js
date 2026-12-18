// Pulsante «Credits foto» (assets/js/photo-credits.js, oc:9190): node --test tests/js/*.test.js
const test = require('node:test');
const assert = require('node:assert/strict');
const { FakeDocument, el, runScripts } = require('./fake-dom.js');

// Lo stesso markup di wmwp_photo_credits_html(): pulsante, testo con un campo per valore
function credits(key, author, value) {
  const button = el({ class: 'wmwp-credits__button', 'aria-expanded': 'false', 'aria-controls': 'wmwp-credits-' + key }, [
    el({ class: 'wmwp-credits__icon', 'aria-hidden': 'true' }),
  ]);
  const field = (name, text) => {
    const span = el({ 'data-wmwp-credits': name }, [el({ class: 'wmwp-credits__value' })]);
    span.children[0].textContent = text;
    span.hidden = '' === text;
    return span;
  };
  const root = el({ class: 'wmwp-credits is-hidden' }, [
    button,
    el({ class: 'wmwp-credits__text', id: 'wmwp-credits-' + key }, [field('author', author), field('credits', value)]),
  ]);
  return { root, button };
}

function page() {
  const document = new FakeDocument();
  const first = credits('a', 'Autore', 'Ente');
  const second = credits('b', '', 'Solo ente');
  document.append(first.root);
  document.append(second.root);
  const window = runScripts(document, ['photo-credits.js']);
  return { document, first, second, api: window.wmwpPhotoCredits };
}

test('un clic sul pulsante apre e richiude i crediti, con aria-expanded', () => {
  const { first } = page();
  first.button.dispatch('click');
  assert.equal(first.root.classList.contains('is-hidden'), false);
  assert.equal(first.button.getAttribute('aria-expanded'), 'true');
  first.button.dispatch('click');
  assert.equal(first.root.classList.contains('is-hidden'), true);
  assert.equal(first.button.getAttribute('aria-expanded'), 'false');
});

test('un clic sull\'icona dentro il pulsante vale come clic sul pulsante', () => {
  const { first } = page();
  first.button.children[0].dispatch('click');
  assert.equal(first.button.getAttribute('aria-expanded'), 'true');
});

test('ogni pulsante apre solo i suoi crediti', () => {
  const { first, second } = page();
  second.button.dispatch('click');
  assert.equal(second.button.getAttribute('aria-expanded'), 'true');
  assert.equal(first.button.getAttribute('aria-expanded'), 'false');
  assert.equal(first.root.classList.contains('is-hidden'), true);
});

test('un clic fuori dai pulsanti non cambia nulla', () => {
  const { document, first } = page();
  const other = document.append(el({ class: 'altro' }));
  other.dispatch('click');
  assert.equal(first.button.getAttribute('aria-expanded'), 'false');
});

test('update() scrive i valori di un\'altra foto come testo e richiude', () => {
  const { first, api } = page();
  first.button.dispatch('click');
  api.update(first.root, ' Nuovo <b>autore</b> ', null);
  const [author, value] = first.root.querySelectorAll('[data-wmwp-credits]');
  assert.equal(author.querySelector('.wmwp-credits__value').textContent, 'Nuovo <b>autore</b>');
  assert.equal(author.hidden, false);
  assert.equal(value.querySelector('.wmwp-credits__value').textContent, '');
  assert.equal(value.hidden, true);
  assert.equal(first.root.hidden, false);
  assert.equal(first.root.classList.contains('is-hidden'), true);
  assert.equal(first.button.getAttribute('aria-expanded'), 'false');
});

test('update() senza autore né crediti nasconde tutto il contenitore', () => {
  const { first, api } = page();
  api.update(first.root, '', '  ');
  assert.equal(first.root.hidden, true);
  first.root.querySelectorAll('[data-wmwp-credits]').forEach((field) => assert.equal(field.hidden, true));
});

test('update() senza contenitore non fa nulla', () => {
  const { api } = page();
  assert.doesNotThrow(() => api.update(null, 'A', 'B'));
});
