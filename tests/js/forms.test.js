// Test dei form dello shard (oc:9135, oc:9179): node --test tests/js/*.test.js
// Controlli dei campi e dei file prima dell'invio, testi degli errori e degli esiti delle rotte wmwp/v1/forms*.
const test = require('node:test');
const assert = require('node:assert/strict');
const R = require('../../assets/js/forms.js');
const fs = require('node:fs');
const path = require('node:path');

const MB = 1024 * 1024;

test('campi: obbligatorio, email, lunghezza', () => {
  assert.equal(R.validateField({ type: 'text', required: true }, ''), 'required');
  assert.equal(R.validateField({ type: 'text', required: true }, '   '), 'required');
  assert.equal(R.validateField({ type: 'text', required: false }, ''), null);
  assert.equal(R.validateField({ type: 'text', required: false }, 'a'.repeat(255)), null);
  assert.equal(R.validateField({ type: 'text', required: false }, 'a'.repeat(256)), 'too_long');
  assert.equal(R.validateField({ type: 'textarea', required: true }, 'a'.repeat(10000)), null);
  assert.equal(R.validateField({ type: 'textarea', required: true }, 'a'.repeat(10001)), 'too_long');
  assert.equal(R.validateField({ type: 'email', required: true }, 'a@b'), 'email');
  assert.equal(R.validateField({ type: 'email', required: true }, 'nome@example.com'), null);
  assert.equal(R.validateField({ type: 'email', required: false }, ''), null);
  assert.equal(R.validateField({ type: 'select', required: true }, ''), 'required');
  assert.equal(R.validateField({ type: 'reportable', required: false }, ''), null);
  assert.equal(R.validateField({ type: 'checkbox', required: true }, false), 'required');
  assert.equal(R.validateField({ type: 'checkbox', required: true }, true), null);
});

test('file: numero, peso, formato, totale', () => {
  const limits = { maxFiles: 5, maxBytes: 10240 * 1024, extensions: ['jpg', 'png', 'pdf'] };
  const file = (name, size) => ({ name, size });
  assert.equal(R.validateFiles([], limits, 64 * MB), null);
  assert.equal(R.validateFiles([file('a.jpg', 1 * MB)], limits, 64 * MB), null);
  assert.equal(R.validateFiles(Array.from({ length: 6 }, (_, i) => file(i + '.jpg', 1)), limits, 64 * MB), 'too_many');
  assert.equal(R.validateFiles([file('a.jpg', 10241 * 1024)], limits, 64 * MB), 'too_big');
  assert.equal(R.validateFiles([file('x.exe', 10)], limits, 64 * MB), 'type');
  assert.equal(R.validateFiles([file('FOTO.JPG', 10)], limits, 64 * MB), null);
  assert.equal(R.validateFiles([file('senza-estensione', 10)], limits, 64 * MB), 'type');
  assert.equal(R.validateFiles([file('a.jpg', 9 * MB), file('b.jpg', 9 * MB)], limits, 16 * MB), 'total');
  // Totale del form: tutti i file insieme, nessun limite di peso o formato per file
  assert.equal(R.validateFiles(Array.from({ length: 6 }, (_, i) => file(i + '.jpg', 1)), { maxFiles: 5, maxBytes: Infinity, extensions: null }, 64 * MB), 'too_many');
});

test('testi degli errori dei campi', () => {
  assert.equal(R.errorMessage('required', {}), 'This field is required.');
  assert.match(R.errorMessage('email', {}), /name@example\.com/);
  assert.match(R.errorMessage('too_long', { type: 'text' }), /255/);
  assert.match(R.errorMessage('too_long', { type: 'textarea' }), /10000/);
  assert.match(R.errorMessage('too_many', { maxFiles: 5 }), /5/);
  assert.match(R.errorMessage('too_big', { maxBytes: 10 * MB }), /10 MB/);
  assert.match(R.errorMessage('type', { extensions: ['jpg', 'pdf'] }), /JPG, PDF/);
  assert.ok(R.errorMessage('total', {}).length > 0);
  assert.ok(R.errorMessage('server', {}).length > 0);
  // Un file rifiutato dallo shard: la correzione è nota, formato o file danneggiato (3.3.3)
  assert.match(R.errorMessage('server', { type: 'file' }), /formats/);
  assert.match(R.errorMessage('server', { type: 'file' }), /damaged/);
  assert.equal(R.errorMessage('server', { type: 'text' }), 'Please check this field.');
});

