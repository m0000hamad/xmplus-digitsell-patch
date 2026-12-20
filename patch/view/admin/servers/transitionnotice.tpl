{literal}
<aside id="ds-shutdown-notices" dir="rtl" aria-live="polite" style="position:fixed;inset:auto 1rem 1rem auto;width:min(25rem,calc(100vw - 2rem));max-height:70vh;overflow:auto;z-index:1085" hidden></aside>
<script>
(function(){
  const area=document.getElementById('ds-shutdown-notices');
  const dismissed=new Set();
  let pending=false;
  function show(items){
    area.replaceChildren();
    for(const item of items){
      if(dismissed.has(item.key))continue;
      const box=document.createElement('section');
      box.className='alert alert-success shadow border p-3 mb-2';
      const close=document.createElement('button');
      close.type='button';
      close.className='btn-close float-start';
      close.setAttribute('aria-label','بستن اعلان');
      close.onclick=()=>{dismissed.add(item.key);box.remove();area.hidden=!area.childElementCount;};
      const message=document.createElement('p');
      message.style.whiteSpace='pre-line';
      message.textContent=item.text;
      const link=document.createElement('a');
      link.href='/admin/servers';
      link.className='alert-link';
      link.textContent='بررسی زنده در بخش بکاپ و انتقال';
      box.append(close,message,link);
      area.append(box);
      try {
        const seen='ds.shutdown.'+item.key;
        if('Notification' in window && Notification.permission==='granted' && !localStorage.getItem(seen)){
          new Notification('دیجیتسل • پایان پایش انتقال',{body:'وضعیت خاموشی سرور قبلی را در پنل بررسی کنید.',tag:seen});
          localStorage.setItem(seen,'1');
        }
      } catch(e){}
    }
    area.hidden=!area.childElementCount;
  }
  async function check(){
    if(pending)return;
    pending=true;
    const controller=new AbortController();
    const timeout=setTimeout(()=>controller.abort(),12000);
    try {
      const reply=await fetch('/xmplus-patch.php?do=migration.notices',{cache:'no-store',signal:controller.signal});
      const data=await reply.json();
      show(data.ok && Array.isArray(data.notices)?data.notices:[]);
    }catch(e){show([]);}
    finally{clearTimeout(timeout);pending=false;}
  }
  check();
  setInterval(check,30000);
  document.addEventListener('visibilitychange',()=>{if(!document.hidden){show([]);check();}});
})();
</script>
{/literal}
