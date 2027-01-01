const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const tpl = require('node:fs').readFileSync('patch/view/admin/servers/profiledomains.tpl','utf8');
(async () => {
  const browser = await chromium.launch({channel:'chrome',headless:true});
  try {
    const page = await browser.newPage();
    page.setDefaultTimeout(4000);
    page.on('pageerror', console.error);
    let billing = {enabled:true, ports:{1:443,2:8443}, rates:{1:1,2:4}};
    await page.route('**/*', route => {
      const req = route.request();
      if (req.isNavigationRequest()) return route.fulfill({contentType:'text/html; charset=utf-8',
        body:'<div class="row"><input id="address" value="host.example"></div><div class="row"><input id="speedlimit" value="3080"></div>'+tpl});
      if (req.method()==='POST') billing=JSON.parse(new URLSearchParams(req.postData()).get('billing'));
      return route.fulfill({json:{ok:true,billing, profiles:[],names:{1:'A',2:'B'},domains:{}}});
    });
    await page.goto('https://fixture.invalid/admin/server/11/edit',{waitUntil:'networkidle'});
    const speeds = page.getByLabel(/Mbps/);
    assert.equal(await speeds.count(),2);
    assert(await page.locator('#speedlimit').isHidden());
    await page.getByText(/3080/).last().click();
    assert.equal(await speeds.first().inputValue(),'3080');
    await speeds.last().fill('50');
    await page.locator('button.btn-primary').click();
    await page.getByText(/ذخیره شد/).waitFor();
    assert.deepEqual(billing.speeds,{1:'3080',2:'50'});
    await page.reload({waitUntil:'networkidle'});
    assert.equal(await speeds.last().inputValue(),'50');
    await page.getByRole('checkbox').uncheck();
    assert(await speeds.first().isHidden());
    assert(await page.locator('#speedlimit').isVisible());
    console.log('PASS split speeds, save, reload, native fallback');
  } finally { await browser.close(); }
})();
