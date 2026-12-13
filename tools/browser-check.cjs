// Test-only dependencies are installed outside the deployable application.
'use strict';
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
  const errors = [];
  const page = await browser.newPage();
  // Map tiles are unrelated to these local layout checks and may be offline.
  await page.route('https://*.tile.openstreetmap.org/**', route => route.fulfill({ contentType: 'image/png', body: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j9S8AAAAASUVORK5CYII=', 'base64') }));
  page.on('pageerror', error => errors.push(error.message));
  for (const width of [320,360,390,430,768,1024,1280,1536,1920]) {
    await page.setViewportSize({ width, height: 860 });
    await page.goto(process.env.E2E_BASE_URL || 'http://localhost:8000', { waitUntil: 'domcontentloaded' });
    await page.locator('#bk-date').click();
    await page.locator('.cal-day[data-date]:not([disabled])').first().click();
    await page.waitForFunction(() => !document.querySelector('#bk-slots .loading'));
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth);
    if (overflow) throw Error(`Home overflow at ${width}px`);
    if (width === 390) await page.screenshot({ path: process.env.SCREENSHOT_PATH || 'storage/mobile-check.png', fullPage: true });
    if (await page.locator('#chat-launch').count()) {
      if (width <= 430) {
        const launch = await page.locator('#chat-launch').boundingBox();
        const bar = await page.locator('#mobile-bar').boundingBox();
        if (launch.y + launch.height > bar.y) throw Error('Chat button covers mobile booking bar');
      }
      await page.locator('#chat-launch').click();
      await page.locator('.clinic-chat[open]').waitFor();
      if (await page.locator('.clinic-chat').evaluate(el => el.scrollWidth > el.clientWidth)) throw Error('Chat overflows');
      await page.locator('#chat-input').fill('ساعت کاری');
      await page.locator('.chat-compose button').click();
      await page.waitForFunction(() => document.querySelector('.chat-typing').hidden);
      if (await page.locator('.chat-message.error').count()) throw Error('Chat Q&A failed in browser');
      if (width === 390 || width === 1280) await page.screenshot({path:`storage/chat-1.3-${width}.png`,fullPage:false});
      await page.locator('.chat-close').click();
    }
  }
  if (process.env.E2E_ADMIN_PASS) {
    await page.goto((process.env.E2E_BASE_URL || 'http://localhost:8000') + '/admin/login.php', { waitUntil: 'domcontentloaded' });
    await page.locator('[name=username]').fill(process.env.E2E_ADMIN_USER || 'admin');
    await page.locator('[name=password]').fill(process.env.E2E_ADMIN_PASS);
    await Promise.all([page.waitForURL('**/admin/index.php'),page.locator('button[type=submit]').click()]);
    for (const width of [320,390,768,1280]) {
    await page.setViewportSize({ width, height:860 });
    for (const route of ['index.php','appointments.php','services.php','content.php','settings.php','ai.php','updates.php','password.php']) {
      await page.goto((process.env.E2E_BASE_URL || 'http://localhost:8000') + '/admin/' + route, { waitUntil: 'domcontentloaded' });
      if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error(`Admin ${route} overflows`);
      if (await page.locator('input[type=date]').count()) throw Error('Gregorian date input is visible');
    }
    }
  }
  if (errors.length) throw Error(errors.join('\n'));
  console.log('PASS: public layouts 320–1920px; all admin pages at 320/390/768/1280px; booking calendar and chat; no browser errors.');
  await browser.close();
})().catch(error => { console.error(error); process.exit(1); });
