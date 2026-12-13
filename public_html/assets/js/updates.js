(() => {
  'use strict';
  const $ = selector => document.querySelector(selector);
  const form = $('#update-upload'); if (!form) return;
  const terminal = ['completed', 'failed', 'rolled_back', 'recovery_required'];
  let job = null, busy = false, timer = null, started = 0, failures = 0;
  const feedback = (text, error = false) => { const box = $('#update-feedback'); box.hidden = false; box.textContent = text; box.className = 'flash ' + (error ? 'error' : 'info'); };
  const controls = () => { $('#update-validate').disabled = busy; $('#update-apply').disabled = busy; form.setAttribute('aria-busy', String(busy)); };
  const preview = next => {
    $('#update-preview').hidden = next.state !== 'staged';
    $('#update-version-summary').textContent = `نسخهٔ ${next.from_version} به ${next.version} به‌روزرسانی می‌شود. امضا و ساختار بسته معتبر است.`;
  };
  const render = next => {
    job = next; $('#update-status').hidden = false; $('#update-progress').value = next.progress;
    const last = next.logs[next.logs.length - 1];
    $('#update-state').textContent = `${next.progress}% · ${last ? last.message : next.state}`;
    $('#update-detail').textContent = next.state === 'applying' && next.files_total ? `${next.files_done || 0} از ${next.files_total} فایل نصب شده است.` : '';
    $('#update-report').href = 'updates.php?action=diagnostics&id=' + encodeURIComponent(next.id);
    $('#update-logs').replaceChildren(...next.logs.map(log => { const item = document.createElement('li'); item.textContent = `${new Date(log.at).toLocaleTimeString('fa-IR')} — ${log.message}`; return item; }));
    const stages = ['backing_up', 'applying', 'migrating', 'verifying'];
    let current = stages.indexOf(next.state); if (next.state === 'backed_up') current = 0;
    document.querySelectorAll('[data-step]').forEach((item, index) => {
      item.classList.toggle('done', next.state === 'completed' || (current >= 0 && index < current));
      item.classList.toggle('active', current === index);
      if (current === index) item.setAttribute('aria-current', 'step'); else item.removeAttribute('aria-current');
    });
    if (next.state === 'completed') { $('#system-version').textContent = next.version; feedback('به‌روزرسانی با موفقیت کامل شد.'); }
    if (next.state === 'rolled_back') feedback('نصب کامل نشد؛ نسخهٔ قبلی و داده‌ها بازیابی شدند. گزارش تشخیصی را دانلود کنید.', true);
    if (['failed', 'recovery_required'].includes(next.state)) feedback(next.error || (last && last.message) || 'گزارش آپدیت را بررسی کنید.', true);
    if (terminal.includes(next.state)) { busy = false; clearTimeout(timer); controls(); }
    preview(next);
  };
  async function parse(response) {
    if (response.redirected) throw Error('نشست مدیر نیاز به ورود دوباره دارد. صفحهٔ ورود را باز کنید.');
    let data; try { data = await response.json(); } catch { throw Error(`پاسخ معتبر دریافت نشد (HTTP ${response.status}). گزارش وضعیت را بررسی کنید.`); }
    if (!response.ok || !data.ok) throw Error(data.error || 'درخواست انجام نشد.');
    return data.job;
  }
  const request = body => fetch('updates.php', { method: 'POST', credentials: 'same-origin', body }).then(parse);
  async function status() {
    if (!job) return;
    try {
      render(await parse(await fetch('updates.php?action=status&id=' + encodeURIComponent(job.id), { credentials: 'same-origin', cache: 'no-store' })));
      failures = 0;
      if (busy && job.updated_at && Date.now() - Date.parse(job.updated_at) > 30000) feedback('بیش از ۳۰ ثانیه پیشرفت تازه‌ای ثبت نشده است. عملیات ممکن است هنوز در حال اجرا باشد؛ وضعیت را دوباره بررسی کنید.', true);
    } catch (error) { failures++; feedback(`ارتباط با گزارش وضعیت قطع شد (${failures}). ${error.message}`, true); }
    clearTimeout(timer); if (busy) timer = setTimeout(status, 1500);
  }
  form.onsubmit = async event => {
    event.preventDefault(); if (busy) return;
    busy = true; controls(); $('#update-preview').hidden = true; feedback('بسته در حال بارگذاری و بررسی امضا است…');
    $('#update-progress').removeAttribute('value');
    try { render(await request(new FormData(form))); feedback('بسته آماده است. برای شروع پشتیبان‌گیری و نصب، دکمهٔ اعمال را بزنید.'); }
    catch (error) { feedback(error.message || 'ارتباط برقرار نشد. دوباره تلاش کنید.', true); }
    finally { busy = false; controls(); }
  };
  $('#update-apply').onclick = async () => {
    if (!job || busy) return;
    busy = true; started = Date.now(); controls(); feedback('پشتیبان‌گیری و نصب شروع شد. وضعیت در همین صفحه نمایش داده می‌شود.');
    const body = new FormData(); body.set('csrf', form.elements.csrf.value); body.set('action', 'apply'); body.set('id', job.id);
    timer = setTimeout(status, 750);
    try { render(await request(body)); }
    catch (error) { feedback('پاسخ کامل دریافت نشد؛ وضعیت و بازیابی را بررسی کنید. ' + error.message, true); await status(); }
    finally { busy = false; clearTimeout(timer); controls(); }
  };
  $('#update-refresh').onclick = () => { status(); };
  setInterval(() => { if (busy && started) $('#update-elapsed').textContent = `${Math.floor((Date.now() - started) / 1000).toLocaleString('fa-IR')} ثانیه سپری شده`; }, 1000);
  const initial = $('#update-initial');
  if (initial) { try { const next = JSON.parse(initial.textContent); if (next) { render(next); if (!terminal.includes(next.state) && next.state !== 'staged') { busy = true; controls(); timer = setTimeout(status, 500); } } } catch { /* No active journal. */ } }
})();
