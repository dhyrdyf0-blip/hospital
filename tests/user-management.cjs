// Creates one test account and leaves it disabled. Run only against a test instance.
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const assert = require('node:assert/strict');
const { randomBytes } = require('node:crypto');
assert.equal(process.env.SHIFA_TEST_WRITES, '1', 'Set SHIFA_TEST_WRITES=1 only for a test database.');
assert(process.env.SHIFA_TEST_PASSWORD, 'Set SHIFA_TEST_PASSWORD for a test admin account.');
const base = (process.env.SHIFA_BASE_URL || 'http://127.0.0.1/shifa_hospital').replace(/\/$/, '');
(async () => {
    const browser = await chromium.launch({ headless:true, ...(process.env.CHROMIUM_PATH ? {executablePath:process.env.CHROMIUM_PATH} : {}) });
    const admin = await (await browser.newContext()).newPage();
    const member = await (await browser.newContext()).newPage();
    const username = 'qa_account_'+Date.now();
    const renamed = username+'_edited';
    const oldPassword = 'Qa!'+randomBytes(12).toString('hex');
    const newPassword = 'Qb!'+randomBytes(12).toString('hex');
    let id;
    const choose = async (page, name, value) => {
        await page.locator(`select[name="${name}"] + .ts-wrapper .ts-control`).click();
        const dropdown=page.locator('.shifa-select-dropdown:visible');
        await dropdown.locator('.dropdown-input').fill('');
        await dropdown.locator(`.option[data-value="${value}"]`).click();
    };
    const submit = async page => Promise.all([page.waitForNavigation(),page.locator('.form-grid button').click()]);
    const login = async (page, user, password, success=true) => {
        await page.goto(`${base}/auth/logout.php`);
        await page.getByLabel('اسم المستخدم').fill(user);
        await page.getByLabel('كلمة المرور').fill(password);
        await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'دخول إلى النظام'}).click()]);
        assert(page.url().endsWith(success ? '/dashboard/index.php' : '/auth/login.php'));
        if (!success) assert.equal(await page.locator('.alert.danger').count(),1);
    };
    try {
        await login(admin,process.env.SHIFA_TEST_USERNAME || 'admin',process.env.SHIFA_TEST_PASSWORD);
        await admin.goto(`${base}/auth/create.php`);
        await admin.locator('[name="full_name"]').fill('مستخدم اختبار الحسابات');
        await admin.locator('[name="username"]').fill(username);
        await admin.locator('[name="password"]').fill(oldPassword);
        await choose(admin,'role','doctor');
        await submit(admin);
        await admin.locator('[name="users_q"]').fill(username);
        await Promise.all([admin.waitForNavigation(),admin.getByRole('button',{name:'بحث',exact:true}).click()]);
        const editHref = await admin.getByRole('link',{name:'تعديل المستخدم',exact:true}).getAttribute('href');
        id = new URL(editHref,base).searchParams.get('id');
        assert(id);
        await login(member,username,oldPassword);
        await admin.goto(`${base}/auth/edit.php?id=${id}`);
        assert.equal(await admin.locator('[name="password"]').inputValue(),'');
        await admin.locator('[name="full_name"]').fill('اسم المستخدم المعدل');
        await admin.locator('[name="username"]').fill(renamed);
        await submit(admin);
        await member.reload();
        assert((await member.locator('.account-name').textContent()).includes('اسم المستخدم المعدل'));
        await login(member,renamed,oldPassword); // Blank password preserved the existing hash.
        await admin.goto(`${base}/auth/edit.php?id=${id}`);
        await admin.locator('[name="password"]').fill(newPassword);
        await admin.locator('[name="password_confirmation"]').fill(newPassword);
        await submit(admin);
        await login(member,renamed,oldPassword,false);
        await login(member,renamed,newPassword);
        // Doctor accounts are created with pending profiles; complete one before clinical access.
        await admin.goto(`${base}/doctors/index.php?doctors_q=${encodeURIComponent('اسم المستخدم المعدل')}`);
        const doctorEdit=await admin.locator('a[href*="/doctors/edit.php?id="]').first().getAttribute('href');
        await admin.goto(new URL(doctorEdit,base).href);
        await choose(admin,'department_id',await admin.locator('[name="department_id"] option').nth(1).getAttribute('value'));
        await choose(admin,'specialty_id',await admin.locator('[name="specialty_id"] option').nth(1).getAttribute('value'));
        await submit(admin);
        assert.equal((await member.goto(`${base}/medical_records/index.php`)).status(),200);
        await admin.goto(`${base}/auth/edit.php?id=${id}`);
        await choose(admin,'role','reception');
        await submit(admin);
        assert.equal((await member.reload()).status(),403,'changed permissions apply to an existing session');
        assert.equal((await member.goto(`${base}/auth/edit.php?id=${id}`)).status(),403,'non-admin cannot edit users');
        assert.equal((await member.goto(`${base}/auth/status.php?id=${id}`)).status(),403,'non-admin cannot disable users');
        await admin.goto(`${base}/auth/status.php?id=${id}`);
        assert.equal((await member.goto(`${base}/dashboard/index.php`)).status(),200,'GET confirmation does not change account status');
        await submit(admin);
        await member.goto(`${base}/dashboard/index.php`);
        assert(member.url().endsWith('/auth/login.php'),'disabled account loses existing session access');
        await login(member,renamed,newPassword,false);
        await admin.goto(`${base}/auth/status.php?id=${id}`);
        assert.equal(await admin.locator('[name="is_active"]').inputValue(),'1');
        await submit(admin);
        await login(member,renamed,newPassword);
        await admin.goto(`${base}/auth/edit.php?id=${id}`);
        const data = await admin.locator('.form-grid').evaluate(form=>Object.fromEntries(new FormData(form)));
        const csrfFailure = await admin.request.post(`${base}/auth/edit.php?id=${id}`,{form:{...data,csrf:'invalid'}});
        assert.equal(csrfFailure.status(),419);
        const duplicate = await admin.request.post(`${base}/auth/edit.php?id=${id}`,{form:{...data,username:process.env.SHIFA_TEST_USERNAME || 'admin'}});
        assert((await duplicate.text()).includes('قد يكون اسم المستخدم مستخدمًا'));
        const mismatch = await admin.request.post(`${base}/auth/edit.php?id=${id}`,{form:{...data,password:newPassword,password_confirmation:'mismatch-password'}});
        assert((await mismatch.text()).includes('تأكيد كلمة المرور غير مطابق'));
        await admin.goto(`${base}/auth/edit.php?id=${id}`);
        assert.equal(await admin.locator('[name="username"]').inputValue(),renamed,'invalid edits did not mutate account');
        const missing = await admin.goto(`${base}/auth/edit.php?id=0`);
        assert.equal(missing.status(),404);
        await admin.goto(`${base}/auth/users.php?users_q=${encodeURIComponent(process.env.SHIFA_TEST_USERNAME || 'admin')}`);
        const selfRow=admin.locator('tbody tr').filter({has:admin.getByRole('cell',{name:process.env.SHIFA_TEST_USERNAME || 'admin',exact:true})});
        const selfHref=await selfRow.getByRole('link',{name:'تعديل المستخدم'}).getAttribute('href');
        const selfId=new URL(selfHref,base).searchParams.get('id');
        await admin.goto(`${base}/auth/edit.php?id=${selfId}`);
        const selfData=await admin.locator('.form-grid').evaluate(form=>Object.fromEntries(new FormData(form)));
        for(const change of [{is_active:'0'},{role:'doctor'}]) {
            const response=await admin.request.post(`${base}/auth/edit.php?id=${selfId}`,{form:{...selfData,...change}});
            assert((await response.text()).includes('لا يمكنك تعطيل حسابك الحالي'));
        }
        assert.equal((await admin.goto(`${base}/dashboard/index.php`)).status(),200);
        console.log('PASS: edit name/username, preserve blank password, change password, updated session permissions, disable/re-enable, revoke active session, prevent disabled login, admin authorization, CSRF, duplicate name, mismatched confirmation, missing user, and current-admin protection.');
    } finally {
        if(id) {
            await admin.goto(`${base}/auth/status.php?id=${id}`);
            const csrf=await admin.locator('[name="csrf"]').inputValue();
            await admin.request.post(`${base}/auth/status.php?id=${id}`,{form:{csrf,is_active:'0'}});
        }
        await browser.close();
    }
})().catch(error=>{console.error(error);process.exitCode=1;});