test('esiti delle rotte', () => {
  assert.deepEqual(R.resultMessage({ status: 'sent' }), { kind: 'status', text: 'Thank you, the form has been sent.' });
  // La conferma dello schema arriva dal markup (data-sent-text), nella lingua della pagina (oc:9179)
  assert.deepEqual(R.resultMessage({ status: 'sent' }, 'Grazie!'), { kind: 'status', text: 'Grazie!' });
  const busy = R.resultMessage({ status: 'busy', retry_after: 37 });
  assert.equal(busy.kind, 'alert');
  assert.equal(busy.retryAfter, 37);
  assert.match(busy.text, /37/);
  assert.equal(R.resultMessage({ status: 'captcha' }).text, 'We could not verify the submission. Please try again shortly.');
  assert.match(R.resultMessage({ status: 'too_large' }).text, /too large/);
  // 422: errori sui campi e focus sul primo, senza role="alert", che coprirebbe la lettura del campo (VoiceOver, 14/12);
  // il testo resta per il caso in cui nessun campo del form corrisponde
  assert.deepEqual(R.resultMessage({ status: 'invalid' }), { kind: 'fields', text: 'Some fields need to be corrected.' });
  assert.equal(R.resultMessage({ status: 'error' }).text, R.resultMessage({}).text);
  assert.equal(R.resultMessage(null).kind, 'alert');
});

// Durante l'invio, che con i file può durare, chi scrive non deve chiudere né ricaricare la pagina (chiesto dal dev il
// 14/12 dopo la prova con lo shard locale): il testo sta con gli altri esiti, il gestore dell'invio lo prende da lì
test('invio in corso: non chiudere e non aggiornare la pagina, anche in italiano', () => {
  const sending = 'Sending… Do not close or reload the page.';
  assert.deepEqual(R.resultMessage({ status: 'sending' }), { kind: 'status', text: sending });
  const source = fs.readFileSync(path.join(__dirname, '../../assets/js/forms.js'), 'utf8');
  assert.match(source, /status\.textContent = resultMessage\(\{ status: 'sending' \}\)\.text;/);
  const dir = path.join(__dirname, '../../languages');
  const json = fs.readdirSync(dir).map((f) => f.endsWith('.json') && JSON.parse(fs.readFileSync(path.join(dir, f), 'utf8'))).find((j) => j && j.source === 'assets/js/forms.js');
  assert.deepEqual(json.locale_data.messages[sending], ['Invio in corso… Non chiudere e non aggiornare la pagina.']);
});

// Markup finto: solo ciò che readFields legge
const fakeForm = (boxes) => ({ querySelectorAll: () => boxes });
const fakeBox = (type, control) => {
  const error = { id: control.id + '.error', textContent: '', hidden: true };
  return {
    className: 'wmwp-form-field wmwp-form-field--' + type,
    querySelector: (selector) => (selector === '.wmwp-form-error' ? error : control),
    querySelectorAll: () => [control]
  };
};
// Un contenuto fisso (oc:9179) non si può cambiare: se lo shard lo rifiuta l'errore lo dice, il focus va sul messaggio e
// non sul campo nascosto, e un link riapre il form con l'elenco
test('campo fisso: un rifiuto dello shard ha un messaggio suo e il focus sul messaggio', () => {
  const form = fakeForm([
    fakeBox('fixed', { id: 'f-1-sentiero', name: 'data[sentiero]', type: 'hidden', value: '376' }),
    fakeBox('text', { id: 'f-1-comune', name: 'data[comune]', type: 'text', value: '' })
  ]);
  const fields = R.readFields(form);
  assert.deepEqual(fields.map((field) => field.name), ['sentiero', 'comune']);
  assert.equal(fields[0].focusTarget, fields[0].error);
  assert.match(R.errorMessage('server', fields[0]), /no longer available/);
  assert.equal(R.validateField(fields[0], R.fieldValue(fields[0])), null);
});
test('campo fisso: indirizzo del form con l\'elenco', () => {
  assert.equal(R.listUrl('https://site.test/form/?sentiero=376', 'sentiero'), 'https://site.test/form/');
  assert.equal(R.listUrl('https://site.test/form/?a=1&sentiero=376#x', 'sentiero'), 'https://site.test/form/?a=1');
});

