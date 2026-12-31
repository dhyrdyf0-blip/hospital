// Run against the disposable PHP + MariaDB browser test app, never production.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const path = require('node:path');
assert.equal(process.env.SHIFA_TEST_WRITES, '1');
assert(/^hospital_(?:auth_)?test_[a-f0-9]+$/.test(process.env.DB_NAME || ''), 'Disposable test database required');
const base = process.env.SHIFA_BASE_URL;
assert(/^http:\/\/(127\.0\.0\.1|localhost):\d+\//.test(base || ''), 'Local test server required');
const php = process.env.SHIFA_PHP || 'php';
const db = (code, ...args) => JSON.parse(execFileSync(php, ['-r', 'require "config/database.php"; '+code, ...args],
    {cwd:path.resolve(__dirname,'..'),encoding:'utf8'}));
const query = (sql,args=[]) => db('$s=$pdo->prepare($argv[1]);$s->execute(json_decode($argv[2],true));echo json_encode($s->fetchAll());',sql,JSON.stringify(args));
const num=(sql,args=[])=>Number(Object.values(query(sql,args)[0])[0]);
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{})});
 try {
    const page=await browser.newPage();
    const login=async(p,user,password)=>{
      await p.goto(base+'/auth/login.php');
      const token=await p.locator('[name=csrf]').inputValue();
      const r=await p.request.post(base+'/auth/login.php',{form:{csrf:token,username:user,password},maxRedirects:0});
      assert.equal(r.status(),302);
      assert(r.headers().location.endsWith('/dashboard/index.php'));
      await p.goto(base+'/dashboard/index.php');
    };
    await login(page,process.env.SHIFA_TEST_USERNAME||'admin',process.env.SHIFA_TEST_PASSWORD);
    const token=async()=>page.locator('[name=csrf]').first().inputValue();
    const suffix=randomBytes(4).toString('hex');
    const password='Test!'+randomBytes(12).toString('hex')+'A1';
    const accounts={};
    for(const role of ['doctor','pharmacist','reception','accountant','lab','nurse','physician_assistant']){
      const username='qa_'+role+'_'+suffix;
      await page.goto(base+'/auth/create.php');
      assert.equal(await page.locator('select[name=role] option[value="'+role+'"]').count(),1);
      const r=await page.request.post(base+'/auth/users.php',{form:{csrf:await token(),username,full_name:'QA '+role+' '+suffix,password,role},maxRedirects:0});
      assert.equal(r.status(),302);
      accounts[role]={username,id:num('SELECT id FROM users WHERE username=?',[username])};
      assert(accounts[role].id>0);
    }
    // 1 and 8: each account creates exactly the appropriate pending profile.
    const doctorId=num('SELECT id FROM doctors WHERE user_id=?',[accounts.doctor.id]);
    const pharmacistId=num('SELECT id FROM staff_profiles WHERE user_id=?',[accounts.pharmacist.id]);
    assert(doctorId>0&&pharmacistId>0);
    assert.equal(num('SELECT COUNT(*) FROM doctors WHERE user_id=?',[accounts.pharmacist.id]),0);
    assert.equal(num('SELECT COUNT(*) FROM doctors WHERE user_id=?',[accounts.doctor.id]),1);
    assert.equal(num('SELECT COUNT(*) FROM doctors WHERE id=? AND department_id IS NULL AND specialty_id IS NULL',[doctorId]),1);
    await page.goto(base+'/doctors/index.php?doctors_q='+encodeURIComponent('QA doctor '+suffix));
    assert((await page.locator('#table-doctors').innerText()).includes('يحتاج استكمال الملف'));
    assert((await page.locator('#staff-pharmacist').innerText()).includes('QA pharmacist '+suffix));
    for(const label of ['الطاقم الطبي','الممرضون','مساعدو الأطباء','طاقم المختبر','طاقم الصيدلية','إدارة الأقسام'])assert((await page.locator('main').innerText()).includes(label));
    // 2, 6, 7: select a stable doctor user id, real department, stable specialty.
    await page.goto(base+'/doctors/create.php');
    assert.equal(await page.locator('select[name=user_id] option[value="'+accounts.doctor.id+'"]').count(),1);
    assert.equal(await page.locator('select[name=user_id] option[value="'+accounts.pharmacist.id+'"]').count(),0);
    assert.equal(await page.locator('input[name=full_name]').count(),0);
    const department=num('SELECT id FROM departments WHERE archived_at IS NULL ORDER BY id LIMIT 1');
    const specialty=num('SELECT id FROM specialties WHERE archived_at IS NULL ORDER BY id LIMIT 1');
    const values={csrf:await token(),user_id:String(accounts.doctor.id),department_id:String(department),specialty_id:String(specialty),consultation_fee:'25',phone:'',email:''};
    const rejected=await page.request.post(base+'/doctors/create.php',{form:{...values,user_id:'اسم طبيب بلا اختيار'},maxRedirects:0});
    assert.equal(rejected.status(),200);
    assert((await rejected.text()).includes('اختر حساب طبيب'));
    const wrongRole=await page.request.post(base+'/doctors/create.php',{form:{...values,user_id:String(accounts.pharmacist.id)},maxRedirects:0});
    assert.equal(wrongRole.status(),200);
    assert((await wrongRole.text()).includes('الحساب المختار ليس حساب طبيب فعالًا'));
    assert.equal(num('SELECT COUNT(*) FROM doctors WHERE user_id=?',[accounts.pharmacist.id]),0);
    assert.equal(num('SELECT COUNT(*) FROM doctors WHERE id=? AND department_id IS NULL AND specialty_id IS NULL',[doctorId]),1);
    assert.equal(num('SELECT COUNT(*) FROM doctors WHERE user_id=?',[accounts.doctor.id]),1);
    assert.equal((await page.request.post(base+'/doctors/create.php',{form:values,maxRedirects:0})).status(),302);
    assert.equal(num('SELECT id FROM doctors WHERE user_id=?',[accounts.doctor.id]),doctorId);
    assert.equal(num('SELECT COUNT(*) FROM doctors WHERE user_id=?',[accounts.doctor.id]),1);
    const dup=await page.request.post(base+'/doctors/create.php',{form:values,maxRedirects:0});
    assert.equal(dup.status(),200);assert((await dup.text()).includes('مكتمل بالفعل'));
    await page.goto(base+'/doctors/index.php?specialty_id='+specialty+'&doctors_q='+encodeURIComponent('QA doctor '+suffix));
    assert((await page.locator('#table-doctors').innerText()).includes('جاهز للحجز'));
    const deptName=query('SELECT name FROM departments WHERE id=?',[department])[0].name;
    assert((await page.locator('#table-doctors').innerText()).includes(deptName));

    // Re-saving login updates the existing profile; it never duplicates it.
    await page.goto(base+'/auth/edit.php?id='+accounts.doctor.id);
    const form=await page.locator('form.form-grid').evaluate(f=>Object.fromEntries(new FormData(f)));
    const edit=await page.request.post(base+'/auth/edit.php?id='+accounts.doctor.id,{form:{...form,full_name:'QA updated '+suffix},maxRedirects:0});
    assert.equal(edit.status(),302);
    assert.equal(num('SELECT COUNT(*) FROM doctors WHERE user_id=?',[accounts.doctor.id]),1);
    assert.equal(query('SELECT full_name FROM doctors WHERE id=?',[doctorId])[0].full_name,'QA updated '+suffix);

    // 7: old exact synonyms map; a value without a known match remains unchanged.
    const old=db('$pdo->prepare("INSERT INTO doctors(full_name,specialization) VALUES(?,?)")->execute(["QA legacy unknown","UNKNOWN-QA"]);$a=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO doctors(full_name,specialization) VALUES(?,?)")->execute(["QA legacy known","عام"]);$b=(int)$pdo->lastInsertId();require_once "database/migrations/staff.php";hospital_staff_migrate($pdo);echo json_encode([$a,$b]);');
    const unknown=query('SELECT specialization,legacy_specialization,specialty_id,user_id FROM doctors WHERE id=?',[old[0]])[0];
    assert.equal(unknown.specialization,'UNKNOWN-QA');assert.equal(unknown.legacy_specialization,'UNKNOWN-QA');
    assert.equal(unknown.specialty_id,null);assert.equal(unknown.user_id,null);
    assert.equal(num('SELECT specialty_id FROM doctors WHERE id=?',[old[1]]),1);
    await page.goto(base+'/doctors/index.php?doctors_q=QA+legacy+unknown');
    assert((await page.locator('#table-doctors').innerText()).includes('غير معيّن'));
    assert((await page.locator('#table-doctors').innerText()).includes('يحتاج ربطًا يدويًا'));

    // Each counter comes from its own source, excluding archived rows.
    await page.goto(base+'/dashboard/index.php');
    const card=async label=>Number(await page.locator('.stat').filter({has:page.getByText(label,{exact:true})}).locator('strong').innerText());
    assert.equal(await card('حسابات الدخول (غير المؤرشفة)'),num('SELECT COUNT(*) FROM users WHERE archived_at IS NULL'));
    assert.equal(await card('سجلات الأطباء (الإجمالي)'),num('SELECT COUNT(*) FROM doctors WHERE archived_at IS NULL'));
    assert.equal(await card('ملفات الأطباء الجاهزة للحجز'),num("SELECT COUNT(*) FROM doctors d JOIN users u ON u.id=d.user_id AND u.role='doctor' AND u.is_active=1 AND u.archived_at IS NULL JOIN departments dep ON dep.id=d.department_id AND dep.archived_at IS NULL JOIN specialties sp ON sp.id=d.specialty_id AND sp.archived_at IS NULL WHERE d.archived_at IS NULL"));

    // 3 and 12: independent sessions for all roles. Sidebar and server denial agree.
    const policy={
      doctor:['dashboard','team','patients','appointments','medical_records','laboratory'],
      reception:['dashboard','patients','doctors','appointments','admissions','billing'],
      pharmacist:['dashboard','pharmacy'],accountant:['dashboard','billing','reports'],
      lab:['dashboard','laboratory'],nurse:['dashboard','clinical_staff'],physician_assistant:['dashboard','clinical_staff']
    };
    const modules=['dashboard','clinical_staff','team','patients','doctors','departments','appointments','medical_records','laboratory','pharmacy','admissions','billing','reports','auth'];
    for(const [role,allowed] of Object.entries(policy)){
      const user=await browser.newPage();await login(user,accounts[role].username,password);
      for(const module of modules){
        const route=module==='auth'?'auth/users.php':module+'/index.php';
        assert.equal(await user.locator('.sidebar-links a[href$="/'+route+'"]').count(),allowed.includes(module)?1:0,role+' nav '+module);
        if(!allowed.includes(module))assert.equal((await user.request.get(base+'/'+route,{maxRedirects:0})).status(),403,role+' server '+module);
      }
      await user.close();
    }
    console.log('PASS: staff linkage, account uniqueness, profile completion, reference filters, legacy values, distinct counters, eight-role navigation/server boundaries.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
