'use strict';
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const { execFileSync, spawn } = require('node:child_process');
const path = require('node:path');
const root = process.env.UPDATER_TEST_ROOT;
if (!root) throw Error('Updater sandbox required.');
const helper = path.join(__dirname, 'update-fixture.php');
const fixture = () => JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', [helper, 'check'], { encoding: 'utf8', env: process.env }));
const base = 'http://127.0.0.1:8014';
let checks = 0;
const check = (label, condition) => { if (!condition) throw Error('FAIL update browser: ' + label); checks++; console.log('PASS: ' + label); };
(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
  const page = await browser.newPage();
  const errors = []; page.on('pageerror', error => errors.push(error.message));
  const before = fixture();
  const parts = before.version.split('.').map(Number);
  const nextVersion = `${parts[0]}.${parts[1]}.${parts[2] + 1}`;
  try {
    await page.goto(base + '/admin/updates.php');
    check('anonymous update access redirects to admin login', page.url().endsWith('/admin/login.php'));
    await page.locator('[name=username]').fill('admin'); await page.locator('[name=password]').fill(process.env.E2E_ADMIN_PASS);
    await Promise.all([page.waitForURL('**/admin/index.php'), page.locator('button[type=submit]').click()]);
    await page.goto(base + '/admin/updates.php');
    check('dedicated System Updates section is reachable', await page.locator('#update-upload').count() === 1 && (await page.locator('.adm-nav').textContent()).includes('به‌روزرسانی سیستم'));
    const rejected = await page.request.post(base + '/admin/updates.php', { multipart: { action: 'upload', csrf: 'invalid', package: { name: 'release.zip', mimeType: 'application/zip', buffer: Buffer.from('invalid') } } });
    check('update uploads require CSRF', rejected.status() === 419);
    const noCsrf = await page.request.post(base + '/admin/updates.php', { form: { action: 'apply', id: 'a'.repeat(32), csrf: 'invalid' } });
    check('update apply requires CSRF', noCsrf.status() === 419);
    await page.locator('[name=package]').setInputFiles(path.join(root, 'storage/invalid.zip'));
    await page.locator('#update-validate').click();
    await page.locator('#update-feedback.error').waitFor();
    check('invalid ZIP produces an error and cannot be applied', await page.locator('#update-preview').isHidden() && fixture().version === before.version);
    async function upload(kind) {
      await page.locator('[name=package]').setInputFiles(path.join(root, 'storage/' + kind + '.zip'));
      const response = page.waitForResponse(r => r.url() === base + '/admin/updates.php' && r.request().method() === 'POST');
      await page.locator('#update-validate').click(); const data = await (await response).json();
      if (!data.ok) throw Error(data.error);
      await page.locator('#update-preview').waitFor({ state: 'visible' });
      return data.job;
    }
    const failedJob = await upload('failed');
    check('signed upload previews version without changing the live site', failedJob.state === 'staged' && fixture().version === before.version);
    const holder = spawn(process.env.PHP_BINARY || 'php', [helper, 'hold', failedJob.id], { env: process.env, stdio: ['pipe', 'pipe', 'pipe'] });
    await new Promise((resolve, reject) => { holder.stdout.once('data', resolve); holder.once('error', reject); });
    try {
      check('maintenance prevents public booking requests during updates', (await page.request.get(base + '/')).status() === 503);
      const status = await page.request.get(base + '/admin/updates.php?action=status&id=' + failedJob.id);
      check('authenticated progress remains accessible during maintenance', status.status() === 200 && (await status.json()).ok);
    } finally { const exited = new Promise(resolve => holder.once('exit', resolve)); holder.stdin.end('\n'); await exited; }
    const failedResponse = page.waitForResponse(r => r.url() === base + '/admin/updates.php' && r.request().method() === 'POST');
    await page.locator('#update-apply').click();
    const failure = await (await failedResponse).json();
    check('failed migration automatically rolls back through admin upload UI', failure.job.state === 'rolled_back' && fixture().version === before.version);
    check('failed update preserves config, uploaded images and patient records', fixture().config === before.config && fixture().image === before.image && fixture().patients === before.patients);
    await page.screenshot({ path: path.join(root, 'storage/update-rollback.png') });
    const good = await upload('good');
    check('corrected release can be staged after rollback', good.state === 'staged');
    const goodResponse = page.waitForResponse(r => r.url() === base + '/admin/updates.php' && r.request().method() === 'POST');
    await page.locator('#update-apply').click();
    const success = await (await goodResponse).json();
    check('signed valid release completes with progress and logs', success.job.state === 'completed' && success.job.progress === 100 && success.job.logs.length >= 5);
    const after = fixture();
    check('successful update advances version and preserves patient data', after.version === nextVersion && after.config === before.config && after.image === before.image && after.patients === before.patients);
    await page.waitForFunction(version => document.querySelector('#system-version').textContent === version, nextVersion);
    await page.screenshot({ path: path.join(root, 'storage/system-update-success.png') });
    await page.reload();
    const history = await page.locator('details').allTextContents();
    check('update history survives reload with rollback and success logs', history.some(text => text.includes('completed')) && history.some(text => text.includes('rolled_back')));
    await page.setViewportSize({ width: 390, height: 844 });
    check('System Updates retains mobile admin layout', !await page.evaluate(() => document.documentElement.scrollWidth > innerWidth));
    check('updater UI has no browser errors', errors.length === 0);
    console.log(`PASS: ${checks} updater browser regressions.`);
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
