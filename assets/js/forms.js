/*
 * Form dello shard (oc:9135, oc:9179), markup dello shortcode `[wmwp_form]` (includes/forms.php).
 *
 * All'invio: controlli dei campi e dei file nel browser, con l'errore accanto al campo; poi due passi verso il server
 * di WordPress: `wmwp/v1/forms/verify` con il biglietto di reCAPTCHA v3 (chiesto solo al clic, vale 2 minuti), che
 * risponde con un lasciapassare, e `wmwp/v1/forms` con dati, file e lasciapassare. Durante l'invio il pulsante non
 * manda una seconda richiesta e lo stato è annunciato; la conferma va in `role="status"` senza spostare il focus, gli
 * errori lasciano i dati e portano il focus al primo campo sbagliato o al messaggio.
 *
 * Nel browser è `window.wmWpForms`, in Node `require()` (tests/js/forms.test.js): le funzioni senza DOM sono
 * esportate per i test.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory(root);
  } else {
    root.wmWpForms = factory(root);
  }
})(typeof self !== 'undefined' ? self : this, function (root) {
  'use strict';

  // Lunghezze controllate dall'API (`ReportFormRules`)
  var MAX_LENGTH = { text: 255, textarea: 10000 };
  // Spazio lasciato ai campi di testo nel limite di invio del PHP di WordPress
  var POST_MARGIN = 64 * 1024;
  // Tempo massimo per avere il biglietto di reCAPTCHA
  var CAPTCHA_TIMEOUT = 15000;
  var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  var i18n = (root && root.wp && root.wp.i18n) || {};
  var __ = i18n.__ || function (text) { return text; };
  // wp.i18n c'è sempre nel browser (dipendenza dello script); il ripiego sostituisce %s, %d e %1$s in ordine
  var sprintf = i18n.sprintf || function (format) {
    var args = Array.prototype.slice.call(arguments, 1);
    var next = 0;
    return format.replace(/%(\d+\$)?[sd]/g, function (match, position) {
      return String(args[position ? parseInt(position, 10) - 1 : next++]);
    });
  };

  function lang() {
    return (typeof document !== 'undefined' && document.documentElement.lang) || 'en';
  }

  /** Peso leggibile: «10 MB», «1.5 MB», «500 KB» (decimali nella lingua della pagina). */
  function formatSize(bytes) {
    var mb = bytes / (1024 * 1024);
    if (mb >= 1) {
      return (Math.round(mb * 10) / 10).toLocaleString(lang()) + ' MB';
    }
    return Math.max(1, Math.round(bytes / 1024)).toLocaleString(lang()) + ' KB';
  }

  /** Codice dell'errore di un campo (`required`, `email`, `too_long`) o null. Un checkbox ha come valore la spunta. */
  function validateField(field, value) {
    if (field.type === 'checkbox') {
      return field.required && value !== true ? 'required' : null;
    }
    var text = typeof value === 'string' ? value : '';
    if (text.trim() === '') {
      return field.required ? 'required' : null;
    }
    if (field.type === 'email' && !EMAIL.test(text.trim())) {
      return 'email';
    }
    if (MAX_LENGTH[field.type] && text.length > MAX_LENGTH[field.type]) {
      return 'too_long';
    }
    return null;
  }

  function extension(name) {
    var dot = String(name).lastIndexOf('.');
    return dot > 0 ? String(name).slice(dot + 1).toLowerCase() : '';
  }

  /**
   * Codice dell'errore di un elenco di file (`too_many`, `too_big`, `type`, `total`) o null. `limits.extensions` null
   * ammette ogni formato; `maxPost` è il limite di invio del PHP di WordPress, per tutti i file insieme.
   */
  function validateFiles(files, limits, maxPost) {
    var list = Array.prototype.slice.call(files || []);
    if (list.length > limits.maxFiles) {
      return 'too_many';
    }
    var total = 0;
    for (var i = 0; i < list.length; i++) {
      if (limits.extensions && limits.extensions.indexOf(extension(list[i].name)) === -1) {
        return 'type';
      }
      if (list[i].size > limits.maxBytes) {
        return 'too_big';
      }
      total += list[i].size;
    }
    return maxPost > 0 && list.length && total + POST_MARGIN > maxPost ? 'total' : null;
  }

  /** Testo dell'errore di un campo, nella lingua della pagina. */
  function errorMessage(code, field) {
    switch (code) {
      case 'required':
        return __('This field is required.', 'wp-package');
      case 'email':
        return __('Enter a valid email address, for example name@example.com.', 'wp-package');
      case 'too_long':
        /* translators: %d: maximum number of characters */
        return sprintf(__('Use at most %d characters.', 'wp-package'), MAX_LENGTH[field.type] || MAX_LENGTH.text);
      case 'too_many':
        /* translators: %d: maximum number of files */
        return sprintf(__('You can attach at most %d files.', 'wp-package'), field.maxFiles);
      case 'too_big':
        /* translators: %s: maximum size of a file, for example "10 MB" */
        return sprintf(__('Each file can be at most %s.', 'wp-package'), formatSize(field.maxBytes));
      case 'type':
        /* translators: %s: allowed formats, for example "JPG, PNG" */
        return sprintf(__('Allowed formats: %s.', 'wp-package'), (field.extensions || []).join(', ').toUpperCase());
      case 'total':
        return __('The files together are too large to send: remove some or attach smaller ones.', 'wp-package');
      default:
        // Contenuto scelto dall'indirizzo e non più accettato, per esempio tolto dallo shard: qui non si può cambiare
        if (field && field.type === 'fixed') {
          return __('This item is no longer available.', 'wp-package');
        }
        // Un file rifiutato dallo shard ha passato i controlli del browser: resta il contenuto (3.3.3)
        if (field && field.type === 'file') {
          return __('A file was not accepted: check that every file is in one of the allowed formats and is not damaged.', 'wp-package');
        }
        return __('Please check this field.', 'wp-package');
    }
  }

  /**
   * Esito di una risposta delle rotte: `status` per la conferma, `alert` per gli errori, con i secondi di attesa.
   * `sentText` è la conferma del form, scritta dal server nel markup (`data-sent-text`).
   */
  function resultMessage(response, sentText) {
    var status = response && response.status;
    switch (status) {
      case 'sending':
        // Con i file l'invio può durare: chi scrive non deve chiudere né ricaricare la pagina (oc:9135)
        return { kind: 'status', text: __('Sending… Do not close or reload the page.', 'wp-package') };
      case 'sent':
        return { kind: 'status', text: sentText || __('Thank you, the form has been sent.', 'wp-package') };
      case 'busy':
        var wait = response.retry_after > 0 ? response.retry_after : 60;
        /* translators: %d: seconds to wait */
        return { kind: 'alert', text: sprintf(__('Too many submissions right now. Try again in %d seconds.', 'wp-package'), wait), retryAfter: wait };
      case 'captcha':
        return { kind: 'alert', text: __('We could not verify the submission. Please try again shortly.', 'wp-package') };
      case 'too_large':
        return { kind: 'alert', text: __('The files are too large to send: remove some or attach smaller ones.', 'wp-package') };
      case 'invalid':
        // Errori sui campi: il testo serve solo se nessun campo del form corrisponde (vedi finish)
        return { kind: 'fields', text: __('Some fields need to be corrected.', 'wp-package') };
      default:
        return { kind: 'alert', text: __('The form could not be sent. Please try again later.', 'wp-package') };
    }
  }

  /** Indirizzo della stessa pagina senza il contenuto già scelto: il form ha di nuovo l'elenco. */
  function listUrl(href, name) {
    var url = new URL(href);
    url.searchParams.delete(name);
    url.hash = '';
    return url.href;
  }

  // ---- Nel browser ----

  /**
   * Campi del form letti dal markup: tipo, nome dello schema, controllo, contenitore dell'errore, limiti dei file. Il
   * contenuto fisso ha un campo nascosto: con un errore il focus va sul messaggio.
   */
  function readFields(form) {
    return Array.prototype.map.call(form.querySelectorAll('.wmwp-form-field'), function (box) {
      var control = box.querySelector('input, select, textarea');
      var match = /wmwp-form-field--([a-z]+)/.exec(box.className);
      var type = match ? match[1] : '';
      var error = box.querySelector('.wmwp-form-error');
      var name = /^(?:data|files)\[([^\]]+)\]/.exec(control ? control.name : '');
      // Un voto è un gruppo di radio: errore e aria-invalid vanno sul gruppo, il focus sulla prima stella
      if (type === 'rating') {
        return {
          type: type,
          name: name ? name[1] : '',
          control: box,
          inputs: Array.prototype.slice.call(box.querySelectorAll('input')),
          clear: box.querySelector('.wmwp-form-rating-clear'),
          focusTarget: control,
          error: error,
          required: box.getAttribute('aria-required') === 'true'
        };
      }
      var field = {
        type: type,
        name: name ? name[1] : '',
        control: control,
        focusTarget: type === 'fixed' ? error : control,
        error: error,
        required: !!(control && control.required)
      };
      if (field.type === 'file' && control) {
        field.maxFiles = parseInt(control.getAttribute('data-max-files'), 10) || 1;
        field.maxBytes = parseInt(control.getAttribute('data-max-bytes'), 10) || Infinity;
        field.extensions = (control.getAttribute('data-extensions') || '').split(',').filter(Boolean);
      }
      return field;
    }).filter(function (field) { return field.control && field.error; });
  }

  /** Valore di un campo: la spunta di un checkbox, il voto scelto o '' per le stelle, il testo per gli altri. */
  function fieldValue(field) {
    if (field.type === 'checkbox') {
      return field.control.checked;
    }
    if (field.type === 'rating') {
      var chosen = field.inputs.filter(function (input) { return input.checked; })[0];
      return chosen ? chosen.value : '';
    }
    return field.control.value;
  }

  /** Accende le stelle fino al voto scelto e mostra «Remove rating» solo quando c'è un voto da togliere. */
  function updateRating(field) {
    var value = parseInt(fieldValue(field), 10) || 0;
    field.inputs.forEach(function (input) {
      input.nextElementSibling.classList.toggle('is-on', parseInt(input.value, 10) <= value);
    });
    if (field.clear) {
      field.clear.hidden = value === 0;
    }
  }

  /** Toglie il voto. Il pulsante sparisce, quindi il focus torna sulla prima stella (2.4.3). */
  function clearRating(field) {
    field.inputs.forEach(function (input) { input.checked = false; });
    updateRating(field);
    field.focusTarget.focus();
  }

  function describedBy(control, id, add) {
    var ids = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (one) { return one && one !== id; });
    if (add) {
      ids.push(id);
    }
    if (ids.length) {
      control.setAttribute('aria-describedby', ids.join(' '));
    } else {
      control.removeAttribute('aria-describedby');
    }
  }

  function showError(field, text) {
    field.error.textContent = text;
    field.error.hidden = false;
    field.control.setAttribute('aria-invalid', 'true');
    describedBy(field.control, field.error.id, true);
  }

  /**
   * Errore che arriva dallo shard. Sul contenuto fisso si aggiunge il link al form con l'elenco, in una nuova scheda:
   * quello che è già scritto resta in questa.
   */
  function showServerError(field) {
    showError(field, errorMessage('server', field));
    if (field.type === 'fixed') {
      var link = document.createElement('a');
      link.href = listUrl(root.location.href, field.name);
      link.target = '_blank';
      link.rel = 'noopener';
      link.textContent = __('Open the form with the full list (opens in a new tab)', 'wp-package');
      field.error.setAttribute('tabindex', '-1');
      field.error.appendChild(document.createTextNode(' '));
      field.error.appendChild(link);
    }
  }

  function clearError(field) {
    field.error.textContent = '';
    field.error.hidden = true;
    // "false" e non tolto: senza l'attributo Safari torna ad annunciare «dati non validi» su un campo obbligatorio vuoto
    field.control.setAttribute('aria-invalid', 'false');
    describedBy(field.control, field.error.id, false);
  }

  /**
   * Toglie l'errore di un campo appena il valore è giusto, senza aspettare un altro invio: altrimenti una casella spuntata
   * resterebbe «obbligatoria» e VoiceOver la leggerebbe «dati non validi». Un errore nuovo si mostra solo all'invio.
   */
  function recheck(field) {
    if (!field.error.hidden && !validateField(field, fieldValue(field))) {
      clearError(field);
    }
  }

  /** Controlli del browser: errori accanto ai campi, primo campo sbagliato o null. */
  function check(form, fields) {
    var first = null;
    var maxPost = parseInt(form.getAttribute('data-max-post'), 10) || 0;
    var maxTotal = parseInt(form.getAttribute('data-max-files'), 10) || Infinity;
    var allFiles = [];
    fields.forEach(function (field) {
      clearError(field);
      var code;
      if (field.type === 'file') {
        var files = Array.prototype.slice.call(field.control.files || []);
        code = field.required && !files.length ? 'required' : validateFiles(files, field, maxPost);
        allFiles = allFiles.concat(files);
      } else {
        code = validateField(field, fieldValue(field));
      }
      if (code) {
        showError(field, errorMessage(code, field));
        first = first || field.focusTarget;
      }
    });
    // Tutti i file del form insieme: numero dello shard e limite di invio del PHP di WordPress
    var total = validateFiles(allFiles, { maxFiles: maxTotal, maxBytes: Infinity, extensions: null }, maxPost);
    if (total && !first) {
      var target = fields.filter(function (field) { return field.type === 'file' && field.control.files && field.control.files.length; })[0];
      if (target) {
        showError(target, errorMessage(total, { maxFiles: maxTotal }));
        first = target.control;
      }
    }
    return first;
  }

  /**
   * Biglietto di reCAPTCHA v3, chiesto al clic; senza chiave del sito (locale) il server salta la verifica. Il primo
   * script di Google definisce subito `ready`, che accoda soltanto: se il secondo non arriva (rete, blocco dei
   * tracciatori) la callback non parte mai, quindi dopo `timeout` millisecondi si rinuncia.
   */
  function captchaToken(siteKey, action, grecaptcha, timeout) {
    if (!siteKey) {
      return Promise.resolve('local');
    }
    if (!grecaptcha || !grecaptcha.ready) {
      return Promise.reject(new Error('captcha'));
    }
    return new Promise(function (resolve, reject) {
      var fail = function () { reject(new Error('captcha')); };
      var timer = setTimeout(fail, timeout);
      grecaptcha.ready(function () {
        try {
          grecaptcha.execute(siteKey, { action: action }).then(function (token) {
            clearTimeout(timer);
            resolve(token);
          }, fail);
        } catch (error) {
          fail();
        }
      });
    });
  }

  /** JSON di una risposta; un 413 del server web, che risponde in HTML, diventa `too_large`. */
  function readReply(response) {
    return response.json().catch(function () {
      return { status: response.status === 413 ? 'too_large' : 'error' };
    });
  }

  function init(form) {
    var submit = form.querySelector('.wmwp-form-submit');
    var status = form.querySelector('.wmwp-form-status');
    var alertBox = form.querySelector('.wmwp-form-alert');
    if (!submit || !status || !alertBox || typeof root.fetch !== 'function') {
      return;
    }
    var fields = readFields(form);
    var sending = false;
    var waitTimer = null;
    alertBox.setAttribute('tabindex', '-1');
    // Senza JavaScript il pulsante resta disattivato: qui il form diventa usabile
    submit.disabled = false;

    function lock(on) {
      if (on) {
        submit.setAttribute('aria-disabled', 'true');
      } else {
        submit.removeAttribute('aria-disabled');
      }
    }

    var ratings = fields.filter(function (field) { return field.type === 'rating'; });
    ratings.forEach(function (field) {
      field.control.addEventListener('change', function () {
        clearError(field);
        updateRating(field);
      });
      if (field.clear) {
        field.clear.addEventListener('click', function () { clearRating(field); });
      }
      updateRating(field);
    });
    // Tornando indietro il browser può rimettere le scelte di prima dopo il caricamento: le stelle si riaccendono
    root.addEventListener('pageshow', function () { ratings.forEach(updateRating); });

    // Un file sbagliato si segnala appena scelto
    fields.forEach(function (field) {
      if (field.type === 'file') {
        field.control.addEventListener('change', function () {
          clearError(field);
          var code = validateFiles(field.control.files, field, parseInt(form.getAttribute('data-max-post'), 10) || 0);
          if (code) {
            showError(field, errorMessage(code, field));
          }
        });
      } else if (field.type !== 'rating' && field.type !== 'fixed') {
        ['input', 'change'].forEach(function (name) {
          field.control.addEventListener(name, function () { recheck(field); });
        });
      }
    });

    function finish(reply) {
      var result = resultMessage(reply, form.getAttribute('data-sent-text'));
      sending = false;
      status.textContent = '';
      if (result.kind === 'status') {
        lock(false);
        form.reset();
        fields.forEach(clearError);
        ratings.forEach(updateRating);
        status.textContent = result.text;
        return;
      }
      // Con errori sui campi niente role="alert": coprirebbe la lettura del campo che riceve il focus, con il suo errore
      // (VoiceOver legge solo l'avviso); come nel controllo del browser prima dell'invio
      if (result.kind === 'fields' && reply.errors) {
        var first = null;
        fields.forEach(function (field) {
          if (reply.errors[field.name]) {
            showServerError(field);
            first = first || field.focusTarget;
          }
        });
        if (first) {
          lock(false);
          first.focus();
          return;
        }
      }
      alertBox.textContent = result.text;
      if (result.retryAfter) {
        // Il pulsante si riattiva dopo i secondi chiesti dallo shard
        clearTimeout(waitTimer);
        waitTimer = setTimeout(function () { lock(false); waitTimer = null; }, result.retryAfter * 1000);
      } else {
        lock(false);
      }
      alertBox.focus();
    }

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (sending || waitTimer) {
        return;
      }
      alertBox.textContent = '';
      status.textContent = '';
      var wrong = check(form, fields);
      if (wrong) {
        wrong.focus();
        return;
      }
      sending = true;
      lock(true);
      status.textContent = resultMessage({ status: 'sending' }).text;
      var formId = form.getAttribute('data-form-id');
      captchaToken(form.getAttribute('data-site-key'), form.getAttribute('data-recaptcha-action'), root.grecaptcha, CAPTCHA_TIMEOUT)
        .then(function (token) {
          return root.fetch(form.getAttribute('data-verify-url'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ form_id: formId, token: token })
          }).then(readReply);
        }, function () {
          return { status: 'captcha' };
        })
        .then(function (verified) {
          if (!verified || !verified.ticket) {
            return verified;
          }
          var data = new FormData(form);
          data.append('form_id', formId);
          data.append('ticket', verified.ticket);
          return root.fetch(form.getAttribute('data-submit-url'), {
            method: 'POST',
            headers: { Accept: 'application/json' },
            body: data
          }).then(readReply);
        })
        .then(finish, function () {
          finish({ status: 'error' });
        });
    });
  }

  if (typeof document !== 'undefined') {
    var start = function () {
      Array.prototype.forEach.call(document.querySelectorAll('.wmwp-form-body'), init);
    };
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', start);
    } else {
      start();
    }
  }

  return {
    validateField: validateField,
    validateFiles: validateFiles,
    errorMessage: errorMessage,
    resultMessage: resultMessage,
    formatSize: formatSize,
    readFields: readFields,
    fieldValue: fieldValue,
    listUrl: listUrl,
    captchaToken: captchaToken,
    updateRating: updateRating,
    clearRating: clearRating,
    check: check,
    showError: showError,
    clearError: clearError,
    recheck: recheck
  };
});
