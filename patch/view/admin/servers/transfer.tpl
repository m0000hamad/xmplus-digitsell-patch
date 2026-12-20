{literal}
<dialog id="dsMove" dir="rtl" aria-labelledby="dsMoveTitle">
<style>
#dsMove{color:var(--bs-body-color);background:var(--bs-body-bg);width:min(720px,95vw);max-height:90vh;border:1px solid #8794a966;border-radius:16px;padding:1.35rem}
#dsMove::backdrop{background:#10182799}
#dsMove fieldset{padding:1rem;border:1px solid #8794a955;border-radius:12px;margin:.8rem 0}
#dsMove legend{font-size:.95rem;font-weight:bold;float:none;width:auto}
#dsMove label{display:block;margin:.45rem 0}
#dsMove output{display:block;white-space:pre-wrap;overflow-wrap:anywhere;margin-top:1rem}
#dsMove [hidden]{display:none!important}
#dsMove input,#dsMove textarea{direction:ltr}
</style>
<div class="d-flex justify-content-between align-items-center">
<h4 id="dsMoveTitle" class="mb-0">انتقال سرور</h4>
<button type="button" class="btn-close" aria-label="بستن"></button>
</div>
<p class="small mt-3">همه نودهای دیجیتسل روی این ماشین با هم منتقل می‌شوند. مبدأ تغییر نمی‌کند. برای مقصد از سرور خالی Debian یا Ubuntu با Python 3 و OpenSSL استفاده کنید.</p>
<form autocomplete="off">
<details class="mb-3"><summary>کلید عمومی اختصاصی پنل برای اتصال SSH</summary>
<p class="small mt-2">افزودن این کلید به authorized_keys به مدیران پنل امکان بکاپ و انتقال با آن حساب را می‌دهد. فقط روی سرورهای مورد اعتماد استفاده کنید. کلید خصوصی پنل در سرور پنل می‌ماند.</p>
<button type="button" class="btn btn-sm btn-outline-primary" id="dsGetPublic">نمایش کلید عمومی پنل</button>
<textarea class="form-control mt-2" dir="ltr" rows="3" readonly hidden id="dsPublic" aria-label="کلید عمومی پنل"></textarea>
</details>
<label>عملیات
<select class="form-select" name="op">
<option value="inspect">شناسایی پروتکل‌ها و نودها</option>
<option value="backup">دانلود بکاپ رمزدار</option>
<option value="transfer">انتقال مستقیم به مقصد و آماده‌سازی</option>
<option value="stage">آماده‌سازی مقصد از فایل بکاپ</option>
<option value="progress">پایش انتقال و زمان تغییر IP یا خاموشی</option>
<option value="parallel">راه‌اندازی مقصد هم‌زمان با مبدأ (پس از ثبت پایش)</option>
<option value="activate">بازیابی مستقل با مبدأ خاموش</option>
</select></label>
<div id="dsMonitor" hidden>
<p class="small mt-2">پس از آماده‌سازی مقصد، همهٔ شناسه‌های همان ماشین را ثبت کنید. حالت هم‌زمان برای Xray و OpenVPN با IP عمومی مستقیم است. برای WireGuard از بازیابی مستقل استفاده کنید.</p>
<fieldset id="dsRegister" hidden>
<label>IP اصلی مبدأ<input class="form-control" name="old"></label>
<label>IP اصلی مقصد<input class="form-control" name="new"></label>
<label>شناسه‌های Xray با فاصله<input class="form-control" name="xray"></label>
<label>شناسه‌های OpenVPN با فاصله<input class="form-control" name="openvpn"></label>
<button type="button" class="btn btn-primary" id="dsWatch">ثبت پایش بدون تغییر مسیر</button>
</fieldset>
<div id="dsReport" class="alert alert-secondary" style="white-space:pre-line" aria-live="polite"></div>
<button type="button" class="btn btn-primary mb-2" id="dsConfirm" hidden>تغییر IP و آزمون همهٔ مسیرها را تأیید می‌کنم</button>
<button type="button" class="btn btn-outline-success mb-2" id="dsEnd" hidden>مبدأ را خاموش کرده‌ام، پایان پایش</button>
<button type="button" class="btn btn-outline-secondary mb-2" id="dsEndDeleted" hidden>مبدأ حذف شده، پایان پایش</button>
</div>
<p class="alert alert-info" id="dsParallel" hidden>فقط مقصد آماده را راه‌اندازی می‌کند. مبدأ روشن می‌ماند. قبل از تغییر IP پیام قسمت پایش را ببینید.</p>
<div id="dsHosts"></div>
<label id="dsArchive">فایل بکاپ مورد اعتماد
<input class="form-control" type="file" accept=".dsb" name="archive"></label>
<label id="dsPassword">رمز بکاپ (حداقل ۱۶ نویسه، جدا از رمز SSH)
<input class="form-control" name="password" type="password" autocomplete="new-password" minlength="16"></label>
<label id="dsRepeat">تکرار رمز بکاپ
<input class="form-control" name="repeat" type="password" autocomplete="new-password"></label>
<div id="dsOffline" class="alert alert-warning">
نشانی دامنه، پورت‌ها و مسیرهای شبکه را بررسی کنید. فایل‌هایی که IP قبلی دارند به تغییر آدرس نیاز دارند. فعال‌سازی ممکن است نشست‌ها را قطع کند.
<label><input name="offline" type="checkbox"> ارتباط عامل‌های مبدأ با پنل را قطع کرده‌ام و مقصد را فعال می‌کنم.</label>
</div>
<button class="btn btn-primary" type="submit">اجرا</button>
<output role="status"></output>
</form>
</dialog>
<script>
(function(){
'use strict';
const box=document.getElementById('dsMove'), form=box.querySelector('form'), out=form.querySelector('output');
const field=n=>form.elements.namedItem(n), byId=id=>document.getElementById(id);
let node, busy=false, timer, signature;
const sides=['source','target'];
for(const side of sides){
 const group=document.createElement('fieldset');
 group.id='ds-'+side;
 group.innerHTML='<legend>'+ (side==='source'?'مبدأ • فقط خواندن':'مقصد') +'</legend>'+
 '<div class="row"><label class="col-6">IP<input class="form-control" name="'+side+'ip" required></label>'+
 '<label class="col-3">پورت<input class="form-control" type="number" min="1" max="65535" value="22" name="'+side+'port" required></label>'+
 '<label class="col-3">کاربر<input class="form-control" value="root" name="'+side+'user" required></label></div>'+
 '<button type="button" class="btn btn-sm btn-outline-primary">دریافت اثرانگشت SSH</button>'+
 '<label class="small">اثر انگشت را با کنسول دیتاسنتر مقایسه کنید.<input class="form-control" readonly name="'+side+'fingerprint"></label>'+
 '<label><input type="checkbox" required name="'+side+'verified"> اثرانگشت را تأیید کردم</label>'+
 '<select aria-label="روش ورود" class="form-select" name="'+side+'method"><option value="password">رمز SSH</option><option value="panel">کلید اختصاصی پنل</option><option value="key">فایل کلید خصوصی بدون رمز</option></select>'+
 '<input class="form-control mt-2" aria-label="رمز SSH" type="password" autocomplete="new-password" name="'+side+'secret">'+
 '<input class="form-control mt-2" aria-label="فایل کلید" type="file" name="'+side+'key" hidden>';
 byId('dsHosts').appendChild(group);
 const f=k=>field(side+k);
 const reset=()=>{f('fingerprint').value=''; f('verified').checked=false;};
 ['ip','port'].forEach(k=>f(k).oninput=reset);
 f('method').onchange=()=>{
   f('secret').hidden=f('method').value!=='password'; f('key').hidden=f('method').value!=='key';
   f('key').value=f('secret').value='';
 };
 group.querySelector('button').onclick=()=>task(async()=>{
   reset();
   f('fingerprint').value=await api({action:'fingerprint',host:{ip:f('ip').value.trim(),port:f('port').value}});
   out.textContent='اثر انگشت را پیش از ورود اطلاعات تأیید کنید.';
 });
}
function display(){
 const op=field('op').value;
 clearInterval(timer);
 byId('dsMonitor').hidden=op!=='progress';
 byId('dsParallel').hidden=op!=='parallel';
 form.querySelector('[type=submit]').textContent=op==='progress'?'بررسی مجدد':'اجرا';
 for(const side of sides){
   const el=byId('ds-'+side);
   el.disabled=el.hidden=op==='progress'||(side==='source'?['stage','activate','parallel'].includes(op):['inspect','backup'].includes(op));
 }
 byId('dsArchive').hidden=op!=='stage';
 byId('dsPassword').hidden=['inspect','progress'].includes(op);
 byId('dsRepeat').hidden=!['transfer','backup'].includes(op);
 byId('dsOffline').hidden=op!=='activate';
 field('offline').checked=false;
 field('password').disabled=byId('dsPassword').hidden;
 out.textContent='';
 if(op==='progress'){
   field('xray').value=field('openvpn').value='';
   field(node.kind).value=node.id;
   byId('dsReport').textContent='';
   byId('dsRegister').hidden=byId('dsConfirm').hidden=byId('dsEnd').hidden=true;
   task(()=>monitor('progress'));
   timer=setInterval(()=>{if(box.open&&!document.hidden&&byId('dsRegister').hidden)task(()=>monitor('progress'));},60000);
 }
}
field('op').onchange=display;
async function api(payload,file){
 if(location.protocol!=='https:') throw Error('اتصال HTTPS لازم است.');
 const url='/xmplus-patch.php?do=migration.';
 const auth=await (await fetch(url+'token',{cache:'no-store'})).json();
 if(!auth.ok) throw Error(auth.error);
 const data=new FormData();
 data.set('request',JSON.stringify(payload));
 if(file)data.set('archive',file);
 const response=await fetch(url+'run',{method:'POST',headers:{'X-Patch-Token':auth.token},body:data});
 if(response.headers.get('content-type')?.includes('octet-stream')){
   const blob=await response.blob(), a=document.createElement('a');
   a.href=URL.createObjectURL(blob); a.download='digitsell-'+node.kind+'-'+node.id+'-'+Date.now()+'.dsb';
   a.click(); setTimeout(()=>URL.revokeObjectURL(a.href),60000); return null;
 }
 if(!response.headers.get('content-type')?.includes('json'))throw Error('پاسخ سرور دریافت نشد. پیش از تلاش مجدد وضعیت مقصد را بررسی کنید.');
 const result=await response.json();
 if(!result.ok){
   const errors={'SSH unavailable or missing Ed25519 host key':'پنل به پورت SSH دسترسی ندارد یا کلید میزبان Ed25519 ارائه نشد. IP، پورت و فایروال را بررسی کنید.',
   'panel SSH key unavailable':'کلید اختصاصی هنوز روی میزبان پنل نصب نشده است.',
   'SSH or remote operation failed':'ورود SSH یا اجرای دستور روی سرور ناموفق بود. روش ورود و دسترسی root را بررسی کنید.'};
   throw Error(errors[result.error]||result.error);
 }
 return result.result;
}
async function task(fn){
 if(busy)return;
 busy=true;form.inert=true;out.textContent='در حال اجرا…';
 try{await fn();}catch(e){out.textContent=e.message;}finally{busy=false;form.inert=false;}
}
byId('dsGetPublic').onclick=()=>task(async()=>{
 const el=byId('dsPublic');el.value=await api({action:'publickey'});el.hidden=false;out.textContent='';
});
async function monitor(action){
 const payload={...node,action,signature};
 if(action==='watch')for(const k of ['old','new','xray','openvpn'])payload[k]=field(k).value.trim();
 const msg=byId('dsReport');
 msg.className='alert alert-secondary';
 msg.textContent='در حال بررسی؛ تا دریافت نتیجه، مبدأ روشن بماند.';
 byId('dsConfirm').hidden=byId('dsEnd').hidden=byId('dsEndDeleted').hidden=true;
 const s=await api(payload);
 out.textContent='';
 byId('dsRegister').hidden=!s.empty;
 if(s.empty||['endWatch','endDeletedWatch'].includes(action)){msg.textContent=s.empty?'پایشی ثبت نشده است.':'پایش پایان یافت.';return;}
 signature=s.signature;
 byId('dsEndDeleted').hidden=!s.deletedEligible || s.retired;
 const lines=[s.old+' → '+s.new];
 for(const r of s.nodes){
   lines.push(r.node+' | مبدأ '+(r.old??'گزارش ندارد')+' | مقصد '+(r.new??'گزارش ندارد')+(r.tested?' • اتصال واقعی دیده شد':' • منتظر اتصال واقعی'));
 }
 for(const [host,ip] of Object.entries(s.dns.routes))lines.push(host+' → '+ip);
 if(s.dns.relay.length)lines.push('برای مسیرهای واسطه، مقصد فوروارد را بررسی کنید. تغییر DNS دامنهٔ مشترک می‌تواند روی سرویس‌های دیگر اثر بگذارد.');
 if(!s.dns.ok)lines.push('DNS هنوز تأیید نشده است. مبدأ را روشن نگه دارید.');
 let title='IP را تغییر ندهید. منتظر راه‌اندازی و گزارش سالم هر دو سرور باشید.';
 if(s.retired){
   title='پس از خاموشی مبدأ، سلامت مقصد را دوباره بررسی و پایش را پایان دهید.';
   byId('dsEnd').hidden=false;
 }else if(s.ready){
   title='شرایط خاموشی تأیید شد. مبدأ را خاموش کنید و تا آزمون نهایی حذف نکنید.';
   msg.className='alert alert-success';
 }else if(s.both&&!s.confirmed){
   title='حالا IP را در کلادفلر یا تونل جایگزین کن. مبدأ روشن بماند.';
   lines.push('پس از تغییر، همهٔ دامنه‌ها و پورت‌ها را با فایل قبلی تست کنید. برای واسطه‌ها تأیید مسیر با شماست.');
   byId('dsConfirm').hidden=!s.dns.ok;
 }else if(s.confirmed){
   title='مبدأ را خاموش نکنید. منتظر پایان اتصال‌ها و پایداری مقصد هستیم.';
   lines.push('حداقل زمان باقی‌مانده تا بررسی خاموشی (دقیقه) '+Math.ceil(Math.max(...s.nodes.map(n=>n.remaining))/60));
 }
 msg.textContent=[title,...lines,'آخرین بررسی '+new Date().toLocaleTimeString('fa-IR')].join('\n');
}
byId('dsWatch').onclick=()=>task(()=>monitor('watch'));
byId('dsConfirm').onclick=()=>task(()=>monitor('confirmRoutes'));
byId('dsEnd').onclick=()=>task(()=>monitor('endWatch'));
byId('dsEndDeleted').onclick=()=>{
 if(confirm('تأیید می‌کنید مبدأ را حذف کرده‌اید و می‌خواهید پایش این انتقال پایان یابد؟'))task(()=>monitor('endDeletedWatch'));
};
form.onsubmit=e=>{
 e.preventDefault();
 task(async()=>{
   const action=field('op').value, password=action==='inspect'?'':field('password').value;
   if(action==='progress')return monitor('progress');
   if(action!=='inspect' && password.length<16)throw Error('رمز بکاپ کوتاه است.');
   if(!byId('dsRepeat').hidden && password!==field('repeat').value)throw Error('رمزها یکسان نیستند.');
   const payload={...node,action,password,offline:field('offline').checked};
   if(action==='parallel'){payload.action='activate';payload.overlap=true;}
   if(action==='activate'&&!payload.offline)throw Error('ابتدا مبدأ را از پنل جدا کنید.');
   const file=action==='stage'?field('archive').files[0]:null;
   if(action==='stage'&&!file)throw Error('فایل بکاپ را انتخاب کنید.');
   for(const side of sides){
     if(byId('ds-'+side).hidden)continue;
     const f=k=>field(side+k), info={};
     for(const k of ['ip','port','user','method','fingerprint'])info[k]=f(k).value.trim();
     if(!info.fingerprint||!f('verified').checked)throw Error('اثر انگشت را بررسی کنید.');
     info.secret=info.method==='key'?await f('key').files[0]?.text():f('secret').value;
     if(info.method!=='panel'&&!info.secret)throw Error('رمز یا کلید SSH را وارد کنید.');
     payload[side]=info;
   }
   if(['transfer','backup'].includes(action)){
     out.textContent='در حال شناسایی نودها…';
     const found=await api({...node,action:'inspect',source:payload.source});
     if(!confirm('همه این نودها در بکاپ قرار می‌گیرند. ادامه می‌دهید؟\n'+JSON.stringify(found)))return;
   }
   out.textContent=action==='activate'?'در حال راه‌اندازی و بررسی سرویس‌ها…':'در حال پردازش… این پنجره را باز نگه دارید.';
   const result=await api(payload,file);
   if(action==='parallel'){out.textContent='مقصد راه‌اندازی شد. پیش از تغییر IP گزینهٔ پایش را انتخاب کنید.';return;}
   out.textContent=({inspect:'نودهای شناسایی‌شده',backup:'دانلود بکاپ آغاز شد.',stage:'مقصد آماده است. سرویس‌ها هنوز فعال نیستند.',transfer:'انتقال انجام شد. سرویس‌ها هنوز فعال نیستند.',activate:'سرویس‌ها فعال‌اند. اتصال کاربران را بررسی کنید.'})[action]+
    (result?'\n'+Object.entries(result).map(([k,v])=>k+' • '+v.join(', ')).join('\n'):'');
 });
};
box.querySelector('.btn-close').onclick=()=>{if(!busy)box.close();};
box.oncancel=e=>{if(busy)e.preventDefault();};
box.onclose=()=>{clearInterval(timer);form.reset();out.textContent='';};
function decorate(){
 document.querySelectorAll('table tbody tr').forEach(row=>{
   if(row.querySelector('[data-ds-move]'))return;
   const control=row.querySelector('[data-ov-edit],[data-wv-edit]');
   const match=row.innerHTML.match(/(?:deleteServer\(|cloneServer\(|status_|\/admin\/server\/)(\d+)/);
   if(!control&&!match)return;
   const btn=document.createElement('button');
   btn.type='button';btn.className='btn btn-sm btn-outline-secondary m-1';btn.textContent='بکاپ و انتقال';
   btn.dataset.dsMove='1';
   btn.onclick=()=>{
     node=control?{kind:control.dataset.ovEdit?'openvpn':'wireguard',id:Number(control.dataset.ovEdit||control.dataset.wvEdit)}:{kind:'xray',id:Number(match[1])};
     byId('dsMoveTitle').textContent='بکاپ و انتقال • '+node.kind+' #'+node.id;
     for(const op of ['progress','parallel'])field('op').querySelector('[value="'+op+'"]').disabled=node.kind==='wireguard';
     form.reset();sides.forEach(s=>field(s+'method').onchange());display();box.showModal();
   };
   (control?control.parentElement:row.lastElementChild).appendChild(btn);
 });
}
let scheduled=false;
new MutationObserver(()=>{if(!scheduled){scheduled=true;requestAnimationFrame(()=>{scheduled=false;decorate();});}}).observe(document.body,{subtree:true,childList:true});
decorate();
})();
</script>
{/literal}
