// Run through tests/authentication.cjs against its disposable database only.
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
assert.equal(process.env.SHIFA_TEST_WRITES,'1');
assert(/^hospital_auth_test_[a-f0-9]+$/.test(process.env.DB_NAME||''),'Requires the isolated authentication test database');
const php=process.env.SHIFA_PHP||'php';
const db=(code,...args)=>JSON.parse(execFileSync(php,['-r','require "config/database.php"; '+code,...args],{cwd:require('node:path').resolve(__dirname,'..'),encoding:'utf8'}));
const fixtures=db(String.raw`
$ids=[];
foreach ([['departments',['name'=>'QA EDIT DEPARTMENT']],['patients',['patient_number'=>'QA-EDIT-P1','full_name'=>'مريض تعديل أول','gender'=>'male']],['patients',['patient_number'=>'QA-EDIT-P2','full_name'=>'مريض تعديل ثان','gender'=>'female']],['doctors',['department_id'=>1,'full_name'=>'طبيب تعديل أول','specialization'=>'عام']],['doctors',['department_id'=>1,'full_name'=>'طبيب تعديل ثان','specialization'=>'عام']],['medicines',['name'=>'QA EDIT MED','quantity'=>10,'unit_price'=>'5.00']]] as [$table,$values]) {
 $pdo->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($values)).') VALUES ('.implode(',',array_fill(0,count($values),'?')).')')->execute(array_values($values));
 $ids[]=(int)$pdo->lastInsertId();
}
[$department,$p1,$p2,$d1,$d2,$medicine]=$ids;
foreach ([[$d1,'qa_edit_doctor'],[$d2,'qa_edit_doctor2']] as [$doctorId,$username]) {
 $pdo->prepare('INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,?)')->execute([$username,$username,password_hash($argv[1],PASSWORD_DEFAULT),'doctor']);
 $pdo->prepare('UPDATE doctors SET user_id=?,specialty_id=1,specialization=? WHERE id=?')->execute([(int)$pdo->lastInsertId(),'الطب العام',$doctorId]);
}
$pdo->prepare('INSERT INTO appointments(patient_id,doctor_id,appointment_date,appointment_time) VALUES(?,?,?,?)')->execute([$p1,$d1,'2030-01-01','10:00']);$appointment=(int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO appointments(patient_id,doctor_id,appointment_date,appointment_time) VALUES(?,?,?,?)')->execute([$p2,$d1,'2030-01-01','11:00']);
$pdo->prepare('INSERT INTO medical_records(patient_id,doctor_id,diagnosis) VALUES(?,?,?)')->execute([$p1,$d1,'تشخيص أولي']);$record=(int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO lab_requests(patient_id,doctor_id,test_id) VALUES(?,?,1)')->execute([$p1,$d1]);$lab=(int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO invoices(patient_id,total_amount,paid_amount,status) VALUES(?,100,20,?)')->execute([$p1,'partial']);$invoice=(int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO payments(invoice_id,amount) VALUES(?,20)')->execute([$invoice]);
$pdo->exec("UPDATE rooms SET status=CASE WHEN id IN (1,3) THEN 'occupied' ELSE 'available' END");
$pdo->prepare('INSERT INTO admissions(patient_id,room_id,admission_date) VALUES(?,1,?)')->execute([$p1,'2026-01-01']);$admission=(int)$pdo->lastInsertId();
echo json_encode(compact('department','p1','p2','d1','d2','medicine','appointment','record','lab','invoice','admission'));
`,process.env.SHIFA_TEST_PASSWORD);
const query=(sql,args=[])=>db('$s=$pdo->prepare($argv[1]);$s->execute(json_decode($argv[2],true));echo json_encode($s->fetchAll());',sql.replace(/\bFROM (users|departments|patients|doctors|lab_tests|medicines|rooms|appointments|medical_records|lab_requests|admissions|invoices|payments)\b/g,'FROM (SELECT * FROM $1 WHERE archived_at IS NULL) AS active_rows'),JSON.stringify(args));
const base=process.env.SHIFA_BASE_URL;
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{})});
 try {
  const page=await browser.newPage();
  const login=async(p,user)=>{
   await p.goto(`${base}/auth/login.php`);await p.getByLabel('اسم المستخدم').fill(user);await p.getByLabel('كلمة المرور').fill(process.env.SHIFA_TEST_PASSWORD);
   await Promise.all([p.waitForURL(`${base}/dashboard/index.php`),p.getByRole('button',{name:'دخول إلى النظام'}).click()]);
  };
  await login(page,'admin');
  const form=async(module,id)=>{
   assert.equal((await page.goto(`${base}/${module}/edit.php?id=${id}`)).status(),200);
   return page.locator('form.form-grid').evaluate(f=>Object.fromEntries(new FormData(f)));
  };
  const save=async(module,id,changes)=>{
   const data=await form(module,id);
   return page.request.post(`${base}/${module}/edit.php?id=${id}`,{form:{...data,...changes},maxRedirects:0});
  };
  for(const [module,id,table,field,value] of [
   ['departments',fixtures.department,'departments','name','QA EDIT RENAMED'],
   ['doctors',fixtures.d1,'doctors','phone','0590000000'],
   ['appointments',fixtures.appointment,'appointments','notes','موعد معدل'],
   ['medical_records',fixtures.record,'medical_records','diagnosis','تشخيص معدل'],
   ['laboratory',fixtures.lab,'lab_requests','result','نتيجة معدلة'],
   ['pharmacy',fixtures.medicine,'medicines','quantity','15'],
   ['billing',fixtures.invoice,'invoices','total_amount','120.00'],
   ['admissions',fixtures.admission,'admissions','admission_date','2026-01-02']
  ]) {
   const response=await save(module,id,{[field]:value});assert.equal(response.status(),302,`${module}: update succeeds`);
   assert.equal(String(query(`SELECT ${field} FROM ${table} WHERE id=?`,[id])[0][field]),value);
   await page.goto(`${base}/${module}/index.php`);
   assert.equal(await page.locator(`a[href$="/${module}/edit.php?id=${id}"]`).count(),1,'Edit link visible in list');
   assert.equal((await page.goto(`${base}/${module}/edit.php?id=0`)).status(),404);
   const data=await form(module,id);const csrf=await page.request.post(`${base}/${module}/edit.php?id=${id}`,{form:{...data,csrf:'bad'}});assert.equal(csrf.status(),419);
  }
  assert.equal((await save('appointments',fixtures.appointment,{appointment_time:'11:00'})).status(),200);
  assert.equal(query('SELECT appointment_time FROM appointments WHERE id=?',[fixtures.appointment])[0].appointment_time,'10:00:00');
  let rejected=await save('billing',fixtures.invoice,{total_amount:'10'});assert.equal(rejected.status(),200);assert((await rejected.text()).includes('أقل من المبلغ المدفوع'));
  assert.equal(query('SELECT total_amount FROM invoices WHERE id=?',[fixtures.invoice])[0].total_amount,'120.00');
  assert.equal((await save('billing',fixtures.invoice,{total_amount:'20'})).status(),302);assert.equal(query('SELECT status FROM invoices WHERE id=?',[fixtures.invoice])[0].status,'paid');
  assert.equal((await save('pharmacy',fixtures.medicine,{quantity:'-1'})).status(),200);assert.equal(query('SELECT quantity FROM medicines WHERE id=?',[fixtures.medicine])[0].quantity,15);
  assert.equal((await save('admissions',fixtures.admission,{room_id:'2'})).status(),302);
  assert.deepEqual(query('SELECT status FROM rooms WHERE id IN (1,2) ORDER BY id').map(r=>r.status),['available','occupied']);
  assert.equal((await save('admissions',fixtures.admission,{room_id:'3'})).status(),200);
  assert.equal(query('SELECT room_id FROM admissions WHERE id=?',[fixtures.admission])[0].room_id,2);
  const patientData=await form('patients',fixtures.p2);
  await page.locator('[name=full_name]').fill('مريض معدل');await page.locator('[name=phone]').fill('0591234567');
  await Promise.all([page.waitForURL(`${base}/patients/index.php`),page.getByRole('button',{name:'حفظ التعديلات'}).click()]);
  assert.equal(query('SELECT full_name FROM patients WHERE id=?',[fixtures.p2])[0].full_name,'مريض معدل');
  assert.equal((await save('patients',fixtures.p2,{patient_number:'QA-EDIT-P1'})).status(),200);
  assert.equal((await save('patients',fixtures.p2,{birth_date:'2026-02-30'})).status(),200);
  assert.equal((await save('patients',fixtures.p2,{birth_date:''})).status(),302);
  assert.equal(query('SELECT birth_date FROM patients WHERE id=?',[fixtures.p2])[0].birth_date,null);
  for(const width of [320,390,1280]) {
   await page.setViewportSize({width,height:1000});await form('patients',fixtures.p1);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
   await page.getByRole('link',{name:'إلغاء والعودة',exact:true}).click();assert(page.url().endsWith('/patients/index.php'));
  }
  const deleteData=async(id)=>{
   assert.equal((await page.goto(`${base}/patients/delete.php?id=${id}`)).status(),200);
   return page.locator('[name=csrf]').inputValue();
  };
  let token=await deleteData(fixtures.p1);assert.equal(query('SELECT id FROM patients WHERE id=?',[fixtures.p1]).length,1,'GET confirmation cannot delete');
  assert.equal((await page.request.post(`${base}/patients/delete.php?id=${fixtures.p1}`,{form:{csrf:'bad'}})).status(),419);
  rejected=await page.request.post(`${base}/patients/delete.php?id=${fixtures.p1}`,{form:{csrf:token}});assert((await rejected.text()).includes('مرتبط'));
  assert.equal(query('SELECT id FROM patients WHERE id=?',[fixtures.p1]).length,1,'Related patient preserved');
  const fresh=query("INSERT INTO patients(patient_number,full_name,gender) VALUES('QA-DELETE-UNLINKED','ملف للحذف','male')");
  const deleteId=query("SELECT id FROM patients WHERE patient_number='QA-DELETE-UNLINKED'")[0].id;
  token=await deleteData(deleteId);
  assert.equal((await page.request.post(`${base}/patients/delete.php?id=${deleteId}`,{form:{csrf:token},maxRedirects:0})).status(),302);
  assert.equal(query('SELECT id FROM patients WHERE id=?',[deleteId]).length,0);
  // Permission boundaries are checked with independent browser sessions.
  for(const [role,allowed,denied] of [['reception','patients','medical_records'],['doctor','medical_records','departments'],['pharmacist','pharmacy','patients'],['lab','laboratory','billing'],['accountant','billing','doctors']]) {
   const username='qa_edit_'+role;
   if(role!=='doctor') db('$pdo->prepare("INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,?)")->execute([$argv[1],$argv[1],password_hash($argv[2],PASSWORD_DEFAULT),$argv[3]]);echo "true";',username,process.env.SHIFA_TEST_PASSWORD,role);
   const context=await browser.newContext();const member=await context.newPage();await login(member,username);
   const ids={patients:fixtures.p1,medical_records:fixtures.record,pharmacy:fixtures.medicine,laboratory:fixtures.lab,billing:fixtures.invoice,departments:fixtures.department,doctors:fixtures.d1};
   assert.equal((await member.goto(`${base}/${allowed}/edit.php?id=${ids[allowed]}`)).status(),200);
   assert.equal((await member.goto(`${base}/${denied}/edit.php?id=${ids[denied]}`)).status(),403);
   assert.equal((await member.goto(`${base}/patients/delete.php?id=${fixtures.p1}`)).status(),403);
   await context.close();
  }
  console.log('PASS: editing across nine modules, visible actions, persistence, invalid/missing IDs, CSRF, patient duplicate/date checks and archive protections, slot conflicts, invoice paid totals/status, room transfer/rollback, mobile layout and role boundaries.');
 } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
