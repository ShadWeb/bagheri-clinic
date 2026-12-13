'use strict';
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base = process.env.E2E_BASE_URL;
if (!base || !process.env.BAGHERI_TEST_CONFIG) throw Error('Isolated fixture required');
(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
  const admin = await browser.newPage({ viewport: { width:390, height:844 } });
  const patient = await browser.newPage({ viewport: { width:390, height:844 } });
  const errors = [];
  for (const page of [admin, patient]) page.on('pageerror', error => errors.push(error.message));
  const check = (label, ok) => { if (!ok) throw Error(label); console.log('PASS: ' + label); };
  try {
    await admin.goto(base + '/admin/login.php');
    await admin.locator('[name=username]').fill('admin'); await admin.locator('[name=password]').fill(process.env.E2E_ADMIN_PASS);
    await Promise.all([admin.waitForURL('**/admin/index.php'), admin.locator('button[type=submit]').click()]);
    await admin.goto(base + '/admin/content.php');
    const saveContent = async () => {
      const response = admin.waitForResponse(r => r.url().endsWith('/admin/content.php') && r.request().method() === 'POST');
      await admin.getByRole('button',{name:'ذخیره محتوای سایت'}).click(); await response;
      await admin.waitForLoadState('networkidle');
    };
    await admin.locator('[name=hero_title]').fill('عنوان آزمایشی قابل ویرایش');
    await admin.locator('[name="hidden[brands]"]').check();
    await admin.locator('[name=image_0]').setInputFiles({name:'test.png',mimeType:'image/png',buffer:Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j9S8AAAAASUVORK5CYII=', 'base64')});
    await saveContent();
    await patient.goto(base + '/');
    check('content editor saves hero title and hides selected section', (await patient.locator('h1').textContent()).includes('عنوان آزمایشی') && await patient.locator('#brands').count() === 0);
    check('uploaded hero image is used on public page', (await patient.locator('.arch img').getAttribute('src')).startsWith('uploads/site/'));
    await admin.locator('[name=hero_title]').fill(''); await admin.locator('[name="hidden[brands]"]').uncheck(); await admin.locator('[name="reset_image[0]"]').check();
    await saveContent();
    await admin.goto(base + '/admin/settings.php');
    await admin.locator('[name=booking_mode]').selectOption('day');
    await Promise.all([admin.waitForURL('**/settings.php'), admin.getByRole('button',{name:'ذخیره همه تنظیمات'}).click()]);
    await patient.goto(base + '/');
    await patient.locator('#bk-name').fill('تست مرورگر درخواست روز'); await patient.locator('#bk-phone').fill('09128888888');
    await patient.locator('#bk-service').selectOption({index:1});
    await patient.locator('#bk-date').click();
    const choices = await patient.locator('.cal-day[data-date]:not([disabled])').all();
    for (let index = 1; index < choices.length; index++) {
      if (await patient.locator('#bk-cal').isHidden()) await patient.locator('#bk-date').click();
      await patient.locator('.cal-day[data-date]:not([disabled])').nth(index).click();
      await patient.waitForFunction(() => !document.querySelector('#bk-slots .loading'));
      if ((await patient.locator('#bk-slots-hint').textContent()).includes('قابل درخواست')) break;
    }
    check('day mode offers callback explanation without time selection', await patient.locator('.slot').count() === 0 && (await patient.locator('#bk-slots-hint').textContent()).includes('منشی'));
    await patient.locator('#bk-submit').click(); await patient.locator('#bk-success').waitFor({state:'visible'});
    check('patient submits day request and calendar download stays hidden', (await patient.locator('#bk-summary').textContent()).includes('هماهنگی تلفنی') && await patient.locator('#bk-calendar').isHidden());
    await admin.goto(base + '/admin/appointments.php?q=' + encodeURIComponent('تست مرورگر درخواست روز'));
    const row = admin.locator('tbody tr').filter({hasText:'تست مرورگر درخواست روز'}).first();
    check('secretary sees callback request and phone', (await row.textContent()).includes('هماهنگی تلفنی') && await row.locator('a[href="tel:09128888888"]').count() === 1);
    const requestId = await row.locator('input[name=id]').first().inputValue();
    const requestCsrf = await row.locator('input[name=csrf]').first().inputValue();
    const operatorResponse = await admin.request.post(base + '/admin/operator.php', {data:{task:'appointment',appointment_id:Number(requestId),csrf:requestCsrf}});
    const operatorData = await operatorResponse.json();
    check('operator fetches real request and available times without writing', operatorData.ok && operatorData.cards[0].slots.length > 0 && operatorData.links[0].href.startsWith('appointments.php?'));
    check('operator suggestion leaves request awaiting secretary', (await row.textContent()).includes('هماهنگی تلفنی'));
    await row.locator('select[name=time]').selectOption('15:00');
    await Promise.all([admin.waitForURL('**/appointments.php?**'), row.getByRole('button',{name:'ثبت ساعت و تأیید'}).click()]);
    check('secretary confirms a real available time from admin', (await admin.locator('tbody').textContent()).includes('تأییدشده') && !(await admin.locator('tbody').textContent()).includes('هماهنگی تلفنی'));
    await Promise.all([admin.waitForURL('**/appointments.php?**'), admin.locator('tbody tr').filter({hasText:'تست مرورگر درخواست روز'}).getByRole('button',{name:'انجام شد',exact:true}).click()]);
    check('confirmed appointment can be completed from list', (await admin.locator('tbody').textContent()).includes('انجام‌شده'));
    await admin.goto(base + '/admin/settings.php'); await admin.locator('[name=booking_mode]').selectOption('slots');
    await Promise.all([admin.waitForURL('**/settings.php'), admin.getByRole('button',{name:'ذخیره همه تنظیمات'}).click()]);
    check('customization and callback journeys have no browser exceptions', errors.length === 0);
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode=1; });
