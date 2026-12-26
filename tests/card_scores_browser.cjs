'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {chromium} = require('playwright');

async function run() {
    const browser = await chromium.launch({
        executablePath: process.env.OPG_CHROMIUM_PATH,
        args: ['--no-sandbox', '--disable-dev-shm-usage', '--disable-gpu', '--no-zygote']
    });
    const errors = [];
    try {
        for (const width of [360, 1440]) {
            const context = await browser.newContext({viewport: {width, height: 850}});
            const page = await context.newPage();
            page.setDefaultTimeout(25000);
            page.on('pageerror', error => errors.push(error.message));
            await page.goto(process.env.OPG_HTTP_BASE);
            await page.getByRole('link', {name: 'امتیازشمار حضوری'}).click();
            await page.getByRole('heading', {name: 'امتیازشمار بازی‌های کارتی حضوری'}).waitFor();
            assert.ok(await page.evaluate(async () => {
                await document.fonts.ready;
                return [...document.fonts].some(font => font.family.includes('Vazirmatn') && font.status === 'loaded');
            }));
            for (const mode of ['light', 'dark']) {
                await page.evaluate(value => localStorage.setItem('opg_mode', value), mode);
                await page.reload();
                assert.equal(await page.locator('html').getAttribute('data-mode'), mode);
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            }
            const play = page.locator('#csPlay');
            await play.getByLabel('نام بازیکن ۱').fill('آوا');
            await play.getByLabel('نام بازیکن ۲').fill('<آرش>');
            await play.getByRole('button', {name: 'شروع جلسه'}).click();
            await play.getByLabel('بازیکن برای انتخاب کارت').selectOption('1');
            await play.getByRole('button', {name: '۷ پیک', exact: true}).click();
            await play.getByLabel('آخرین کارت برنده سرباز بود').check();
            await play.getByRole('button', {name: 'ثبت دور', exact: true}).click();
            assert.match(await play.innerText(), /۱۴/);
            assert.match(await play.innerText(), /<آرش>/);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            await page.reload();
            assert.match(await play.innerText(), /۱۴/);
            await play.getByRole('button', {name: 'اصلاح دور ۱'}).click();
            await play.getByLabel('آخرین کارت برنده سرباز بود').uncheck();
            await play.getByRole('button', {name: 'ذخیرهٔ اصلاح'}).click();
            assert.doesNotMatch(await play.innerText(), /۱۴/);
            await page.getByRole('button', {name: 'تاریخچه', exact: true}).click();
            await page.locator('#csHistory summary').click();
            await page.getByRole('button', {name: 'مشاهدهٔ جلسه و دورها'}).click();
            assert.match(await play.innerText(), /<آرش>/);

            await play.getByRole('button', {name: 'جلسهٔ جدید'}).click();
            await play.getByLabel('بازی', {exact: true}).selectOption('shelem');
            for (const [label, name] of [['بازیکن اول تیم ۱', 'یک'], ['بازیکن دوم تیم ۱', 'دو'],
                ['بازیکن اول تیم ۲', 'سه'], ['بازیکن دوم تیم ۲', 'چهار']]) {
                await play.getByLabel(label, {exact: true}).fill(name);
            }
            await play.getByRole('button', {name: 'شروع جلسه'}).click();
            await play.getByLabel('رقم پیشنهاد').fill('۱۲۰');
            await play.getByLabel('امتیاز خام حاکم').fill('۱۱۵');
            await play.getByRole('button', {name: 'ثبت دور', exact: true}).click();
            assert.match(await play.innerText(), /۱۲۰/);
            assert.match(await play.innerText(), /۵۰/);
            await play.getByRole('link', {name: 'آموزش این بازی'}).click();
            assert.equal(await page.locator('#csGuideShelem').getAttribute('open'), '');

            await play.getByRole('button', {name: 'جلسهٔ جدید'}).click();
            await play.getByLabel('بازی', {exact: true}).selectOption('twentyOne');
            await play.getByLabel('تعداد بازیکنان', {exact: true}).selectOption('2');
            await play.getByLabel('نام بازیکن ۱').fill('کیان');
            await play.getByLabel('نام بازیکن ۲').fill('مینا');
            await play.getByLabel('تعداد دورهای جلسه').fill('۱');
            await play.getByRole('button', {name: 'شروع جلسه'}).click();
            await play.getByRole('button', {name: 'آس پیک'}).click();
            await play.getByRole('button', {name: 'شاه پیک'}).click();
            await play.getByLabel('بازیکن برای انتخاب کارت').selectOption('1');
            assert.equal(await play.getByRole('button', {name: 'آس پیک'}).isDisabled(), true);
            await play.getByRole('button', {name: '۵ پیک'}).click();
            await play.getByRole('button', {name: '۶ پیک'}).click();
            await play.getByRole('button', {name: 'ثبت دور', exact: true}).click();
            assert.match(await play.innerText(), /برندهٔ جلسه — کیان/);
            assert.match(await play.innerText(), /۲۱ طبیعی/);

            if (process.env.OPG_HTTP_FIXTURE_JSON) {
                const {cookies} = JSON.parse(readFileSync(process.env.OPG_HTTP_FIXTURE_JSON, 'utf8'));
                const [name, value] = cookies[0].split('=');
                await context.addCookies([{name, value, url: process.env.OPG_HTTP_BASE}]);
                await page.goto(process.env.OPG_HTTP_BASE + 'games.php');
                await page.getByRole('link', {name: 'امتیازشمار بازی‌های کارتی حضوری'}).click();
                await page.waitForURL('**/card_scores.php');
                await page.waitForFunction(() => window.OPG?.userId != null);
                assert.equal(await page.evaluate(() => window.OPG.userId), 1);
                await page.getByRole('button', {name: 'تاریخچه', exact: true}).click();
                assert.match(await page.locator('#csHistory').innerText(), /هنوز جلسه‌ای ذخیره نشده/);
                if (width === 360) {
                    await page.getByRole('button', {name: 'بیشتر', exact: true}).click();
                    assert.equal(await page.locator('#mobileMoreSheet').getByRole('link', {name: 'امتیازشمار حضوری'}).isVisible(), true);
                }
            }
            await context.close();
        }
        assert.deepEqual(errors, []);
        console.log('PASS card scores browser: three games, guest/history/account isolation, correction, 360/1440px, light/dark, local font');
    } finally {
        await browser.close();
    }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
