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
<label>عملیات
<select class="form-select" name="op">
<option value="inspect">شناسایی پروتکل‌ها و نودها</option>
<option value="backup">دانلود بکاپ رمزدار</option>
<option value="transfer">انتقال مستقیم به مقصد و آماده‌سازی</option>
<option value="stage">آماده‌سازی مقصد از فایل بکاپ</option>
<option value="activate">فعال‌سازی مقصد آماده</option>
</select></label>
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
let node, busy=false;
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
 '<select aria-label="روش ورود" class="form-select" name="'+side+'method"><option value="password">رمز SSH</option><option value="key">کلید خصوصی بدون رمز</option></select>'+
 '<input class="form-control mt-2" aria-label="رمز SSH" type="password" autocomplete="new-password" name="'+side+'secret">'+
 '<input class="form-control mt-2" aria-label="فایل کلید" type="file" name="'+side+'key" hidden>';
 byId('dsHosts').appendChild(group);
 const f=k=>field(side+k);
 const reset=()=>{f('fingerprint').value=''; f('verified').checked=false;};
 ['ip','port'].forEach(k=>f(k).oninput=reset);
 f('method').onchange=()=>{
   f('secret').hidden=f('method').value==='key'; f('key').hidden=!f('secret').hidden;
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
 for(const side of sides){
   const el=byId('ds-'+side);
   el.disabled=el.hidden=side==='source'?['stage','activate'].includes(op):['inspect','backup'].includes(op);
 }
 byId('dsArchive').hidden=op!=='stage';
 byId('dsPassword').hidden=op==='inspect';
 byId('dsRepeat').hidden=!['transfer','backup'].includes(op);
 byId('dsOffline').hidden=op!=='activate';
 field('offline').checked=false;
 field('password').disabled=op==='inspect';
 out.textContent='';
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
 if(!result.ok)throw Error(result.error);
 return result.result;
}
async function task(fn){
 if(busy)return;
 busy=true;form.inert=true;out.textContent='در حال اجرا…';
 try{await fn();}catch(e){out.textContent=e.message;}finally{busy=false;form.inert=false;}
}
form.onsubmit=e=>{
 e.preventDefault();
 task(async()=>{
   const action=field('op').value, password=action==='inspect'?'':field('password').value;
   if(action!=='inspect' && password.length<16)throw Error('رمز بکاپ کوتاه است.');
   if(!byId('dsRepeat').hidden && password!==field('repeat').value)throw Error('رمزها یکسان نیستند.');
   const payload={...node,action,password,offline:field('offline').checked};
   if(action==='activate'&&!payload.offline)throw Error('ابتدا مبدأ را از پنل جدا کنید.');
   const file=action==='stage'?field('archive').files[0]:null;
   if(action==='stage'&&!file)throw Error('فایل بکاپ را انتخاب کنید.');
   for(const side of sides){
     if(byId('ds-'+side).hidden)continue;
     const f=k=>field(side+k), info={};
     for(const k of ['ip','port','user','method','fingerprint'])info[k]=f(k).value.trim();
     if(!info.fingerprint||!f('verified').checked)throw Error('اثر انگشت را بررسی کنید.');
     info.secret=info.method==='key'?await f('key').files[0]?.text():f('secret').value;
     if(!info.secret)throw Error('رمز یا کلید SSH را وارد کنید.');
     payload[side]=info;
   }
   if(['transfer','backup'].includes(action)){
     out.textContent='در حال شناسایی نودها…';
     const found=await api({...node,action:'inspect',source:payload.source});
     if(!confirm('همه این نودها در بکاپ قرار می‌گیرند. ادامه می‌دهید؟\n'+JSON.stringify(found)))return;
   }
   out.textContent=action==='activate'?'در حال راه‌اندازی و بررسی سرویس‌ها…':'در حال پردازش… این پنجره را باز نگه دارید.';
   const result=await api(payload,file);
   out.textContent=({inspect:'نودهای شناسایی‌شده',backup:'دانلود بکاپ آغاز شد.',stage:'مقصد آماده است. سرویس‌ها هنوز فعال نیستند.',transfer:'انتقال انجام شد. سرویس‌ها هنوز فعال نیستند.',activate:'سرویس‌ها فعال‌اند. اتصال کاربران را بررسی کنید.'})[action]+
    (result?'\n'+Object.entries(result).map(([k,v])=>k+' • '+v.join(', ')).join('\n'):'');
 });
};
box.querySelector('.btn-close').onclick=()=>{if(!busy)box.close();};
box.oncancel=e=>{if(busy)e.preventDefault();};
box.onclose=()=>{form.reset();out.textContent='';};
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
