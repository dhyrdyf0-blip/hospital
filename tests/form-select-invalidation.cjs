// Browser-level test of the actual local select enhancer without PHP or database dependencies.
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const root=path.resolve(__dirname,'..');
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH ? {executablePath:process.env.CHROMIUM_PATH}: {})});
 try {
  const page=await browser.newPage({viewport:{width:390,height:844}});
  const errors=[];page.on('pageerror',error=>errors.push(error.message));
  await page.setContent(`<html lang="ar" dir="rtl"><body><h1 tabindex="0">اختبار الاختيار</h1><form method="post" class="form-grid"><label>المريض<select required name="patient_id"><option value="">اختر</option><option value="41">أحمد الاختبار</option><option value="42">اسم آخر</option></select></label><button type="submit">حفظ</button></form></body></html>`);
  await page.addStyleTag({path:path.join(root,'assets/vendor/tom-select/tom-select.default.min.css')});
  await page.addStyleTag({path:path.join(root,'assets/css/style.css')});
  await page.addScriptTag({path:path.join(root,'assets/vendor/tom-select/tom-select.complete.min.js')});
  await page.addScriptTag({path:path.join(root,'assets/js/main.js')});
  await page.evaluate(()=>{window.saves=[];document.querySelector('form').addEventListener('submit',e=>{e.preventDefault();window.saves.push(new FormData(e.target).get('patient_id'));});document.dispatchEvent(new Event('DOMContentLoaded'));});
  const select=page.locator('[name="patient_id"]');
  const widget=page.locator('select + .ts-wrapper .ts-control');
  const open=async()=>{
    // A failed submit deliberately focuses the invalid widget. Move focus outside
    // first, as a user can, so the next click is an explicit fresh search.
    await page.locator('h1').click();
    await page.locator('.shifa-select-dropdown:visible').waitFor({state:'hidden'});
    await widget.click();
    const menu=page.locator('.shifa-select-dropdown:visible');
    await menu.waitFor({state:'visible'});
    return menu;
  };
  const submit=()=>page.locator('button').click();
  let menu=await open();
  await menu.locator('.dropdown-input').fill('أحمد');
  assert.equal(await select.inputValue(),'','typing before selection does not populate an ID');
  await page.keyboard.press('Escape'); await submit();
  assert.deepEqual(await page.evaluate(()=>window.saves),[],'arbitrary text cannot submit');
  assert.equal(await select.evaluate(el=>el.validity.valid),false);
  menu=await open();
  await menu.locator('.dropdown-input').fill('أحمد');await menu.locator('.option[data-value="41"]').click();
  assert.equal(await select.inputValue(),'41');
  menu=await open();
  await menu.locator('.dropdown-input').fill('اسم لا يوجد');
  assert.equal(await select.inputValue(),'','stale ID cleared immediately, even before debounced search');
  await page.keyboard.press('Escape'); await submit();
  assert.deepEqual(await page.evaluate(()=>window.saves),[],'dismissed search cannot submit previous selection');
  assert.equal(await select.evaluate(el=>el.validity.valid),false);
  menu=await open();
  await menu.locator('.dropdown-input').fill('اسم آخر');
  await menu.locator('.option[data-value="42"]').click();
  assert.equal(await select.inputValue(),'42');
  await submit(); assert.deepEqual(await page.evaluate(()=>window.saves),['42'],'actual selected ID is submitted');
  assert.deepEqual(errors,[]);
  console.log('PASS: actual select enhancer rejects unselected text, synchronously clears stale ID, and submits explicit result.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
