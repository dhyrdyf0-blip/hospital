// Run against an isolated test database: deliberately sends one invalid write and one duplicate.
const assert = require('node:assert/strict');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
assert.equal(process.env.SHIFA_TEST_WRITES, '1');
const base = process.env.SHIFA_BASE_URL;
assert(base && process.env.SHIFA_TEST_PASSWORD);
(async()=>{
 const browser = await chromium.launch({headless:true, executablePath:process.env.CHROMIUM_PATH});
 try {
  const page = await browser.newPage();
  for (const code of [400,401,403,404,405,419,422,429,500,503]) {
   const response = await page.goto(`${base}/errors/index.php?code=${code}`);
   assert.equal(response.status(),code);
   assert.equal(await page.locator('.error-code').innerText(),String(code));
  }
  assert.equal((await page.goto(`${base}/missing-page-${Date.now()}`)).status(),404);
  assert.equal((await page.goto(`${base}/database/schema.sql`)).status(),403);
  assert.equal((await page.goto(`${base}/database/create_admin.php`)).status(),403);
  await page.goto(`${base}/auth/errors.php`);
  assert(page.url().endsWith('/auth/login.php'));
  await page.getByLabel('اسم المستخدم').fill(process.env.SHIFA_TEST_USERNAME || 'admin');
  await page.getByLabel('كلمة المرور').fill(process.env.SHIFA_TEST_PASSWORD);
  await Promise.all([page.waitForURL(`${base}/dashboard/index.php`),page.getByRole('button',{name:'دخول إلى النظام'}).click()]);
  await page.goto(`${base}/departments/create.php`);
  const csrf = await page.locator('[name=csrf]').inputValue();
  const name = 'ERROR-QA-'+Date.now();
  await page.request.post(`${base}/departments/index.php`,{form:{csrf,name,description:'synthetic'}});
  const duplicate = await page.request.post(`${base}/departments/index.php`,{form:{csrf,name,description:'synthetic'}});
  const text = await duplicate.text();
  const reference = text.match(/رقم التتبع: ([a-f0-9]{16})/);
  assert(reference,'Caught write error must show tracking ID');
  assert(text.includes('قيمة مكررة'));
  await page.goto(`${base}/auth/errors.php`);
  assert((await page.locator('main').innerText()).includes(reference[1]));
  assert(!(await page.locator('main').innerText()).includes(name));
  // Malformed input is rejected by validation while preserving a safe form response.
  const failure = await page.request.post(`${base}/patients/index.php`,{form:{csrf,'patient_number[]':'private-should-not-be-logged'}});
  assert.equal(failure.status(),200);
  const failureText = await failure.text();
  assert(failureText.includes('قيمة غير صالحة'));
  assert(!failureText.includes('Stack trace') && !failureText.includes('/workspace/'));
  const badCsrf = await page.request.post(`${base}/departments/index.php`,{form:{name:'no token'}});
  assert.equal(badCsrf.status(),419);
  console.log('PASS: 10 error pages, routed 404, denied schema/reset endpoint, protected log viewer, duplicate write reason/tracking, safe log, safe invalid-input response, CSRF rejection.');
 } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
