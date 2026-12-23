(() => {
  const root = document.getElementById('coupon-offers');
  if (!root || !location.pathname.startsWith('/portal/')) return;
  const corner = root.querySelector('.offer-corner');
  const cornerClock = corner.querySelector('[data-offer-clock]');
  const selectedLabel = corner.querySelector('[data-offer-selected]');
  const dialog = root.querySelector('dialog');
  const close = dialog.querySelector('.offer-close');
  const template = root.querySelector('template');
  const list = dialog.querySelector('.offer-list');
  const svg = inner => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + inner + '</svg>';
  const flower = '<circle cx="12" cy="12" r="2.2"/><path d="M12 9.8c-.9-2.2.3-4.8 2.7-4.8 0 2.4-1.1 4-2.7 4.8Zm0 4.4c.9 2.2-.3 4.8-2.7 4.8 0-2.4 1.1-4 2.7-4.8Zm2.2-2.2c2.2-.9 4.8.3 4.8 2.7-2.4 0-4-1.1-4.8-2.7Zm-4.4 0c-2.2.9-4.8-.3-4.8-2.7 2.4 0 4 1.1 4.8 2.7Z"/>';
  const snowflake = '<path d="M12 3v18M4.2 7.5l15.6 9M19.8 7.5l-15.6 9"/><path d="M9.5 4.5 12 6l2.5-1.5M9.5 19.5 12 18l2.5 1.5"/>';
  const rain = '<path d="M7 15a4 4 0 0 1 .5-8 5.5 5.5 0 0 1 10.5 1.5A3.5 3.5 0 0 1 17 15H7Z"/><path d="m8 18-1 3M12 18l-1 3M16 18l-1 3"/>';
  const book = '<path d="M4 5h7a2 2 0 0 1 2 2v12a2 2 0 0 0-2-2H4V5Zm16 0h-7a2 2 0 0 0-2 2v12a2 2 0 0 1 2-2h7V5Z"/>';
  const icons = {
    classic: svg('<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8Z"/><circle cx="7.5" cy="7.5" r="1.2" fill="currentColor" stroke="none"/><path d="m9.5 15.5 5-7"/><circle cx="10.2" cy="10.2" r="1" fill="currentColor" stroke="none"/><circle cx="13.8" cy="13.8" r="1" fill="currentColor" stroke="none"/>'),
    black_friday: svg('<path d="M5.5 8h13l1.1 12H4.4L5.5 8Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/><path d="M12 11.4 12.8 13l1.8.2-1.3 1.2.4 1.8-1.7-.9-1.7.9.4-1.8-1.3-1.2 1.8-.2.8-1.6Z" fill="currentColor" stroke="none"/>'),
    nowruz: svg('<path d="M12 21v-8.5"/><path d="M12 13.5c.2-3.6 2.8-6.2 6.5-6.3.1 3.7-2.5 6.3-6.5 6.3Z"/><path d="M12 16.5c-.1-2.9-2.2-5-5.2-5.1-.1 2.9 2 5 5.2 5.1Z"/>'),
    yalda: svg('<path d="M19.5 14.8A8.5 8.5 0 0 1 9.2 4.5a7.5 7.5 0 1 0 10.3 10.3Z"/><path d="M17.5 4.2v2.6M16.2 5.5h2.6"/><path d="M21 8.5V10M20.2 9.3h1.6"/>'),
    christmas: svg('<path d="M12 3 7.5 9.5h2.4L6 14.5h3.4L5.5 19h13l-3.9-4.5H18l-3.9-5h2.4L12 3Z"/><path d="M12 19v2"/>'),
    mother: svg('<path d="M12 20s-7-4.35-7-9.5A3.9 3.9 0 0 1 12 8a3.9 3.9 0 0 1 7 2.5C19 15.65 12 20 12 20Z"/>'),
    father: svg('<path d="M9 3h6l-1 4 2 12-4 2-4-2 2-12-1-4Z"/><path d="M10 7h4"/>'),
    girl: svg(flower),
    boy: svg('<path d="m12 3.5 2.4 5 5.5.7-4 3.8 1 5.5-4.9-2.7-4.9 2.7 1-5.5-4-3.8 5.5-.7 2.4-5Z"/>'),
    spring: svg(flower),
    summer: svg('<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>'),
    autumn: svg('<path d="M5 19c8 0 14-5 14-14-8 0-14 5-14 14Z"/><path d="M5 19 12 12"/>'),
    winter: svg(snowflake),
    attar: svg('<path d="M20 4c-7 0-12 5-12 11 0 2 1 4 1 4"/><path d="M20 4c0 7-4 11-10 12"/><path d="m5 19 6-6"/>'),
    saadi: svg(flower),
    ferdowsi: svg(book),
    khayyam: svg('<path d="m12 3 1.8 4.2L18 9l-4.2 1.8L12 15l-1.8-4.2L6 9l4.2-1.8L12 3Z"/><path d="M18 15v3M16.5 16.5h3"/>'),
    avicenna: svg('<path d="M3 12h4l2-4 3 8 2-4h7"/>'),
    razi: svg('<path d="M9 3h6M10 3v6l-5 9a2 2 0 0 0 1.8 3h10.4A2 2 0 0 0 19 18l-5-9V3"/><path d="M8.5 15h7"/>'),
    rumi: svg('<path d="M12 3a9 9 0 1 0 9 9c0-3-2-5-5-5s-5 2-5 5 2 4 4 4"/>'),
    hafez: svg(book),
    cyrus: svg('<path d="M4 17h16l1-10-5 4-4-7-4 7-5-4 1 10Z"/><path d="M5 20h14"/>'),
    spring_rain: svg(rain),
    autumn_rain: svg(rain),
    winter_rain: svg(rain),
    walking: svg('<circle cx="13" cy="4.5" r="1.8"/><path d="m12 8-2 5 3 2-1 5M10 13l-3 2M12 8l4 2 1 3"/>'),
    winter_snow: svg(snowflake),
    rainbow: svg('<path d="M4 18a8 8 0 0 1 16 0"/><path d="M7 18a5 5 0 0 1 10 0"/><path d="M10 18a2 2 0 0 1 4 0"/>'),
  };
  const page = location.pathname.replace(/\/$/, '');
  const url = new URL(location.href);
  let linked = url.searchParams.get('offer');
  let offers = [];
  let visible = [];
  let user = '';
  let selected = '';
  let applied = '';
  let offset = 0;
  let refreshTimer;
  let loading = false;
  const seen = new Set();
  const locale = (root.dataset.locale || document.documentElement.lang || 'en').replace('_', '-');
  const number = new Intl.NumberFormat(locale, {useGrouping: false});
  const padded = new Intl.NumberFormat(locale, {minimumIntegerDigits: 2, useGrouping: false});
  const percent = new Intl.NumberFormat(locale, {style: 'percent', maximumFractionDigits: 2});

  function headline(offer) {
    if (typeof offer.percent === 'number' && offer.percent > 0 && root.dataset.headline) {
      return root.dataset.headline.replace('{percent}', percent.format(offer.percent / 100));
    }
    return offer.title;
  }

  function phrase(template, value) {
    return (template || '{rate}').replace('{rate}', value);
  }

  function read(storage, key) {
    try { return window[storage].getItem(key); } catch (error) { return null; }
  }

  function write(storage, key, value) {
    try { window[storage].setItem(key, value); } catch (error) { /* Keep the current page usable. */ }
  }

  function seenKey(offer) {
    return 'coupon-offer-seen:' + user + ':' + offer.id + ':' + offer.start;
  }

  function timeLeft(offer) {
    return offer.end - Math.floor((Date.now() + offset) / 1000);
  }

  function clock(offer) {
    const time = Math.max(0, timeLeft(offer));
    const hours = Math.floor(time / 3600);
    return [number.format(hours), padded.format(Math.floor(time / 60) % 60), padded.format(time % 60)].join(':');
  }

  function applySelection() {
    const offer = visible.find(item => item.id === selected && item.eligible !== false);
    const key = offer ? offer.id + ':' + offer.start + ':' + offer.code : '';
    if (typeof window.setCheckoutOffer === 'function' && key !== applied) {
      applied = key;
      window.setCheckoutOffer(offer || null);
    }
  }

  function select(offer) {
    if (timeLeft(offer) <= 0) return;
    selected = offer.id;
    write('sessionStorage', 'coupon-offer:' + user, selected);
    if (dialog.open) dialog.close();
    if (page === '/portal/plans' || typeof window.setCheckoutOffer === 'function') {
      tick();
      return;
    }
    // The ID also carries the choice when browser storage is unavailable.
    location.assign('/portal/plans?offer=' + encodeURIComponent(offer.id));
  }

  window.clearCheckoutOffer = () => {
    selected = applied = '';
    write('sessionStorage', 'coupon-offer:' + user, '');
    tick();
  };
  window.checkoutOfferExpired = offer => {
    const current = offers.find(item => item.id === offer.id && item.start === offer.start);
    return !current || timeLeft(current) <= 0;
  };

  function theme(element, offer) {
    element.dataset.offerTheme = offer.theme;
    element.querySelector('.offer-icon').innerHTML = icons[offer.theme] || icons.classic;
  }

  function render() {
    const chosen = visible.find(item => item.id === selected && item.eligible !== false);
    if (page === '/portal/plans') {
      document.querySelectorAll('a[href^="/portal/plan/details?"]').forEach(link => {
        const destination = new URL(link.href);
        if (chosen) destination.searchParams.set('offer', chosen.id);
        else destination.searchParams.delete('offer');
        link.setAttribute('href', destination.pathname + destination.search);
      });
    }
    const featured = chosen || visible[0];
    root.hidden = !featured;
    if (!featured) {
      if (dialog.open) dialog.close();
      return;
    }
    theme(corner, featured);
    corner.querySelector('strong').textContent = headline(featured);
    corner.querySelector('.offer-urgent').textContent = root.dataset.urgent || '';
    selectedLabel.hidden = !chosen;
    selectedLabel.textContent = root.dataset.applied;
    const count = corner.querySelector('.offer-count');
    count.hidden = visible.length < 2;
    count.textContent = number.format(visible.length);
    list.replaceChildren();
    visible.forEach(offer => {
      const card = template.content.firstElementChild.cloneNode(true);
      theme(card, offer);
      const title = headline(offer);
      card.querySelector('h3').textContent = title;
      const subtitle = card.querySelector('.offer-subtitle');
      const description = offer.title && offer.title !== title ? offer.title : '';
      subtitle.textContent = description;
      subtitle.hidden = !description;
      const button = card.querySelector('.offer-use');
      if (offer.referral > 0) {
        const link = document.createElement('a');
        link.href = '/portal/affiliate#invite';
        link.className = 'btn btn-light btn-sm';
        link.textContent = phrase(root.dataset.referral, percent.format(offer.referral / 100));
        button.before(link);
      }
      button.hidden = offer.eligible === false;
      button.textContent = root.dataset.use;
      button.addEventListener('click', () => select(offer));
      list.append(card);
    });
  }

  let rendered = '';
  function tick() {
    visible = offers.filter(offer => timeLeft(offer) > 0);
    const key = JSON.stringify([selected, visible]);
    if (key !== rendered) {
      rendered = key;
      render();
    }
    if (visible.length) {
      cornerClock.textContent = clock(visible.find(item => item.id === selected) || visible[0]);
      visible.forEach((offer, index) => {
        list.children[index].querySelector('[data-offer-clock]').textContent = clock(offer);
      });
    }
    applySelection();
  }

  function open() {
    if (dialog.open || !visible.length) return;
    dialog.showModal();
    visible.forEach(offer => {
      const key = seenKey(offer);
      seen.add(key);
      write('localStorage', key, '1');
    });
  }

  corner.addEventListener('click', open);
  close.addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });

  async function refresh() {
    if (loading || document.hidden) return;
    clearTimeout(refreshTimer);
    loading = true;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 10000);
    let delay = 45000;
    try {
      const response = await fetch('/xmplus-patch.php?do=couponcampaign.active', {signal: controller.signal});
      if (response.status === 403) {
        offers = [];
        tick();
        return;
      }
      const data = await response.json();
      if (!data.ok) return;
      if (String(data.user) !== user) {
        user = String(data.user);
        selected = read('sessionStorage', 'coupon-offer:' + user) || '';
      }
      offers = data.offers;
      offset = data.now * 1000 - Date.now();
      if (linked) {
        if (offers.some(offer => offer.id === linked && offer.eligible !== false)) {
          selected = linked;
          write('sessionStorage', 'coupon-offer:' + user, selected);
        }
        linked = null;
        url.searchParams.delete('offer');
        history.replaceState(history.state, '', url);
      }
      tick();
      const canInterrupt = !/^\/portal\/(plan\/details|checkout|order)(\/|$)/.test(page);
      if (canInterrupt && !visible.some(offer => offer.id === selected) && !document.querySelector('.swal2-container, .modal.show')
          && visible.some(offer => !seen.has(seenKey(offer)) && !read('localStorage', seenKey(offer)))) open();
      if (data.next) delay = Math.min(delay, Math.max(1000, (data.next - data.now) * 1000));
    } catch (error) {
      // Retry the feed while continuing the last known deadlines locally.
    } finally {
      clearTimeout(timeout);
      loading = false;
      refreshTimer = setTimeout(refresh, delay);
    }
  }

  document.addEventListener('visibilitychange', refresh);
  setInterval(tick, 1000);
  refresh();
})();
