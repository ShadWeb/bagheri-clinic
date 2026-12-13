'use strict';
// Real browser + PHP APIs + local provider. No OTP bypasses or exposed test routes.
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
if (!process.env.BAGHERI_TEST_CONFIG) throw Error('Isolated test config is required.');
const fixture = (...args) => execFileSync(process.env.PHP_BINARY || 'php', [path.join(__dirname, 'patient-fixture.php'), ...args], { encoding: 'utf8', env: process.env });
const data = JSON.parse(fixture('info'));
const base = process.env.E2E_BASE_URL;
const screenshots = process.env.PATIENT_SCREENSHOT_DIR || path.dirname(process.env.BAGHERI_TEST_CONFIG);
let checks = 0;
function check(label, condition) { if (!condition) throw Error('FAIL browser patient: ' + label); checks++; console.log('PASS: ' + label); }

(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
  const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, reducedMotion: 'reduce' });
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  const response = (endpoint) => page.waitForResponse(r => r.url().endsWith('/api/' + endpoint + '.php') && r.request().method() === 'POST');
  async function clickResponse(selector, endpoint) {
    const result = response(endpoint);
    await page.locator(selector).click();
    return result;
  }
  async function api(endpoint, body) {
    return page.evaluate(async ({ endpoint, body }) => {
      const result = await fetch('api/' + endpoint + '.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ csrf: document.querySelector('#bk-csrf').value, website: '', ...body }) });
      return { status: result.status, data: await result.json() };
    }, { endpoint, body });
  }
  async function login(prefix, mobile) {
    await page.locator(`#${prefix}-phone`).fill(mobile);
    const sent = await clickResponse(`#${prefix}-send`, 'otp-send');
    if (sent.status() !== 200) throw Error('Browser fixture send failed: ' + await sent.text());
    await page.locator(`#${prefix}-code`).fill('123456');
    const verified = await clickResponse(`#${prefix}-verify`, 'otp-verify');
    if (verified.status() !== 200) throw Error('Browser fixture verify failed: ' + await verified.text());
    await page.waitForFunction(() => document.querySelector('#bf').dataset.patientMobile !== '');
  }
  async function home() {
    await Promise.all([page.waitForResponse(r => r.url().includes('/api/patient-appointments.php') && r.request().method() === 'GET'), page.goto(base)]);
  }
  async function dashboard() {
    await page.locator('#patient-btn').click();
    await page.locator('#pm-panel').waitFor({ state: 'visible' });
    await page.waitForFunction(() => document.querySelector('#pm-list').getAttribute('aria-busy') === 'false');
  }
  try {
    fixture('limits'); fixture('mock', '');
    await page.clock.install();
    await home();
    check('patient script and mobile account entry are present', await page.evaluate(() => !!window.BagheriPatient) && await page.locator('#patient-mobile-btn').count() === 1);
    check('OTP stays required for the patient journey', await page.locator('#bf').getAttribute('data-otp-required') === '1');
    await page.locator('#patient-btn').click();
    check('header opens the accessible patient dialog', await page.locator('#patient-modal').evaluate(el => el.open) && await page.locator('#pm-auth').isVisible());
    await page.keyboard.press('Escape');
    check('Escape closes the dialog and restores trigger focus', !await page.locator('#patient-modal').evaluate(el => el.open) && await page.locator('#patient-btn').evaluate(el => el === document.activeElement));

    await page.locator('#otp-phone').fill('123');
    await page.locator('#otp-send').click();
    check('invalid phone produces an inline error', (await page.locator('#otp-message').textContent()).includes('۱۱ رقم'));
    fixture('mock', 'unavailable');
    await page.locator('#otp-phone').fill(data.mobile);
    const failedSend = await clickResponse('#otp-send', 'otp-send');
    check('provider send failure has a retryable error without login', failedSend.status() === 503);
    await page.locator('#otp-message.error').waitFor();
    check('send button recovers after failure', await page.locator('#otp-send').isEnabled());
    fixture('mock', '');
    await page.route('**/api/otp-send.php', route => route.abort('failed'));
    await page.locator('#otp-send').click();
    await page.waitForFunction(() => document.querySelector('#otp-message').textContent.includes('اینترنت'));
    check('network failure shows a retryable OTP error', await page.locator('#otp-send').isEnabled());
    await page.unroute('**/api/otp-send.php');
    await page.locator('#bk-csrf').evaluate(el => { el.value = 'expired'; });
    check('stale CSRF is rejected by OTP send', (await clickResponse('#otp-send', 'otp-send')).status() === 419);
    await page.waitForFunction(() => document.querySelector('#bk-csrf').value.length === 64 && !document.querySelector('#otp-send').disabled);
    check('OTP controls recover CSRF for an explicit retry', (await page.locator('#otp-message').textContent()).includes('منقضی'));

    // Hold one real request so loading behavior can be asserted deterministically.
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    let routed;
    const received = new Promise(resolve => { routed = resolve; });
    await page.route('**/api/otp-send.php', async route => { routed(); await gate; await route.continue(); });
    const sentResult = response('otp-send');
    await page.locator('#otp-send').click(); await received;
    check('sending disables duplicate submits and marks loading', await page.locator('#otp-send').isDisabled() && await page.locator('#otp-send').getAttribute('aria-busy') === 'true');
    release();
    check('valid phone sends through real API to mock provider', (await sentResult).status() === 200);
    await page.unroute('**/api/otp-send.php');
    await page.locator('#otp-code-row').waitFor({ state: 'visible' });
    check('resend is disabled during server cooldown', await page.locator('#otp-send').isDisabled() && (await page.locator('#otp-timer').textContent()).includes('ثانیه'));
    await page.locator('#patient-btn').click();
    check('modal and inline form share phone, code step, and cooldown', await page.locator('#pm-phone').inputValue() === data.mobile && await page.locator('#pm-code-row').isVisible() && await page.locator('#pm-send').isDisabled());
    await page.locator('#patient-close').click();
    const earlyResend = await api('otp-send', { mobile: data.mobile });
    check('direct early resend is rejected by server', earlyResend.status === 429);
    await home();
    await page.locator('#otp-code-row').waitFor({ state: 'visible' });
    check('reload restores the active OTP challenge and cooldown', await page.locator('#otp-phone').inputValue() === data.mobile && await page.locator('#otp-send').isDisabled());

    await page.locator('#otp-code').fill('000000');
    check('incorrect OTP cannot log in', (await clickResponse('#otp-verify', 'otp-verify')).status() === 422);
    await page.locator('#otp-message.error').waitFor();
    check('incorrect code leaves verify control available', await page.locator('#otp-verify').isEnabled() && await page.locator('#bf').getAttribute('data-patient-mobile') === '');
    const cookie = (await context.cookies()).find(cookie => cookie.name === 'bagheri_sid');
    fixture('age-otp', cookie.value, '601');
    await page.locator('#otp-code').fill('123456');
    check('expired session challenge rejects even a valid code', (await clickResponse('#otp-verify', 'otp-verify')).status() === 409);
    await page.locator('#otp-code-row').waitFor({ state: 'hidden' });
    await page.clock.fastForward(61000);
    await page.waitForFunction(() => !document.querySelector('#otp-send').disabled);
    check('cooldown expiry enables requesting a fresh code', await page.locator('#otp-send').isEnabled());
    await page.locator('#otp-phone').fill('۰۹۱۲۱۱۱۱۱۱۱');
    check('resend after cooldown creates a fresh challenge', (await clickResponse('#otp-send', 'otp-send')).status() === 200);
    const beforeLogin = (await context.cookies()).find(cookie => cookie.name === 'bagheri_sid').value;
    const beforeCsrf = await page.locator('#bk-csrf').inputValue();
    fixture('limits');
    await page.locator('#otp-code').fill('۱۲۳۴۵۶');
    const verified = await clickResponse('#otp-verify', 'otp-verify');
    check('successful OTP login uses Persian code and returns no provider token', verified.status() === 200 && !(await verified.text()).includes('FIXTURE_TOKEN'));
    await page.locator('#otp-step-done').waitFor({ state: 'visible' });
    check('login synchronizes and locks the booking phone', await page.locator('#bk-phone').inputValue() === data.mobile && await page.locator('#bk-phone').getAttribute('readonly') !== null);
    check('login rotates cookie and synchronizes CSRF', (await context.cookies()).find(cookie => cookie.name === 'bagheri_sid').value !== beforeLogin && await page.locator('#bk-csrf').inputValue() !== beforeCsrf && await page.locator('#chat-launch').getAttribute('data-csrf') === await page.locator('#bk-csrf').inputValue());
    await dashboard();
    check('patient dashboard shows only owned appointments', await page.locator('.appt-item').count() === 5 && await page.locator(`[data-appointment-id="${data.ids.other}"]`).count() === 0);
    check('dashboard offers cancellation only for future pending visits', await page.locator('[data-cancel-id]').count() === 1 && await page.locator(`[data-cancel-id="${data.ids.pending}"]`).count() === 1);
    await page.locator('#patient-modal').screenshot({ path: path.join(screenshots, 'patient-dashboard-desktop.png') });
    const foreign = await api('patient-appointments', { action: 'cancel', id: data.ids.other });
    check('browser session cannot cancel another patient appointment', foreign.status === 404);
    for (const status of ['confirmed', 'past', 'done', 'cancelled']) check(`server blocks ${status} cancellation`, (await api('patient-appointments', { action: 'cancel', id: data.ids[status] })).status === 422);
    check('cancellation requires valid CSRF', (await api('patient-appointments', { action: 'cancel', id: data.ids.pending, csrf: 'bad' })).status === 419);
    await page.locator(`[data-cancel-id="${data.ids.pending}"]`).click();
    await page.locator('.appt-actions button', { hasText: 'بازگشت' }).click();
    check('patient can dismiss cancellation without changing status', await page.locator(`[data-cancel-id="${data.ids.pending}"]`).isVisible());
    await page.locator(`[data-cancel-id="${data.ids.pending}"]`).click();
    const cancellation = await clickResponse(`[data-confirm-cancel="${data.ids.pending}"]`, 'patient-appointments');
    check('confirmed patient action cancels its pending appointment', cancellation.status() === 200);
    await page.locator(`[data-appointment-id="${data.ids.pending}"] .appt-badge.cancelled`).waitFor();

    fixture('dashboard-fail');
    await page.locator('#pm-refresh').click();
    await page.locator('#pm-retry').waitFor();
    check('dashboard storage failure is an error rather than empty appointments', await page.locator('.patient-error').isVisible() && await page.locator('.patient-empty').count() === 0);
    fixture('dashboard-restore');
    await page.locator('#pm-retry').click();
    await page.locator('.appt-item').first().waitFor();
    check('dashboard retry recovers appointments', await page.locator('.appt-item').count() === 5);

    await page.locator('#pm-go-book').click();
    await page.locator('#bk-name').fill('بیمار مسیر مرورگر');
    await page.locator('#bk-service').selectOption('1');
    await page.locator('#bk-date').click();
    for (let month = 0; month < 2 && !await page.locator(`.cal-day[data-date="${data.date}"]`).count(); month++) await page.locator('[data-nav="1"]').click();
    await page.locator(`.cal-day[data-date="${data.date}"]`).click();
    await page.locator('.slot').first().waitFor();
    await page.locator('.slot[data-time="15:00"]').click();
    const booked = await clickResponse('#bk-submit', 'book');
    check('verified patient books through the calendar UI', booked.status() === 201);
    const appointment = (await booked.json()).appointment;
    await page.locator('#bk-success').waitFor({ state: 'visible' });
    check('booking confirmation displays a tracking number', (await page.locator('#bk-summary').textContent()).includes('شماره پیگیری'));
    await page.locator('#bk-success').screenshot({ path: path.join(screenshots, 'patient-booking-success.png') });
    await page.locator('#bk-my-appts').click();
    await page.locator(`[data-appointment-id="${appointment.id}"]`).waitFor();
    check('new booking appears in patient appointment dashboard', await page.locator(`[data-appointment-id="${appointment.id}"]`).count() === 1);
    await page.locator('#pm-go-book').click();
    check('book again keeps the current verified phone and CSRF', await page.locator('#bk-phone').inputValue() === data.mobile && await page.locator('#bk-phone').getAttribute('readonly') !== null && await page.locator('#bk-csrf').inputValue() === await page.locator('#chat-launch').getAttribute('data-csrf'));
    await page.locator('#otp-logout').click();
    await page.locator('#otp-step-auth').waitFor({ state: 'visible' });
    check('change number clears login and unlocks booking phone', await page.locator('#bk-phone').inputValue() === '' && await page.locator('#bk-phone').getAttribute('readonly') === null);

    fixture('limits');
    await page.locator('#patient-btn').click();
    await login('pm', '09123333333');
    await page.locator('.patient-empty').waitFor();
    check('modal login displays the empty dashboard for a new phone', await page.locator('#pm-panel').isVisible() && await page.locator('.patient-empty').isVisible());
    fixture('history');
    await page.locator('#pm-refresh').click();
    await page.locator('#pm-next').waitFor({ state: 'visible' });
    check('long appointment history shows the first page', await page.locator('.appt-item').count() === 20);
    await page.locator('#pm-next').click();
    await page.waitForFunction(() => document.querySelector('#pm-page').textContent.includes('۲') && document.querySelector('#pm-list').getAttribute('aria-busy') === 'false');
    check('patient can page through older appointments', await page.locator('.appt-item').count() === 3 && await page.locator('#pm-next').isHidden() && await page.locator('#pm-prev').isVisible());
    await page.locator('#pm-prev').click();
    await page.waitForFunction(() => document.querySelectorAll('.appt-item').length === 20);
    fixture('history-clear');
    await page.locator('#pm-logout').click();
    await page.locator('#pm-auth').waitFor({ state: 'visible' });
    check('dashboard logout returns to authentication controls', await page.locator('#pm-auth').isVisible());
    await page.locator('#patient-close').click();

    // Unverified booking invokes OTP, then resumes only for that verified phone.
    await page.locator('#bk-name').fill('رزرو پس از ورود');
    await page.locator('#bk-phone').fill('09124444444');
    await page.locator('#bk-service').selectOption('1');
    await page.locator('#bk-date').click();
    for (let month = 0; month < 2 && !await page.locator(`.cal-day[data-date="${data.date}"]`).count(); month++) await page.locator('[data-nav="1"]').click();
    await page.locator(`.cal-day[data-date="${data.date}"]`).click();
    await page.locator('.slot[data-time="16:00"]').click();
    await page.locator('#bk-submit').click();
    await page.locator('#patient-modal[open]').waitFor();
    check('unverified booking opens OTP dialog without writing a booking', await page.locator('#pm-phone').inputValue() === '09124444444');
    const resumed = response('book');
    fixture('limits'); await login('pm', '09124444444');
    check('booking resumes after verifying the exact booking phone', (await resumed).status() === 201);
    await page.locator('#bk-success').waitFor({ state: 'visible' });
    await page.locator('#bk-again').click();
    await page.locator('#otp-logout').click();
    await page.locator('#otp-step-auth').waitFor({ state: 'visible' });

    if (process.env.E2E_CHAT === '1') {
      fixture('limits');
      await page.locator('#chat-launch').click();
      await page.locator('.clinic-chat[open]').waitFor();
      await page.locator('#chat-input').fill('MOCK_PROPOSE ' + JSON.stringify({ name: 'رزرو دستیار', phone: '09125555555', service_id: 1, date: data.date_fa, time: '17:00' }));
      await page.locator('.chat-compose button').click();
      await page.locator('.chat-card-actions button').first().waitFor();
      await page.locator('.chat-card-actions button').first().click();
      await page.locator('#patient-modal[open]').waitFor();
      check('AI confirmation opens OTP for the immutable proposal phone', await page.locator('#pm-phone').inputValue() === '09125555555');
      await page.keyboard.press('Escape');
      await page.locator('.clinic-chat[open]').waitFor();
      check('aborted verification leaves proposal available for explicit retry', await page.locator('.chat-card-actions button').first().isEnabled());
      await page.locator('.chat-card-actions button').first().click();
      await page.locator('#patient-modal[open]').waitFor();
      await login('pm', '09125555555');
      await page.locator('.clinic-chat[open]').waitFor();
      check('AI waits for a new explicit confirmation after OTP', await page.locator('.chat-card-actions').count() === 1);
      const confirm = response('chat');
      await page.locator('.chat-card-actions button').first().click();
      const chatBooking = await confirm;
      check('AI completes booking only after OTP and explicit confirmation', chatBooking.status() === 200 && !!(await chatBooking.json()).appointment);
      await page.locator('.chat-close').click();
      await dashboard();
    check('AI booking appears in the same patient dashboard', (await page.locator('#pm-list').textContent()).includes('رزرو دستیار'));
      await page.locator('#patient-close').click();
    }

    await page.setViewportSize({ width: 390, height: 844 });
    await page.locator('#patient-mobile-btn').click();
    await page.locator('#pm-panel').waitFor({ state: 'visible' });
    await page.waitForFunction(() => document.querySelector('#pm-list').getAttribute('aria-busy') === 'false');
    check('mobile account control opens dashboard with no dialog overflow', !await page.locator('#patient-modal').evaluate(el => el.scrollWidth > el.clientWidth));
    await page.screenshot({ path: path.join(screenshots, 'patient-dashboard-mobile.png') });
    await page.locator('#pm-logout').click();
    await page.locator('#pm-auth').waitFor({ state: 'visible' });
    check('logout restores a fresh send-code control', (await page.locator('#pm-send').textContent()) === 'ارسال کد');
    if (process.env.E2E_CHAT === '1') check('logout removes prior patient chat cards and history', await page.locator('.chat-card').count() === 0 && !(await page.locator('.chat-messages').textContent()).includes('رزرو دستیار'));
    await page.screenshot({ path: path.join(screenshots, 'patient-otp-mobile.png') });
    await page.keyboard.press('Escape');
    check('mobile page has no horizontal overflow', !await page.evaluate(() => document.documentElement.scrollWidth > innerWidth));
    check('complete journey has no uncaught browser errors', errors.length === 0);
    console.log(`PASS: ${checks} patient browser regressions; screenshots: ${screenshots}`);
  } catch (error) {
    await page.screenshot({ path: path.join(screenshots, 'patient-failure.png'), fullPage: true }).catch(() => {});
    if (errors.length) console.error('Browser errors:', errors);
    throw error;
  } finally {
    fixture('mock', '');
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
