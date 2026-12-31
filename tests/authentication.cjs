// Self-contained integration test: creates and removes a private database and PHP server.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const {spawn, execFileSync} = require('node:child_process');
const {randomBytes} = require('node:crypto');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const root = path.resolve(__dirname,'..');
const database = 'hospital_auth_test_'+randomBytes(6).toString('hex');
const temporary = fs.mkdtempSync(path.join(os.tmpdir(),'hospital-auth-'));
const php = process.env.SHIFA_PHP || 'php';
const initialPassword='Synthetic!'+randomBytes(12).toString('hex')+'Aa1';
const environment = {...process.env, DB_NAME:database, APP_INITIAL_ADMIN_PASSWORD:initialPassword, APP_BASE_URL:'/shifa_hospital', APP_LOG_DIR:path.join(temporary,'private-logs')};
const runPHP = (code,...args)=>execFileSync(php,['-r',code,...args],{cwd:root,env:environment,encoding:'utf8'});
const sql = statement=>runPHP('require "config/database.php"; $pdo->exec($argv[1]);',statement);
const pause = ms=>new Promise(resolve=>setTimeout(resolve,ms));
(async()=>{
 let server,browser;
 try {
  fs.mkdirSync(path.join(temporary,'web'));
  fs.symlinkSync(root,path.join(temporary,'web','shifa_hospital'),'dir');
  runPHP('require "config/database.php"; if (!$pdo->query("SELECT must_change_password FROM users WHERE id=1")->fetchColumn()) exit(1);');
  const concurrent = await Promise.all(Array.from({length:8},()=>new Promise((resolve,reject)=>{
   const worker=spawn(php,['-r','require "config/database.php"; require "includes/authentication.php"; $r=authenticate_user($pdo,"admin","wrong"); echo $r["retry_after"]>0 ? "blocked" : "failed";'],{env:environment,cwd:root,stdio:['ignore','pipe','pipe']});
   let output='';worker.stdout.on('data',data=>output+=data);worker.stderr.on('data',data=>output+=data);
   worker.on('error',reject);worker.on('exit',code=>code===0?resolve(output):reject(new Error(output)));
  })));
  assert(concurrent.every(value=>['failed','blocked'].includes(value)), 'Unexpected worker response: '+JSON.stringify(concurrent));
  assert.equal(concurrent.filter(value=>value==='failed').length,4,'Exactly four pre-threshold failures across concurrent workers');
  assert.equal(concurrent.filter(value=>value==='blocked').length,4,'The fifth failure and later workers are blocked');
  sql('DELETE FROM login_limits');
  const socket = net.createServer();
  await new Promise(resolve=>socket.listen(0,'127.0.0.1',resolve));
  const port = socket.address().port;
  await new Promise(resolve=>socket.close(resolve));
  server=spawn(php,['-S',`127.0.0.1:${port}`,'-t',path.join(temporary,'web'),path.join(root,'router.php')],{env:environment,cwd:root,stdio:'ignore'});
  const base=`http://127.0.0.1:${port}/shifa_hospital`;
  for(let i=0;i<50;i++) {try {if((await fetch(`${base}/auth/login.php`)).ok)break;} catch{} await pause(100);}
  browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{})});
  const context=await browser.newContext();
  const page=await context.newPage();
  await context.addCookies([{name:'PHPSESSID',value:'a'.repeat(32),url:base}]);
  await page.goto(`${base}/auth/login.php`);
  assert.notEqual((await context.cookies()).find(cookie=>cookie.name==='PHPSESSID').value,'a'.repeat(32),'Strict sessions reject attacker supplied IDs');
  const csrf=async p=>{await p.goto(`${base}/auth/login.php`);return p.locator('[name=csrf]').inputValue();};
  const login=async(p,username,password)=>{
   const token=await csrf(p);
   return p.request.post(`${base}/auth/login.php`,{form:{csrf:token,username,password},maxRedirects:0});
  };
  for(let i=1;i<=5;i++) assert.equal((await login(page,'admin','wrong-password')).status(),i===5?429:200);
  const separate=await browser.newContext();const other=await separate.newPage();
  const blocked=await login(other,'ADMIN',initialPassword);
  assert.equal(blocked.status(),429,'Account limit persists across sessions and username casing');
  assert(Number(blocked.headers()['retry-after'])>0);
  sql('UPDATE login_limits SET blocked_until=0, window_start=UNIX_TIMESTAMP()-901');
  const accepted=await login(page,'admin',initialPassword);
  assert.equal(accepted.status(),302);
  assert(accepted.headers().location.endsWith('/auth/change-password.php'));
  await page.goto(`${base}/patients/create.php`);
  assert(page.url().endsWith('/auth/change-password.php'),'Protected pages blocked until password replacement');
  let token=await page.locator('[name=csrf]').inputValue();
  const bypass=await page.request.post(`${base}/departments/index.php`,{form:{csrf:token,name:'must-not-be-created'},maxRedirects:0});
  assert(bypass.headers().location.endsWith('/auth/change-password.php'));
  assert.equal(runPHP('require "config/database.php"; echo $pdo->query("SELECT COUNT(*) FROM departments WHERE name=CHAR(109,117,115,116,45,110,111,116,45,98,101,45,99,114,101,97,116,101,100)")->fetchColumn();'),'0');
  const newPassword='Strong!'+randomBytes(12).toString('hex')+'A7';
  for(const form of [
   {current_password:'wrong',password:newPassword,password_confirmation:newPassword},
   {current_password:initialPassword,password:'weak',password_confirmation:'weak'},
   {current_password:initialPassword,password:newPassword,password_confirmation:'mismatch'}
  ]) {
   const response=await page.request.post(`${base}/auth/change-password.php`,{form:{csrf:token,...form}});
   assert((await response.text()).includes('alert danger'));
  }
  assert.equal((await page.request.post(`${base}/auth/change-password.php`,{form:{current_password:initialPassword,password:newPassword,password_confirmation:newPassword}})).status(),419);
  await login(other,'admin',initialPassword); // Second active session must be revoked by the change.
  const saved=await page.request.post(`${base}/auth/change-password.php`,{form:{csrf:token,current_password:initialPassword,password:newPassword,password_confirmation:newPassword},maxRedirects:0});
  assert(saved.headers().location.endsWith('/auth/login.php'));
  await other.goto(`${base}/dashboard/index.php`);
  assert(other.url().endsWith('/auth/login.php'),'Other session revoked after password replacement');
  assert.equal((await login(page,'admin',initialPassword)).status(),200,'Old password rejected');
  const signedIn=await login(page,'admin',newPassword);
  assert(signedIn.headers().location.endsWith('/dashboard/index.php'));
  await page.goto(`${base}/dashboard/index.php`);
  const cookies=await context.cookies();let session=cookies.find(cookie=>cookie.name==='PHPSESSID');
  assert(session.httpOnly && session.sameSite==='Lax');
  runPHP('session_id($argv[1]); session_start(); $_SESSION["rotated_at"]=time()-901; session_write_close();',session.value);
  await page.reload();
  const rotated=(await context.cookies()).find(cookie=>cookie.name==='PHPSESSID');
  assert.notEqual(rotated.value,session.value,'Active session IDs rotate');
  session=rotated;
  runPHP('session_id($argv[1]); session_start(); $_SESSION["last_activity"]=time()-1801; session_write_close();',session.value);
  await page.goto(`${base}/patients/index.php`);
  assert(page.url().endsWith('/auth/login.php'),'Expired sessions cannot access protected pages');
  assert((await page.locator('.alert').innerText()).includes('30 دقيقة'));
  sql('DELETE FROM login_limits');
  for(let i=0;i<30;i++) assert.equal((await login(page,'unknown-'+i,'bad')).status(),i===29?429:200);
  assert.equal((await login(other,'admin',newPassword)).status(),429,'IP limit blocks attempts to other accounts');
  sql('DELETE FROM login_limits');
  // Synthetic records for pagination and searchable-selection tests. The fixture
  // uses a linked and complete clinician, not an unqualified legacy record.
  runPHP(String.raw`require "config/database.php";
  $pdo->prepare("INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,?)")->execute(["طبيب فرز تجريبي","qa_pagination_doctor",password_hash($argv[1],PASSWORD_DEFAULT),"doctor"]);
  $uid=(int)$pdo->lastInsertId();
  $pdo->prepare("INSERT INTO doctors(user_id,department_id,full_name,specialty_id,specialization) VALUES(?,1,?,1,?)")->execute([$uid,"طبيب فرز تجريبي","الطب العام"]);
  $did=(int)$pdo->lastInsertId();
  for($i=1;$i<=55;$i++){
      $pdo->prepare("INSERT INTO patients(patient_number,full_name,gender) VALUES(?,?,?)")->execute(["QA-PAG-".str_pad((string)$i,3,"0",STR_PAD_LEFT),"مريض تجريبي ".$i,"male"]);
  }
  $pid=(int)$pdo->lastInsertId();
  $pdo->prepare("INSERT INTO patients(patient_number,full_name,gender) VALUES(?,?,'male')")->execute(["QA-ARABIC","أَحْمَد اختبار"]);
  $pdo->prepare("INSERT INTO appointments(patient_id,doctor_id,appointment_date,appointment_time,notes) VALUES(?,?,?,?,?)")->execute([$pid,$did,"2036-07-15","08:15","موعد خارج الحد القديم"]);
  `,newPassword);
  // Each browser suite uses this same disposable instance. Collect every failure
  // rather than skipping later regressions after the first error.
  const suiteFailures=[];
  for(const suite of ['staff-roles.cjs','clinical-staff-access.cjs','patient-team-workflow.cjs','user-management.cjs','record-editing.cjs','record-deletion.cjs','billing-workflow.cjs','prescription-workflow.cjs','visual-identity.cjs','error-pages.cjs','data-management.cjs','searchable-selects.cjs','table-pagination.cjs','form-select-invalidation.cjs','forms-rooms.cjs']) {
   try { await new Promise((resolve,reject)=>{
    const child=spawn(process.execPath,[path.join(__dirname,suite)],{cwd:root,env:{...environment,SHIFA_BASE_URL:base,SHIFA_TEST_PASSWORD:newPassword,SHIFA_TEST_WRITES:'1',SHIFA_EXPECT_FIXTURES:'1'},stdio:['ignore','pipe','pipe']});
    let output='';child.stdout.on('data',data=>output+=data);child.stderr.on('data',data=>output+=data);
    child.on('error',reject);child.on('exit',code=>code===0?(process.stdout.write(output),resolve()):reject(new Error(output)));
   }); } catch(error) { console.error('FAIL '+suite+'\n'+error.message); suiteFailures.push(suite); }
  }
  await login(page,'admin',newPassword);
  const logDirectory=environment.APP_LOG_DIR;
  fs.renameSync(logDirectory,logDirectory+'-saved');
  try {
   fs.writeFileSync(logDirectory,'unavailable log directory fixture');
   const response=await page.goto(`${base}/auth/errors.php`);
   assert.equal(response.status(),200,'Log configuration failure must not crash the admin page');
   assert((await page.locator('.alert.danger').innerText()).includes('تعذر قراءة سجل الأخطاء'));
   assert(!(await page.locator('main').innerText()).includes('لا توجد أخطاء مسجلة'));
  } finally {
   fs.unlinkSync(logDirectory);
   fs.renameSync(logDirectory+'-saved',logDirectory);
  }
  assert.deepEqual(suiteFailures,[],'Failed browser regression suites');
  console.log('PASS: fresh forced change, account/IP limits across sessions, lock expiry, blocked writes, password policy/current-password/confirmation/CSRF, old credential rejection, session revocation, idle timeout and cookie protections.');
 } finally {
  if(browser)await browser.close();
  if(server && server.exitCode === null){server.kill();await new Promise(resolve=>server.once('exit',resolve));}
  runPHP('require "config/database.php"; $pdo->exec("DROP DATABASE `".DB_NAME."`");');
  fs.rmSync(temporary,{recursive:true,force:true});
 }
})().catch(error=>{console.error(error);process.exitCode=1;});
