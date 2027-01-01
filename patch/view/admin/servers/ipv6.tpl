{literal}
<section class="card card-shadow mb-3" dir="rtl" id="dsNative6">
 <div class="card-header"><h4>IPv6 سرور</h4></div>
 <div class="card-body">
  <p>کارت شبکهٔ اصلی سرور از طریق خود نود تنظیم می‌شود. برای دریافت خودکار آدرس، دیتاسنتر باید IPv6 و اعلان روتر (SLAAC) را ارائه کند.</p>
  <div class="row align-items-end">
   <label class="col-md-6">انتخاب سرور<select class="form-select mt-1"></select></label>
   <div class="col-md-6"><button class="btn btn-primary mt-2" type="button" data-action disabled>فعال‌سازی IPv6</button>
    <button class="btn btn-outline-danger mt-2" type="button" data-disable hidden>غیرفعال‌سازی IPv6</button>
    <button class="btn btn-outline-secondary mt-2" type="button" data-refresh>بررسی وضعیت</button></div>
  </div>
  <div class="my-3" role="status" style="white-space:pre-line;overflow-wrap:anywhere"></div>
  <details><summary>به‌روزرسانی عامل روی سرور</summary>
   <p class="mt-2">برای نود قدیمی، دستور زیر را یک بار در کنسول سرور اجرا کنید. عامل‌های فعال دیجیتسل به‌روز و راه‌اندازی مجدد می‌شوند. سپس منتظر گزارش نود بمانید.</p>
   <input dir="ltr" class="form-control" readonly aria-label="دستور به‌روزرسانی عامل" value="curl -fsSL https://raw.githubusercontent.com/m0000hamad/xmplus-digitsell-patch/fcb6e5f4632f8378508fc162069212d911326f08/node/update-ipv6.sh | sudo bash -s -- fcb6e5f4632f8378508fc162069212d911326f08">
   <button type="button" class="btn btn-outline-primary btn-sm mt-2" data-copy>کپی دستور</button>
  </details>
 </div>
</section>
<script>
(()=>{
 const root=document.getElementById('dsNative6'), get=s=>root.querySelector(s);
 const select=get('select'), button=get('[data-action]'), status=get('[role=status]');
 const disable=get('[data-disable]');
 let rows=[],token='',busy=false;
 function current(){return rows.find(r=>r.key===select.value);}
 function show(){
   const row=current();button.disabled=true;disable.hidden=true;
   if(!row){status.textContent='سروری پیدا نشد.';return;}
   const s=row.state, ready=s.address&&s.route;
   button.hidden=!!(ready&&!s.managed&&!s.off);
   button.textContent=s.off?'فعال‌سازی مجدد IPv6':s.managed?'بازگردانی تنظیمات قبلی':'فعال‌سازی IPv6';
   button.disabled=busy||!row.live||row.pending||!s.host;
   disable.hidden=!s.enabled||!!s.off;
   disable.disabled=button.disabled;
   disable.textContent=s.toggle?'غیرفعال‌سازی IPv6':'غیرفعال‌سازی IPv6 (نیازمند آپدیت نود)';
   const state=!s.at?'گزارش IPv6 دریافت نشده است. اتصال و نسخهٔ عامل را بررسی کنید.':
    !row.live?'گزارش نود قدیمی است. منتظر اتصال مجدد بمانید.':
    row.pending?'در انتظار اجرای درخواست توسط نود…':
    s.error==='unsupported'?'کارت شبکه یا تنظیمات IPv6 در دسترس نیست.':
    s.error?'اعمال تنظیمات ناموفق بود. دسترسی عامل و تنظیمات شبکه را بررسی کنید.':
    ready?'IPv6 فعال است. آدرس عمومی و مسیر پیش‌فرض موجود است.':
    !s.enabled?'IPv6 روی کارت شبکه خاموش است.':
    !s.address?'IPv6 روشن است اما آدرس عمومی ندارد. تخصیص آدرس و SLAAC دیتاسنتر را بررسی کنید.':
    'آدرس دریافت شده ولی مسیر پیش‌فرض IPv6 موجود نیست.';
   status.textContent=[state,s.dev&&('کارت شبکه • '+s.dev),s.address&&('IPv6 • '+s.address)].filter(Boolean).join('\n');
 }
 async function refresh(op){
   if(busy)return;
   busy=true;select.disabled=button.disabled=disable.disabled=true;
   const url='/xmplus-patch.php?do=ipv6.admin';
   try{
     if(op){
       const r=current();
       const body=new URLSearchParams({token,op,node:r.key,host:r.state.host});
       const answer=await (await fetch(url,{method:'POST',body})).json();
       if(!answer.ok)throw Error(answer.error);
     }
     const data=await (await fetch(url,{cache:'no-store'})).json();
     if(!data.ok)throw Error(data.error);
     const old=select.value;
     rows=data.nodes;token=data.token;
     select.replaceChildren(...rows.map(r=>new Option(r.name+' • '+r.key,r.key)));
     if(rows.some(r=>r.key===old))select.value=old;
     busy=false;show();
   }catch(e){status.textContent=e.message;}
   finally{busy=false;select.disabled=false;}
 }
 button.onclick=()=>{
   const r=current();
   if(confirm(button.textContent+' برای '+r.name+'؟ این تغییر روی همهٔ نودهای همین ماشین اثر دارد. دسترسی‌های فایروال IPv6 را بررسی کنید.'))refresh(r.state.off?'resume':r.state.managed?'restore':'enable');
 };
 disable.onclick=()=>{
   const r=current();
   if(!r.state.toggle){
     get('details').open=true;get('details').scrollIntoView({block:'nearest'});
     status.textContent='IPv6 روشن است. برای خاموش کردن، دستور آپدیت زیر را یک بار روی همین سرور اجرا کنید و منتظر گزارش جدید بمانید.';
     return;
   }
   if(confirm('IPv6 روی '+r.name+' و همهٔ نودهای همین ماشین خاموش شود؟ اتصال‌های IPv6 از جمله SSH و آدرس‌های AAAA قطع می‌شوند. ابتدا از دسترسی IPv4 مطمئن شوید.'))refresh('disable');
 };
 get('[data-copy]').onclick=async()=>{const el=get('input');try{await navigator.clipboard.writeText(el.value);get('[data-copy]').textContent='کپی شد';}catch{el.select();}};
 select.onchange=show;get('[data-refresh]').onclick=()=>refresh();
 refresh();setInterval(()=>{if(!document.hidden&&document.activeElement!==select)refresh();},20000);
})();
</script>
{/literal}
