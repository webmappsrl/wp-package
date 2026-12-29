// DOM finto per i test degli script che lavorano sulla pagina (oc:9190): elementi con attributi, classi, `hidden`,
// eventi che risalgono fino al documento e i selettori che usano gli script del plugin (`.classe`, `[attr]`,
// `[attr="valore"]`, anche insieme). Non è un browser: copre solo quello che serve ai test.
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

class FakeElement {
  constructor(attrs = {}, children = []) {
    this.attrs = {};
    Object.keys(attrs).forEach((name) => this.setAttribute(name, attrs[name]));
    this.children = [];
    this.parentNode = null;
    this.listeners = {};
    this.textContent = '';
    this.innerHTML = '';
    this.hidden = false;
    // Immagine già caricata senza errori, se il test non dice altro
    this.complete = true;
    this.naturalWidth = 1;
    this.currentSrc = '';
    children.forEach((child) => this.append(child));
  }

  append(child) {
    child.parentNode = this;
    this.children.push(child);
    return child;
  }

  getAttribute(name) {
    return Object.prototype.hasOwnProperty.call(this.attrs, name) ? this.attrs[name] : null;
  }

  setAttribute(name, value) {
    this.attrs[name] = String(value);
  }

  removeAttribute(name) {
    delete this.attrs[name];
  }

  hasAttribute(name) {
    return Object.prototype.hasOwnProperty.call(this.attrs, name);
  }

  get classList() {
    const list = () => (this.attrs.class || '').split(/\s+/).filter(Boolean);
    return {
      contains: (name) => list().includes(name),
      toggle: (name, force) => {
        const has = list().includes(name);
        const want = undefined === force ? !has : !!force;
        const next = list().filter((item) => item !== name);
        if (want) {
          next.push(name);
        }
        this.attrs.class = next.join(' ');
        return want;
      },
    };
  }

  // Proprietà che nel browser riflettono un attributo
  get src() { return this.getAttribute('src') || ''; }
  set src(value) { this.setAttribute('src', value); }
  get alt() { return this.getAttribute('alt') || ''; }
  set alt(value) { this.setAttribute('alt', value); }
  get href() { return this.getAttribute('href') || ''; }
  set href(value) { this.setAttribute('href', value); }

  matches(selector) {
    const parts = selector.match(/\.[\w-]+|\[[\w-]+(?:="[^"]*")?\]/g) || [];
    if (parts.join('') !== selector) {
      throw new Error('selettore non gestito dal DOM finto: ' + selector);
    }
    return parts.every((part) => {
      if ('.' === part[0]) {
        return this.classList.contains(part.slice(1));
      }
      const [, name, value] = part.match(/^\[([\w-]+)(?:="([^"]*)")?\]$/);
      return undefined === value ? this.hasAttribute(name) : this.getAttribute(name) === value;
    });
  }

  querySelectorAll(selector) {
    const found = [];
    const walk = (element) => element.children.forEach((child) => {
      if (child.matches(selector)) {
        found.push(child);
      }
      walk(child);
    });
    walk(this);
    return found;
  }

  querySelector(selector) {
    return this.querySelectorAll(selector)[0] || null;
  }

  closest(selector) {
    for (let element = this; element; element = element.parentNode) {
      if (element.matches && element.matches(selector)) {
        return element;
      }
    }
    return null;
  }

  addEventListener(type, listener) {
    (this.listeners[type] = this.listeners[type] || []).push(listener);
  }

  // L'evento risale fino al documento, come un clic vero
  dispatch(type, extra = {}) {
    const event = Object.assign({ type, target: this, defaultPrevented: false }, extra);
    event.preventDefault = () => { event.defaultPrevented = true; };
    for (let element = this; element; element = element.parentNode) {
      (element.listeners[type] || []).forEach((listener) => listener(event));
    }
    return event;
  }
}

class FakeDocument extends FakeElement {
  matches() {
    return false;
  }
}

const el = (attrs, children) => new FakeElement(attrs, children);

/** Esegue gli script del plugin (percorsi da `assets/js/`) sullo stesso documento e sulla stessa finestra. */
function runScripts(document, files) {
  const window = {};
  const context = vm.createContext({ document, window });
  files.forEach((file) => {
    const code = fs.readFileSync(path.join(__dirname, '../../assets/js', file), 'utf8');
    vm.runInContext(code, context, { filename: file });
  });
  return window;
}

module.exports = { FakeElement, FakeDocument, el, runScripts };
