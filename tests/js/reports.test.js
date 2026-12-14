// Test del form delle segnalazioni (oc:9135): node --test tests/js/*.test.js
// Controlli dei campi e dei file prima dell'invio, testi degli errori e degli esiti delle rotte wmwp/v1/reports*.
const test = require('node:test');
const assert = require('node:assert/strict');
const R = require('../../assets/js/reports.js');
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
  assert.deepEqual(R.resultMessage({ status: 'sent' }), { kind: 'status', text: 'Thank you, your report has been sent.' });
  const busy = R.resultMessage({ status: 'busy', retry_after: 37 });
  assert.equal(busy.kind, 'alert');
  assert.equal(busy.retryAfter, 37);
  assert.match(busy.text, /37/);
  assert.equal(R.resultMessage({ status: 'captcha' }).text, 'We could not verify your report. Please try again shortly.');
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
  const sending = 'Sending your report… Do not close or reload the page.';
  assert.deepEqual(R.resultMessage({ status: 'sending' }), { kind: 'status', text: sending });
  const source = fs.readFileSync(path.join(__dirname, '../../assets/js/reports.js'), 'utf8');
  assert.match(source, /status\.textContent = resultMessage\(\{ status: 'sending' \}\)\.text;/);
  assert.doesNotMatch(source, /__\('Sending your report…', 'wp-package'\)/);
  const dir = path.join(__dirname, '../../languages');
  const json = fs.readdirSync(dir).map((f) => f.endsWith('.json') && JSON.parse(fs.readFileSync(path.join(dir, f), 'utf8'))).find((j) => j && j.source === 'assets/js/reports.js');
  assert.deepEqual(json.locale_data.messages[sending], ['Invio in corso… Non chiudere e non aggiornare la pagina.']);
  assert.equal(json.locale_data.messages['Sending your report…'], undefined);
});

test('peso leggibile', () => {
  assert.equal(R.formatSize(10 * MB), '10 MB');
  assert.equal(R.formatSize(1.5 * MB), '1.5 MB');
  assert.equal(R.formatSize(500 * 1024), '500 KB');
});

test('regioni live sempre nell\'albero di accessibilità, anche vuote (4.1.3)', () => {
  // Una regione role="status" che compare già piena spesso non viene letta: vuota resta, con margine zero
  const css = fs.readFileSync(path.join(__dirname, '../../assets/css/reports.css'), 'utf8');
  const hidden = (css.match(/[^{}]*\{[^}]*display:\s*none[^}]*\}/g) || []).filter((rule) => /wmwp-report-(status|alert)/.test(rule));
  assert.deepEqual(hidden, []);
  assert.match(css, /\.wmwp-report-alert:empty,\s*\.wmwp-report-status:empty\s*\{\s*margin:\s*0;\s*\}/);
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
