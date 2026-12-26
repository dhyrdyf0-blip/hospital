// Run against the same disposable PHP/MariaDB server used by authentication.cjs.
const assert=require('node:assert/strict');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {randomBytes}=require('node:crypto');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
assert.equal(process.env.SHIFA_TEST_WRITES,'1');
assert(/^hospital_(?:auth|acceptance|workflow)_test_[a-f0-9]+$/.test(process.env.DB_NAME||''),'Requires disposable test database');
const base=(process.env.SHIFA_BASE_URL||'').replace(/\/$/,'');
assert(/^http:\/\/(?:127\.0\.0\.1|localhost):\d+(?:\/[^?#]*)?$/.test(base),'Requires local test server');
const php=process.env.SHIFA_PHP||'php';
const db=(code,...args)=>JSON.parse(execFileSync(php,['-r','require "config/database.php"; '+code,...args],{cwd:path.resolve(__dirname,'..'),encoding:'utf8'}));
const query=(sql,args=[])=>db('$s=$pdo->prepare($argv[1]);$s->execute(json_decode($argv[2],true));echo json_encode($s->fetchAll());',sql,JSON.stringify(args));
const suffix=randomBytes(4).toString('hex');
const password='RxTest!'+randomBytes(12).toString('hex')+'Aa9';
const fixture=db(String.raw`
$tag=$argv[1];$pw=password_hash($argv[2],PASSWORD_DEFAULT);
$insert=function($sql,$args)use($pdo){$pdo->prepare($sql)->execute($args);return (int)$pdo->lastInsertId();};
$department=(int)$pdo->query('SELECT id FROM departments WHERE archived_at IS NULL ORDER BY id LIMIT 1')->fetchColumn();$specialty=(int)$pdo->query('SELECT id FROM specialties WHERE archived_at IS NULL ORDER BY id LIMIT 1')->fetchColumn();
$ids=[];
foreach(['doctor','doctor','pharmacist'] as $i=>$role){$username='qrx_'.$tag.'_'.$i;$id=$insert('INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,?)',['QA RX '.$i,$username,$pw,$role]);$ids[]=$id;if($role==='doctor'){$doctors[]=$insert('INSERT INTO doctors(user_id,department_id,specialty_id,full_name) VALUES(?,?,?,?)',[$id,$department,$specialty,'QA RX '.$i]);}}
$patient=$insert('INSERT INTO patients(patient_number,full_name,gender) VALUES(?,?,?)',['QARX-'.$tag,'QA RX Patient '.$tag,'male']);
$record=$insert('INSERT INTO medical_records(patient_id,doctor_id,diagnosis,prescription) VALUES(?,?,?,?)',[$patient,$doctors[0],'Synthetic diagnosis','Legacy note '.$tag]);
$m1=$insert('INSERT INTO medicines(name,quantity,dispensing_unit) VALUES(?,?,?)',['QA RX A '.$tag,10,'قرص']);
$m2=$insert('INSERT INTO medicines(name,quantity,dispensing_unit) VALUES(?,?,?)',['QA RX B '.$tag,2,'عبوة']);
echo json_encode(compact('record','m1','m2'));
`,suffix,password);
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{})});
 try {
  const login=async i=>{
   const context=await browser.newContext();const p=await context.newPage();
   await p.goto(`${base}/auth/login.php`);
   await p.getByLabel('اسم المستخدم').fill(`qrx_${suffix}_${i}`);
   await p.getByLabel('كلمة المرور').fill(password);
   await Promise.all([p.waitForURL(`${base}/dashboard/index.php`),p.getByRole('button',{name:'دخول إلى النظام'}).click()]);
   return p;
  };
  const doctor=await login(0),other=await login(1),pharmacist=await login(2);
  const clinical=`${base}/medical_records/prescription.php?record_id=${fixture.record}`;
  assert.equal((await other.goto(clinical)).status(),403,'different doctor cannot read prescription');
  assert.equal((await pharmacist.goto(clinical)).status(),403,'pharmacist has no clinical record route');
  assert.equal((await doctor.goto(`${base}/pharmacy/queue.php`)).status(),403,'doctor cannot open the pharmacy queue');
  assert.equal((await doctor.goto(clinical)).status(),200);
  assert((await doctor.locator('main').innerText()).includes(`Legacy note ${suffix}`),'old free-text prescription remains visible');
  const choose=async(index,medicine,queryText,quantity)=>{
   const field=doctor.locator('select[name="rx_medicine[]"]').nth(index);
   const wrapper=doctor.locator('select[name="rx_medicine[]"] + .ts-wrapper .ts-control').nth(index);
   await wrapper.click();const dropdown=doctor.locator('.shifa-select-dropdown:visible');await dropdown.waitFor({state:'visible'});
   await dropdown.locator('.dropdown-input').fill(queryText);
   await dropdown.locator(`.option[data-value="${medicine}"]`).click();
   assert.equal(await field.inputValue(),String(medicine));
   await doctor.locator('input[name="rx_quantity[]"]').nth(index).fill(String(quantity));
  };
  await choose(0,fixture.m1,`QA RX A ${suffix}`,3);
  await choose(1,fixture.m2,`QA RX B ${suffix}`,4);
  await doctor.locator('select[name="rx_action"]').selectOption('approve');
  await Promise.all([doctor.waitForNavigation(),doctor.getByRole('button',{name:'حفظ الوصفة'}).click()]);
  const rx=query('SELECT id,status FROM prescriptions WHERE medical_record_id=?',[fixture.record])[0];
  assert(rx&&rx.status==='approved','structured prescription is approved through UI');
  const qty=()=>query('SELECT quantity FROM medicines WHERE id IN (?,?) ORDER BY id',[fixture.m1,fixture.m2]).map(r=>Number(r.quantity));
  assert.deepEqual(qty(),[10,2],'no stock deducted at approval');
  await pharmacist.goto(`${base}/pharmacy/queue.php?dispensing_q=QA+RX+Patient+${suffix}`);
  const url=`${base}/pharmacy/dispense.php?id=${rx.id}`;
  await pharmacist.locator(`a[href$="/pharmacy/dispense.php?id=${rx.id}"]`).click();
  assert.equal(pharmacist.url(),url);
  assert((await pharmacist.locator('main').innerText()).includes('غير كافٍ'));
  const token=await pharmacist.locator('[name="csrf"]').inputValue();
  pharmacist.once('dialog',d=>d.accept());
  await Promise.all([pharmacist.waitForNavigation(),pharmacist.getByRole('button',{name:'تأكيد الصرف'}).click()]);
  assert((await pharmacist.locator('.alert.danger').innerText()).includes('الرصيد لا يكفي'));
  assert.deepEqual(qty(),[10,2],'shortage leaves all stock intact');
  query('UPDATE medicines SET quantity=5 WHERE id=?',[fixture.m2]);
  await pharmacist.reload();
  pharmacist.once('dialog',d=>d.accept());
  await Promise.all([pharmacist.waitForURL(`${base}/pharmacy/queue.php`),pharmacist.getByRole('button',{name:'تأكيد الصرف'}).click()]);
  assert.deepEqual(qty(),[7,1]);
  assert.equal(query('SELECT status FROM prescriptions WHERE id=?',[rx.id])[0].status,'dispensed');
  await pharmacist.goto(url);
  assert.equal(await pharmacist.getByRole('button',{name:'تأكيد الصرف'}).count(),0,'dispensed state read-only');
  assert.equal((await pharmacist.request.post(url,{form:{csrf:'bad'},maxRedirects:0})).status(),419,'CSRF protected');
  assert.equal((await pharmacist.request.post(url,{form:{csrf:token},maxRedirects:0})).status(),302,'duplicate submit safe');
  assert.deepEqual(qty(),[7,1]);
  assert.equal(query('SELECT COUNT(*) n FROM medicine_stock_movements WHERE prescription_item_id IN (SELECT id FROM prescription_items WHERE prescription_id=?)',[rx.id])[0].n,2);
  console.log('PASS: browser prescription selection/approval, ownership and pharmacy role boundaries, old notes, queue, shortage rollback, dispensing, repeat submission, movement and CSRF.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
