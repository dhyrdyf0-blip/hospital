// Read-only integration test. Best coverage with more than 50 patient records.
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const assert = require('node:assert/strict');
const base = (process.env.SHIFA_BASE_URL || 'http://127.0.0.1/shifa_hospital').replace(/\/$/, '');
assert(process.env.SHIFA_TEST_PASSWORD, 'Set SHIFA_TEST_PASSWORD for a test admin account.');
(async () => {
    const browser = await chromium.launch({ headless: true, ...(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {}) });
    try {
        const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
        await page.goto(`${base}/auth/login.php`);
        await page.getByLabel('اسم المستخدم').fill(process.env.SHIFA_TEST_USERNAME || 'admin');
        await page.getByLabel('كلمة المرور').fill(process.env.SHIFA_TEST_PASSWORD);
        await Promise.all([page.waitForURL(`${base}/dashboard/index.php`), page.getByRole('button', { name: 'دخول إلى النظام' }).click()]);
        const open = query => page.goto(`${base}/patients/index.php${query ? '?'+query : ''}`);
        const rows = () => page.locator('#table-patients tbody tr').filter({ hasNot: page.locator('.empty-state') });
        await open('');
        const total = Number(await page.locator('.table-info b').nth(1).innerText());
        assert(total > 0, 'Provide patient fixtures to exercise search and sorting.');
        assert.equal(await rows().count(), Math.min(10, total));
        for (const size of [25, 50, 10]) {
            await Promise.all([page.waitForNavigation(), page.locator('form[role="search"] select[name="patients_size"]').selectOption(String(size))]);
            assert.equal(await rows().count(), Math.min(size, total));
            assert.equal(new URL(page.url()).searchParams.get('patients_size'), String(size));
        }
        await open('patients_sort=id&patients_dir=asc');
        const ascending = await rows().evaluateAll(elements => elements.map(row => Number(row.cells[0].textContent.trim())));
        assert.deepEqual(ascending, [...ascending].sort((a,b)=>a-b));
        assert.equal(await page.locator('th[aria-sort="ascending"]').count(), 1);
        await page.locator('th[aria-sort="ascending"] a').click();
        const descending = await rows().evaluateAll(elements => elements.map(row => Number(row.cells[0].textContent.trim())));
        assert.deepEqual(descending, [...descending].sort((a,b)=>b-a));
        if (total > 10) await page.getByRole('link', { name: 'الأخيرة', exact: true }).click();
        const oldestNumber = await rows().last().locator('td').nth(1).innerText();
        await page.locator('form[role="search"] input[type="search"][name="patients_q"]').fill(oldestNumber);
        await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'بحث', exact: true }).click()]);
        assert.equal(await rows().count(), 1, 'Search reaches records outside the first page and old SQL limits');
        assert.equal(await rows().first().locator('td').nth(1).innerText(), oldestNumber);
        await page.locator('.table-reset').click();
        assert.equal(await rows().count(), Math.min(10, total));
        await open('patients_q=definitely-no-match-'+Date.now());
        assert.equal(await page.locator('.empty-state').count(), 1);
        assert((await page.locator('.table-info').innerText()).includes('0–0'));
        await open('patients_page=999999&patients_size=50');
        assert.equal(await rows().count(), total % 50 || Math.min(total, 50));
        await open('patients_page=-7&patients_size=999&patients_sort='+encodeURIComponent('id; DROP TABLE users'));
        assert.equal(await rows().count(), Math.min(10, total));
        assert.equal(await page.locator('form[role="search"] select[name="patients_size"]').inputValue(), '10');
        await open('patients_q='+encodeURIComponent('%_'));
        const matches = await rows().allInnerTexts();
        assert(matches.every(text => text.includes('%_')), 'LIKE wildcard characters are treated literally');
        await page.goto(`${base}/reports/index.php?monthly_page=2&monthly_size=10&stock_page=1&stock_size=10`);
        const monthPage = new URL(page.url()).searchParams.get('monthly_page');
        await Promise.all([page.waitForNavigation(), page.locator('select[name="stock_size"]').selectOption('25')]);
        assert.equal(new URL(page.url()).searchParams.get('monthly_page'), monthPage, 'Two tables preserve each other’s state');
        assert.equal(new URL(page.url()).searchParams.get('stock_size'), '25');
        await page.goto(`${base}/appointments/index.php?appointments_q=${encodeURIComponent('موعد خارج الحد القديم')}`);
        if (process.env.SHIFA_EXPECT_FIXTURES === '1') {
            assert.equal(await page.locator('#table-appointments tbody tr').count(), 1);
            assert((await page.locator('#table-appointments tbody').innerText()).includes('موعد خارج الحد القديم'));
        }
        await page.goto(`${base}/auth/users.php?users_q=${encodeURIComponent('طبيب')}&users_size=50`);
        const roles=await page.locator('#table-users tbody tr:not(:has(.empty-state)) td:nth-child(3)').allInnerTexts();
        assert(roles.length>0 && roles.every(role=>['طبيب','مساعد طبيب'].includes(role.trim())), 'Search uses the displayed Arabic role labels and substring matching');
        if (process.env.SHIFA_EXPECT_FIXTURES === '1') {assert(roles.some(role=>role.trim()==='طبيب'));assert(roles.some(role=>role.trim()==='مساعد طبيب'));}
        await page.goto(`${base}/auth/users.php?users_q=${encodeURIComponent('موقوف')}&users_size=50`);
        const states=await page.locator('#table-users tbody tr:not(:has(.empty-state)) td:nth-child(4)').allInnerTexts();
        assert(states.every(state=>state.trim()==='موقوف'), 'Search uses displayed Arabic account status');
        await open('patients_size[]=50&patients_q[]=invalid');
        assert.equal(await rows().count(),Math.min(10,total),'Invalid array parameters fall back safely');
        console.log(`PASS: 10/25/50 row limits, numeric sorting both ways, global search across ${total} patients, last-page navigation, reset/empty state, literal wildcard search, invalid parameters, and independent report tables.`);
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode=1; });
