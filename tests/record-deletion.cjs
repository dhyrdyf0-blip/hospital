// Requires the disposable database created by tests/authentication.cjs.
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
assert.equal(process.env.SHIFA_TEST_WRITES,'1');
assert(/^hospital_auth_test_[a-f0-9]+$/.test(process.env.DB_NAME||''));
const db=(code,...args)=>JSON.parse(execFileSync(process.env.SHIFA_PHP||'php',['-r','require "config/database.php"; '+code,...args],{cwd:require('node:path').resolve(__dirname,'..'),encoding:'utf8'}));
const query=(sql,args=[])=>db('$s=$pdo->prepare($argv[1]);$s->execute(json_decode($argv[2],true));echo json_encode($s->fetchAll());',sql.replace(/\bFROM (users|departments|patients|doctors|lab_tests|medicines|rooms|appointments|medical_records|lab_requests|admissions|invoices|payments)\b/g,'FROM (SELECT * FROM $1 WHERE archived_at IS NULL) AS active_rows'),JSON.stringify(args));
const fixtures=db(String.raw`
function fixture(PDO $pdo,string $table,array $values): int {
 $pdo->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($values)).') VALUES ('.implode(',',array_fill(0,count($values),'?')).')')->execute(array_values($values));
 return (int)$pdo->lastInsertId();
}
$department=fixture($pdo,'departments',['name'=>'QA DELETE DEPARTMENT']);
$linkedDepartment=fixture($pdo,'departments',['name'=>'QA KEEP DEPARTMENT']);
$patient=fixture($pdo,'patients',['patient_number'=>'QA-DELETE-P','full_name'=>'ملف اختبار الحذف','gender'=>'male']);
$doctor=fixture($pdo,'doctors',['department_id'=>$linkedDepartment,'full_name'=>'طبيب اختبار الحذف']);
$unusedDoctor=fixture($pdo,'doctors',['department_id'=>$linkedDepartment,'full_name'=>'طبيب دون علاقات']);
$appointment=fixture($pdo,'appointments',['patient_id'=>$patient,'doctor_id'=>$doctor,'appointment_date'=>'2035-01-01','appointment_time'=>'10:00']);
$record=fixture($pdo,'medical_records',['patient_id'=>$patient,'doctor_id'=>$doctor,'diagnosis'=>'سجل اختبار الحذف']);
$lab=fixture($pdo,'lab_requests',['patient_id'=>$patient,'doctor_id'=>$doctor,'test_id'=>1]);
$medicine=fixture($pdo,'medicines',['name'=>'QA DELETE MED','quantity'=>4,'unit_price'=>5]);
$invoice=fixture($pdo,'invoices',['patient_id'=>$patient,'total_amount'=>10]);
$paidInvoice=fixture($pdo,'invoices',['patient_id'=>$patient,'total_amount'=>10,'paid_amount'=>5,'status'=>'partial']);
$payment=fixture($pdo,'payments',['invoice_id'=>$paidInvoice,'amount'=>5]);
$room=fixture($pdo,'rooms',['room_number'=>'QA-DELETE-ROOM','status'=>'occupied']);
$admission=fixture($pdo,'admissions',['patient_id'=>$patient,'room_id'=>$room,'admission_date'=>'2026-01-01']);
$user=fixture($pdo,'users',['full_name'=>'حساب للحذف','username'=>'qa_delete_user','password'=>password_hash($argv[1],PASSWORD_DEFAULT),'role'=>'reception']);
$linkedUser=fixture($pdo,'users',['full_name'=>'حساب مرتبط بطبيب','username'=>'qa_keep_user','password'=>password_hash($argv[1],PASSWORD_DEFAULT),'role'=>'doctor']);
$pdo->prepare('UPDATE doctors SET user_id=? WHERE id=?')->execute([$linkedUser,$doctor]);
$roleUser=fixture($pdo,'users',['full_name'=>'حساب اختبار الصلاحيات','username'=>'qa_delete_role','password'=>password_hash($argv[1],PASSWORD_DEFAULT),'role'=>'reception']);
echo json_encode(compact('department','linkedDepartment','patient','doctor','unusedDoctor','appointment','record','lab','medicine','invoice','paidInvoice','payment','room','admission','user','linkedUser','roleUser'));
`,process.env.SHIFA_TEST_PASSWORD);
const base=process.env.SHIFA_BASE_URL;
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{})});
 try {
  const context=await browser.newContext();const page=await context.newPage();
  const login=async(p,user)=>{await p.goto(`${base}/auth/login.php`);await p.getByLabel('اسم المستخدم').fill(user);await p.getByLabel('كلمة المرور').fill(process.env.SHIFA_TEST_PASSWORD);await Promise.all([p.waitForURL(`${base}/dashboard/index.php`),p.getByRole('button',{name:'دخول إلى النظام'}).click()]);};
  await login(page,'admin');
  const cases=[['departments',fixtures.department,'departments'],['doctors',fixtures.unusedDoctor,'doctors'],['appointments',fixtures.appointment,'appointments'],['medical_records',fixtures.record,'medical_records'],['laboratory',fixtures.lab,'lab_requests'],['pharmacy',fixtures.medicine,'medicines'],['billing',fixtures.invoice,'invoices'],['admissions',fixtures.admission,'admissions'],['auth',fixtures.user,'users']];
  const submit=async(module,id)=>{
   const response=await page.goto(`${base}/${module}/delete.php?id=${id}`);assert.equal(response.status(),200);
   const csrf=await page.locator('[name=csrf]').inputValue();
   return page.request.post(`${base}/${module}/delete.php?id=${id}`,{form:{csrf},maxRedirects:0});
  };
  // Protected links remain intact; no other table is deleted as a side effect.
  for(const [module,id,table] of [['departments',fixtures.linkedDepartment,'departments'],['doctors',fixtures.doctor,'doctors'],['billing',fixtures.paidInvoice,'invoices'],['auth',fixtures.linkedUser,'users'],['patients',fixtures.patient,'patients']]) {
   const response=await submit(module,id);assert.equal(response.status(),200);
   assert((await response.text()).includes('alert danger'));
   assert.equal(query(`SELECT id FROM ${table} WHERE id=?`,[id]).length,1);
  }
  assert.equal(query('SELECT id FROM payments WHERE id=?',[fixtures.payment]).length,1);
  assert.equal(query('SELECT user_id FROM doctors WHERE id=?',[fixtures.doctor])[0].user_id,fixtures.linkedUser);
  assert.equal((await page.goto(`${base}/auth/delete.php?id=1`)).status(),409,'Cannot delete current administrator');
  const forbiddenContext=await browser.newContext();const member=await forbiddenContext.newPage();await login(member,'qa_delete_role');
  for(const [module,id,table] of cases) {
   const url=`${base}/${module}/delete.php?id=${id}`;
   assert.equal((await member.goto(url)).status(),403);
   assert.equal((await member.request.post(url,{form:{csrf:'bad'}})).status(),403);
   await page.goto(`${base}/${module}/${module==='auth'?'users':'index'}.php`);
   assert.equal(await page.locator(`a[href$="/${module}/delete.php?id=${id}"]`).count(),1,'Admin delete icon visible');
   await page.goto(url);assert.equal(query(`SELECT id FROM ${table} WHERE id=?`,[id]).length,1,'GET is read-only');
   await page.getByRole('link',{name:'إلغاء والعودة',exact:true}).click();assert.equal(query(`SELECT id FROM ${table} WHERE id=?`,[id]).length,1,'Cancel is read-only');
   await page.goto(url);const csrf=await page.locator('[name=csrf]').inputValue();
   assert.equal((await page.request.post(url,{form:{csrf:'bad'}})).status(),419);
   assert.equal(query(`SELECT id FROM ${table} WHERE id=?`,[id]).length,1,'CSRF failure cannot delete');
   assert.equal((await page.request.fetch(url,{method:'PUT'})).status(),405);
   const deleted=await page.request.post(url,{form:{csrf},maxRedirects:0});assert.equal(deleted.status(),302,`${module}: archive succeeds`);
   assert.equal(query(`SELECT id FROM ${table} WHERE id=?`,[id]).length,0);
   assert.equal((await page.goto(url)).status(),404);
   assert.equal((await page.request.post(url,{form:{csrf}})).status(),404,'Repeat deletion safely rejected');
  }
  assert.equal(query('SELECT status FROM rooms WHERE id=?',[fixtures.room])[0].status,'available','Active admission removal releases room');
  // An ended admission must not free a room occupied by a later patient.
  const ended=db(String.raw`$pdo->prepare("UPDATE rooms SET status='occupied' WHERE id=?")->execute([$argv[1]]);$pdo->prepare("INSERT INTO admissions(patient_id,room_id,admission_date,discharge_date,status) VALUES(?,?,?,?,'discharged')")->execute([$argv[2],$argv[1],'2025-01-01','2025-01-03']);echo json_encode((int)$pdo->lastInsertId());`,String(fixtures.room),String(fixtures.patient));
  assert.equal((await submit('admissions',ended)).status(),302);
  assert.equal(query('SELECT status FROM rooms WHERE id=?',[fixtures.room])[0].status,'occupied');
  // Bad/incomplete legacy room data must not free a room with another active admission.
  const shared=db(String.raw`$ids=[];for($i=0;$i<2;$i++){$pdo->prepare("INSERT INTO admissions(patient_id,room_id,admission_date) VALUES(?,?,?)")->execute([$argv[2],$argv[1],'2026-01-01']);$ids[]=(int)$pdo->lastInsertId();}echo json_encode($ids);`,String(fixtures.room),String(fixtures.patient));
  assert.equal((await submit('admissions',shared[0])).status(),302);assert.equal(query('SELECT status FROM rooms WHERE id=?',[fixtures.room])[0].status,'occupied');
  assert.equal((await submit('admissions',shared[1])).status(),302);assert.equal(query('SELECT status FROM rooms WHERE id=?',[fixtures.room])[0].status,'available');
  // Deleting an unused account invalidates its existing authenticated session.
  const activeId=db(String.raw`$pdo->prepare('INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,?)')->execute(['حساب للحذف أثناء الدخول','qa_delete_active',password_hash($argv[1],PASSWORD_DEFAULT),'admin']);echo json_encode((int)$pdo->lastInsertId());`,process.env.SHIFA_TEST_PASSWORD);
  const active=await forbiddenContext.newPage();await member.goto(`${base}/auth/logout.php`);await login(active,'qa_delete_active');
  assert.equal((await submit('auth',activeId)).status(),302);await active.goto(`${base}/patients/index.php`);assert(active.url().endsWith('/auth/login.php'));
  assert.equal(query("SELECT COUNT(*) AS total FROM users WHERE role='admin' AND is_active=1")[0].total,1,'The original administrator remains available');
  for(const width of [320,390,1280]) {await page.setViewportSize({width,height:900});await page.goto(`${base}/billing/delete.php?id=${fixtures.paidInvoice}`);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);}
  console.log('PASS: archive controls across all remaining modules, successful archives, admin-only GET/POST, CSRF, confirmation/cancel, method/ID/repeat handling, linked-record protection, paid invoices, user protection/revocation and atomic room consistency.');
 } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
