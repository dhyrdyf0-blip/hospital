// Acceptance tests for clinical workflow, disposable database and synthetic records only.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const {spawn,execFileSync} = require('node:child_process');
const {randomBytes} = require('node:crypto');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const root=path.resolve(__dirname,'..');
const password='Clinical!'+randomBytes(8).toString('hex')+'A7';
const database='hospital_clinical_test_'+randomBytes(6).toString('hex');
const temp=fs.mkdtempSync(path.join(os.tmpdir(),'hospital-clinical-'));
const php=process.env.SHIFA_PHP||'php';
const env={...process.env,DB_NAME:database,APP_BASE_URL:'/shifa_hospital',
  APP_INITIAL_ADMIN_PASSWORD:password,APP_LOG_DIR:path.join(temp,'private-logs')};
const db=(code,...args)=>execFileSync(php,['-r','require "config/database.php"; '+code,...args],{cwd:root,env,encoding:'utf8'});
const query=(sql,args=[])=>JSON.parse(db('$s=$pdo->prepare($argv[1]);$s->execute(json_decode($argv[2],true));echo json_encode($s->fetchAll());',sql,JSON.stringify(args)));
const exec=(sql,args=[])=>JSON.parse(db('$s=$pdo->prepare($argv[1]);$s->execute(json_decode($argv[2],true));echo json_encode((int)$pdo->lastInsertId());',sql,JSON.stringify(args)));
const pause=ms=>new Promise(resolve=>setTimeout(resolve,ms));
(async()=>{
 let server,browser,initialized=false;
 try{
  db('$pdo->exec("UPDATE users SET must_change_password=0 WHERE username=\'admin\'");');initialized=true;
  fs.mkdirSync(path.join(temp,'web'));fs.symlinkSync(root,path.join(temp,'web','shifa_hospital'),'dir');
  const socket=net.createServer();await new Promise(resolve=>socket.listen(0,'127.0.0.1',resolve));const port=socket.address().port;await new Promise(resolve=>socket.close(resolve));
  server=spawn(php,['-S','127.0.0.1:'+port,'-t',path.join(temp,'web'),path.join(root,'router.php')],{env,cwd:root,stdio:'ignore'});
  const base='http://127.0.0.1:'+port+'/shifa_hospital';
  for(let i=0;i<50;i++){try{if((await fetch(base+'/auth/login.php')).ok)break;}catch{}await pause(100);}
  browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{})});
  const login=async username=>{
    const context=await browser.newContext(),page=await context.newPage();
    await page.goto(base+'/auth/login.php');
    await page.locator('[name=username]').fill(username);
    await page.locator('[name=password]').fill(password);
    await Promise.all([page.waitForURL(base+'/dashboard/index.php'),page.locator('button[type=submit],form button').first().click()]);
    return page;
  };
  const admin=await login('admin');
  const empty=async (needsPatient,needsDoctor)=>{
    assert.equal((await admin.goto(base+'/appointments/create.php')).status(),200);
    const main=await admin.locator('main').innerText();
    assert.equal(main.includes('لا توجد ملفات مرضى متاحة'),needsPatient);
    assert.equal(main.includes('لا يوجد أطباء مؤهلون للحجز'),needsDoctor);
    assert.equal(await admin.locator('.form-actions button').isDisabled(),needsPatient||needsDoctor);
  };
  await empty(true,true);
  const p1=exec("INSERT INTO patients(patient_number,full_name,gender) VALUES('QA-CLIN-P1','المريض التجريبي الأول','male')");
  await empty(false,true);
  const dep=query('SELECT id FROM departments ORDER BY id LIMIT 1')[0].id;
  const specialty=query('SELECT id FROM specialties WHERE archived_at IS NULL ORDER BY id LIMIT 1')[0].id;
  const account=role=>Number(db('$pdo->prepare("INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,?)")->execute([$argv[1],$argv[1],password_hash($argv[2],PASSWORD_DEFAULT),$argv[3]]);echo $pdo->lastInsertId();',role[0],password,role[1]));
  const u1=account(['qa_clin_doctor1','doctor']),u2=account(['qa_clin_doctor2','doctor']),u3=account(['qa_clin_incomplete','doctor']);
  const d1=exec('INSERT INTO doctors(user_id,department_id,full_name,specialty_id) VALUES(?,?,?,?)',[u1,dep,'الطبيب التجريبي الأول',specialty]);
  const d2=exec('INSERT INTO doctors(user_id,department_id,full_name,specialty_id) VALUES(?,?,?,?)',[u2,dep,'الطبيب التجريبي الثاني',specialty]);
  const incomplete=exec('INSERT INTO doctors(user_id,full_name) VALUES(?,?)',[u3,'الطبيب غير المكتمل']);
  // Create the eligible v6 team for the existing physician's diagnosis test.
  const nUser=account(['qa_clin_assigned_nurse','nurse']),aUser=account(['qa_clin_assigned_assistant','physician_assistant']);
  const nProfile=exec('INSERT INTO staff_profiles(user_id,department_id) VALUES(?,?)',[nUser,dep]);
  const aProfile=exec('INSERT INTO staff_profiles(user_id,department_id) VALUES(?,?)',[aUser,dep]);
  exec('INSERT INTO clinical_staff_assignments(staff_profile_id,doctor_id) VALUES(?,?)',[nProfile,d1]);
  exec('INSERT INTO clinical_staff_assignments(staff_profile_id,doctor_id) VALUES(?,?)',[aProfile,d1]);
  exec('UPDATE patients SET archived_at=NOW() WHERE id=?',[p1]);
  await empty(true,false);
  exec('UPDATE patients SET archived_at=NULL WHERE id=?',[p1]);
  await empty(false,false);
  assert(!await admin.locator('select[name=doctor_id] option[value="'+incomplete+'"]').count(),'Incomplete doctor hidden from booking.');
  const p2=exec("INSERT INTO patients(patient_number,full_name,gender) VALUES('QA-CLIN-P2','المريض التجريبي الثاني','female')");
  const csrf=page=>page.locator('input[name=csrf]').first().inputValue();
  const post=async(page,url,form)=>page.request.post(base+url,{form:{csrf:await csrf(page),...form},maxRedirects:0});
  const appointment={patient_id:String(p1),doctor_id:String(d1),appointment_date:'2031-01-01',appointment_time:'09:30',notes:'زيارة اختبارية'};
  let response=await post(admin,'/appointments/index.php',{...appointment,doctor_id:String(incomplete)});
  assert(response.headers().location.endsWith('/appointments/create.php'));
  assert.equal(query('SELECT COUNT(*) AS n FROM appointments')[0].n,0);
  await admin.goto(base+'/appointments/create.php');
  response=await post(admin,'/appointments/index.php',appointment);
  assert(response.headers().location.endsWith('/appointments/index.php'));
  const a1=query('SELECT id FROM appointments WHERE patient_id=?',[p1])[0].id;
  await admin.goto(base+'/appointments/create.php');
  await post(admin,'/appointments/index.php',{...appointment,patient_id:String(p2),doctor_id:String(d2)});
  const a2=query('SELECT id FROM appointments WHERE patient_id=?',[p2])[0].id;
  const doctor1=await login('qa_clin_doctor1'),doctor2=await login('qa_clin_doctor2');
  const incompletePage=await login('qa_clin_incomplete');
  assert.equal((await incompletePage.goto(base+'/medical_records/create.php')).status(),403);
  for(const [page,id] of [[doctor1,d1],[doctor2,d2]]) {
    await page.goto(base+'/appointments/create.php');
    assert.equal(await page.locator('select[name=doctor_id]').count(),0);
    assert.equal(await page.locator('input[name=doctor_id]').inputValue(),String(id));
  }
  // Never trust a forged hidden doctor ID.
  response=await post(doctor1,'/appointments/index.php',{...appointment,doctor_id:String(d2),appointment_time:'12:30'});
  assert(response.headers().location.endsWith('/appointments/create.php'));
  assert.equal(query('SELECT COUNT(*) AS n FROM appointments')[0].n,2);
  await doctor1.goto(base+'/appointments/index.php');
  assert.equal(await doctor1.locator('main').innerText().then(s=>s.includes('المريض التجريبي الثاني')),false);
  assert.equal(await doctor1.getByRole('link',{name:'ملف المريض',exact:true}).count(),1);
  await doctor1.getByRole('link',{name:'ملف المريض',exact:true}).click();
  assert((await doctor1.locator('main').innerText()).includes('المريض التجريبي الأول'));
  assert.equal((await doctor2.goto(base+'/patients/profile.php?id='+p1)).status(),403);
  await doctor1.goto(base+'/appointments/index.php');
  assert.equal(await doctor1.getByRole('button',{name:'بدء الزيارة',exact:true}).count(),1);
  const visitCsrf=await csrf(doctor1);
  response=await post(doctor1,'/appointments/start_visit.php',{appointment_id:String(a1)});
  assert(response.headers().location.includes('/appointments/visit.php?id='));
  const v=query('SELECT * FROM visits WHERE appointment_id=?',[a1])[0];
  assert.equal(v.patient_id,p1);assert.equal(v.doctor_id,d1);
  await doctor1.goto(base+'/appointments/index.php');
  assert.equal(await doctor1.getByRole('link',{name:'فتح الزيارة',exact:true}).count(),1);
  const repeated=await doctor1.request.post(base+'/appointments/start_visit.php',{form:{csrf:visitCsrf,appointment_id:String(a1)},maxRedirects:0});
  assert.equal(repeated.headers().location,response.headers().location);
  assert.equal(query('SELECT COUNT(*) AS n FROM visits WHERE appointment_id=?',[a1])[0].n,1);
  await doctor2.goto(base+'/appointments/index.php');
  const denied=await post(doctor2,'/appointments/start_visit.php',{appointment_id:String(a1)});
  assert(denied.headers().location.endsWith('/appointments/index.php'));
  assert.equal((await doctor2.goto(base+'/appointments/visit.php?id='+v.id)).status(),403);
  await doctor1.goto(base+'/appointments/visit.php?id='+v.id);
  await doctor1.getByRole('link',{name:'إضافة سجل طبي',exact:true}).click();
  assert.equal(await doctor1.locator('select[name=patient_id],select[name=doctor_id]').count(),0);
  assert.equal(await doctor1.locator('input[name=patient_id]').inputValue(),String(p1));
  assert.equal(await doctor1.locator('input[name=doctor_id]').inputValue(),String(d1));
  const record={patient_id:String(p1),doctor_id:String(d1),visit_id:String(v.id),nurse_profile_id:String(nProfile),assistant_profile_id:String(aProfile),diagnosis:'تشخيص تجريبي',treatment:'خطة تجريبية',prescription:'ملاحظة وهمية'};
  response=await post(doctor1,'/medical_records/index.php',{...record,patient_id:String(p2)});
  assert(response.headers().location.includes('/medical_records/create.php'));
  assert.equal(query('SELECT COUNT(*) AS n FROM medical_records')[0].n,0);
  await doctor1.goto(base+'/medical_records/create.php?visit_id='+v.id);
  response=await post(doctor1,'/medical_records/index.php',record);
  assert(response.headers().location.endsWith('/appointments/visit.php?id='+v.id));
  const m=query('SELECT * FROM medical_records WHERE visit_id=?',[v.id])[0];assert.equal(m.patient_id,p1);assert.equal(m.doctor_id,d1);
  await doctor1.goto(base+'/medical_records/create.php?visit_id='+v.id);
  await post(doctor1,'/medical_records/index.php',record);
  assert.equal(query('SELECT COUNT(*) AS n FROM medical_records WHERE visit_id=?',[v.id])[0].n,1);
  assert.equal((await doctor2.goto(base+'/medical_records/edit.php?id='+m.id)).status(),403);
  await admin.goto(base+'/appointments/edit.php?id='+a1);
  response=await post(admin,'/appointments/edit.php?id='+a1,{...appointment,patient_id:String(p2),status:'scheduled'});
  assert.equal(response.status(),200);assert.equal(query('SELECT patient_id FROM appointments WHERE id=?',[a1])[0].patient_id,p1);
  // Lab request inherits the same context. Existing lab role may record result.
  await doctor1.goto(base+'/appointments/visit.php?id='+v.id);
  await doctor1.getByRole('link',{name:'طلب فحص مختبر',exact:true}).click();
  const testId=query('SELECT id FROM lab_tests WHERE archived_at IS NULL ORDER BY id LIMIT 1')[0].id;
  response=await post(doctor1,'/laboratory/index.php',{action:'request',patient_id:String(p1),doctor_id:String(d1),visit_id:String(v.id),test_id:String(testId)});
  assert(response.headers().location.endsWith('/appointments/visit.php?id='+v.id));
  const lab=query('SELECT * FROM lab_requests WHERE visit_id=?',[v.id])[0];assert.equal(lab.patient_id,p1);assert.equal(lab.doctor_id,d1);
  assert.equal((await doctor2.goto(base+'/laboratory/result.php?id='+lab.id)).status(),403);
  account(['qa_clin_lab','lab']);const labPage=await login('qa_clin_lab');
  await labPage.goto(base+'/laboratory/result.php?id='+lab.id);
  response=await post(labPage,'/laboratory/index.php',{action:'result',request_id:String(lab.id),result:'نتيجة فحص وهمية'});
  assert(response.headers().location.endsWith('/laboratory/index.php'));
  await doctor1.goto(base+'/appointments/visit.php?id='+v.id);
  assert((await doctor1.locator('main').innerText()).includes('نتيجة فحص وهمية'));
  // Reception sees demographics and schedules, not clinical content or start action.
  account(['qa_clin_reception','reception']);const reception=await login('qa_clin_reception');
  await reception.goto(base+'/appointments/index.php');
  assert.equal(await reception.getByRole('button',{name:'بدء الزيارة',exact:true}).count(),0);
  await reception.goto(base+'/patients/profile.php?id='+p1);
  assert(!(await reception.locator('main').innerText()).includes('تشخيص تجريبي'));
  assert.equal((await reception.goto(base+'/appointments/visit.php?id='+v.id)).status(),403);
  // No role granted to the two new staff roles until matrix approval.
  for(const role of ['nurse','physician_assistant']){
    account(['qa_clin_'+role,role]);const page=await login('qa_clin_'+role);
    assert.equal((await page.goto(base+'/appointments/index.php')).status(),403);
    assert.equal((await page.goto(base+'/medical_records/index.php')).status(),403);
    assert.equal((await page.goto(base+'/laboratory/index.php')).status(),403);
  }
  console.log('PASS: 4 booking availability states, eligible doctors, identity binding and forgery rejection, scoped chart and appointments, one visit, immutable visit context, one medical record, lab request and result, reception/new role boundaries.');
 }finally{
  if(browser)await browser.close();
  if(server&&server.exitCode===null){server.kill();await new Promise(resolve=>server.once('exit',resolve));}
  if(initialized)db('$pdo->exec("DROP DATABASE `".DB_NAME."`");');
  fs.rmSync(temp,{recursive:true,force:true});
 }
})().catch(error=>{console.error(error);process.exitCode=1;});
