(() => {
  const route = location.pathname.match(/^\/admin\/coupon\/(?:add|(\d+)\/edit)\/?$/);
  function mountEditor(rules) {
    const template = document.getElementById('coupon-editor-template');
    const start = document.getElementById('start_date');
    const end = document.getElementById('expire_date');
    const host = start && (start.form || start.closest('.card'));
    if (!template || !host || !end || !host.contains(end)) return;
    const required = ['code', 'credit', 'type'];
    if (required.some(id => !host.querySelector('#' + id))) return;
    const save = document.querySelector('button[onclick="saveCoupon()"]')
      || host.querySelector('button[type="submit"], input[type="submit"]');
    if (!save) return;

    const editor = template.content.firstElementChild.cloneNode(true);
    const stock = document.createElement('div');
    stock.dataset.couponStock = '';

    for (const cell of editor.querySelectorAll('[data-control]')) {
      const field = host.querySelector('#' + cell.dataset.control);
      if (!field) {
        cell.hidden = true;
        continue;
      }
      const label = cell.querySelector('label');
      const oldLabel = field.labels?.[0] || field.closest('.row')?.querySelector('label');
      label.htmlFor = field.tomselect?.control_input?.id || field.id;
      if (!label.textContent.trim()) label.textContent = oldLabel?.textContent.trim() || field.placeholder;
      const group = field.id === 'code' && field.closest('.input-group');
      const mount = cell.querySelector('[data-control-mount]');
      mount.append(group || field);
      if (field.tomselect?.wrapper) mount.append(field.tomselect.wrapper);
    }

    const cycles = editor.querySelector('[data-cycles]');
    for (const id of ['onetime', 'month', 'quater', 'semiannual', 'annual', 'custom']) {
      const field = host.querySelector('#' + id);
      if (!field) continue;
      const oldLabel = field.labels?.[0] || field.parentElement.querySelector('label');
      const label = document.createElement('label');
      label.append(field, document.createTextNode(oldLabel?.textContent.trim() || id));
      cycles.append(label);
    }
    const editorActions = editor.querySelector('[data-native-actions]');
    if (host.contains(save)) {
      const cancel = host.querySelector('a[href="/admin/coupons"]');
      if (cancel) editorActions.append(cancel);
      editorActions.append(save);
    } else {
      editorActions.remove();
    }

    if (route[1]) {
      editor.querySelector('h2').textContent = editor.dataset.edit;
      editor.querySelector('[data-campaign-link]').href = '/admin/coupons?campaign_coupon=' + route[1] + '#couponCampaignPanel';
      if (rules) editor.querySelector('#coupon-eligibility-heading').parentElement.append(rules);
    }

    const type = editor.querySelector('#type');
    const creditLabel = editor.querySelector('[data-credit-label]');
    function labelCredit() {
      const selected = type.selectedOptions[0];
      const isPercent = ['2', 'percentage_amount'].includes(selected?.value)
        || selected?.textContent.trim() === editor.dataset.percent;
      creditLabel.textContent = isPercent ? creditLabel.dataset.percent : creditLabel.dataset.credit;
    }
    type.addEventListener('change', labelCredit);
    labelCredit();
    setupDates(editor, start, end, save);
    setupReferral(editor, start, end, save);

    stock.append(...host.childNodes);
    host.append(stock, editor);
    host.classList.add('coupon-editor-host');
  }

  async function setupReferral(editor, start, end, save) {
    const rate = editor.querySelector('[data-invite-rate]');
    const notify = editor.querySelector('[data-invite-notify]');
    const title = editor.querySelector('[data-invite-title]');
    const theme = editor.querySelector('[data-invite-theme]');
    const audience = editor.querySelector('[data-invite-audience]');
    const status = editor.querySelector('[data-invite-status]');
    const endpoint = '/xmplus-patch.php?do=couponcampaign.';
    const id = Number(route[1] || 0);
    const titles = {
      classic: 'پیشنهاد ویژه دیجیتسل',
      yalda: 'جشن شب یلدا',
      nowruz: 'جشن نوروز',
      christmas: 'جشن کریسمس',
      black_friday: 'جمعه سیاه',
      mother: 'روز مادر مبارک',
      father: 'روز پدر مبارک',
      girl: 'روز دختر مبارک',
      boy: 'روز پسر مبارک',
      spring: 'پیشنهاد بهاری',
      summer: 'پیشنهاد تابستانی',
      autumn: 'پیشنهاد پاییزی',
      winter: 'پیشنهاد زمستانی',
      attar: 'یادروز عطار نیشابوری',
      saadi: 'یادروز سعدی',
      ferdowsi: 'یادروز فردوسی',
      khayyam: 'یادروز عمر خیام',
      avicenna: 'روز پزشک',
      razi: 'روز داروساز',
      rumi: 'یادروز مولانا',
      hafez: 'روز حافظ',
      cyrus: 'روز کوروش بزرگ',
      spring_rain: 'باران بهاری',
      autumn_rain: 'باران پاییزی',
      winter_rain: 'باران زمستانی',
      walking: 'روز خوش پیاده‌روی',
      winter_snow: 'اولین برف زمستانی',
      rainbow: 'رنگین‌کمان بعد از باران',
    };
    function occasionTheme() {
      try {
        const parts = new Intl.DateTimeFormat('en-US-u-ca-persian', {timeZone:'Asia/Tehran', month:'numeric', day:'numeric'}).formatToParts(new Date());
        const month = Number(parts.find(part => part.type === 'month')?.value);
        const day = Number(parts.find(part => part.type === 'day')?.value);
        if (month === 9 && day >= 29) return 'yalda';
        if (month === 1 && day <= 5) return 'nowruz';
        if (month === 10 && day >= 3 && day <= 5) return 'christmas';
      } catch {}
      return 'classic';
    }
    const list = async () => {
      const data = await fetch(endpoint+'list', {cache:'no-store'}).then(r=>r.json());
      if (!data.ok || !data.token || !data.entries || !Array.isArray(data.coupons)) throw Error();
      return data;
    };
    const find = (data,key) => Object.entries(data.entries).find(([,e])=>Number(e.coupon_id)===key);
    let initial;
    try { initial = await list(); }
    catch {
      status.textContent='تنظیمات پورسانت دریافت نشد. صفحه را تازه کنید.';
      return;
    }
    const [key='',old={}] = find(initial,id) || [];
    rate.value = old.referral || 0;
    notify.checked = Boolean(old.notify);
    const initialTheme = key ? (old.theme || 'classic') : occasionTheme();
    theme.value = [...theme.options].some(option => option.value === initialTheme) ? initialTheme : 'classic';
    title.value = key ? (old.title || '') : (titles[theme.value] || titles.classic);
    audience.value = key && ['all','new','old'].includes(old.audience) ? old.audience : 'all';
    rate.disabled = notify.disabled = title.disabled = theme.disabled = audience.disabled = false;
    let touched = false;
    function suggestTitle() {
      const current = title.value.trim();
      const defaults = ['', 'دعوت دوستان دیجیتسل', ...Object.values(titles)];
      if (defaults.includes(current)) title.value = titles[theme.value] || titles.classic;
    }
    function summary() {
      status.textContent = rate.valueAsNumber > 0
        ? 'پورسانت کل دعوت‌کننده '+rate.value+'٪ از مبلغ پرداختی بدون کارمزد درگاه است. با ذخیره کد، کمپین در بازه بالا فعال می‌شود.'
        : 'پورسانت عادی اعمال می‌شود.';
      if (key && !old.enabled && Number(rate.value)===Number(old.referral||0))
        status.textContent = 'این کمپین متوقف است. برای فعال‌سازی به بخش کمپین‌ها بروید.';
    }
    rate.addEventListener('input', () => { touched = true; summary(); });
    notify.addEventListener('change', () => { touched = true; });
    title.addEventListener('input', () => { touched = true; });
    theme.addEventListener('change', () => { touched = true; suggestTitle(); });
    audience.addEventListener('change', () => { touched = true; });
    summary();
    let pending;
    save.addEventListener('click', event => {
      pending = null;
      if (!touched) return;
      const n = rate.valueAsNumber;
      const campaignTitle = title.value.trim();
      if (!campaignTitle || campaignTitle.length > 100) {
        event.preventDefault();
        event.stopImmediatePropagation();
        status.textContent='عنوان کمپین را وارد کنید (حداکثر ۱۰۰ نویسه).';
        title.focus();
        return;
      }
      const percentage = ['2','percentage_amount','percentage','percent'].includes(editor.querySelector('#type').value)
        || editor.querySelector('#type').selectedOptions[0]?.textContent.trim()===editor.dataset.percent;
      if (!rate.checkValidity() || !Number.isFinite(n) || (n>0 && (!percentage || !start.value || !end.value || end.value<=start.value))) {
        event.preventDefault();
        event.stopImmediatePropagation();
        status.textContent='درصد بین صفر و صد، نوع تخفیف درصدی و زمان شروع و پایان معتبر را بررسی کنید.';
        rate.focus();
        return;
      }
      pending = {n,code:editor.querySelector('#code').value.trim(),notify:notify.checked,title:campaignTitle,theme:theme.value,audience:audience.value};
      const attempt = pending;
      setTimeout(()=>{
        if (pending!==attempt) return;
        pending=null;
        status.textContent='ارسال تغییر پورسانت تأیید نشد. تنظیمات کمپین را بررسی کنید.';
      },5000);
    },true);

    // The native save redirects on success. Finish the campaign write before that redirect.
    if (!window.jQuery?.ajaxPrefilter) {
      rate.disabled=notify.disabled=true;
      status.textContent='برای تنظیم پورسانت از بخش کمپین‌ها استفاده کنید.';
      return;
    }
    window.jQuery.ajaxPrefilter(options => {
      if (!pending || !/^(POST|PUT|PATCH)$/i.test(options.type) || typeof options.success!=='function') return;
      const target=new URL(options.url,location.href);
      if (target.origin!==location.origin || !target.pathname.includes('coupon')) return;
      const change=pending;
      pending=null;
      const nativeSuccess=options.success;
      options.success=async function(result,...rest) {
        if (!(Number(result?.ret)>0 || result?.success===true || result?.ok===true)) return nativeSuccess.call(this,result,...rest);
        try {
          const latest=await list();
          const matches=latest.coupons.filter(c=>id ? Number(c.id)===id :
            c.code===change.code && !initial.coupons.some(b=>b.id===c.id));
          if (matches.length!==1) throw Error();
          const coupon=matches[0];
          const [currentKey='',current={}] = find(latest,Number(coupon.id)) || [];
          if (currentKey!==key || Number(current.referral||0)!==Number(old.referral||0)) throw Error();
          const percentage=['2','percentage_amount','percentage','percent'].includes(editor.querySelector('#type').value)
            || editor.querySelector('#type').selectedOptions[0]?.textContent.trim()===editor.dataset.percent;
          const scheduleOk=Boolean(start.value && end.value && end.value>start.value);
          const enable=(change.n>0 && change.n!==Number(old.referral||0)) || (key ? Boolean(current.enabled) : true);
          const body=new URLSearchParams({
            token:latest.token, id:key, coupon_id:coupon.id, editor:'1', referral:String(change.n),
            title:change.title, theme:change.theme, audience:change.audience,
            enabled:enable && scheduleOk && percentage ? '1':'0', notify:change.notify?'1':'0'
          });
          const saved=await fetch(endpoint+'save',{method:'POST',body,keepalive:true}).then(r=>r.json());
          if (!saved.ok || Number(saved.entries?.[saved.id]?.referral)!==change.n) throw Error();
        } catch {
          window.alert('کد ذخیره شد اما ذخیره پورسانت تأیید نشد. مقدار را در بخش کمپین‌های کد تخفیف بررسی کنید.');
        }
        return nativeSuccess.call(this,result,...rest);
      };
    });
  }

  function setupRules(fieldset) {
    const couponId = fieldset.dataset.couponRules;
    const fresh = fieldset.querySelector('[data-rule-fresh]');
    const ip = fieldset.querySelector('[data-rule-ip]');
    const status = fieldset.querySelector('[data-rule-status]');
    const endpoint = '/xmplus-patch.php?do=couponrules.';
    let token = '';

    fetch(endpoint + 'get&coupon_id=' + couponId)
      .then(response => response.json())
      .then(data => {
        if (!data.ok || !data.rule) throw new Error();
        token = data.token;
        fresh.checked = data.rule.fresh;
        ip.checked = data.rule.unique_ip;
        fieldset.disabled = false;
      })
      .catch(() => { status.textContent = status.dataset.error; });

    fieldset.querySelector('[data-rule-save]').addEventListener('click', async () => {
      const body = new URLSearchParams({
        token, coupon_id: couponId, fresh: fresh.checked ? '1' : '0', unique_ip: ip.checked ? '1' : '0',
      });
      fieldset.disabled = true;
      status.textContent = '';
      try {
        const data = await fetch(endpoint + 'save', {method: 'POST', body}).then(response => response.json());
        if (data.reason === 'schedule') status.textContent = status.dataset.schedule;
        else if (data.ok && data.rule) status.textContent = status.dataset.saved;
        else throw new Error();
      } catch (error) {
        status.textContent = status.dataset.error;
      } finally {
        fieldset.disabled = false;
      }
    });
  }

  function setupDates(editor, start, end, save) {
    const startPicker = editor.querySelector('[data-start-calendar]');
    const endPicker = editor.querySelector('[data-end-calendar]');
    const days = editor.querySelector('[data-days]');
    const error = editor.querySelector('[data-date-error]');
    let changed = false;
    for (const [field, picker] of [[start, startPicker], [end, endPicker]]) {
      picker.value = field.value.trim().replace(' ', 'T');
      if (picker.type !== 'datetime-local' || (field.value && !picker.value)) {
        picker.type = 'text';
        picker.value = field.value;
      }
      DigitsellDate.bind(picker);
    }
    function writeValue(picker, field) {
      changed = true;
      error.hidden = true;
      let value = picker.value.trim().replace('T', ' ').replace(/\.\d+$/, '');
      if (value.length === 16) value += ':00';
      field.value = value;
      field.dispatchEvent(new Event('input', {bubbles: true}));
      field.dispatchEvent(new Event('change', {bubbles: true}));
    }
    function civilTime(picker) {
      return Date.parse(picker.value.trim().replace(' ', 'T') + 'Z');
    }

    function writeCalendar(picker, value) {
      picker.value = picker.type === 'datetime-local' ? value : value.replace('T', ' ');
      DigitsellDate.bind(picker).refresh();
    }

    function calculateEnd() {
      const count = days.valueAsNumber;
      if (!Number.isInteger(count) || count < 1) return;
      if (!startPicker.value) {
        writeCalendar(startPicker, DigitsellDate.local());
        writeValue(startPicker, start);
      }
      const day = civilTime(startPicker);
      if (!Number.isFinite(day)) return;
      const result = new Date(day + count * 86400000);
      if (!Number.isFinite(result.getTime()) || result.getUTCFullYear() > 9999) return;
      const to = result.toISOString().slice(0, 19);
      writeCalendar(endPicker, to);
      writeValue(endPicker, end);
    }
    startPicker.addEventListener('change', () => {
      writeValue(startPicker, start);
      calculateEnd();
    });
    endPicker.addEventListener('change', () => {
      days.value = '';
      writeValue(endPicker, end);
    });
    days.addEventListener('input', calculateEnd);
    save.addEventListener('click', event => {
      if (!DigitsellDate.bind(startPicker).valid() || !DigitsellDate.bind(endPicker).valid()) {
        event.preventDefault();
        event.stopImmediatePropagation();
        return;
      }
      if (!changed || civilTime(endPicker) > civilTime(startPicker)) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      error.textContent = error.dataset.message;
      error.hidden = false;
      DigitsellDate.bind(endPicker).input.focus();
    }, true);
  }

  function mountPage() {
    const rules = document.querySelector('[data-coupon-rules]');
    if (rules) {
      const card = document.getElementById('start_date')?.closest('.card');
      if (card) card.before(rules);
      setupRules(rules);
    }
    if (route) mountEditor(rules);
  }

  if (document.readyState === 'complete') mountPage();
  else window.addEventListener('load', mountPage, {once: true});
})();
