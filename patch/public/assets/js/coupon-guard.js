(() => {
  const admin = /^\/admin\/coupons\/?$/.test(location.pathname);
  if (!admin && !location.pathname.startsWith('/portal/')) return;
  const url = '/xmplus-patch.php?do=couponrules.' + (admin ? 'review' : 'notice');
  async function request(params = {}) {
    const response = await fetch(url, {method:'POST', headers:{'X-Digitsell-Guard':'1'},
      body:new URLSearchParams(params), cache:'no-store'});
    const data = await response.json();
    if (!data.ok) throw Error();
    return data;
  }
  function element(parent, tag, text, cls='') {
    const item = document.createElement(tag);
    item.className = cls;
    item.textContent = text;
    parent.append(item);
    return item;
  }
  if (!admin) {
    request().then(({notice,token}) => {
      if (!notice) return;
      const dialog = element(document.body,'dialog','');
      dialog.dir = 'rtl';
      dialog.style.cssText='color:#881337;background:#fff1f2;border:2px solid #be123c;border-radius:18px;padding:24px;max-width:min(430px,92vw);line-height:2';
      element(dialog,'h3','هشدار دیجیتسل').style.color='#9f1239';
      element(dialog,'p',notice.message).style.whiteSpace='pre-line';
      const ok=element(dialog,'button','متوجه شدم','btn btn-danger');
      ok.onclick=async () => {
        ok.disabled=true;
        try { await request({token,ack:notice.id}); dialog.close(); dialog.remove(); }
        catch { ok.disabled=false; ok.textContent='تلاش دوباره'; }
      };
      dialog.showModal();
    }).catch(()=>{});
    return;
  }
  const main=document.querySelector('main');
  if (!main) return;
  const box=document.createElement('details');
  box.className='card p-3 my-3';
  box.dir='rtl';
  main.prepend(box);
  const title=element(box,'summary','بررسی تخفیف کاربران جدید');
  element(box,'p','مرورگر مشترک به‌تنهایی دلیل تخلف نیست. فقط پس از احراز مالکیت حساب‌ها اقدام کنید. تعلیق و مسدودی شامل همه شناسه‌های تأییدشده در پرونده است.','small mt-3');
  const list=element(box,'div','');
  const labels={pending:'نیازمند بررسی',warn:'اخطار اول',hold:'معلق',ban:'مسدود دائم',pardoned:'بخشوده',dismissed:'رد گزارش'};
  const evidence={browser:'مرورگر مشترک',telegram:'تلگرام مشترک',linked:'حساب تأییدشده قبلی'};
  async function load(params) {
    try {
      const {rows,token}=await request(params);
      title.textContent='بررسی تخفیف کاربران جدید • '+rows.filter(r=>['pending','hold'].includes(r.outcome)).length+' مورد در انتظار تصمیم';
      list.replaceChildren();
      for (const r of rows) {
        const row=element(list,'section','','border-top py-3');
        element(row,'strong','#'+r.id+' • '+labels[r.outcome]+' • '+r.date);
        element(row,'p',r.email+' (#'+r.uid+') / '+r.prior_email+' (#'+r.prior_uid+')','mb-1').dir='ltr';
        element(row,'p',evidence[r.evidence]+' • کد شماره '+r.coupon_id+' • حساب‌های مرتبط '+(r.linked||'—')+
          (r.delivery?' • ارسال تلگرام '+r.delivery:'')+(r.acknowledged?' • اخطار دیده شد':''),'small');
        function action(key,label) {
          const b=element(row,'button',label,'btn btn-sm m-1 '+(['dismiss','pardon'].includes(key)?'btn-outline-secondary':'btn-danger'));
          b.type='button';
          b.onclick=()=>{
            if (!confirm(label+'؟\n'+r.email+' / '+r.prior_email+'\nشناسه‌های مرتبط '+(r.linked||'—'))) return;
            row.querySelectorAll('button').forEach(el=>el.disabled=true);
            load({token,id:r.id,decision:key});
          };
        }
        if (r.outcome==='pending') {
          if (!(r.stage>=2)) r.repeat?action('hold','تأیید تکرار و تعلیق'):action('warn','تأیید ارتباط و ارسال اخطار اول');
          action('dismiss','رد گزارش');
        } else if (+r.notice===+r.id) {
          if (r.outcome==='hold') action('ban','تأیید نهایی مسدودی دائمی');
          action('pardon','بخشودگی و رفع محدودیت پرونده');
        }
      }
    } catch { list.textContent='وضعیت به‌روز نشد. صفحه را دوباره بارگذاری کنید.'; }
  }
  load();
})();
