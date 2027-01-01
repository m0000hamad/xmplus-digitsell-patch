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
<details class="mb-3"><summary>گزینهٔ اختیاری برای نصب کلید عمومی پنل روی سرور</summary>
<p class="small mt-2">افزودن این کلید به authorized_keys به مدیران پنل امکان بکاپ و انتقال با آن حساب را می‌دهد. فقط روی سرورهای مورد اعتماد استفاده کنید. کلید خصوصی پنل در سرور پنل می‌ماند.</p>
<button type="button" class="btn btn-sm btn-outline-primary" id="dsGetPublic">نمایش کلید عمومی پنل</button>
<textarea class="form-control mt-2" dir="ltr" rows="3" readonly hidden id="dsPublic" aria-label="کلید عمومی پنل"></textarea>
</details>
<label>عملیات
<select class="form-select" name="op">
<option value="inspect">بررسی سرور فعلی و نمایش نودها</option>
<option value="backup">دانلود بکاپ رمزدار</option>
<option value="transfer">انتقال مستقیم از سرور فعلی به سرور جدید</option>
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
<div id="dsRecovery" hidden>
<label>رمز خودکار انتقال را برای راه‌اندازی بعدی ذخیره کنید
<input class="form-control" name="recovery" readonly></label>
<button type="button" class="btn btn-sm btn-outline-primary" id="dsCopy">کپی رمز انتقال</button>
</div>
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
<button type="button" class="btn btn-primary mt-2" id="dsNext" hidden></button>
</form>
</dialog>
<script>
(function(){
'use strict';
const box=document.getElementById('dsMove'), form=box.querySelector('form'), out=form.querySelector('output');
const field=n=>form.elements.namedItem(n), byId=id=>document.getElementById(id);
let node, busy=false, timer, signature;
const sides=['source','target'];
let keys=[];
function fillKeys(){
 for(const side of sides){
   const select=field(side+'saved'), previous=select.value;
   select.replaceChildren(new Option('کلید را انتخاب کنید',''));
   for(const key of keys)select.add(new Option(key.label,key.id));
   if(keys.some(k=>k.id===previous))select.value=previous;
   select.onchange();
 }
}
async function readKey(side){
 const f=k=>field(side+k);
 const file=f('key').files[0];
 if(f('method').value==='key'&&file?.size>16384)throw Error('فایل کلید بزرگ است.');
 const text=(f('method').value==='key'?await file?.text():f('paste').value)?.trim();
 if(!text||!/^-----BEGIN (?:[A-Z0-9]+ )*PRIVATE KEY-----/.test(text))throw Error('کلید خصوصی را با خط BEGIN و END وارد کنید.');
 return text;
}
for(const side of sides){
 const group=document.createElement('fieldset');
 group.id='ds-'+side;
 group.innerHTML='<legend>'+ (side==='source'?'سرور فعلی (مبدأ، فقط خواندن)':'سرور جدید (مقصد)') +'</legend>'+
 '<div class="row"><label class="col-6">IP<input class="form-control" name="'+side+'ip" required></label>'+
 '<label class="col-3">پورت<input class="form-control" type="number" min="1" max="65535" value="22" name="'+side+'port" required></label>'+
 '<label class="col-3">کاربر<input class="form-control" value="root" name="'+side+'user" required></label></div>'+
 '<label>روش ورود به سرور<select class="form-select" name="'+side+'method"><option value="paste">کلید خصوصی SSH (متن)</option><option value="key">کلید خصوصی SSH (فایل)</option><option value="saved">کلیدهای ذخیره‌شده من</option><option value="password">رمز SSH</option><option value="panel">کلید اختصاصی پنل</option></select></label>'+
 '<input class="form-control mt-2" placeholder="رمز ورود به سرور" aria-label="رمز SSH" type="password" autocomplete="new-password" name="'+side+'secret">'+
 '<input class="form-control mt-2" aria-label="فایل کلید" type="file" name="'+side+'key" hidden>'+
 '<textarea class="form-control mt-2" name="'+side+'paste" aria-label="متن کلید خصوصی" placeholder="-----BEGIN OPENSSH PRIVATE KEY-----" spellcheck="false" autocapitalize="off" rows="4" hidden></textarea>'+
 '<div class="my-2" data-add hidden><small>کلید بدون گذرواژه را وارد کنید. برای استفادهٔ مجدد، نامی انتخاب و کلید را ذخیره کنید.</small>'+
 '<div class="d-flex gap-2 my-2"><input class="form-control" dir="auto" placeholder="نام کلید (اختیاری برای ورود)" name="'+side+'label" maxlength="60">'+
 '<button type="button" class="btn btn-outline-primary text-nowrap" data-save>ذخیره کلید خصوصی</button></div></div>'+
 '<div data-saved hidden><select class="form-select mt-2" aria-label="انتخاب کلید ذخیره‌شده" name="'+side+'saved"></select>'+
 '<div data-public hidden><label>کلید عمومی متناظر برای authorized_keys سرور<textarea class="form-control" name="'+side+'public" rows="2" readonly></textarea></label>'+
 '<button type="button" class="btn btn-outline-danger btn-sm" data-delete>حذف کلید از پنل</button></div></div>'+
 '<button type="button" data-test class="btn btn-sm btn-outline-primary mt-2">تست اتصال SSH</button>'+
 '<span class="small mx-2" role="status"></span>';
 byId('dsHosts').appendChild(group);
 const f=k=>field(side+k);
 const status=group.querySelector('span');
 group.oninput=()=>{status.textContent='';};
 f('method').onchange=()=>{
   status.textContent='';
   group.querySelector('[data-add]').hidden=!['paste','key'].includes(f('method').value);
   group.querySelector('[data-saved]').hidden=f('method').value!=='saved';
   for(const k of ['secret','key','paste']){
     f(k).hidden=f('method').value!==(k==='secret'?'password':k);
     f(k).value='';
   }
 };
 f('saved').onchange=()=>{
   const item=keys.find(k=>k.id===f('saved').value);
   group.querySelector('[data-public]').hidden=!item;
   f('public').value=item?.public||'';
   status.textContent='';
 };
 group.querySelector('[data-save]').onclick=()=>task(async()=>{
   const label=f('label').value.trim(), secret=await readKey(side);
   if(!label)throw Error('برای ذخیره، نام کلید را وارد کنید.');
   const item=await api({action:'keySave',label,secret});
   if(!keys.some(k=>k.id===item.id))keys.push(item);
   fillKeys();
   f('method').value='saved';f('method').onchange();
   f('label').value='';f('saved').value=item.id;f('saved').onchange();
   status.textContent='کلید ذخیره و انتخاب شد.';out.textContent='';
 });
 group.querySelector('[data-delete]').onclick=()=>task(async()=>{
   const keyId=f('saved').value;
   if(!keyId||!confirm('این کلید از پنل حذف شود؟ کلید عمومی روی سرورها باقی می‌ماند.')){out.textContent='';return;}
   await api({action:'keyDelete',keyId});
   keys=keys.filter(k=>k.id!==keyId);fillKeys();
   out.textContent='کلید از پنل حذف شد.';
 });
 group.querySelector('[data-test]').onclick=()=>task(async()=>{
   status.textContent='در حال بررسی…';
   try{
     await api({action:'test',host:await connection(side)});
     status.textContent='اتصال و دسترسی مدیریتی تأیید شد';
     out.textContent='';
   }catch(e){status.textContent=e.message;throw e;}
 });
}
async function connection(side){
 const f=k=>field(side+k), label=side==='source'?'مبدأ':'مقصد';
 const ip=f('ip').value.trim(), port=String(Number(f('port').value)), user=f('user').value.trim();
 const method=f('method').value;
 if(!ip||!f('port').checkValidity()||!user)throw Error('آدرس، پورت و کاربر '+label+' را بررسی کنید.');
 const secret=['key','paste'].includes(method)?await readKey(side):method==='password'?f('secret').value:undefined;
 const keyId=method==='saved'?f('saved').value:undefined;
 if(method==='saved'&&!keyId)throw Error('ابتدا یک کلید خصوصی ذخیره و انتخاب کنید.');
 if(method==='password'&&!secret)throw Error('رمز SSH '+label+' را وارد کنید.');
 const address=ip+':'+port, key='dsMove.host.'+address;
 out.textContent='در حال بررسی هویت '+label+'…';
 const fingerprint=await api({action:'fingerprint',host:{ip,port}});
 if(!/^SHA256:[A-Za-z0-9+/]{43}$/.test(fingerprint))throw Error('هویت سرور دریافت نشد.');
 const saved=localStorage.getItem(key);
 if(saved&&saved!==fingerprint){
   if(prompt('هویت سرور تغییر کرده است. اطلاعات ورود ارسال نشد. فقط در صورت تعویض سرور، شناسه جدید را از کنسول دیتاسنتر وارد کنید.\n'+address+'\nssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub')?.trim()!==fingerprint)
     throw Error('اتصال به دلیل تغییر هویت سرور متوقف شد.');
 }else if(!saved&&!confirm('اولین اتصال به '+label+' را تأیید می‌کنید؟\n'+user+'@'+address+'\nبرای اطمینان، شناسه زیر را با کنسول دیتاسنتر مقایسه کنید.\n'+fingerprint))
   throw Error('اتصال لغو شد.');
 if(saved!==fingerprint)localStorage.setItem(key,fingerprint);
 return {ip,port,user,method:method==='paste'?'key':method,keyId,secret,fingerprint};
}
function describe(nodes){
 return Object.entries(nodes).map(([k,v])=>k+' • '+v.join(', ')).join('\n');
}
let prepared;
function nextStep(op,label){
 const button=byId('dsNext');
 button.textContent=label;
 button.hidden=false;
 button.onclick=()=>{field('op').value=op;display();box.scrollTop=0;};
}
function display(){
 const op=field('op').value;
 byId('dsNext').hidden=true;
 clearInterval(timer);
 byId('dsMonitor').hidden=op!=='progress';
 byId('dsParallel').hidden=op!=='parallel';
 form.querySelector('[type=submit]').textContent=op==='progress'?'بررسی مجدد':'اجرا';
 for(const side of sides){
   const el=byId('ds-'+side);
   el.disabled=el.hidden=op==='progress'||(side==='source'?['stage','activate','parallel'].includes(op):['inspect','backup'].includes(op));
 }
 byId('dsArchive').hidden=op!=='stage';
 byId('dsPassword').hidden=['inspect','progress','transfer'].includes(op);
 byId('dsRecovery').hidden=op!=='transfer';
 if(op==='transfer'&&!field('recovery').value)
   field('recovery').value=Array.from(crypto.getRandomValues(new Uint8Array(16)),n=>n.toString(16).padStart(2,'0')).join('');
 if(['parallel','activate'].includes(op)&&prepared)field('password').value=prepared.password;
 else if(prepared&&field('password').value===prepared.password)field('password').value='';
 byId('dsRepeat').hidden=op!=='backup';
 byId('dsOffline').hidden=op!=='activate';
 field('offline').checked=false;
 field('password').disabled=byId('dsPassword').hidden;
 out.textContent='';
 if(op==='progress'){
   field('xray').value=field('openvpn').value='';
   field(node.kind).value=node.id;
   if(prepared)for(const k of ['xray','openvpn'])field(k).value=(prepared.nodes[k]||[]).join(' ');
   byId('dsReport').textContent='';
   byId('dsRegister').hidden=byId('dsConfirm').hidden=byId('dsEnd').hidden=true;
   task(()=>monitor('progress'));
   timer=setInterval(()=>{if(box.open&&!document.hidden&&byId('dsRegister').hidden)task(()=>monitor('progress'));},60000);
 }
}
field('op').onchange=display;
byId('dsCopy').onclick=async()=>{
 try{await navigator.clipboard.writeText(field('recovery').value);out.textContent='رمز کپی شد. آن را در جای امن نگه دارید.';}
 catch{field('recovery').select();out.textContent='رمز انتخاب شد. آن را کپی کنید.';}
};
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
   const errors={
   'SSH storage unavailable':'ذخیره‌سازی کلید روی پنل در دسترس نیست. ورود مستقیم همچنان ممکن است.',
   'invalid private key':'فایل یا متن کلید خصوصی معتبر و بدون گذرواژه لازم است.',
   'SSH key name required':'نام کوتاهی برای کلید وارد کنید.',
   'SSH key name taken':'این نام قبلاً استفاده شده است.',
   'SSH key missing':'کلید انتخابی پیدا نشد. پنجره را دوباره باز کنید.',
   'SSH fingerprint changed':'هویت سرور هنگام اتصال تغییر کرد. اتصال متوقف شد.',
   'public SSH address required':'آدرس IPv4 عمومی و پورت SSH را وارد کنید.',
   'check SSH details and prerequisites':'آدرس IPv4 و تنظیمات SSH را بررسی کنید.',
   'selected node not on source':'نود انتخابی روی این مبدأ پیدا نشد.',
   'no Digitsell agents found':'هیچ نود دیجیتسل روی مبدأ پیدا نشد.',
   'wrong password or damaged backup':'رمز انتقال یا بکاپ اشتباه است یا فایل آسیب دیده است.',
   'a migration is already staged':'مقصد قبلاً آماده شده است. مرحله راه‌اندازی را انتخاب کنید.',
   'destination is not empty':'مقصد خالی نیست. یک سرور خالی انتخاب کنید.',
   'same source and destination':'آدرس مبدأ و مقصد باید متفاوت باشد.',
   'SSH authentication failed':'ورود رد شد. نام کاربر، رمز یا کلید و مجاز بودن روش ورود را بررسی کنید.',
   'SSH privileges required':'از root یا کاربری با sudo بدون رمز استفاده کنید.',
   'Python required':'روی سرور Python 3 نصب کنید.',
   'SSH port timeout':'پورت SSH از سمت پنل پاسخ نداد. هنوز رمز یا کلید آزمایش نشده است. پورت و دسترسی IP پنل را بررسی کنید.',
   'SSH port refused':'اتصال رد شد. پورت و فعال بودن سرویس SSH را بررسی کنید.',
   'SSH network unreachable':'از پنل به این آدرس مسیر شبکه در دسترس نیست.',
   'SSH host key unavailable':'پورت باز است ولی شناسه Ed25519 میزبان دریافت نشد. سرویس SSH روی این پورت را بررسی کنید.',
   'SSH handshake timeout':'زمان دریافت شناسه SSH به پایان رسید. ورود انجام نشد.',
   'SSH tools unavailable':'ابزار SSH روی پنل قابل اجرا نیست.',
   'invalid host key':'پاسخ هویت میزبان معتبر نیست. اتصال متوقف شد.',
   'panel SSH key unavailable':'کلید اختصاصی هنوز روی میزبان پنل نصب نشده است.',
   'SSH or remote operation failed':'ورود SSH یا اجرای دستور روی سرور ناموفق بود. روش ورود و دسترسی root را بررسی کنید.'};
   throw Error(errors[result.error]||result.error);
 }
 return result.result;
}
async function task(fn){
 if(busy)return;
 busy=true;form.inert=true;byId('dsNext').hidden=true;out.textContent='در حال اجرا…';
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
   const action=field('op').value, password=action==='inspect'?'':action==='transfer'?field('recovery').value:field('password').value;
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
     payload[side]=await connection(side);
   }
   if(['transfer','backup'].includes(action)){
     out.textContent='در حال شناسایی نودها…';
     const found=await api({...node,action:'inspect',source:payload.source});
     const message=action==='transfer'?'رمز انتقال را ذخیره کرده‌اید؟ همه نودهای زیر روی مقصد آماده می‌شوند. مبدأ روشن می‌ماند.':'از همه نودهای زیر بکاپ گرفته شود؟';
     if(!confirm(message+'\n'+describe(found))){out.textContent='عملیات لغو شد.';return;}
     if(action==='transfer'){
       out.textContent='در حال آزمون دسترسی مقصد…';
       await api({action:'test',host:payload.target});
     }
   }
   out.textContent=action==='activate'?'در حال راه‌اندازی و بررسی سرویس‌ها…':'در حال پردازش… این پنجره را باز نگه دارید.';
   const result=await api(payload,file);
   if(action==='inspect')nextStep('transfer','ادامه با افزودن سرور جدید');
   if(['transfer','stage'].includes(action)){
     prepared={password,nodes:result};
     field('old').value=payload.source?.ip||'';
     field('new').value=payload.target.ip;
     if(result.wireguard)nextStep('activate','بررسی شرایط راه‌اندازی مستقل');
     else nextStep('progress','ادامه با پایش انتقال');
   }
   if(action==='parallel'){out.textContent='مقصد راه‌اندازی شد. پیش از تغییر IP گزینهٔ پایش را انتخاب کنید.';nextStep('progress','پایش انتقال');return;}
   out.textContent=({inspect:'نودهای شناسایی‌شده',backup:'دانلود بکاپ آغاز شد.',stage:'مقصد آماده است. سرویس‌ها هنوز فعال نیستند.',transfer:'مقصد آماده و هنوز غیرفعال است. '+(result?.wireguard?'برای راه‌اندازی، بازیابی مستقل را انتخاب کنید.':'برای ادامه، پایش انتقال را انتخاب کنید.'),activate:'سرویس‌ها فعال‌اند. اتصال کاربران را بررسی کنید.'})[action]+
    (result?'\n'+describe(result):'');
 });
};
box.querySelector('.btn-close').onclick=()=>{if(!busy)box.close();};
box.oncancel=e=>{if(busy)e.preventDefault();};
box.onclose=()=>{prepared=null;clearInterval(timer);form.reset();out.textContent='';};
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
     keys=[];fillKeys();
     task(async()=>{
       keys=await api({action:'keyList'});fillKeys();
       if(keys.length)for(const s of sides){
         field(s+'method').value='saved';field(s+'method').onchange();
         if(keys.length===1){field(s+'saved').value=keys[0].id;field(s+'saved').onchange();}
       }
       out.textContent='';
     });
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
