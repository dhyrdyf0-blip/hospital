// Full synthetic doctor -> patient -> team -> diagnosis -> prescription -> tasks workflow.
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
const tag=randomBytes(4).toString('hex'),password='Team!'+randomBytes(10).toString('hex')+'A1';
const fx=db(`
 $tag=$argv[1];$pw=password_hash($argv[2],PASSWORD_DEFAULT);
 $insert=function($sql,$args)use($pdo){$pdo->prepare($sql)->execute($args);return (int)$pdo->lastInsertId();};
 $dep=$insert('INSERT INTO departments(name) VALUES(?)',['Team fixture '.$tag]);$specialty=(int)$pdo->query('SELECT id FROM specialties WHERE archived_at IS NULL LIMIT 1')->fetchColumn();
 $users=[];$doctors=[];$staff=[];
 foreach(['doc1'=>'doctor','doc2'=>'doctor','n1'=>'nurse','n2'=>'nurse','n3'=>'nurse','a1'=>'physician_assistant','a2'=>'physician_assistant'] as $key=>$role){
    $username='teamqa_'.$key.'_'.$tag;$name='TeamName_'.$key.'_'.$tag;
    $uid=$insert('INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,?)',[$name,$username,$pw,$role]);$users[$key]=['id'=>$uid,'username'=>$username,'name'=>$name];
    if($role==='doctor')$doctors[$key]=$insert('INSERT INTO doctors(user_id,department_id,specialty_id,full_name) VALUES(?,?,?,?)',[$uid,$dep,$specialty,$name]);
    else{
      $profile=$insert('INSERT INTO staff_profiles(user_id,department_id,contact_phone) VALUES(?,?,?)',[$uid,$dep,'0501234567']);$staff[$key]=$profile;
      $did=in_array($key,['n3','a2'],true)?$doctors['doc2']:$doctors['doc1'];
      $insert('INSERT INTO clinical_staff_assignments(staff_profile_id,doctor_id) VALUES(?,?)',[$profile,$did]);
    }
 }
 $otherPatient=$insert('INSERT INTO patients(patient_number,full_name,gender) VALUES(?,?,?)',['TQ-OTHER-'.$tag,'OtherPatient_'.$tag,'male']);
 $otherRecord=$insert('INSERT INTO medical_records(patient_id,doctor_id,diagnosis,prescription) VALUES(?,?,?,?)',[$otherPatient,$doctors['doc2'],'Private other diagnosis','Private other prescription']);
 $insert('INSERT INTO patient_team_assignments(patient_id,doctor_id,nurse_profile_id,assistant_profile_id) VALUES(?,?,?,?)',[$otherPatient,$doctors['doc2'],$staff['n3'],$staff['a2']]);
 // Same doctor but NOT assigned to any staff: its existence must not leak through broad doctor links.
 $legacyPatient=$insert('INSERT INTO patients(patient_number,full_name,gender) VALUES(?,?,?)',['TQ-LEGACY-'.$tag,'UnassignedPatient_'.$tag,'male']);
 $insert('INSERT INTO appointments(patient_id,doctor_id,appointment_date,appointment_time) VALUES(?,?,?,?)',[$legacyPatient,$doctors['doc1'],'2099-01-01','09:00']);
 $medicine=$insert('INSERT INTO medicines(name,quantity,dispensing_unit) VALUES(?,?,?)',['Team fixture medication '.$tag,500,'وحدة']);
 echo json_encode(compact('users','doctors','staff','otherPatient','otherRecord','legacyPatient','medicine'));`,tag,password);
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{})});
 try{
  const login=async key=>{
    const page=await browser.newPage();await page.goto(base+'/auth/login.php');
    const csrf=await page.locator('[name=csrf]').inputValue();
    const r=await page.request.post(base+'/auth/login.php',{form:{csrf,username:fx.users[key].username,password},maxRedirects:0});assert.equal(r.status(),302);
    await page.goto(base+'/dashboard/index.php');return page;
  };
  const go=async(p,route,status=200)=>{const r=await p.goto(base+'/'+route);assert.equal(r.status(),status,route);return r;};
  const token=async p=>p.locator('[name=csrf]').first().inputValue();
  const post=async(p,route,form,status=302,csrf=null)=>{
    const data=new URLSearchParams();
    for(const [k,v] of Object.entries({csrf:csrf||await token(p),...form}))for(const x of Array.isArray(v)?v:[v])data.append(k,String(x));
    const r=await p.request.post(base+'/'+route,{data:data.toString(),headers:{'content-type':'application/x-www-form-urlencoded'},maxRedirects:0});
    assert.equal(r.status(),status,route);return r;
  };
  const doctor=await login('doc1'),other=await login('doc2'),n1=await login('n1'),n2=await login('n2'),a1=await login('a1');
  const name='TeamPatient_'+tag,number='TEAM-'+tag,did=fx.doctors.doc1;
  const choices={nurse_profile_id:fx.staff.n1,assistant_profile_id:fx.staff.a1};
  await go(doctor,'team/index.php');
  let body=await doctor.locator('main').innerText();
  assert(body.includes(fx.users.n1.name)&&body.includes(fx.users.n2.name)&&body.includes(fx.users.a1.name)&&!body.includes(fx.users.n3.name)&&body.includes('0501234567'));
  assert(body.includes('عدد المرضى')&&body.includes('لا صلاحيات مالية'));
  await go(doctor,'patients/create.php');
  assert.equal(await doctor.locator('select[name=nurse_profile_id] option[value="'+fx.staff.n3+'"]').count(),0);
  assert.equal(await doctor.locator('select[name=assistant_profile_id] option[value="'+fx.staff.a2+'"]').count(),0);
  const person={patient_number:number,full_name:name,gender:'male'};
  let r=await post(doctor,'patients/index.php',person);
  assert(r.headers().location.includes('patients/create.php'));
  assert.equal(num('SELECT COUNT(*) FROM patients WHERE patient_number=?',[number]),0);
  await go(doctor,'patients/create.php');
  r=await post(doctor,'patients/index.php',{...person,...choices,nurse_profile_id:fx.staff.n3});
  assert(r.headers().location.includes('patients/create.php'));
  assert.equal(num('SELECT COUNT(*) FROM patients WHERE patient_number=?',[number]),0);
  await go(doctor,'patients/create.php');
  await post(doctor,'patients/index.php',{...person,...choices});
  const pid=num('SELECT id FROM patients WHERE patient_number=?',[number]);
  assert.equal(num('SELECT nurse_profile_id FROM patient_team_assignments WHERE patient_id=? AND doctor_id=?',[pid,did]),fx.staff.n1);
  assert.equal(num('SELECT assistant_profile_id FROM patient_team_assignments WHERE patient_id=? AND doctor_id=?',[pid,did]),fx.staff.a1);
  assert.equal(num('SELECT COUNT(*) FROM clinical_team_notifications WHERE patient_id=? AND kind="patient_assigned"',[pid]),2);
  await go(doctor,'patients/profile.php?id='+pid);await go(other,'patients/profile.php?id='+pid,403);await go(other,'patients/team.php?id='+pid,403);
  // Person appears before any appointment or diagnosis and is unviewable by other team members.
  await go(n1,'clinical_staff/index.php');body=await n1.locator('main').innerText();
  assert(body.includes(name)&&!body.includes('UnassignedPatient_'+tag)&&!body.includes('OtherPatient_'+tag));
  await go(n2,'clinical_staff/patient.php?id='+pid,403);
  await go(a1,'clinical_staff/patient.php?id='+pid);
  await go(n1,'clinical_staff/notifications.php');assert((await n1.locator('main').innerText()).includes(name));
  const foreignNotice=num('SELECT id FROM clinical_team_notifications WHERE patient_id=? AND staff_profile_id=?',[pid,fx.staff.a1]);
  await post(n1,'clinical_staff/notifications.php',{notification_id:foreignNotice},403);
  const myNotice=num('SELECT id FROM clinical_team_notifications WHERE patient_id=? AND staff_profile_id=?',[pid,fx.staff.n1]);
  await post(n1,'clinical_staff/notifications.php',{notification_id:myNotice});assert.equal(num('SELECT COUNT(*) FROM clinical_team_notifications WHERE id=? AND read_at IS NOT NULL',[myNotice]),1);
  // Mandatory assignment also applies to diagnosis and direct structured prescription write.
  await go(doctor,'medical_records/create.php');
  const diagnosis='Synthetic diagnosis '+tag,legacyRx='Synthetic prescription '+tag;
  const clinical={patient_id:pid,doctor_id:did,diagnosis,prescription:legacyRx,treatment:'Synthetic plan'};
  await post(doctor,'medical_records/index.php',clinical);
  assert.equal(num('SELECT COUNT(*) FROM medical_records WHERE patient_id=?',[pid]),0);
  await go(doctor,'medical_records/create.php');await post(doctor,'medical_records/index.php',{...clinical,...choices});
  const record=num('SELECT id FROM medical_records WHERE patient_id=? AND doctor_id=?',[pid,did]);
  const rxRoute='medical_records/prescription.php?record_id='+record;
  await go(doctor,rxRoute);
  const rx={rx_form:'1',rx_action:'approve','rx_medicine[]':[fx.medicine],'rx_quantity[]':['1'],'rx_dose[]':['Synthetic dose text']};
  await post(doctor,rxRoute,rx,200);
  assert.equal(num('SELECT COUNT(*) FROM prescriptions WHERE medical_record_id=?',[record]),0);
  await post(doctor,rxRoute,{...rx,...choices});
  assert.equal(query('SELECT status FROM prescriptions WHERE medical_record_id=?',[record])[0].status,'approved');
  const tasksRoute='medical_records/tasks.php?record_id='+record;
  await go(doctor,tasksRoute);await go(other,tasksRoute,403);
  await post(doctor,tasksRoute,{'task_text[]':['Nurse task one','Assistant task two','Nurse task three','Assistant task four'],'task_role[]':['nurse','physician_assistant','nurse','physician_assistant']});
  const tasks=query('SELECT * FROM clinical_team_tasks WHERE medical_record_id=? ORDER BY task_number',[record]);
  assert.deepEqual(tasks.map(t=>Number(t.task_number)),[1,2,3,4]);
  assert.deepEqual(tasks.map(t=>Number(t.assigned_profile_id)),[fx.staff.n1,fx.staff.a1,fx.staff.n1,fx.staff.a1]);
  assert.equal(num('SELECT COUNT(*) FROM clinical_team_notifications WHERE patient_id=? AND kind="task_assigned"',[pid]),4);
  await go(n1,'clinical_staff/patient.php?id='+pid);body=await n1.locator('main').innerText();
  assert(body.includes(diagnosis)&&body.includes(legacyRx)&&body.includes('Synthetic dose text')&&body.includes(fx.users.doc1.name));
  assert(body.includes('Nurse task one')&&!body.includes('Assistant task two'));
  await go(a1,'clinical_staff/patient.php?id='+pid);body=await a1.locator('main').innerText();
  assert(body.includes(diagnosis)&&body.includes('Assistant task two')&&!body.includes('Nurse task one'));
  await post(n1,'clinical_staff/task.php',{task_id:tasks[1].id,status:'in_progress'},403);
  await post(n1,'clinical_staff/task.php',{task_id:tasks[0].id,status:'completed'},403);
  await post(n1,'clinical_staff/task.php',{task_id:tasks[0].id,status:'in_progress'});
  await post(n1,'clinical_staff/task.php',{task_id:tasks[0].id,status:'completed'});
  await post(a1,'clinical_staff/task.php',{task_id:tasks[1].id,status:'in_progress'});
  await post(a1,'clinical_staff/task.php',{task_id:tasks[1].id,status:'completed'});
  await post(n1,'clinical_staff/task.php',{task_id:tasks[0].id,status:'new'},403);
  const completed=query('SELECT executed_by_profile_id,executed_at,status FROM clinical_team_tasks WHERE id=?',[tasks[0].id])[0];
  assert.equal(Number(completed.executed_by_profile_id),fx.staff.n1);assert(completed.executed_at);assert.equal(completed.status,'completed');
  await go(doctor,tasksRoute);body=await doctor.locator('main').innerText();
  assert(body.includes('منجزة')&&body.includes(fx.users.n1.name)&&body.includes(fx.users.a1.name));
  // Broad clinical routes and task instruction writes remain denied for staff.
  const staffToken=await token(n1);
  for(const route of ['medical_records/edit.php?id='+record,rxRoute,tasksRoute,'patients/edit.php?id='+pid,'billing/index.php','reports/index.php','team/index.php']){
    assert.equal((await n1.request.get(base+'/'+route,{maxRedirects:0})).status(),403,route);
    await post(n1,route,{diagnosis:'forged',rx_form:'1'},403,staffToken);
  }
  // Reassignment revokes prior staff immediately, transfers open work, and preserves completed executor.
  const assignRoute='patients/team.php?id='+pid;await go(doctor,assignRoute);
  await post(doctor,assignRoute,{nurse_profile_id:fx.staff.n2,assistant_profile_id:fx.staff.a1});
  assert.equal(num('SELECT assigned_profile_id FROM clinical_team_tasks WHERE id=?',[tasks[2].id]),fx.staff.n2);
  assert.equal(num('SELECT executed_by_profile_id FROM clinical_team_tasks WHERE id=?',[tasks[0].id]),fx.staff.n1);
  await go(n1,'clinical_staff/patient.php?id='+pid,403);
  await post(n1,'clinical_staff/task.php',{task_id:tasks[2].id,status:'in_progress'},403,staffToken);
  await go(n2,'clinical_staff/patient.php?id='+pid);
  body=await n2.locator('main').innerText();assert(body.includes('Nurse task three')&&!body.includes('Nurse task one'));
  assert.equal(num('SELECT COUNT(*) FROM clinical_team_notifications WHERE patient_id=? AND staff_profile_id=?',[pid,fx.staff.n2]),2);
  await go(doctor,'team/index.php');
  assert((await doctor.locator('tr').filter({hasText:fx.users.n2.name}).innerText()).includes('1'));
  console.log('PASS: doctor team details and eligibility; required atomic patient/diagnosis/prescription assignment; scoped patient and notification reads; numbered nurse/assistant tasks, status and executor; cross-role forgery denial and reassignment preserving completed work.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