// Lo script di Google definisce subito grecaptcha.ready, che accoda soltanto: se il resto non arriva la callback non
// parte mai, e senza un limite il form resterebbe su «Invio in corso…»
test('reCAPTCHA che non risponde: il biglietto è rifiutato dopo il tempo massimo', async () => {
  await assert.rejects(R.captchaToken('chiave', 'form_x', { ready: () => {} }, 20), /captcha/);
  await assert.rejects(R.captchaToken('chiave', 'form_x', undefined, 20), /captcha/);
  await assert.rejects(R.captchaToken('chiave', 'form_x', { ready: (fn) => fn(), execute: () => { throw new Error('chiave sbagliata'); } }, 20), /captcha/);
  await assert.rejects(R.captchaToken('chiave', 'form_x', { ready: (fn) => fn(), execute: () => new Promise(() => {}) }, 20), /captcha/);
  assert.equal(await R.captchaToken('chiave', 'form_x', { ready: (fn) => fn(), execute: (key, options) => Promise.resolve(key + options.action) }, 20), 'chiaveform_x');
  assert.equal(await R.captchaToken('', 'form_x', undefined, 20), 'local');
});

// Voto a stelle (oc:9179): gruppo di radio finto, con ciò che leggono readFields, check e updateRating
const fakeRating = (name, { required = false, value = '', max = 5 } = {}) => {
  const attrs = { 'aria-required': required ? 'true' : null };
  const inputs = [];
  for (let i = 1; i <= max; i++) {
    const on = new Set();
    inputs.push({
      id: 'r-' + name + '-' + i, name: 'data[' + name + ']', type: 'radio', value: String(i), checked: String(i) === value, focused: 0,
      focus() { this.focused++; }, label: { classList: { toggle: (c, state) => (state ? on.add(c) : on.delete(c)), contains: (c) => on.has(c) } }
    });
  }
  inputs.forEach((input) => { input.nextElementSibling = input.label; });
  const clear = required ? null : { hidden: true };
  const error = { id: 'r-' + name + '.error', textContent: '', hidden: true };
  return {
    id: 'r-' + name, className: 'wmwp-form-field wmwp-form-field--rating', attrs, inputs, clear,
    error,
    getAttribute: (key) => (key in attrs ? attrs[key] : null),
    setAttribute: (key, v) => { attrs[key] = String(v); },
    removeAttribute: (key) => { delete attrs[key]; },
    querySelector: (selector) => ({ '.wmwp-form-rating-clear': clear, '.wmwp-form-error': error }[selector] || (selector === '.wmwp-form-rating-clear' ? null : inputs[0])),
    querySelectorAll: () => inputs
  };
};
const lit = (box) => box.inputs.filter((input) => input.label.classList.contains('is-on')).length;

test('voto a stelle: valore, obbligatorio, errore sul gruppo e focus sulla prima stella', () => {
  const overall = fakeRating('overall', { required: true });
  const easy = fakeRating('easy', { value: '4' });
  const form = { ...fakeForm([overall, easy]), getAttribute: () => null };
  const fields = R.readFields(form);
  assert.deepEqual(fields.map((field) => [field.type, field.name, field.required, R.fieldValue(field)]), [['rating', 'overall', true, ''], ['rating', 'easy', false, '4']]);
  assert.equal(R.check(form, fields), overall.inputs[0], 'focus sulla prima stella del voto mancante');
  assert.equal(overall.attrs['aria-invalid'], 'true');
  assert.equal(overall.attrs['aria-describedby'], 'r-overall.error');
  assert.equal(easy.attrs['aria-invalid'], 'false');
  overall.inputs[2].checked = true;
  assert.equal(R.check(form, fields), null);
  assert.equal(overall.error.hidden, true);
});

test('voto a stelle: accese fino alla scelta, «togli il voto» solo con un voto, tutto spento dopo l\'invio', () => {
  const box = fakeRating('easy', { value: '3' });
  const field = R.readFields(fakeForm([box]))[0];
  R.updateRating(field);
  assert.equal(lit(box), 3);
  assert.equal(box.clear.hidden, false);
  R.clearRating(field);
  assert.equal(R.fieldValue(field), '');
  assert.equal(lit(box), 0);
  assert.equal(box.clear.hidden, true);
  assert.equal(box.inputs[0].focused, 1, 'il pulsante sparisce: il focus torna sulla prima stella');
  // form.reset() toglie la scelta senza eventi: il gestore dell'invio richiama updateRating
  box.inputs[4].checked = true;
  R.updateRating(field);
  assert.equal(lit(box), 5);
  box.inputs[4].checked = false;
  R.updateRating(field);
  assert.equal(lit(box), 0);
  const required = fakeRating('overall', { required: true, value: '2' });
  R.updateRating(R.readFields(fakeForm([required]))[0]);
  assert.equal(lit(required), 2);
});

