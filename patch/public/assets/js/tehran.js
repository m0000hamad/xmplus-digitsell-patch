/* Tehran wall dates stay dates. Only absolute instants cross time zones. */
(function () {
  'use strict';
  const zone = 'Asia/Tehran';
  const fa = '۰۱۲۳۴۵۶۷۸۹';
  const digits = s => String(s).replace(/[0-9]/g, n => fa[n]);
  const ascii = s => String(s).replace(/[۰-۹]/g, n => fa.indexOf(n))
    .replace(/[٠-٩]/g, n => '٠١٢٣٤٥٦٧٨٩'.indexOf(n));
  const pad = n => String(n).padStart(2, '0');
  const months = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور',
    'مهر','آبان','آذر','دی','بهمن','اسفند'];
  const civil = new Intl.DateTimeFormat('en-GB-u-ca-gregory-nu-latn', {
    timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'
  });
  const jalali = new Intl.DateTimeFormat('en-GB-u-ca-persian-nu-latn', {
    timeZone: 'UTC', year: 'numeric', month: '2-digit', day: '2-digit'
  });
  function parts(format, t) {
    const result = {};
    for (const item of format.formatToParts(t)) result[item.type] = item.value;
    return result;
  }
  function local(ms = Date.now()) {
    const p = parts(civil, ms);
    return p.year + '-' + p.month + '-' + p.day + 'T' + p.hour + ':' + p.minute + ':' + p.second;
  }
  const dayMs = 86400000;
  function today(offset = 0, ms = Date.now()) {
    return new Date(Date.parse(local(ms).slice(0, 10) + 'T00:00:00Z') + offset * dayMs).toISOString().slice(0, 10);
  }
  const dayOf = ms => {
    const p = parts(jalali, ms);
    return [+p.year, +p.month, +p.day];
  };
  // Find the first day with the same calendar implementation used for rendering.
  function firstDay(y, m) {
    const anchor = Date.UTC(y + 621, 2, 22);
    const start = anchor - (dayOf(anchor)[2] - 1) * dayMs;
    return start + ((m - 1) * 30 + Math.min(6, m - 1)) * dayMs;
  }
  function parse(raw) {
    const s = ascii(raw).trim().replace(/[\u200e\u200f]/g, '');
    const match = /^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})(?:[ T]+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/.exec(s);
    if (!match) return null;
    const [,y,m,d,h,i,sec] = match.map(v => Number(v || 0));
    if (m < 1 || m > 12 || d < 1 || d > 31 || h > 23 || i > 59 || sec > 59) return null;
    let ms;
    if (y >= 1200 && y <= 1600) {
      ms = firstDay(y, m) + (d - 1) * dayMs;
      if (dayOf(ms).join() !== [y,m,d].join()) return null;
    } else {
      if (y < 1900) return null;
      ms = Date.UTC(y, m - 1, d);
      if (new Date(ms).getUTCDate() !== d) return null;
    }
    const time = match[4] ? pad(h) + ':' + pad(i) + (match[6] ? ':' + pad(sec) : '') : '';
    return {ms, iso: new Date(ms).toISOString().slice(0, 10), time};
  }
  function format(value, style = 'auto') {
    if (!value || value === '0') return '—';
    let raw = String(value).trim();
    if (typeof value === 'number' || /^\d{10}(?:\d{3})?$/.test(raw)) {
      const ms = Number(value) * (raw.length === 13 ? 1 : 1000);
      if (!Number.isFinite(ms) || ms <= 0 || ms > 8640000000000000) return '—';
      raw = local(ms);
    } else if (/^\d{4}-\d\d-\d\d[T ]\d\d:\d\d(?::\d\d(?:\.\d+)?)?(Z|[+-]\d\d:?\d\d)$/i.test(raw)) {
      const ms = Date.parse(raw.replace(' ', 'T'));
      if (!Number.isFinite(ms)) return '—';
      raw = local(ms);
    }
    if (/^0000-00-00\b/.test(raw)) return '—';
    const p = parse(raw);
    if (!p) return raw;
    const [y,m,d] = dayOf(p.ms);
    const day = pad(m) + '/' + pad(d);
    const clock = style === 'time' ? p.time.slice(0, 5) : p.time;
    if (style === 'time') return digits(clock);
    if (style === 'tick') return digits(day);
    if (style === 'field') return digits(y + '/' + day + (p.time ? ' ' + p.time : ''));
    if (style === 'short') return digits(y + '/' + day);
    const text = d + ' ' + months[m-1] + ' ' + y;
    return digits(text + (clock && style !== 'date' ? ' ساعت ' + clock : ''));
  }

  // Mirror a real form control. Native handlers, URLs and submitted values keep their ISO schema.
  const editors = new WeakMap();
  function bind(field) {
    if (!field || editors.has(field)) return editors.get(field);
    const kind = field.dataset.tehran;
    const clock = kind !== 'date';
    const seconds = kind === 'second';
    const root = document.createElement('span');
    root.className = 'ds-date';
    const input = document.createElement('input');
    input.type = 'text';
    input.dir = 'ltr';
    input.className = field.className;
    input.autocomplete = 'off';
    input.placeholder = digits('1405/09/19' + (clock ? (seconds ? ' 14:30:00' : ' 14:30') : ''));
    input.required = field.required;
    input.disabled = field.disabled;
    input.readOnly = field.readOnly;
    input.setAttribute('aria-label', (field.labels?.[0]?.textContent.trim() || 'تاریخ') + ' شمسی به وقت تهران');
    input.title = 'تاریخ شمسی به وقت تهران، مانند ' + input.placeholder;
    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.textContent = '📅';
    toggle.disabled = input.disabled || input.readOnly;
    toggle.setAttribute('aria-label', 'انتخاب تاریخ شمسی به وقت تهران');
    toggle.setAttribute('aria-expanded', 'false');
    const cal = document.createElement('span');
    cal.className = 'ds-calendar';
    cal.dir = 'rtl';
    cal.hidden = true;
    cal.setAttribute('role', 'group');
    cal.setAttribute('aria-label', 'تقویم شمسی');
    field.after(root);
    root.append(input, toggle, cal);
    if (field.id) {
      input.id = field.id + '-fa';
      for (const label of Array.from(field.labels || [])) {
        if (label.htmlFor === field.id) label.htmlFor = input.id;
      }
    }
    field.hidden = true;
    field.style.setProperty('display', 'none', 'important');
    field.required = false;
    const originalType = field.type;
    const sep = originalType === 'datetime-local' ? 'T' : ' ';
    const allowed = date => (!field.min || date >= field.min.slice(0, 10)) && (!field.max || date <= field.max.slice(0, 10));
    function refresh() {
      const v = field.value;
      input.value = !v || /^0000-00-00/.test(v) ? '' : format(v, 'field');
      input.setCustomValidity('');
    }
    function write(commit) {
      const s = input.value.trim();
      const p = parse(s);
      const valid = !s ? !input.required : p && allowed(p.iso) && (clock ? !!p.time : !p.time);
      input.setCustomValidity(valid ? '' : 'تاریخ شمسی معتبر وارد کنید، مانند ' + input.placeholder);
      if (!valid) return false;
      let time = p && p.time;
      if (seconds && time && time.length === 5) time += ':00';
      field.value = p ? p.iso + (clock ? sep + time : '') : '';
      if (commit) {
        refresh();
        field.dispatchEvent(new Event('change', {bubbles: true}));
      }
      return true;
    }
    function close() {
      cal.hidden = true;
      toggle.setAttribute('aria-expanded', 'false');
    }
    function show(y, m) {
      if (m < 1) { y--; m = 12; }
      if (m > 12) { y++; m = 1; }
      if (y < 1200 || y > 1600) return;
      // Retain focus when the navigation buttons are replaced.
      const navigating = cal.contains(document.activeElement);
      cal.replaceChildren();
      function append(tag, text, action) {
        const el = document.createElement(tag);
        el.textContent = text;
        if (action) {
          el.type = 'button';
          el.addEventListener('click', action);
        }
        cal.append(el);
        return el;
      }
      append('button', '→', () => show(y, m-1)).setAttribute('aria-label', 'ماه قبل');
      append('strong', months[m-1] + ' ' + digits(y));
      append('button', '←', () => show(y, m+1)).setAttribute('aria-label', 'ماه بعد');
      for (const day of ['ش','ی','د','س','چ','پ','ج']) append('small', day);
      const first = firstDay(y,m);
      const next = m === 12 ? firstDay(y+1,1) : firstDay(y,m+1);
      for (let n = (new Date(first).getUTCDay()+1)%7; n > 0; n--) append('span','');
      const selected = parse(input.value);
      const now = today();
      for (let ms=first, d=1; ms<next; ms+=dayMs, d++) {
        const date = new Date(ms).toISOString().slice(0,10);
        const button = append('button', digits(d), () => {
          const time = selected?.time || (seconds ? '00:00:00' : '00:00');
          input.value = format(date + (clock ? ' ' + time : ''), 'field');
          write(true);
          close();
          input.focus();
        });
        button.disabled = !allowed(date);
        if (date === now) button.setAttribute('aria-current', 'date');
        if (date === selected?.iso) button.setAttribute('aria-pressed', 'true');
      }
      if (clock) append('small', 'ساعت را در کادر بالا به وقت تهران وارد کنید').style.gridColumn = '1/-1';
      cal.hidden = false;
      if (navigating) cal.querySelector('button').focus({preventScroll:true});
      toggle.setAttribute('aria-expanded', 'true');
    }
    toggle.addEventListener('click', () => {
      if (!cal.hidden) return close();
      const [y,m] = dayOf((parse(input.value) || parse(today())).ms);
      show(y,m);
      if (!cal.hidden) cal.querySelector('button').focus({preventScroll:true});
    });
    root.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
    root.addEventListener('focusout', () => setTimeout(() => {
      if (!root.contains(document.activeElement)) close();
    }, 0));
    input.addEventListener('input', () => write(false));
    input.addEventListener('change', () => write(true));
    field.addEventListener('change', refresh);
    const api = {input, refresh, valid() {
      if (!input.disabled && input.value) write(false);
      return input.reportValidity();
    }};
    editors.set(field, api);
    refresh();
    return api;
  }
  const api = {format, digits, parse, local, today, bind};
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  if (typeof document === 'undefined') return;
  window.DigitsellDate = api;

  // The native DataTables renderer is encoded. Localize only standalone dates
  // in rendered cells, preserving data-order, row data and interactive controls.
  const dates = 'td, time, [data-tehran-date]';
  function render(cell) {
    if (cell.closest('pre,code,[contenteditable],.ds-calendar,[data-raw],.ticket-message')) return;
    for (const node of cell.childNodes) {
      if (node.nodeType !== 3) continue;
      const raw = node.nodeValue.trim();
      if (!/^(?:19|20|21)\d{2}[-/]\d{1,2}[-/]\d{1,2}(?:[ T]\d{1,2}:\d{2}(?::\d{2})?(?:Z|[+-]\d{2}:?\d{2})?)?$/.test(raw)) continue;
      const converted = format(raw);
      if (converted !== raw) node.nodeValue = node.nodeValue.replace(raw, converted);
    }
  }
  function scan(el) {
    if (el.nodeType !== 1) return;
    if (el.matches(dates) || el.closest('td')) render(el);
    el.querySelectorAll(dates + ',td span,td small,td div,td b').forEach(render);
  }
  function start() {
    document.querySelectorAll('input[data-tehran]').forEach(bind);
    scan(document.body);
    new MutationObserver(records => {
      for (const record of records) {
        if (record.target.nodeType === 1 && record.target.closest(dates)) render(record.target);
        if (record.type === 'characterData' && record.target.parentElement?.closest(dates)) render(record.target.parentElement);
        for (const child of record.addedNodes) {
          if (child.nodeType === 1 && !child.closest('svg,.ds-calendar')) scan(child);
        }
      }
    }).observe(document.body, {childList:true, characterData:true, subtree:true});
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once:true});
  else start();
})();
