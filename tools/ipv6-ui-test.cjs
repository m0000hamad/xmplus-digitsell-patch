const {chromium}=require('playwright'),assert=require('node:assert/strict');
(async()=>{
 const b=await chromium.launch({channel:'chrome'});
 try{
 const p=await b.newPage();p.setDefaultTimeout(4000);
 let body;
 p.on('dialog',d=>d.accept());
 await p.route('**/*',r=>{
 if(r.request().isNavigationRequest())return r.fulfill({contentType:'text/html; charset=utf-8',body:require('fs').readFileSync('patch/view/admin/servers/ipv6.tpl','utf8')});
 if(r.request().method()==='POST'){body=new URLSearchParams(r.request().postData());return r.fulfill({json:{ok:true}})}
 return r.fulfill({json:{ok:true,token:'test',nodes:[{name:'old',key:'xray-1',state:[]},{name:'test',key:'wg-2',state:{at:1,host:'sample',dev:'eth0'},live:true,pending:!!body},{name:'native',key:'xray-25',state:{at:1,host:'sample',enabled:true,address:'2001:db8::1',route:true,toggle:true},live:true,pending:body?.get('op')==='disable'}]}});
 });
 await p.goto('https://panel.invalid/');await p.waitForSelector('option',{state:'attached'});
 assert(await p.isDisabled('[data-action]'));await p.selectOption('select','wg-2');await p.click('[data-action]');
 await p.getByText(/در انتظار اجرای/).waitFor();
 assert.equal(body.get('node'),'wg-2');assert.equal(body.get('op'),'enable');assert(await p.isDisabled('[data-action]'));
 await p.selectOption('select','xray-25');
 assert(await p.isHidden('[data-action]'));
 await p.click('[data-disable]');await p.getByText(/در انتظار اجرای/).waitFor();
 assert.equal(body.get('op'),'disable');assert.equal(body.get('node'),'xray-25');
 console.log('IPv6 UI passed');
 }finally{await b.close()}
})()
