// Read-only UI smoke test. Run against a local/test instance with an admin account.
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const base = (process.env.SHIFA_BASE_URL || 'http://127.0.0.1/shifa_hospital').replace(/\/$/, '');
const password = process.env.SHIFA_TEST_PASSWORD;
assert(password, 'Set SHIFA_TEST_PASSWORD to the password of a local/test admin account.');
const pages = ['dashboard', 'patients', 'doctors', 'departments', 'appointments', 'medical_records', 'laboratory', 'pharmacy', 'admissions', 'billing', 'reports', 'auth/users'];

(async () => {
    const browser = await chromium.launch({ headless: true, ...(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {}) });
    try {
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.on('response', response => {
            if (response.status() >= 400) errors.push(`${response.status()} ${response.url()}`);
        });
        await page.goto(`${base}/auth/login.php`);
        await page.getByLabel('اسم المستخدم').fill(process.env.SHIFA_TEST_USERNAME || 'admin');
        await page.getByLabel('كلمة المرور').fill(password);
        await Promise.all([
            page.waitForURL(`${base}/dashboard/index.php`),
            page.getByRole('button', { name: 'دخول إلى النظام' }).click(),
        ]);
        let checked = 0;
        let formChecks = 0;
        for (const width of [320, 390, 1280]) {
            await page.setViewportSize({ width, height: 900 });
            for (const module of pages) {
                const target = module === 'auth/users' ? 'auth/users.php' : `${module}/index.php`;
                const response = await page.goto(`${base}/${target}`);
                assert.equal(response.status(), 200, `${target} HTTP status`);
                await page.evaluate(() => document.fonts.ready);
                assert.equal(await page.locator('.page-heading h1').count(), 1, `${target} branded heading`);
                assert.equal(await page.locator('.site-footer').count(), 1, `${target} footer`);
                assert.equal(await page.locator('.sidebar-links [aria-current="page"]').count(), 1, `${target} active section`);
                assert.equal(await page.locator('.topbar .account-menu').count(), 0, 'account stays in navigation');
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, `${target} overflow at ${width}`);
                assert.equal(await page.locator('.content .form-grid, .content .inline-form').count(), 0, `${target} list contains no entry or update forms`);
                assert(await page.locator('.table-wrap').evaluateAll(elements => elements.every(element => element.tabIndex === 0 && element.getAttribute('aria-label'))), `${target} accessible tables`);
                assert(await page.locator('.table-wrap table').evaluateAll(tables => tables.every(table => table.rows.length > 1)), `${target} data rows or empty state`);
                assert(await page.locator('input[type="hidden"]').evaluateAll(inputs => inputs.every(input => getComputedStyle(input).display === 'none')), 'hidden fields remain hidden');
                const before = await page.locator('.content').boundingBox();
                await page.locator('.menu-toggle').click();
                await page.waitForTimeout(300);
                const after = await page.locator('.content').boundingBox();
                if (width <= 800) {
                    assert(Math.abs(before.y - after.y) < 1, 'mobile floats without moving content');
                    assert.equal(await page.locator('.sidebar').evaluate(element => getComputedStyle(element).position), 'fixed');
                } else {
                    assert(Math.abs(before.width - after.width - 230) < 1, 'desktop pushes content');
                }
                await page.keyboard.press('Escape');
                assert.equal(await page.locator('.menu-toggle').getAttribute('aria-expanded'), 'false');
                await page.waitForTimeout(300);
                if (process.env.SHIFA_SCREENSHOTS && ['patients', 'billing', 'reports'].includes(module) && width !== 320) {
                    fs.mkdirSync(process.env.SHIFA_SCREENSHOTS, { recursive: true });
                    await page.screenshot({ path: path.join(process.env.SHIFA_SCREENSHOTS, `${module}-${width}.png`), fullPage: true });
                }
                checked++;
                if (!['dashboard', 'reports'].includes(module)) {
                    const listUrl = page.url();
                    await page.locator('.page-heading .page-action').click();
                    assert(page.url().endsWith('/create.php'), `${module} explicit create button`);
                    assert.equal(await page.locator('.form-page form.form-grid').count(), 1, `${module} separate form`);
                    assert.equal(await page.locator('.table-wrap').count(), 0, `${module} form does not contain list`);
                    assert.equal(await page.locator('input[name="csrf"]').count(), 1, `${module} CSRF token`);
                    assert.equal(await page.locator('input[name="csrf"]').inputValue().then(value => value.length > 0), true);
                    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, `${module} form overflow at ${width}`);
                    if (process.env.SHIFA_SCREENSHOTS && module === 'patients' && width !== 320) {
                        await page.screenshot({ path: path.join(process.env.SHIFA_SCREENSHOTS, `patients-create-${width}.png`), fullPage: true });
                    }
                    await page.getByRole('link', { name: 'إلغاء والعودة', exact: true }).click();
                    assert.equal(page.url(), listUrl, `${module} cancel returns to list`);
                    formChecks++;
                }
            }
        }
        await page.goto(`${base}/auth/logout.php`);
        assert(page.url().endsWith('/auth/login.php'), 'logout returns to login');
        assert.equal(await page.locator('.login-shell').count(), 1);
        assert.deepEqual(errors, [], 'no HTTP or JavaScript errors');
        console.log(`PASS: ${checked} form-free list pages + ${formChecks} dedicated forms, actual login/logout, explicit add buttons, cancel navigation, CSRF tokens, responsive layout and assets.`);
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
