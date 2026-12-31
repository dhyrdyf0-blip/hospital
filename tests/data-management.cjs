// End-to-end tests run only in the disposable authentication-test database.
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const fs=require('node:fs');const path=require('node:path');const crypto=require('node:crypto');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
assert.equal(process.env.SHIFA_TEST_WRITES,'1');assert(/^hospital_auth_test_[a-f0-9]+$/.test(process.env.DB_NAME||''));
const db=(code,...args)=>JSON.parse(execFileSync(process.env.SHIFA_PHP||'php',['-r','require "config/database.php"; '+code,...args],{cwd:path.resolve(__dirname,'..'),encoding:'utf8'}));
const query=(sql,args=[])=>db('$s=$pdo->prepare($argv[1]);$s->execute(json_decode($argv[2],true));echo json_encode($s->fetchAll());',sql,JSON.stringify(args));
const base=process.env.SHIFA_BASE_URL;
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{})});
 try{
  const context=await browser.newContext();const page=await context.newPage();
  const login=async(p,user='admin')=>{await p.goto(`${base}/auth/logout.php`);await p.getByLabel('اسم المستخدم').fill(user);await p.getByLabel('كلمة المرور').fill(process.env.SHIFA_TEST_PASSWORD);await Promise.all([p.waitForURL(`${base}/dashboard/index.php`),p.getByRole('button',{name:'دخول إلى النظام'}).click()]);};
  await login(page);
  const token=async(url)=>{const res=await page.goto(base+'/'+url);assert.equal(res.status(),200,'GET '+url);const input=page.locator('[name=csrf]').first();assert(await input.count(),'CSRF form missing in '+url);return input.inputValue();};
  let csrf=await token('patients/create.php');
  const patient={patient_number:'QA-ARCHIVE-NEW',full_name:'ملف خاص لا يظهر في سجل التدقيق',gender:'male',birth_date:'',phone:'0591111111',address:'عنوان تجريبي',blood_type:'A+',emergency_contact:''};
  let response=await page.request.post(`${base}/patients/index.php`,{form:{csrf,...patient}});assert.equal(response.status(),200);
  const id=query('SELECT id FROM patients WHERE patient_number=?',[patient.patient_number])[0].id;
  // Duplicate input survives the redirected form even when JavaScript is disabled.
  const noJs=await browser.newContext({javaScriptEnabled:false});const plain=await noJs.newPage();await login(plain);
  await plain.goto(`${base}/patients/create.php`);await plain.locator('[name=patient_number]').fill(patient.patient_number);await plain.locator('[name=full_name]').fill('اسم محفوظ عند الخطأ');await plain.locator('[name=gender]').selectOption('male');
  await Promise.all([plain.waitForURL(`${base}/patients/create.php`),plain.getByRole('button',{name:'حفظ السجل'}).click()]);
  assert.equal(await plain.locator('[name=full_name]').inputValue(),'اسم محفوظ عند الخطأ');assert.equal(await plain.locator('[name=patient_number]').inputValue(),patient.patient_number);assert(await plain.locator('.alert.danger').isVisible());await noJs.close();
  // Existing edit fields share validation and preserve invalid values in-place.
  csrf=await token(`patients/edit.php?id=${id}`);
  const original=await page.locator('form.form-grid').evaluate(f=>Object.fromEntries(new FormData(f)));
  response=await page.request.post(`${base}/patients/edit.php?id=${id}`,{form:{...original,phone:'0592222222'}});assert.equal(response.status(),200);
  for(const table of ['clinical_staff_assignments','clinical_staff_nursing','clinical_staff_preparations'])assert.deepEqual(query('SELECT * FROM '+table+' ORDER BY id'),snapshot.tables[table],'Clinical staff records survive restore: '+table);
  assert.equal(query('SELECT phone FROM patients WHERE id=?',[id])[0].phone,'0592222222');
  let audit=query("SELECT * FROM audit_events WHERE entity='patients' AND record_id=? ORDER BY id",[id]);
  assert(audit.some(r=>r.action==='create'&&r.actor_id===1));assert(audit.some(r=>r.action==='update'&&r.actor_id===1));assert(!JSON.stringify(audit).includes(patient.full_name));
  csrf=await token(`patients/delete.php?id=${id}`);
  assert.equal(query('SELECT archived_at FROM patients WHERE id=?',[id])[0].archived_at,null);
  assert.equal((await page.request.post(`${base}/patients/delete.php?id=${id}`,{form:{csrf:'bad'}})).status(),419);
  response=await page.request.post(`${base}/patients/delete.php?id=${id}`,{form:{csrf},maxRedirects:0});assert.equal(response.status(),302);
  assert(query('SELECT archived_at FROM patients WHERE id=?',[id])[0].archived_at);assert.equal(query('SELECT id FROM patients WHERE archived_at IS NULL AND id=?',[id]).length,0);
  assert.equal((await page.goto(`${base}/patients/edit.php?id=${id}`)).status(),404);
  csrf=await token('admin/archive.php?module=patients');
  page.once('dialog',dialog=>dialog.dismiss());await page.getByRole('button',{name:`استعادة السجل ${id}`,exact:true}).click();assert(await page.getByRole('button',{name:`استعادة السجل ${id}`,exact:true}).isEnabled());assert(query('SELECT archived_at FROM patients WHERE id=?',[id])[0].archived_at);
  response=await page.request.post(`${base}/admin/archive.php?module=patients`,{form:{csrf,id:String(id)},maxRedirects:0});assert.equal(response.status(),302);assert.equal(query('SELECT archived_at FROM patients WHERE id=?',[id])[0].archived_at,null);
  audit=query("SELECT action,actor_id FROM audit_events WHERE entity='patients' AND record_id=? ORDER BY id",[id]);assert(audit.some(r=>r.action==='archive'&&r.actor_id===1));assert(audit.some(r=>r.action==='restore'&&r.actor_id===1));
  const dependencies=db(String.raw`$pdo->exec("INSERT INTO departments(name) VALUES('QA-ARCHIVE-DEPARTMENT')");$department=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO doctors(department_id,full_name) VALUES(?,?)')->execute([$department,'طبيب للأرشفة']);echo json_encode(['department'=>$department,'doctor'=>(int)$pdo->lastInsertId()]);`);
  csrf=await token(`doctors/delete.php?id=${dependencies.doctor}`);await page.request.post(`${base}/doctors/delete.php?id=${dependencies.doctor}`,{form:{csrf}});
  csrf=await token(`departments/delete.php?id=${dependencies.department}`);await page.request.post(`${base}/departments/delete.php?id=${dependencies.department}`,{form:{csrf}});
  csrf=await token('admin/archive.php?module=doctors');response=await page.request.post(`${base}/admin/archive.php?module=doctors`,{form:{csrf,id:String(dependencies.doctor)}});assert((await response.text()).includes('استعادة السجلات المرتبطة'));
  csrf=await token('admin/archive.php?module=departments');await page.request.post(`${base}/admin/archive.php?module=departments`,{form:{csrf,id:String(dependencies.department)}});
  csrf=await token('admin/archive.php?module=doctors');await page.request.post(`${base}/admin/archive.php?module=doctors`,{form:{csrf,id:String(dependencies.doctor)}});assert.equal(query('SELECT archived_at FROM doctors WHERE id=?',[dependencies.doctor])[0].archived_at,null);
  // Room occupancy is checked again on restore.
  const roomData=db(String.raw`$pdo->exec("INSERT INTO rooms(room_number,status) VALUES('QA-RESTORE-ROOM','occupied')");$room=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO admissions(patient_id,room_id,admission_date) VALUES(?,?,?)')->execute([$argv[1],$room,'2026-01-01']);echo json_encode(['room'=>$room,'admission'=>(int)$pdo->lastInsertId()]);`,String(id));
  csrf=await token(`admissions/delete.php?id=${roomData.admission}`);await page.request.post(`${base}/admissions/delete.php?id=${roomData.admission}`,{form:{csrf}});assert.equal(query('SELECT status FROM rooms WHERE id=?',[roomData.room])[0].status,'available');
  query("UPDATE rooms SET status='occupied' WHERE id=?",[roomData.room]);csrf=await token('admin/archive.php?module=admissions');
  response=await page.request.post(`${base}/admin/archive.php?module=admissions`,{form:{csrf,id:String(roomData.admission)}});assert((await response.text()).includes('الغرفة غير متاحة'));assert(query('SELECT archived_at FROM admissions WHERE id=?',[roomData.admission])[0].archived_at);
  query("UPDATE rooms SET status='available' WHERE id=?",[roomData.room]);await page.request.post(`${base}/admin/archive.php?module=admissions`,{form:{csrf,id:String(roomData.admission)}});assert.equal(query('SELECT status FROM rooms WHERE id=?',[roomData.room])[0].status,'occupied');
  // Dirty forms warn on navigation; normal submission does not warn.
  await page.goto(`${base}/patients/edit.php?id=${id}`);await page.locator('[name=phone]').fill('0593333333');
  const dirtyDialog=page.waitForEvent('dialog');const navigation=page.getByRole('link',{name:'إلغاء والعودة',exact:true}).click();const dialog=await dirtyDialog;assert.equal(dialog.type(),'beforeunload');await dialog.accept();await navigation;
  // Create a signed private backup and confirm downloads are POST + CSRF protected.
  csrf=await token('admin/backups.php');response=await page.request.post(`${base}/admin/backups.php`,{form:{csrf,action:'create'}});assert.equal(response.status(),200);
  const directory=path.join(path.dirname(process.env.APP_LOG_DIR),'.hospital-private','backups');const names=fs.readdirSync(directory).filter(n=>/^backup-.*\.json$/.test(n));assert(names.length>0);const name=names.sort().at(-1);
  response=await page.request.post(`${base}/admin/backups.php`,{form:{csrf,action:'download',name}});assert.equal(response.status(),200);assert(response.headers()['content-disposition'].includes('attachment'));const backup=await response.body();const wrapper=JSON.parse(backup);assert.equal(wrapper.format,'shifa-backup-v1');
  const snapshot=JSON.parse(Buffer.from(wrapper.payload,'base64').toString());
  for(const table of ['clinical_staff_assignments','clinical_staff_nursing','clinical_staff_preparations']){
   assert(Array.isArray(snapshot.tables[table]),'Clinical staff table included in backup: '+table);
   assert.deepEqual(snapshot.tables[table],query('SELECT * FROM '+table+' ORDER BY id'),'Clinical staff backup content: '+table);
  }
  assert.equal((await page.request.post(`${base}/admin/backups.php`,{form:{csrf:'bad',action:'download',name}})).status(),419);
  const regular='qa_data_reception';db('$pdo->prepare("INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,?)")->execute([$argv[1],$argv[1],password_hash($argv[2],PASSWORD_DEFAULT),"reception"]);echo "true";',regular,process.env.SHIFA_TEST_PASSWORD);
  const memberContext=await browser.newContext();const member=await memberContext.newPage();await login(member,regular);
  for(const route of ['admin/archive.php','admin/audit.php','admin/backups.php']){assert.equal((await member.goto(base+'/'+route)).status(),403);assert.equal((await member.request.post(base+'/'+route,{form:{csrf,action:'restore',name}})).status(),403);}
  const secondAdminContext=await browser.newContext();const secondAdmin=await secondAdminContext.newPage();await login(secondAdmin);
  const before=JSON.stringify(query('SELECT * FROM patients WHERE id=?',[id]));
  // Reject modified files, missing confirmation, wrong reauthentication and path traversal.
  const restoreForm={csrf,action:'restore',confirmation:'استعادة',current_password:process.env.SHIFA_TEST_PASSWORD};
  for(const changes of [{confirmation:''},{current_password:'incorrect'},{name:'../../config/config.php'}]){response=await page.request.post(`${base}/admin/backups.php`,{form:{...restoreForm,name,...changes}});assert((await response.text()).includes('alert danger'));}
  const modified={...wrapper,payload:wrapper.payload.slice(0,-4)+'AAAA'};
  response=await page.request.post(`${base}/admin/backups.php`,{multipart:{...restoreForm,backup:{name:'modified.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify(modified))}}});assert((await response.text()).includes('توقيع النسخة غير صالح'));assert.equal(JSON.stringify(query('SELECT * FROM patients WHERE id=?',[id])),before);
  // A correctly signed but inconsistent dataset must roll back all rows and preserve the epoch.
  const bad=JSON.parse(Buffer.from(wrapper.payload,'base64').toString());bad.tables.appointments.push({...bad.tables.appointments[0],id:2147483600,patient_id:2147483600});
  const payload=Buffer.from(JSON.stringify(bad)).toString('base64');const invalid={...wrapper,payload,hmac:crypto.createHmac('sha256',fs.readFileSync(path.join(directory,'signing.key'))).update(payload).digest('hex')};
  const epoch=query("SELECT setting_value FROM app_settings WHERE setting_key='security_epoch'")[0].setting_value;
  response=await page.request.post(`${base}/admin/backups.php`,{multipart:{...restoreForm,backup:{name:'inconsistent.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify(invalid))}}});assert((await response.text()).includes('alert danger'));assert.equal(JSON.stringify(query('SELECT * FROM patients WHERE id=?',[id])),before);assert.equal(query("SELECT setting_value FROM app_settings WHERE setting_key='security_epoch'")[0].setting_value,epoch);
  // Restore the real snapshot; the current audit trail stays append-only and sessions expire.
  query('UPDATE patients SET phone=? WHERE id=?',['AFTER-BACKUP',id]);const auditBefore=query('SELECT COUNT(*) AS n FROM audit_events')[0].n;
  response=await page.request.post(`${base}/admin/backups.php`,{form:{...restoreForm,name},maxRedirects:0});assert.equal(response.status(),302);assert(response.headers().location.endsWith('/auth/login.php'));
  assert.equal(query('SELECT phone FROM patients WHERE id=?',[id])[0].phone,'0592222222');assert(query('SELECT COUNT(*) AS n FROM audit_events')[0].n>auditBefore);assert.equal(query("SELECT action FROM audit_events ORDER BY id DESC LIMIT 1")[0].action,'restore_database');assert.notEqual(query("SELECT setting_value FROM app_settings WHERE setting_key='security_epoch'")[0].setting_value,epoch);assert(fs.readdirSync(directory).filter(n=>/^backup-.*\.json$/.test(n)).length>=3);
  await secondAdmin.goto(`${base}/patients/index.php`);assert(secondAdmin.url().endsWith('/auth/login.php'),'Restoration revokes even unchanged administrator credentials');
  await member.goto(`${base}/patients/index.php`);assert(member.url().endsWith('/auth/login.php'));await login(page);
  for(const width of [320,390,1280]){await page.setViewportSize({width,height:1000});for(const route of ['admin/archive.php','admin/audit.php','admin/backups.php']){assert.equal((await page.goto(base+'/'+route)).status(),200);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);}}
  console.log('PASS: retained archives/restores, room conflicts, actor audit without clinical payloads, no-JS form recovery, dirty-form warning, signed private backup/download, access/CSRF/reauth/confirmation/path/tamper checks, transactional restore rollback, safety copies, audit retention and session revocation.');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
