import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { chromium } from 'playwright-core';

const base = new URL(process.env.TAPIN_BROWSER_URL ?? 'http://127.0.0.1:8000/');
const user = process.env.TAPIN_BROWSER_USER ?? 'admin';
const pass = process.env.TAPIN_BROWSER_PASSWORD;
if (!pass) throw new Error('Set TAPIN_BROWSER_PASSWORD for the isolated test dashboard.');
const temporary = mkdtempSync(join(tmpdir(), 'tapin-browser-'));
execFileSync(process.env.PHP_BINARY ?? 'php', ['tests/fixtures/financial.php', 'vendor/autoload.php', temporary, 'generate']);
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH ?? '/usr/bin/chromium', args: ['--no-sandbox'] });
const entry = path => new URL(path, base).href;
const waits = { timeout: 8000 };

try {
  for (const width of [390, 820, 1440]) {
    const context = await browser.newContext({ viewport: { width, height: 900 }, acceptDownloads: true });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('console', message => {
      if (message.type() === 'error' && !message.text().includes('502')) errors.push(message.text());
    });
    const assertLayout = () => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
    const home = page.getByRole('link', { name: 'خانه', exact: true });
    const card = name => page.locator('.home-cards').getByRole('link', { name });
    await page.route('**/api/post/run', async route => {
      const expected = route.request().postDataJSON().endpoint === 'shop_list';
      await route.fulfill(expected ? { json: { body: '{"fixture":"پاسخ آزمایشی"}', status: 200, ms: 14, captured: {} } }
        : { status: 502, json: { error: 'قطع ارتباط آزمایشی با سرویس' } });
    });
    await page.route('**/api/woo/run', route => route.fulfill({
      json: { scope: 'read', host: 'shop.example.test', orders: [{ id: 12, number: 'W12', status: 'completed' }] },
    }));
    let releaseProfiles;
    const profilesReady = new Promise(resolve => { releaseProfiles = resolve; });
    await page.route('**/api/woo/profiles', async route => {
      await profilesReady;
      await route.continue();
    }, { times: 1 });
    await page.route('**/api/woo/details', route => route.fulfill({
      json: { version: '10.0', wp_version: '6.9', php_version: '8.4', wp_memory_limit: 256 * 1024 * 1024, https: true },
    }));

    assert.equal((await page.goto(base.href))?.status(), 200);
    await page.getByLabel('نام کاربری').fill(user);
    await page.getByLabel('رمز عبور').fill(pass);
    await page.getByRole('button', { name: 'ورود', exact: true }).click();
    await card('تست API تاپین').waitFor(waits);
    assert.ok(await assertLayout());
    await card('تست API تاپین').click();
    await page.getByRole('heading', { name: 'پست', exact: true }).waitFor(waits);
    for (const [service, total] of [['تیپاکس', '۱۸ مسیر'], ['قطاربار', '۱۵ مسیر'], ['پست', '۳۶ مسیر']]) {
      await page.getByRole('button', { name: service, exact: true }).click();
      await page.getByText(total, { exact: true }).waitFor(waits);
    }
    await page.getByText('لیست فروشگاه‌ها', { exact: true }).click();
    const list = page.locator('details[open]').filter({ hasText: 'لیست فروشگاه‌ها' });
    await list.getByRole('button', { name: 'ارسال درخواست' }).click();
    await list.locator('pre').getByText('پاسخ آزمایشی', { exact: false }).waitFor(waits);
    await list.getByRole('button', { name: 'جست‌وجو', exact: true }).click();
    await list.getByRole('searchbox').fill('آزمایشی');
    assert.equal(await list.locator('mark').textContent(), 'آزمایشی');
    await page.getByText('جزئیات فروشگاه', { exact: true }).click();
    const failure = page.locator('details[open]').filter({ hasText: 'جزئیات فروشگاه' });
    await failure.getByRole('button', { name: 'ارسال درخواست' }).click();
    await failure.getByText('قطع ارتباط آزمایشی با سرویس').waitFor(waits);
    assert.ok(await assertLayout());

    await home.click();
    await card('بررسی ووکامرس').click();
    await page.getByRole('heading', { name: 'ووکامرس', exact: true }).waitFor(waits);
    assert.equal(await page.getByRole('button', { name: 'پست', exact: true }).count(), 0);
    const wooTest = page.getByRole('button', { name: 'تست و دریافت سفارش‌ها' });
    assert.equal(await wooTest.isDisabled(), true);
    releaseProfiles();
    await wooTest.click();
    await page.getByText('سفارش W12', { exact: false }).waitFor(waits);
    await page.getByRole('button', { name: 'جزئیات بیشتر' }).click();
    const details = page.getByRole('dialog', { name: 'جزئیات فروشگاه' });
    await details.getByText('نسخه ووکامرس').waitFor(waits);
    await details.getByRole('button', { name: 'بستن', exact: true }).click();
    assert.ok(await assertLayout());

    await home.click();
    await card('گزارش‌گیری مالی').click();
    await page.getByLabel('گزارش سفارشات').setInputFiles(join(temporary, 'orders.xlsx'));
    await page.getByLabel('گزارش شارژ پنل').setInputFiles(join(temporary, 'charges.xls'));
    for (const [field, value] of [['expense', '۲۰٬۰۰۰'], ['positive', '15,000'], ['subscription', '5,000']]) {
      await page.locator('[name="' + field + '"]').fill(value);
    }
    await page.getByRole('button', { name: 'محاسبه' }).click();
    await page.locator('.balance strong').waitFor(waits);
    const amount = (await page.locator('.balance strong').textContent()).replace(/[−–]/g, '-').replace(/[^۰-۹0-9-]/g, '');
    assert.equal(amount.replace(/[۰-۹]/g, digit => '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit)), '2711600');
    assert.equal(await page.getByRole('columnheader', { name: 'مبلغ تسویه', exact: true }).count(), 1);
    assert.equal(await page.getByRole('columnheader', { name: 'وضعیت تسویه', exact: true }).count(), 1);
    assert.equal(await page.getByRole('columnheader', { name: 'بسته‌بندی', exact: true }).count(), 0);
    assert.equal(await page.getByText('کل بستانکاری از پست (توزیع شد یا تأیید مدیر مالی)', { exact: true }).count(), 1);
    const currentBalance = page.locator('.summary > div').filter({ has: page.getByText('موجودی فعلی', { exact: true }) });
    assert.equal(await currentBalance.locator('dd').textContent(), await page.locator('.balance strong').textContent());
    await page.getByText('سفارش‌های کنارگذاشته‌شدهٔ بدون بارکد', { exact: false }).waitFor(waits);
    await page.getByLabel('جست‌وجوی بارکد').fill('00123');
    await page.waitForFunction(() => document.querySelectorAll('#order-rows tr').length === 1);
    await page.getByLabel('جست‌وجوی بارکد').fill('۰۰۱۲۳, 00127، 00123, ');
    await page.waitForFunction(() => Array.from(document.querySelectorAll('#order-rows tr'), row => row.dataset.barcode).join(',') === '00123,00127');
    const downloading = page.waitForEvent('download');
    await page.getByRole('button', { name: 'دانلود اکسل نتیجهٔ فیلترها' }).click();
    const download = await downloading;
    assert.equal(download.suggestedFilename(), 'tapin-filtered-orders.xlsx');
    assert.equal(await download.failure(), null);
    assert.ok(await assertLayout());
    await home.click();
    assert.equal(new URL(page.url()).pathname.replace(/\/$/, ''), base.pathname.replace(/\/$/, ''));
    assert.deepEqual(errors, [], width + 'px console error');
    console.log(width + 'px: login, all module routes, API fixture/error, XLS+XLSX staged report and filtered download passed.');
    await context.close();
  }
} finally {
  await browser.close();
  rmSync(temporary, { recursive: true, force: true });
}