// Il form può essere qualsiasi: i testi del plugin non parlano di segnalazioni (oc:9179, R1 e R5)
test('testi del plugin neutri e tutti tradotti', () => {
  const po = fs.readFileSync(path.join(__dirname, '../../languages/wp-package-it_IT.po'), 'utf8');
  const entries = po.split('\n\n').filter((block) => /^#: .*(includes\/(forms|reviews)|assets\/js\/forms)/m.test(block));
  assert.ok(entries.length > 30, 'voci del form nel .po: ' + entries.length);
  for (const entry of entries) {
    const text = entry.split('\n').filter((line) => !line.startsWith('#')).join('\n');
    assert.doesNotMatch(text, /\breports?\b|segnalazion/i);
    assert.doesNotMatch(text, /msgstr(\[\d\])? ""$/, 'senza traduzione: ' + text);
  }
});

test('peso leggibile', () => {
  assert.equal(R.formatSize(10 * MB), '10 MB');
  assert.equal(R.formatSize(1.5 * MB), '1.5 MB');
  assert.equal(R.formatSize(500 * 1024), '500 KB');
});

test('regioni live sempre nell\'albero di accessibilità, anche vuote (4.1.3)', () => {
  // Una regione role="status" che compare già piena spesso non viene letta: vuota resta, con margine zero
  const css = fs.readFileSync(path.join(__dirname, '../../assets/css/forms.css'), 'utf8');
  const hidden = (css.match(/[^{}]*\{[^}]*display:\s*none[^}]*\}/g) || []).filter((rule) => /wmwp-form-(status|alert)/.test(rule));
  assert.deepEqual(hidden, []);
  assert.match(css, /\.wmwp-form-alert:empty,\s*\.wmwp-form-status:empty\s*\{\s*margin:\s*0;\s*\}/);
});

test('errore tolto: aria-invalid torna "false", non sparisce (VoiceOver legge «dati non validi» senza)', () => {
  const attrs = {};
  const control = {
    getAttribute: (name) => (name in attrs ? attrs[name] : null),
    setAttribute: (name, value) => { attrs[name] = String(value); },
    removeAttribute: (name) => { delete attrs[name]; }
  };
  const field = { control, error: { id: 'e1', textContent: '', hidden: true } };
  R.showError(field, 'Questo campo è obbligatorio.');
  assert.equal(attrs['aria-invalid'], 'true');
  assert.equal(attrs['aria-describedby'], 'e1');
  R.clearError(field);
  assert.equal(attrs['aria-invalid'], 'false');
  assert.equal(control.getAttribute('aria-describedby'), null);
  assert.equal(field.error.hidden, true);
});

test('campo corretto: l\'errore sparisce appena il valore è giusto, non prima', () => {
  const attrs = {};
  const control = {
    value: '',
    getAttribute: (name) => (name in attrs ? attrs[name] : null),
    setAttribute: (name, value) => { attrs[name] = value; },
    removeAttribute: (name) => { delete attrs[name]; },
  };
  const field = { type: 'email', required: true, control, error: { id: 'x.error', textContent: '', hidden: true } };
  R.recheck(field);
  assert.equal(field.error.hidden, true, 'senza errore non succede niente');
  assert.equal('aria-invalid' in attrs, false);
  R.showError(field, 'Questo campo è obbligatorio.');
  control.value = 'non-è-una-email';
  R.recheck(field);
  assert.equal(field.error.hidden, false, 'valore ancora sbagliato: l\'errore resta');
  assert.equal(attrs['aria-invalid'], 'true');
  control.value = 'a@example.test';
  R.recheck(field);
  assert.equal(field.error.hidden, true);
  assert.equal(attrs['aria-invalid'], 'false');

  const box = { type: 'checkbox', required: true, control: Object.assign(Object.create(control), { checked: false }), error: { id: 'y.error', textContent: '', hidden: true } };
  R.showError(box, 'Questo campo è obbligatorio.');
  box.control.checked = true;
  R.recheck(box);
  assert.equal(box.error.hidden, true, 'casella spuntata: errore tolto');
});
