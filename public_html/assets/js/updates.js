(() => {
  'use strict';
  const $ = selector => document.querySelector(selector);
  const form = $('#update-upload'); if (!form) return;
  let job = null; let busy = false; let timer = null;
  const feedback = (text, error = false) => { const box = $('#update-feedback'); box.hidden = false; box.textContent = text; box.className = 'flash ' + (error ? 'error' : 'info'); };
  const render = (next) => {
    job = next; $('#update-status').hidden = false; $('#update-progress').value = next.progress;
    $('#update-state').textContent = `${next.progress}% · ${next.logs[next.logs.length - 1].message}`;
    $('#update-logs').replaceChildren(...next.logs.map(log => { const item = document.createElement('li'); item.textContent = log.message; return item; }));
    if (next.state === 'completed') { $('#system-version').textContent = next.version; feedback('به‌روزرسانی با موفقیت کامل شد.'); }
    if (['failed', 'rolled_back', 'recovery_required'].includes(next.state)) feedback(next.error || next.logs[next.logs.length - 1].message, true);
  };
  async function request(body) {
    const response = await fetch('updates.php', { method: 'POST', credentials: 'same-origin', body });
    const data = await response.json();
    if (!response.ok || !data.ok) throw Error(data.error || 'درخواست انجام نشد.');
    return data.job;
  }
  form.onsubmit = async event => {
    event.preventDefault(); if (busy) return;
    busy = true; $('#update-validate').disabled = true; $('#update-preview').hidden = true; feedback('بسته در حال بارگذاری و بررسی امضا است…');
    try {
      const next = await request(new FormData(form)); render(next);
      $('#update-version-summary').textContent = `نسخهٔ ${next.from_version} به ${next.version} به‌روزرسانی می‌شود. امضا و ساختار بسته معتبر است.`;
      $('#update-preview').hidden = false; $('#update-apply').disabled = false;
      feedback('بسته آماده است. برای شروع پشتیبان‌گیری و نصب، دکمهٔ اعمال را بزنید.');
    } catch (error) { feedback(error.message || 'ارتباط برقرار نشد. دوباره تلاش کنید.', true); }
    finally { busy = false; $('#update-validate').disabled = false; }
  };
  async function status() {
    if (!job || !busy) return;
    try {
      const response = await fetch('updates.php?action=status&id=' + encodeURIComponent(job.id), { credentials: 'same-origin', cache: 'no-store' });
      const data = await response.json(); if (response.ok && data.ok) render(data.job);
    } catch { /* The apply response or reopening this page also recovers state. */ }
    if (busy) timer = setTimeout(status, 1000);
  }
  $('#update-apply').onclick = async () => {
    if (!job || busy) return;
    busy = true; $('#update-apply').disabled = $('#update-validate').disabled = true;
    const body = new FormData(); body.set('csrf', form.elements.csrf.value); body.set('action', 'apply'); body.set('id', job.id);
    timer = setTimeout(status, 500);
    try { render(await request(body)); }
    catch (error) { feedback('پاسخ کامل دریافت نشد. همین صفحه را دوباره باز کنید تا وضعیت و بازیابی خودکار بررسی شود. ' + error.message, true); }
    finally { busy = false; clearTimeout(timer); $('#update-validate').disabled = false; }
  };
})();
