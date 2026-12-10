'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const d = require('../patch/public/assets/js/tehran.js');
for (const tz of ['UTC','Asia/Tehran','Pacific/Kiritimati','America/Los_Angeles']) {
  process.env.TZ = tz;
  const ms = Date.parse('2026-03-20T20:30:00Z');
  assert.equal(d.today(0,ms-1), '2026-03-20');
  assert.equal(d.today(0,ms), '2026-03-21');
  assert.equal(d.today(-1,ms), '2026-03-20');
  assert.equal(d.format(ms), '۱ فروردین ۱۴۰۵ ساعت ۰۰:۰۰:۰۰');
  assert.equal(d.format(ms/1000),d.format('2026-03-20T20:30:00Z'));
  assert.equal(d.format('2026-12-10 07:33:44'), '۱۹ آذر ۱۴۰۵ ساعت ۰۷:۳۳:۴۴');
  assert.equal(d.format('2026-12-10','tick'), '۰۹/۱۹');
  assert.equal(d.parse('۱۴۰۳/۱۲/۳۰').iso,'2025-03-20');
  assert.equal(d.parse('١٤٠٥/١/١ 00:01').iso,'2026-03-21');
  for (const s of ['۱۴۰۴/۱۲/۳۰','1405/07/31','1405/01/01 24:00','2026-02-29','2026-13-01']) {
    assert.equal(d.parse(s),null);
  }
}
for (let t=Date.UTC(2020,0,1); t<Date.UTC(2035,0,1); t+=86400000) {
  const value = new Date(t).toISOString().slice(0,10);
  assert.equal(d.parse(d.format(value,'short')).iso,value);
}
console.log('PASS Tehran times in four time zones and 15 years of daily round trips');

if (process.argv.includes('--dom')) {
  const {JSDOM} = require('jsdom');
  const dom = new JSDOM('<form><input type="date" data-tehran="date" name="from" required min="2026-03-21" max="2026-04-22"><input type="text" data-tehran="second" id="expire_in" value="2026-03-21 10:11:12"></form><table><tbody><tr><td>2026-12-10 07:33:44</td><td>id-2026-12-10</td></tr></tbody></table>',{runScripts:'outside-only'});
  const w=dom.window,doc=w.document;
  w.eval(fs.readFileSync(require.resolve('../patch/public/assets/js/tehran.js'),'utf8'));
  doc.dispatchEvent(new w.Event('DOMContentLoaded'));
  const field=doc.querySelector('[name=from]'), picker=w.DigitsellDate.bind(field);
  const enter=value=>{picker.input.value=value;picker.input.dispatchEvent(new w.Event('change'));};
  enter('۱۴۰۴/۱۲/۲۹');
  assert.equal(picker.valid(), false);
  enter('۱۴۰۵/۰۱/۰۱');
  assert.equal(picker.valid(), true);
  assert.equal(new w.FormData(doc.querySelector('form')).get('from'),'2026-03-21');
  doc.querySelector('.ds-date button').click();
  assert.equal(doc.querySelector('.ds-calendar strong').textContent,'فروردین ۱۴۰۵');
  doc.querySelector('.ds-calendar [aria-label="ماه بعد"]').click();
  assert.equal(doc.querySelector('.ds-calendar strong').textContent,'اردیبهشت ۱۴۰۵');
  const days=[...doc.querySelectorAll('.ds-calendar button:not([aria-label])')];
  assert.equal(days.length,31);
  assert.equal(days[2].disabled,true);
  days[1].click();
  assert.equal(field.value,'2026-04-22');
  assert.equal(doc.querySelector('#expire_in-fa').value,'۱۴۰۵/۰۱/۰۱ ۱۰:۱۱:۱۲');
  assert.equal(doc.querySelector('#expire_in').value,'2026-03-21 10:11:12');
  assert.equal(doc.querySelector('td').textContent,'۱۹ آذر ۱۴۰۵ ساعت ۰۷:۳۳:۴۴');
  assert.equal(doc.querySelector('td+td').textContent,'id-2026-12-10');
  doc.querySelector('td').textContent='2026-03-21 00:00:00';
  w.queueMicrotask(()=>{
    assert.equal(doc.querySelector('td').textContent,'۱ فروردین ۱۴۰۵ ساعت ۰۰:۰۰:۰۰');
    console.log('PASS editable controls, exact submission, date range validation, calendar navigation and dynamic tables');
    w.close();
  });
}
