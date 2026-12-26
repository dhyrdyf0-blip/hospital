// Integration: use only the disposable database and PHP server of authentication.cjs.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
assert.equal(process.env.SHIFA_TEST_WRITES,'1');
assert(/^hospital_auth_test_[a-f0-9]+$/.test(process.env.DB_NAME||''),'isolated test database required');
const base = process.env.SHIFA_BASE_URL;
assert(/^http:\/\/127\.0\.0\.1:\d+(?:\/shifa_hospital)?$/.test(base||''),'local test server required');
const php = process.env.SHIFA_PHP || 'php';
const db = (code,...args) => JSON.parse(execFileSync(php,['-r','require "config/database.php"; '+code,...args],{cwd:require('node:path').resolve(__dirname,'..'),encoding:'utf8'}));
const fixture = db(String.raw`
$pdo->prepare("INSERT INTO patients(patient_number,full_name,gender) VALUES(?,?,?)")->execute(['QA-BILL-001','مريض فاتورة اختباري','male']);
$patient=(int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO invoices(patient_id,total_amount,paid_amount,status,invoice_date) VALUES(?,100,0,'unpaid','2037-11-01')")->execute([$patient]);
$legacy=(int)$pdo->lastInsertId();
require_once 'database/migrations/billing.php';
hospital_billing_migrate($pdo);hospital_billing_migrate($pdo);
echo json_encode(compact('patient','legacy'));
`);
const query = (sql,args=[])=>db('$s=$pdo->prepare($argv[1]);$s->execute(json_decode($argv[2],true));echo json_encode($s->fetchAll());',sql,JSON.stringify(args));
const invoice = id=>query('SELECT * FROM invoices WHERE id=?',[id])[0];
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{})});
 try {
   const page=await browser.newPage();
   await page.goto(base+'/auth/login.php');
   await page.getByLabel('اسم المستخدم').fill('admin');
   await page.getByLabel('كلمة المرور').fill(process.env.SHIFA_TEST_PASSWORD);
   await Promise.all([page.waitForURL(base+'/dashboard/index.php'),page.getByRole('button',{name:'دخول إلى النظام'}).click()]);
   await page.goto(base+'/billing/view.php?id='+fixture.legacy);
   assert.match(await page.locator('main').innerText(),/فاتورة قديمة/);
   assert.equal(query('SELECT COUNT(*) n FROM invoice_items WHERE invoice_id=?',[fixture.legacy])[0].n,0);
   await page.goto(base+'/billing/create.php');
   const token=await page.locator('[name=csrf]').inputValue();
   let params=new URLSearchParams({csrf:token,action:'invoice',patient_id:String(fixture.patient),total_amount:'1'});
   for (const [key,values] of Object.entries({'service_name[]':['معاينة طبية','خدمة مختبر'],'service_quantity[]':['2','1'],'service_unit_price[]':['12.35','30.20']}))
     for (const value of values) params.append(key,value);
   const encodedForm = body => ({data:body.toString(),headers:{'Content-Type':'application/x-www-form-urlencoded'},maxRedirects:0});
   const invalidCsrf=new URLSearchParams(params);invalidCsrf.set('csrf','bad');
   assert.equal((await page.request.post(base+'/billing/index.php',encodedForm(invalidCsrf))).status(),419);
   assert.equal(query('SELECT COUNT(*) n FROM invoices WHERE patient_id=?',[fixture.patient])[0].n,1,'bad CSRF must not create invoice');
   const created=await page.request.post(base+'/billing/index.php',encodedForm(params));
   assert.equal(created.status(),302);
   const id=Number(created.headers().location.match(/view\.php\?id=(\d+)/)[1]);
   assert.equal(invoice(id).total_amount,'54.90');assert.equal(invoice(id).status,'unpaid');
   assert.deepEqual(query('SELECT service_name,quantity,unit_price,line_total FROM invoice_items WHERE invoice_id=? ORDER BY id',[id]),[
      {service_name:'معاينة طبية',quantity:2,unit_price:'12.35',line_total:'24.70'},
      {service_name:'خدمة مختبر',quantity:1,unit_price:'30.20',line_total:'30.20'}
   ]);
   db('$pdo->prepare("UPDATE invoices SET invoice_date=? WHERE id=?")->execute(["2037-11-05",(int)$argv[1]]);echo "true";',String(id));
   await page.goto(base+'/billing/view.php?id='+id);
   assert.match(await page.locator('main').innerText(),/معاينة طبية/);
   assert.match(await page.locator('main').innerText(),/24.70/);
   const report=async remaining=>{
      await page.goto(base+'/reports/index.php?monthly_q=2037-11');
      const row=page.locator('#table-monthly tbody tr').filter({hasText:'2037-11'});
      assert.equal(await row.count(),1); assert.match(await row.locator('td').last().innerText(),new RegExp(remaining.replace('.','\\.')));
   };
   const payment=async amount=>{
      await page.goto(base+'/billing/payment.php?id='+id);
      return page.request.post(base+'/billing/index.php',{form:{csrf:await page.locator('[name=csrf]').inputValue(),action:'payment',invoice_id:String(id),amount,payment_method:'cash'},maxRedirects:0});
   };
   await report('154.90');
   assert.equal((await payment('10')).status(),302);assert.equal(invoice(id).status,'partial');assert.equal(invoice(id).paid_amount,'10.00');await report('144.90');
   // Attempt greater than outstanding; no payment inserted.
   const rejected=await payment('45.00');assert.equal(rejected.status(),302);assert.match(rejected.headers().location,/payment\.php/);
   assert.equal(invoice(id).paid_amount,'10.00');assert.equal(query('SELECT COUNT(*) n FROM payments WHERE invoice_id=?',[id])[0].n,1);
   // Structured invoice edit cannot use a tampered posted total or allow paid > total.
   await page.goto(base+'/billing/edit.php?id='+id);
   const editToken=await page.locator('[name=csrf]').inputValue();
   let edit=new URLSearchParams({csrf:editToken,patient_id:String(fixture.patient),total_amount:'100000'});
   edit.append('service_name[]','غير صالح');edit.append('service_quantity[]','1');edit.append('service_unit_price[]','1');
   const invalidEdit=await page.request.post(base+'/billing/edit.php?id='+id,encodedForm(edit));
   assert.equal(invalidEdit.status(),200);assert.match(await invalidEdit.text(),/أقل من المبلغ المدفوع/);
   assert.equal(invoice(id).total_amount,'54.90');
   assert.equal((await payment('44.90')).status(),302);assert.equal(invoice(id).status,'paid');assert.equal(invoice(id).paid_amount,'54.90');await report('100.00');
   assert.equal((await page.goto(base+'/billing/payment.php?id='+id)).status(),409);
   assert.equal(invoice(fixture.legacy).total_amount,'100.00');
   assert.equal(invoice(fixture.legacy).paid_amount,'0.00');
   assert.equal(query('SELECT COUNT(*) n FROM invoice_items WHERE invoice_id=?',[fixture.legacy])[0].n,0);
   await page.goto(base+'/billing/create.php');
   await page.getByRole('button',{name:'إضافة بند خدمة'}).click();
   assert.equal(await page.locator('.invoice-line').count(),2);
   await page.locator('.invoice-line').last().getByRole('button',{name:'حذف البند'}).click();
   assert.equal(await page.locator('.invoice-line').count(),1);
   console.log('PASS: structured invoice creation/calculation/view/invalid edit, unpaid/partial/overpayment/paid and month totals, migration and legacy preservation, line UI.');
 } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
