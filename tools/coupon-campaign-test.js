'use strict';
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '..', 'patch/public/assets/js/coupon-campaign.js'), 'utf8');

class Element {
  constructor(tag) {
    this.tagName = tag;
    this.children = [];
    this.parent = null;
    this.dataset = {};
    this.hidden = false;
    this.textContent = '';
    this.className = '';
    this.listeners = {};
    this.open = false;
    this.content = null;
  }
  get firstElementChild() {
    return this.children[0] || null;
  }
  append(...nodes) {
    for (const node of nodes) {
      node.parent = this;
      this.children.push(node);
    }
  }
  before(node) {
    const index = this.parent.children.indexOf(this);
    node.parent = this.parent;
    this.parent.children.splice(index, 0, node);
  }
  replaceChildren(...nodes) {
    this.children = [];
    this.append(...nodes);
  }
  cloneNode(deep) {
    const copy = new Element(this.tagName);
    copy.dataset = {...this.dataset};
    copy.hidden = this.hidden;
    copy.textContent = this.textContent;
    copy.className = this.className;
    if (deep) {
      copy.content = this.content ? this.content.cloneNode(true) : null;
      for (const child of this.children) copy.append(child.cloneNode(true));
    }
    return copy;
  }
  addEventListener(type, handler) {
    (this.listeners[type] = this.listeners[type] || []).push(handler);
  }
  showModal() { this.open = true; }
  close() { this.open = false; }
  setAttribute(name, value) { this[name] = value; }
  descendants() {
    const result = [];
    for (const child of this.children) {
      result.push(child, ...child.descendants());
    }
    return result;
  }
  querySelector(selector) {
    return this.descendants().find(node => matches(node, selector)) || null;
  }
}

function matches(element, selector) {
  selector = selector.trim();
  if (selector.startsWith('.')) {
    return element.className.split(/\s+/).includes(selector.slice(1));
  }
  if (selector.startsWith('[')) {
    const match = selector.match(/^\[([^=\]]+)(?:="([^"]*)")?\]$/);
    if (!match) return false;
    if (!match[1].startsWith('data-')) return false;
    const key = match[1].slice(5).replace(/-([a-z])/g, (_, letter) => letter.toUpperCase());
    return match[2] === undefined ? key in element.dataset : element.dataset[key] === match[2];
  }
  return element.tagName.toLowerCase() === selector.toLowerCase();
}

function buildPage(locale) {
  const root = new Element('div');
  root.dataset = {
    locale,
    applied: 'انتخاب شد',
    use: 'خرید با کد تخفیف',
    headline: locale === 'fa_IR' ? '{percent} تخفیف ویژه' : '{percent} OFF',
    urgent: locale === 'fa_IR' ? 'فرصت محدود' : 'Limited time',
    referral: locale === 'fa_IR'
      ? 'دعوت دوستان • {rate} پورسانت ویژه اولین پرداخت با کد در مهلت طرح، بدون کارمزد'
      : 'Invite friends • {rate} commission on the first payment with the code during the offer, no gateway fee',
  };
  root.hidden = true;

  const corner = new Element('button');
  corner.className = 'offer-corner';
  const cornerIcon = new Element('span'); cornerIcon.className = 'offer-icon';
  const copy = new Element('span'); copy.className = 'offer-corner-copy';
  const title = new Element('strong');
  const small = new Element('small');
  const urgent = new Element('span'); urgent.className = 'offer-urgent';
  const selected = new Element('span'); selected.dataset.offerSelected = ''; selected.hidden = true;
  const cornerClock = new Element('bdi'); cornerClock.dataset.offerClock = '';
  small.append(urgent, selected, cornerClock);
  copy.append(title, small);
  const count = new Element('span'); count.className = 'offer-count'; count.hidden = true;
  corner.append(cornerIcon, copy, count);

  const dialog = new Element('dialog');
  const header = new Element('header');
  const close = new Element('button'); close.className = 'offer-close';
  header.append(close);
  const list = new Element('div'); list.className = 'offer-list';
  dialog.append(header, list);

  const template = new Element('template');
  const fragment = new Element('#fragment');
  const ticket = new Element('article'); ticket.className = 'offer-ticket';
  const art = new Element('div'); art.className = 'offer-ticket-art';
  const icon = new Element('span'); icon.className = 'offer-icon';
  const artText = new Element('div');
  const ticketTitle = new Element('h3');
  const subtitle = new Element('p'); subtitle.className = 'offer-subtitle'; subtitle.hidden = true;
  artText.append(ticketTitle, subtitle);
  art.append(icon, artText);
  const actions = new Element('div'); actions.className = 'offer-ticket-actions';
  const time = new Element('span'); time.className = 'offer-time';
  const ticketClock = new Element('bdi'); ticketClock.dataset.offerClock = '';
  time.append(ticketClock);
  const use = new Element('button'); use.className = 'offer-use';
  actions.append(time, use);
  ticket.append(art, actions);
  fragment.append(ticket);
  template.content = fragment;

  root.append(corner, dialog, template);
  return {root, corner, title, urgent, selected, cornerClock, count, dialog, close, list, use};
}

