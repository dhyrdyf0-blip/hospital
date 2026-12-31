// Run only against disposable isolated fixture used by the existing browser suite.
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const {randomBytes}=require('node:crypto');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const path=require('node:path');
assert.equal(process.env.SHIFA_TEST_WRITES,'1');
assert(/^hospital_(?:auth_)?test_[a-f0-9]+$/.test(process.env.DB_NAME||''),'Disposable database required');
const base=process.env.SHIFA_BASE_URL;
assert(/^http:\/\/(127\.0\.0\.1|localhost):\d+\//.test(base||''),'Local server required');
const php=process.env.SHIFA_PHP||'php';
const db=(code,...args)=>JSON.parse(execFileSync(php,['-r','require "config/database.php"; '+code,...args],{cwd:path.resolve(__dirname,'..'),encoding:'utf8'}));
const query=(sql,args=[])=>db('$s=$pdo->prepare($argv[1]);$s->execute(json_decode($argv[2],true));echo json_encode($s->fetchAll());',sql,JSON.stringify(args));
const num=(sql,args=[])=>Number(Object.values(query(sql,args)[0])[0]);
const suffix=randomBytes(4).toString('hex'),password='Staff!'+randomBytes(12).toString('hex')+'A1';
const fixture=db(`
  $code=$argv[1];$password=$argv[2];$out=['departments'=>[],'doctors'=>[],'patients'=>[],'appointments'=>[]];
  for($i=0;$i<2;$i++){$pdo->prepare('INSERT INTO departments(name) VALUES(?)')->execute(['Staff QA department '.$code.' '.$i]);$out['departments'][]=(int)$pdo->lastInsertId();}
  $specialty=(int)$pdo->query('SELECT id FROM specialties WHERE archived_at IS NULL LIMIT 1')->fetchColumn();
  for($i=0;$i<3;$i++){
    $username='staffqa_doc'.$i.'_'.$code;$name='ScopeDoctor'.$i.'_'.$code;
    $pdo->prepare("INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,'doctor')")->execute([$name,$username,password_hash($password,PASSWORD_DEFAULT)]);
    $uid=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO doctors(user_id,department_id,full_name,specialty_id) VALUES(?,?,?,?)')->execute([$uid,$out['departments'][$i===2?1:0],$name,$specialty]);
    $out['doctors'][]=['id'=>(int)$pdo->lastInsertId(),'uid'=>$uid,'username'=>$username,'name'=>$name];
    $pname='ScopePatient'.$i.'_'.$code;
    $pdo->prepare("INSERT INTO patients(patient_number,full_name,gender) VALUES(?,?,'male')")->execute(['SC'.$code.$i,$pname]);
    $pid=(int)$pdo->lastInsertId();$out['patients'][]=['id'=>$pid,'name'=>$pname];
    $pdo->prepare("INSERT INTO appointments(patient_id,doctor_id,appointment_date,appointment_time) VALUES(?,?,?,?)")->execute([$pid,$out['doctors'][$i]['id'],'2098-07-01','09:00']);
    $out['appointments'][]=(int)$pdo->lastInsertId();
  }echo json_encode($out);`,suffix,password);
const [d0,d1,d2]=fixture.doctors,[p0,p1,p2]=fixture.patients,[a0,a1,a2]=fixture.appointments,department=fixture.departments[0];
const nurseName='staffqa_nurse_'+suffix,assistantName='staffqa_assistant_'+suffix;
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{})});
 try{
    const page=await browser.newPage();
    const login=async(p,user,pw)=>{
      await p.goto(base+'/auth/login.php');
      const csrf=await p.locator('[name=csrf]').first().inputValue();
      const r=await p.request.post(base+'/auth/login.php',{form:{csrf,username:user,password:pw},maxRedirects:0});
      assert.equal(r.status(),302);assert(r.headers().location.endsWith('/dashboard/index.php'));
      await p.goto(base+'/dashboard/index.php');
    };
    const csrf=async(p)=>p.locator('[name=csrf]').first().inputValue();
    const go=async(p,route,status=200)=>{const r=await p.goto(base+'/'+route);assert.equal(r.status(),status,route);return r;};
    const post=async(p,route,form,status=302)=>{
      const data=new URLSearchParams();for(const [k,v] of Object.entries({csrf:await csrf(p),...form})){
        for(const x of Array.isArray(v)?v:[v])data.append(k,String(x));
      }
      const r=await p.request.post(base+'/'+route,{data:data.toString(),headers:{'content-type':'application/x-www-form-urlencoded'},maxRedirects:0});
      assert.equal(r.status(),status,route);return r;
    };
    await login(page,process.env.SHIFA_TEST_USERNAME||'admin',process.env.SHIFA_TEST_PASSWORD);
    await go(page,'doctors/index.php');
    assert.equal(await page.locator('#staff-nurse a[href*="staff-create.php?role=nurse"]').count(),1);
    assert.equal(await page.locator('#staff-physician_assistant a[href*="staff-create.php?role=physician_assistant"]').count(),1);
    const create='doctors/staff-create.php?role=nurse';
    await go(page,create);
    const invalid='staffqa_invalid_'+suffix;
    const invalidReply=await post(page,create,{full_name:'Invalid synthetic staff',username:invalid,password,department_id:department,'doctor_ids[]':[d2.id]},200);
    assert((await invalidReply.text()).includes('القسم نفسه'));
    assert.equal(num('SELECT COUNT(*) FROM users WHERE username=?',[invalid]),0,'invalid cross-department create must roll back account');
    await post(page,create,{full_name:'Nurse '+suffix,username:nurseName,password,department_id:department,'doctor_ids[]':[d0.id,d1.id]});
    await go(page,'doctors/staff-create.php?role=physician_assistant');
    await post(page,'doctors/staff-create.php?role=physician_assistant',{full_name:'Assistant '+suffix,username:assistantName,password,department_id:department,'doctor_ids[]':[d0.id]});
    const nurseUser=num('SELECT id FROM users WHERE username=? AND role="nurse"',[nurseName]);
    const nurseProfile=num('SELECT id FROM staff_profiles WHERE user_id=? AND department_id=?',[nurseUser,department]);
    const assistantUser=num('SELECT id FROM users WHERE username=? AND role="physician_assistant"',[assistantName]);
    const assistantProfile=num('SELECT id FROM staff_profiles WHERE user_id=? AND department_id=?',[assistantUser,department]);
    assert.equal(num('SELECT COUNT(*) FROM clinical_staff_assignments WHERE staff_profile_id=? AND is_active=1',[nurseProfile]),2);
    assert.equal(num('SELECT COUNT(*) FROM clinical_staff_assignments WHERE staff_profile_id=? AND is_active=1',[assistantProfile]),1);
    const nurse=await browser.newPage();const assistant=await browser.newPage();
    await login(nurse,nurseName,password);await login(assistant,assistantName,password);
    // V6 requires an explicit patient-level assignment, not a broad linked-doctor list.
    await go(nurse,'clinical_staff/index.php');
    assert(!(await nurse.locator('main').innerText()).includes(p0.name),'team membership alone grants no patient access');
    const secondAssistant=db(`$pdo->prepare("INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,'physician_assistant')")->execute(['Fixture second assistant','staffqa_secondary_'.$argv[1],password_hash($argv[2],PASSWORD_DEFAULT)]);$uid=(int)$pdo->lastInsertId();
       $pdo->prepare('INSERT INTO staff_profiles(user_id,department_id) VALUES(?,?)')->execute([$uid,(int)$argv[3]]);$id=(int)$pdo->lastInsertId();
       $pdo->prepare('INSERT INTO clinical_staff_assignments(staff_profile_id,doctor_id) VALUES(?,?)')->execute([$id,(int)$argv[4]]);echo json_encode($id);`,suffix,password,String(department),String(d1.id));
    query('INSERT INTO patient_team_assignments(patient_id,doctor_id,nurse_profile_id,assistant_profile_id) VALUES(?,?,?,?)',[p0.id,d0.id,nurseProfile,assistantProfile]);
    query('INSERT INTO patient_team_assignments(patient_id,doctor_id,nurse_profile_id,assistant_profile_id) VALUES(?,?,?,?)',[p1.id,d1.id,nurseProfile,secondAssistant]);
    await go(nurse,'clinical_staff/index.php');
    let body=await nurse.locator('main').innerText();
    assert(body.includes(p0.name)&&body.includes(p1.name)&&!body.includes(p2.name), 'nurse list scoped to both assigned doctors');
    await go(nurse,'clinical_staff/index.php?staffpatients_q='+encodeURIComponent(p2.name)+'&staffappointments_q='+encodeURIComponent(p2.name));
    assert(!(await nurse.locator('tbody').allTextContents()).join(' ').includes(p2.name),'crafted filters cannot widen scope');
    await go(nurse,'clinical_staff/patient.php?id='+p2.id,403);
    await go(nurse,'clinical_staff/detail.php?id='+a2,403);
    await go(nurse,'clinical_staff/appointment.php?id='+a0,403);
    await go(nurse,'clinical_staff/detail.php?id='+a0);
    const originalRecords=num('SELECT COUNT(*) FROM medical_records');
    await post(nurse,'clinical_staff/detail.php?id='+a0,{action:'prepare',notes:'not allowed'},403);
    await post(nurse,'clinical_staff/detail.php?id='+a2,{action:'nursing',temperature:'36.7'},403);
    const badVitals=await post(nurse,'clinical_staff/detail.php?id='+a0,{action:'nursing',oxygen_saturation:'101'},200);
    assert((await badVitals.text()).includes('العلامة الحيوية'));
    await post(nurse,'clinical_staff/detail.php?id='+a0,{action:'nursing',temperature:'36.7',pulse:'82',respiratory_rate:'18',bp_systolic:'120',bp_diastolic:'80',oxygen_saturation:'98',notes:'Synthetic nursing note '+suffix,diagnosis:'MUST NOT WRITE',prescription:'MUST NOT WRITE',patient_id:p2.id,doctor_id:d2.id});
    const note=query('SELECT * FROM clinical_staff_nursing WHERE appointment_id=?',[a0]);
    assert.equal(note.length,1);assert.equal(Number(note[0].patient_id),p0.id);assert.equal(Number(note[0].doctor_id),d0.id);
    assert.equal(Number(note[0].staff_profile_id),nurseProfile);assert.equal(Number(note[0].pulse),82);
    assert.equal(num('SELECT COUNT(*) FROM medical_records'),originalRecords);
    await go(assistant,'clinical_staff/index.php');
    body=await assistant.locator('main').innerText();assert(body.includes(p0.name)&&!body.includes(p1.name)&&!body.includes(p2.name));
    await go(assistant,'clinical_staff/patient.php?id='+p1.id,403);
    await go(assistant,'clinical_staff/detail.php?id='+a1,403);
    await go(assistant,'clinical_staff/appointment.php?id='+a1,403);
    await go(assistant,'clinical_staff/detail.php?id='+a0);
    await post(assistant,'clinical_staff/detail.php?id='+a0,{action:'nursing',temperature:'36.7'},403);
    await post(assistant,'clinical_staff/detail.php?id='+a1,{action:'prepare',patient_reason:'outside'},403);
    await post(assistant,'clinical_staff/detail.php?id='+a0,{action:'prepare',documents_ready:'1',notes:'Synthetic prep '+suffix,patient_reason:'Synthetic patient reason',diagnosis:'MUST NOT WRITE'});
    const prep=query('SELECT * FROM clinical_staff_preparations WHERE appointment_id=?',[a0]);assert.equal(prep.length,1);
    assert.equal(Number(prep[0].staff_profile_id),assistantProfile);assert.equal(Number(prep[0].documents_ready),1);
    await go(assistant,'clinical_staff/appointment.php');
    assert.equal(await assistant.locator('select[name=patient_id] option[value="'+p1.id+'"]').count(),0);
    assert.equal(await assistant.locator('select[name=doctor_id] option[value="'+d1.id+'"]').count(),0);
    const booking={patient_id:p0.id,doctor_id:d0.id,appointment_date:'2098-07-02',appointment_time:'09:00',notes:'Scheduling only'};
    await post(assistant,'clinical_staff/appointment.php',{...booking,patient_id:p2.id},200);
    await post(assistant,'clinical_staff/appointment.php',{...booking,doctor_id:d2.id},200);
    await post(assistant,'clinical_staff/appointment.php',{...booking,status:'completed'},200);
    assert.equal(num('SELECT COUNT(*) FROM appointments WHERE doctor_id=? AND appointment_date="2098-07-02"',[d0.id]),0);
    await post(assistant,'clinical_staff/appointment.php',booking);
    const newId=num('SELECT id FROM appointments WHERE doctor_id=? AND appointment_date="2098-07-02"',[d0.id]);
    const editRoute='clinical_staff/appointment.php?id='+newId;await go(assistant,editRoute);
    await post(assistant,editRoute,{appointment_date:'2098-07-03',appointment_time:'10:00',status:'scheduled',doctor_id:d2.id,notes:''},200);
    await post(assistant,editRoute,{appointment_date:'2098-07-03',appointment_time:'10:00',status:'completed',notes:''},200);
    await post(assistant,editRoute,{appointment_date:'2098-07-03',appointment_time:'10:00',status:'scheduled',notes:'Rescheduled'});
    assert.equal(query('SELECT appointment_date FROM appointments WHERE id=?',[newId])[0].appointment_date,'2098-07-03');
    await go(assistant,editRoute);
    await post(assistant,editRoute,{appointment_date:'2098-07-03',appointment_time:'10:00',status:'cancelled',notes:'Cancelled'});
    assert.equal(query('SELECT status FROM appointments WHERE id=?',[newId])[0].status,'cancelled');
    // Existing doctor visit remains the clinical source of truth and can see the prep/nursing entries.
    const doctor=await browser.newPage();await login(doctor,d0.username,password);
    await go(doctor,'appointments/index.php');
    const start=await post(doctor,'appointments/start_visit.php',{appointment_id:a0});
    const visitId=num('SELECT id FROM visits WHERE appointment_id=?',[a0]);
    assert(start.headers().location.endsWith('appointments/visit.php?id='+visitId));
    await go(doctor,'appointments/visit.php?id='+visitId);
    body=await doctor.locator('main').innerText();assert(body.includes('Synthetic nursing note '+suffix)&&body.includes('Synthetic prep '+suffix));
    await go(assistant,'clinical_staff/appointment.php?id='+a0);
    await post(assistant,'clinical_staff/appointment.php?id='+a0,{appointment_date:'2098-08-01',appointment_time:'10:00',status:'cancelled',notes:''},200);
    assert.equal(query('SELECT status FROM appointments WHERE id=?',[a0])[0].status,'scheduled');
    // All broad clinical and finance routes remain closed, including forged POST.
    const denied=['patients/index.php','patients/profile.php?id='+p0.id,'patients/create.php','appointments/index.php','appointments/edit.php?id='+a0,'appointments/start_visit.php','medical_records/create.php','medical_records/edit.php?id=1','medical_records/prescription.php?record_id=1','laboratory/index.php','pharmacy/queue.php','billing/index.php','billing/view.php?id=1','reports/index.php','doctors/staff.php?id='+nurseProfile,'auth/users.php'];
    for(const p of [nurse,assistant]){
      await go(p,'clinical_staff/detail.php?id='+a0);const tok=await csrf(p);
      for(const route of denied){
        assert.equal((await p.request.get(base+'/'+route,{maxRedirects:0})).status(),403,route+' GET');
        assert.equal((await p.request.post(base+'/'+route,{form:{csrf:tok,action:'approve',diagnosis:'forged',appointment_id:a0},maxRedirects:0})).status(),403,route+' POST');
      }
    }
    // Revocation updates existing sessions without deleting assignments or notes.
    const staffEdit='doctors/staff.php?id='+nurseProfile;await go(page,staffEdit);
    await post(page,staffEdit,{department_id:department,'doctor_ids[]':[d0.id]});
    assert.equal(num('SELECT COUNT(*) FROM clinical_staff_assignments WHERE staff_profile_id=?',[nurseProfile]),2);
    assert.equal(num('SELECT COUNT(*) FROM clinical_staff_assignments WHERE staff_profile_id=? AND is_active=1',[nurseProfile]),1);
    await go(nurse,'clinical_staff/detail.php?id='+a1,403);
    await go(page,staffEdit);
    await post(page,staffEdit,{action:'status',is_active:'0'});
    assert.equal(num('SELECT is_active FROM users WHERE id=?',[nurseUser]),0);
    const disabled=await nurse.request.get(base+'/clinical_staff/index.php',{maxRedirects:0});
    assert.equal(disabled.status(),302);assert(disabled.headers().location.endsWith('/auth/login.php'));
    assert.equal(num('SELECT COUNT(*) FROM clinical_staff_nursing WHERE appointment_id=?',[a0]),1,'deactivation preserves history');
    console.log('PASS: staff creation/rollback, doctor assignment/deactivation, scoped search/direct forged routes, nursing and prep isolation, assistant scheduling and visit lock, existing visit integration.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
