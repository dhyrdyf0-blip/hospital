// Requires the disposable integration DB, an existing test admin and PHP test server.
// Run only in tests/authentication.cjs or the equivalent isolated CI harness.
const assert=require('node:assert/strict');
const {randomBytes}=require('node:crypto');
const {execFileSync}=require('node:child_process');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const root=require('node:path').resolve(__dirname,'..');
const base=(process.env.SHIFA_BASE_URL||'').replace(/\/$/,'');
assert.equal(process.env.SHIFA_TEST_WRITES,'1');
assert(/^hospital_(?:auth_)?test_[a-f0-9]+$/.test(process.env.DB_NAME||''),'isolated test DB required');
assert(['http://127.0.0.1','http://localhost'].includes(new URL(base).origin.replace(/:\d+$/,'')),'loopback test server required');
assert(process.env.SHIFA_TEST_PASSWORD,'test password required');
const php=process.env.SHIFA_PHP||'php';
const db=(code,...args)=>JSON.parse(execFileSync(php,['-r','require "config/database.php"; '+code,...args],{cwd:root,encoding:'utf8'}));
const query=(sql,args=[])=>db('$s=$pdo->prepare($argv[1]);$s->execute(json_decode($argv[2],true));echo json_encode($s->fetchAll());',sql,JSON.stringify(args));
const tag='QA-FORMS-'+randomBytes(5).toString('hex');
const ids=db(String.raw`
$tag=$argv[1];
$pdo->prepare('INSERT INTO patients(patient_number,full_name,gender,phone,address) VALUES(?,?,?,?,?)')->execute([$tag,'مريض تجريبي','male','1234567890123456789012345','عنوان طويل '.str_repeat('تجريبي ',25)]);$patient=(int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO departments(name) VALUES(?)')->execute([$tag.' القسم أ']);$depA=(int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO departments(name) VALUES(?)')->execute([$tag.' القسم ب']);$depB=(int)$pdo->lastInsertId();
$s=$pdo->prepare('INSERT INTO rooms(room_number,department_id,room_type,status) VALUES(?,?,?,?)');
$s->execute([$tag,$depA,'مفردة','available']);$roomA=(int)$pdo->lastInsertId();
$s->execute([$tag,$depB,'مزدوجة','available']);$roomB=(int)$pdo->lastInsertId();
$s->execute([$tag.'-L',null,null,'available']);$legacy=(int)$pdo->lastInsertId();
$s->execute([$tag.'-O',$depA,'مفردة','occupied']);$occupied=(int)$pdo->lastInsertId();
$blocked=false;try {$s->execute([$tag,$depA,'مزدوجة','available']);}catch(PDOException $e){$blocked=(int)$e->errorInfo[1]===1062;}
if(!$blocked)throw new RuntimeException('Duplicate number in same department accepted');
require_once 'database/migrations/rooms.php';
hospital_rooms_migrate($pdo);hospital_rooms_migrate($pdo);
if($pdo->query('SELECT department_id FROM rooms WHERE id='.$legacy)->fetchColumn()!==null)throw new RuntimeException('Legacy mapping guessed');
echo json_encode(compact('patient','depA','depB','roomA','roomB','legacy','occupied'));
`,tag);
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{})});
 try {
  const page=await browser.newPage();
  await page.goto(`${base}/auth/login.php`);
  await page.getByLabel('اسم المستخدم').fill(process.env.SHIFA_TEST_USERNAME||'admin');
  await page.getByLabel('كلمة المرور').fill(process.env.SHIFA_TEST_PASSWORD);
  await Promise.all([page.waitForURL(`${base}/dashboard/index.php`),page.getByRole('button',{name:'دخول إلى النظام'}).click()]);
  for(const width of [1280,1024,390,320]) {
   await page.setViewportSize({width,height:900});
   await page.goto(`${base}/patients/index.php?patients_q=${encodeURIComponent(tag)}`);
   const table=page.locator('#table-patients');
   assert.equal(await table.locator('tbody tr').count(),1);
   const edit=table.locator(`a[href$="patients/edit.php?id=${ids.patient}"]`);
   const archive=table.locator(`a[href$="patients/delete.php?id=${ids.patient}"]`);
   for(const action of [edit,archive]) {
    await action.scrollIntoViewIfNeeded();
    const bounds=await action.boundingBox();
    assert(bounds && bounds.x>=-1 && bounds.x+bounds.width<=width+1,`Action inaccessible at ${width}px`);
   }
   assert(await table.evaluate(element=>element.scrollWidth<=element.clientWidth+1),'patient table requires no horizontal scrolling');
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'patient page requires no horizontal scrolling');
   await edit.click();assert(page.url().includes(`patients/edit.php?id=${ids.patient}`));
  }
  await page.goto(`${base}/admissions/create.php`);
  const option= id=>page.locator(`select[name="room_id"] option[value="${id}"]`);
  assert.match(await option(ids.roomA).textContent(),/القسم أ.*مفردة/);
  assert.match(await option(ids.roomB).textContent(),/القسم ب.*مزدوجة/);
  assert.match(await option(ids.legacy).textContent(),/القسم غير معيّن.*النوع غير معيّن/);
  assert.equal(await option(ids.occupied).count(),0,'occupied room excluded from new admissions');
  const data=async()=>page.locator('form.form-grid').evaluate(form=>Object.fromEntries(new FormData(form)));
  let form=await data();assert(form.csrf);
  for(const invalid of ['not-a-room','9999999999',String(ids.occupied)]) {
   const result=await page.request.post(`${base}/admissions/index.php`,{form:{...form,patient_id:String(ids.patient),room_id:invalid}});
   assert.equal(query('SELECT id FROM admissions WHERE patient_id=?',[ids.patient]).length,0,'invalid or occupied room must not save');
  }
  await page.goto(`${base}/admissions/create.php`);
  const choose=async(name,value)=>{
   const control=page.locator(`select[name="${name}"] + .ts-wrapper .ts-control`);
   await control.click();
   const dropdown=page.locator('.shifa-select-dropdown:visible');
   // Some fixtures may exceed maxOptions; query by exact displayed option label.
   const label=await page.locator(`select[name="${name}"] option[value="${value}"]`).textContent();
   await dropdown.locator('.dropdown-input').fill(label);
   await dropdown.locator(`.option[data-value="${value}"]`).click();
   await dropdown.waitFor({state:'hidden'});
  };
  await choose('patient_id',ids.patient);await choose('room_id',ids.roomB);
  assert.equal(await page.locator('[name="room_id"]').inputValue(),String(ids.roomB));
  await page.locator('select[name="room_id"] + .ts-wrapper .ts-control').click();
  await page.locator('.shifa-select-dropdown:visible .dropdown-input').fill('لا توجد غرفة مطابقة');
  assert.equal(await page.locator('[name="room_id"]').inputValue(),'','editing search clears the old ID');
  await page.keyboard.press('Escape');
  await page.locator('h1').click();
  await page.waitForFunction(()=>[...document.querySelectorAll('.shifa-select-dropdown')].every(dropdown=>getComputedStyle(dropdown).display==='none'));
  assert.equal(await page.locator('[name="room_id"]').inputValue(),'');
  assert.equal(await page.locator('[name="room_id"]').evaluate(el=>el.validity.valid),false);
  await page.locator('.form-actions button').click();
  assert(page.url().endsWith('/admissions/create.php'),'unselected text prevented save');
  assert.equal(query('SELECT id FROM admissions WHERE patient_id=?',[ids.patient]).length,0);
  // Reload clears the intentionally invalid pending query before selecting the actual desired ID.
  page.once('dialog',dialog=>dialog.accept());await page.reload();
  await choose('patient_id',ids.patient);await choose('room_id',ids.roomB);
  await Promise.all([page.waitForURL(`${base}/admissions/index.php`),page.locator('.form-actions button').click()]);
  const admission=query('SELECT id,room_id FROM admissions WHERE patient_id=?',[ids.patient]);
  assert.equal(admission.length,1);assert.equal(Number(admission[0].room_id),ids.roomB,'selected room ID persisted, not same-number room');
  assert.equal(query('SELECT status FROM rooms WHERE id=?',[ids.roomB])[0].status,'occupied');
  await page.goto(`${base}/admissions/edit.php?id=${admission[0].id}`);
  assert.equal(await page.locator('[name="room_id"]').inputValue(),String(ids.roomB),'current occupied room retained on edit');
  await page.goto(`${base}/admissions/discharge.php?id=${admission[0].id}`);
  assert.match(await page.locator('.record-summary').innerText(),/القسم ب.*مزدوجة/);
  await Promise.all([page.waitForURL(`${base}/admissions/index.php`),page.locator('form[method="post"] button').click()]);
  assert.equal(query('SELECT status FROM rooms WHERE id=?',[ids.roomB])[0].status,'available','discharge still restores room availability');
  await page.goto(`${base}/admissions/room-department.php`);
  await choose('room_id',ids.legacy);await choose('department_id',ids.depA);
  await Promise.all([page.waitForURL(`${base}/admissions/index.php`),page.locator('.form-actions button').click()]);
  assert.equal(Number(query('SELECT department_id FROM rooms WHERE id=?',[ids.legacy])[0].department_id),ids.depA,'explicit manual mapping persisted');
  console.log('PASS: required IDs, responsive patient actions at four widths, room department/type labels and uniqueness, preserved legacy room, room eligibility, tampered POST rejection, selected room ID, admission/discharge, explicit admin mapping and repeated migration.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
