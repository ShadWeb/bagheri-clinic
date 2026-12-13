(() => {
  'use strict';
  const form = document.querySelector('#install-form');
  if (!form) return;
  const steps = Array.from(form.querySelectorAll('[data-step]'));
  const next = document.querySelector('#install-next');
  const back = document.querySelector('#install-back');
  const submit = document.querySelector('#install-submit');
  const feedback = document.querySelector('#install-feedback');
  const driver = document.querySelector('#inst-driver');
  let step = 0;
  let busy = false;
  const render = () => {
    steps.forEach((element, index) => { element.hidden = index !== step; });
    form.querySelectorAll('.install-steps li').forEach((item, index) => {
      if (index === step) item.setAttribute('aria-current', 'step'); else item.removeAttribute('aria-current');
    });
    back.hidden = step === 0; next.hidden = step === steps.length - 1; submit.hidden = step !== steps.length - 1;
    const input = steps[step].querySelector('input:not([type=hidden]),select');
    if (input) input.focus();
  };
  const databaseFields = () => {
    const box = document.querySelector('#mysql-fields');
    if (box && driver) {
      box.hidden = driver.value !== 'mysql';
      box.querySelectorAll('input').forEach(input => { input.disabled = driver.value !== 'mysql'; });
    }
  };
  if (driver) driver.onchange = databaseFields;
  databaseFields();
  back.onclick = () => { if (!busy) { step--; feedback.hidden = true; render(); } };
  next.onclick = async () => {
    if (busy) return;
    for (const input of steps[step].querySelectorAll('input,select,textarea')) if (!input.reportValidity()) return;
    feedback.hidden = true;
    if (step === 1) {
      busy = true; next.disabled = back.disabled = true;
      feedback.textContent = 'در حال بررسی اتصال…'; feedback.hidden = false;
      const controller = new AbortController(); const timer = setTimeout(() => controller.abort(), 15000);
      try {
        const fields = new FormData(form); fields.set('action', 'check_database');
        const response = await fetch('install.php', { method: 'POST', body: fields, credentials: 'same-origin', signal: controller.signal });
        const data = await response.json();
        if (!response.ok || !data.ok) throw Error(data.error || 'اتصال برقرار نشد.');
        feedback.hidden = true;
      } catch (error) {
        feedback.textContent = error.name === 'AbortError' ? 'اتصال طول کشید. تنظیمات را بررسی و دوباره تلاش کنید.' : error.message;
        return;
      } finally { clearTimeout(timer); busy = false; next.disabled = back.disabled = false; }
    }
    step++;
    if (step === 3) {
      const summary = document.querySelector('#install-review'); summary.replaceChildren();
      for (const [key, label] of [['name_fa', 'کلینیک'], ['doctor_name', 'پزشک'], ['username', 'مدیر'], ['base_url', 'نشانی سایت']]) {
        const input = form.elements.namedItem(key); if (!input) continue;
        const row = document.createElement('p'); row.textContent = `${label}: ${input.value}`; summary.append(row);
      }
    }
    render();
  };
  form.onsubmit = (event) => {
    if (step !== 3 || busy) { event.preventDefault(); return; }
    busy = true; submit.disabled = true; submit.textContent = 'در حال ساخت و قفل نصب…';
  };
  render();
})();