async function run(offers, locale = 'fa_IR') {
  const page = buildPage(locale);
  const storage = () => {
    const items = new Map();
    return {
      getItem: key => items.has(key) ? items.get(key) : null,
      setItem: (key, value) => items.set(key, String(value)),
    };
  };
  const window = {
    sessionStorage: storage(),
    localStorage: storage(),
    setCheckoutOffer() {},
  };
  const location = {pathname: '/portal/dashboard', href: 'https://p.example/portal/dashboard', assign() {}};
  const document = {
    hidden: false,
    documentElement: {lang: locale.replace('_', '-')},
    getElementById: id => id === 'coupon-offers' ? page.root : null,
    querySelector: () => null,
    querySelectorAll: () => [],
    createElement: tag => new Element(tag),
    addEventListener() {},
  };
  const sandbox = {
    window, document, location,
    history: {state: null, replaceState() {}},
    fetch: async () => ({
      status: 200,
      json: async () => ({ok: true, user: 9, now: 1000, next: null, offers}),
    }),
    setInterval: () => 0,
    setTimeout: () => 0,
    clearTimeout: () => {},
    AbortController, Intl, URL, Date, Number, Math, JSON, String, Error,
    console,
  };
  vm.runInNewContext(source, sandbox, {filename: 'coupon-campaign.js'});
  for (let i = 0; i < 4; i += 1) {
    await new Promise(resolve => setImmediate(resolve));
  }
  return page;
}

(async () => {
  const offer = {
    id: 'a'.repeat(24),
    title: 'دعوت دوستان دیجیتسل',
    theme: 'classic',
    eligible: true,
    referral: 30,
    code: 'DIGI60',
    start: 500,
    end: 4000,
    percent: 60,
  };
  const fa = await run([offer], 'fa_IR');
  assert.equal(fa.root.hidden, false);
  assert.ok(fa.corner.querySelector('.offer-icon').innerHTML.includes('<svg viewBox="0 0 24 24"'));
  assert.equal(fa.title.textContent, '۶۰٪ تخفیف ویژه');
  assert.equal(fa.urgent.textContent, 'فرصت محدود');
  assert.match(fa.cornerClock.textContent, /^[۰-۹]+:[۰-۹]{2}:[۰-۹]{2}$/);
  const ticket = fa.list.children[0];
  assert.equal(ticket.querySelector('h3').textContent, '۶۰٪ تخفیف ویژه');
  const subtitle = ticket.querySelector('.offer-subtitle');
  assert.equal(subtitle.textContent, 'دعوت دوستان دیجیتسل');
  assert.equal(subtitle.hidden, false);
  const referral = ticket.querySelector('.btn');
  assert.equal(referral.tagName, 'a');
  assert.ok(referral.textContent.includes('۳۰٪'));
  assert.ok(!referral.textContent.includes('{rate}'));
  assert.equal(ticket.querySelector('.offer-use').textContent, 'خرید با کد تخفیف');

  const plain = await run([{
    id: 'b'.repeat(24),
    title: 'Weekend deal',
    theme: 'classic',
    eligible: true,
    referral: 12.5,
    code: 'WKND',
    start: 500,
    end: 4000,
    percent: null,
  }], 'en_US');
  assert.equal(plain.title.textContent, 'Weekend deal');
  assert.equal(plain.urgent.textContent, 'Limited time');
  const plainTicket = plain.list.children[0];
  assert.equal(plainTicket.querySelector('h3').textContent, 'Weekend deal');
  assert.equal(plainTicket.querySelector('.offer-subtitle').hidden, true);
  assert.ok(plainTicket.querySelector('.btn').textContent.includes('12.5%'));

  console.log('PASS campaign headline, urgency, localized referral and title fallback');
})();
