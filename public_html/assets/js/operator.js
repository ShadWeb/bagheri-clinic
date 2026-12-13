(() => {
  'use strict';
  const root = document.querySelector('[data-operator-assistant]');
  if (!root) return;
  const log = root.querySelector('.operator-messages');
  const status = root.querySelector('.operator-status');
  const form = root.querySelector('form');
  let busy = false;
  const add = (text, type = '') => { const el = document.createElement('div'); el.className = 'operator-message ' + type; el.textContent = text; log.append(el); return el; };
  async function send(payload, label) {
    if (busy) return;
    busy = true; status.textContent = 'در حال بررسی…'; log.setAttribute('aria-busy', 'true');
    root.querySelectorAll('button').forEach(b => b.disabled = true);
    if (label) add(label, 'user');
    const controller = new AbortController(); const timer = setTimeout(() => controller.abort(), 27000);
    try {
      const response = await fetch('operator.php', {method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json',Accept:'application/json'},body:JSON.stringify({...payload,csrf:root.dataset.csrf}),signal:controller.signal});
      const data = await response.json(); if (!data.ok) throw Error(data.error || 'پاسخ دریافت نشد.');
      add(data.reply);
      (data.cards || []).forEach(card => {
        const box = document.createElement('div'); box.className = 'operator-result';
        const title = document.createElement('h3'); title.textContent = card.title; box.append(title);
        const desc = document.createElement('p'); desc.textContent = `${card.date} · ${card.service} · ${card.status}`; box.append(desc);
        const options = document.createElement('div'); options.className = 'operator-options';
        card.slots.forEach(slot => { const span = document.createElement('span'); span.textContent = slot; options.append(span); }); box.append(options); log.append(box);
      });
      (data.links || []).forEach(link => {
        // Navigation targets are restricted even when upstream text is untrusted.
        if (!/^(appointments|settings|content|services|ai)\.php(?:[?#].*)?$/.test(link.href)) return;
        const a = document.createElement('a'); a.className = 'abtn sm'; a.href = link.href; a.textContent = link.label; log.append(a);
      });
      status.textContent = data.source === 'local' ? 'راهنمای داخلی نمایش داده شد؛ برای پاسخ هوشمند اتصال دستیار را بررسی کنید.' : 'هیچ تغییری ثبت نشده است؛ پیشنهاد را در صفحهٔ مربوط بررسی کنید.';
      while (log.children.length > 35) log.firstElementChild.remove();
    } catch (error) { status.textContent = error.name === 'AbortError' ? 'پاسخ طول کشید؛ دوباره تلاش کنید.' : error.message; }
    finally { clearTimeout(timer); busy = false; log.setAttribute('aria-busy','false'); root.querySelectorAll('button').forEach(b => b.disabled = false); log.scrollTop = log.scrollHeight; }
  }
  root.querySelectorAll('[data-operator-task]').forEach(button => button.onclick = () => send({task:button.dataset.operatorTask}, button.textContent));
  document.querySelectorAll('[data-operator-appointment]').forEach(button => button.onclick = () => { root.scrollIntoView({behavior:matchMedia('(prefers-reduced-motion:reduce)').matches ? 'instant' : 'smooth',block:'start'}); send({task:'appointment',appointment_id:Number(button.dataset.operatorAppointment)}, 'راهنمای پیگیری درخواست ' + window.BagheriJalali.toFa(button.dataset.operatorAppointment)); });
  form.onsubmit = event => { event.preventDefault(); const input = form.querySelector('textarea'); const message = input.value.trim(); if (!message || busy) return; send({task:'message',message},message); input.value = ''; };
})();
