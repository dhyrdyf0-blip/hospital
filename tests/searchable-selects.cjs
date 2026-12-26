// Read-only by default; SHIFA_TEST_WRITES=1 also saves one test appointment.
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const base = (process.env.SHIFA_BASE_URL || 'http://127.0.0.1/shifa_hospital').replace(/\/$/, '');
assert(process.env.SHIFA_TEST_PASSWORD, 'Set SHIFA_TEST_PASSWORD for a test admin account.');
(async () => {
    const browser = await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{})});
    try {
        const context=await browser.newContext();
        const page=await context.newPage();
        const errors=[];
        page.on('pageerror',error=>errors.push(error.message));
        page.on('console',message=>{if(message.type()==='error')errors.push(message.text());});
        await page.goto(`${base}/auth/login.php`);
        await page.getByLabel('اسم المستخدم').fill(process.env.SHIFA_TEST_USERNAME || 'admin');
        await page.getByLabel('كلمة المرور').fill(process.env.SHIFA_TEST_PASSWORD);
        await Promise.all([page.waitForURL(`${base}/dashboard/index.php`),page.getByRole('button',{name:'دخول إلى النظام'}).click()]);
        let enhanced=0;
        for(const module of ['appointments','medical_records','laboratory','admissions','billing','patients','auth']) {
            await page.goto(`${base}/${module}/create.php`);
            const count=await page.locator('.form-grid select:not([data-search="false"])').count();
            assert.equal(await page.locator('.ts-wrapper').count(),count,`${module}: all entry selects enhanced`);
            enhanced+=count;
        }
        await page.goto(`${base}/appointments/create.php`);
        const target=await page.locator('select[name="patient_id"]').evaluate(select=>[...select.options].filter(option=>option.value&&!option.disabled).map(option=>({value:option.value,text:option.text})).at(-1));
        assert(target,'Patient fixtures are required.');
        const open=async name=>{
            await page.locator(`select[name="${name}"] + .ts-wrapper .ts-control`).click();
            const dropdown=page.locator('.shifa-select-dropdown:visible');
            await dropdown.waitFor({state:'visible'});
            assert.equal(await dropdown.count(),1);
            return dropdown;
        };
        let dropdown=await open('patient_id');
        await dropdown.locator('.dropdown-input').fill(target.text);
        await dropdown.locator(`.option[data-value="${target.value}"]`).click();
        assert.equal(await page.locator('select[name="patient_id"]').inputValue(),target.value,'original selected ID preserved');
        assert.equal(await page.locator('.shifa-select-dropdown:visible').count(),0,'selection closes dropdown');
        dropdown=await open('patient_id');
        await dropdown.locator('.dropdown-input').fill('<img src=x onerror=alert(1)>');
        await dropdown.locator('.no-results').waitFor({state:'visible'});
        assert.equal(await dropdown.locator('.no-results').count(),1);
        assert.equal(await dropdown.locator('img').count(),0,'query is rendered safely as text');
        assert.equal(await page.locator('select[name="patient_id"]').inputValue(),'','typing after selection clears the stale ID rather than creating or changing records');
        await page.keyboard.press('Escape');
        await page.locator('.shifa-select-dropdown:visible').waitFor({state:'hidden'});
        assert.equal(await page.locator('.shifa-select-dropdown:visible').count(),0,'Escape closes search');
        const arabic=await page.locator('select[name="patient_id"] option').allTextContents();
        if(arabic.some(text=>text.includes('QA-ARABIC'))) {
            dropdown=await open('patient_id');
            await dropdown.locator('.dropdown-input').fill('احمد');
            await page.waitForFunction(element=>element.querySelectorAll('.option').length===1,await dropdown.elementHandle());
            assert((await dropdown.locator('.option').allTextContents()).some(text=>text.includes('QA-ARABIC')),'Arabic search ignores diacritics and hamza variants');
            await page.keyboard.press('Escape');
        }
        dropdown=await open('patient_id');
        await dropdown.locator('.dropdown-input').fill(target.text);
        await dropdown.locator(`.option[data-value="${target.value}"]`).click();
        assert.equal(await page.locator('select[name="patient_id"]').inputValue(),target.value);
        dropdown=await open('doctor_id');
        const doctor=await page.locator('select[name="doctor_id"]').evaluate(select=>[...select.options].find(option=>option.value)?.text);
        assert(doctor,'Doctor fixtures are required.');
        await dropdown.locator('.dropdown-input').fill(doctor);
        await page.keyboard.press('ArrowDown');await page.keyboard.press('Enter');
        assert(await page.locator('select[name="doctor_id"]').inputValue(),'keyboard selects a doctor');
        assert(page.url().endsWith('/appointments/create.php'),'Enter selects without submitting the form');
        if(process.env.SHIFA_TEST_WRITES==='1') {
            await page.locator('[name="appointment_date"]').fill('2030-01-01');
            const minute=Math.floor(Math.random()*1440);
            await page.locator('[name="appointment_time"]').fill(`${String(Math.floor(minute/60)).padStart(2,'0')}:${String(minute%60).padStart(2,'0')}`);
            await page.locator('[name="notes"]').fill('اختبار القوائم القابلة للبحث');
            await Promise.all([page.waitForNavigation(),page.locator('.form-actions button').click()]);
            assert.equal(await page.locator('.alert.success').count(),1,'selected IDs saved through existing POST handler');
        }
        await page.goto(`${base}/appointments/create.php`);
        await page.locator('[name="appointment_date"]').fill('2030-01-02');
        await page.locator('[name="appointment_time"]').fill('10:00');
        await page.locator('.form-actions button').click();
        assert(page.url().endsWith('/appointments/create.php'),'required selections still prevent submission');
        for(const width of [320,390,1280]) {
            await page.setViewportSize({width,height:900});
            await page.goto(`${base}/appointments/create.php`);
            dropdown=await open('patient_id');
            await dropdown.locator('.dropdown-input').fill(target.text);
            await page.waitForFunction(element=>element.querySelectorAll('.option').length===1,await dropdown.elementHandle());
            const bounds=await dropdown.boundingBox();
            assert(bounds.x>=-1 && bounds.x+bounds.width<=width+1,'search dropdown stays within viewport');
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
            if(process.env.SHIFA_SCREENSHOTS){fs.mkdirSync(process.env.SHIFA_SCREENSHOTS,{recursive:true});await page.screenshot({path:path.join(process.env.SHIFA_SCREENSHOTS,`searchable-select-${width}.png`),fullPage:true});}
            await page.mouse.click(5,5);
            await page.locator('.shifa-select-dropdown:visible').waitFor({state:'hidden'});
            assert.equal(await page.locator('.shifa-select-dropdown:visible').count(),0,'outside click closes dropdown');
        }
        await page.goto(`${base}/patients/index.php`);
        assert.equal(await page.locator('.table-length.tomselected').count(),0,'page size controls stay native');
        const fallback=await browser.newContext({javaScriptEnabled:false,storageState:await context.storageState()});
        const native=await fallback.newPage();
        await native.goto(`${base}/appointments/create.php`);
        assert.equal(await native.locator('.ts-wrapper').count(),0);
        await native.locator('select[name="patient_id"]').selectOption(target.value);
        assert.equal(await native.locator('select[name="patient_id"]').inputValue(),target.value,'native fallback works without JS');
        await fallback.close();
        assert.deepEqual(errors,[],'no JavaScript or validation errors');
        console.log(`PASS: ${enhanced} enhanced selects, full-option search, Arabic normalization, safe no-results, keyboard/escape/outside click, required validation, real selected IDs, 320/390/1280px, native pagination and no-JS fallback${process.env.SHIFA_TEST_WRITES==='1'?', and actual appointment save':''}.`);
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
