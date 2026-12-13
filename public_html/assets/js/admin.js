(() => {
  'use strict';

  const navToggle = document.querySelector('.nav-toggle');
  const nav = document.querySelector('#admin-navigation');
  if (navToggle && nav) {
    navToggle.hidden = false;
    const media = matchMedia('(max-width:760px)');
    const syncNav = () => { nav.hidden = media.matches; navToggle.setAttribute('aria-expanded', String(!nav.hidden)); };
    syncNav(); media.addEventListener('change', syncNav);
    navToggle.onclick = () => { nav.hidden = !nav.hidden; navToggle.setAttribute('aria-expanded', String(!nav.hidden)); };
  }
  document.querySelectorAll('table[data-mobile-cards]').forEach(table => {
    const labels = Array.from(table.querySelectorAll('thead th'), th => th.textContent);
    table.querySelectorAll('tbody tr').forEach(row => Array.from(row.cells).forEach((cell, index) => { cell.dataset.label = labels[index] || ''; }));
  });
  document.querySelectorAll('[data-track-changes]').forEach(form => {
    let dirty = false;
    const status = form.querySelector('[data-save-status]');
    const mark = event => { if (!event.target.name) return; dirty = true; if (status) status.textContent = 'تغییرات ذخیره‌نشده دارید.'; };
    form.addEventListener('input', mark); form.addEventListener('change', mark);
    form.addEventListener('submit', () => { dirty = false; });
    window.addEventListener('beforeunload', event => { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
  });
  const search = document.querySelector('[data-content-search]');
  if (search) search.addEventListener('input', () => {
    const term = search.value.trim().toLocaleLowerCase('fa');
    let count = 0;
    document.querySelectorAll('.editor-field').forEach(field => {
      field.hidden = !(field.textContent + ' ' + field.querySelector('textarea').value).toLocaleLowerCase('fa').includes(term);
      if (!field.hidden) count++;
    });
    document.querySelector('[data-search-count]').textContent = `${count} عبارت پیدا شد`;
  });

  // ------------------------------------------------------------------ confirms
  document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-confirm]');
    if (!trigger) return;
    const message = trigger.getAttribute('data-confirm') || 'مطمئن هستید؟';
    if (!window.confirm(message)) {
      event.preventDefault();
      event.stopImmediatePropagation();
    }
  });

  // Prevent accidental double submits.
  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    const button = form.querySelector('button[type="submit"]');
    if (!button) return;
    if (button.dataset.busy === '1') { event.preventDefault(); return; }
    button.dataset.busy = '1';
    setTimeout(() => { button.dataset.busy = '0'; }, 4000);
  });

  // Shared Jalali picker also allows typing, including when JavaScript is off.
  const J = window.BagheriJalali;
  if (J) document.querySelectorAll('[data-jalali-picker]').forEach((input) => {
    const panel = document.createElement('div');
    panel.className = 'jalali-panel';
    panel.hidden = true;
    panel.setAttribute('role', 'group');
    panel.setAttribute('aria-label', 'انتخاب تاریخ شمسی');
    // Keep the picker outside <label>, so its buttons cannot activate the input.
    input.closest('label').insertAdjacentElement('afterend', panel);
    let view = J.g2j(...document.body.dataset.today.split('-').map(Number));
    const render = () => {
      panel.replaceChildren();
      const head = document.createElement('div'); head.className = 'jalali-head';
      const year = document.createElement('select'); year.setAttribute('aria-label', 'سال');
      for (let y = 1300; y <= 1500; y++) {
        const option = new Option(J.toFa(y), String(y)); option.selected = y === view[0]; year.add(option);
      }
      const month = document.createElement('select'); month.setAttribute('aria-label', 'ماه');
      J.MONTHS.forEach((name, index) => { const option = new Option(name, String(index + 1)); option.selected = index + 1 === view[1]; month.add(option); });
      head.append(year, month); panel.append(head);
      year.onchange = () => { view[0] = Number(year.value); render(); };
      month.onchange = () => { view[1] = Number(month.value); render(); };
      const grid = document.createElement('div'); grid.className = 'jalali-grid';
      ['ش','ی','د','س','چ','پ','ج'].forEach((name) => { const s = document.createElement('span'); s.textContent = name; grid.append(s); });
      const [gy, gm, gd] = J.j2g(view[0], view[1], 1);
      const offset = (new Date(Date.UTC(gy, gm - 1, gd)).getUTCDay() + 1) % 7;
      for (let n = 0; n < offset; n++) grid.append(document.createElement('span'));
      for (let day = 1; day <= J.monthDays(view[0], view[1]); day++) {
        const b = document.createElement('button'); b.type = 'button'; b.textContent = J.toFa(day);
        if ((offset + day - 1) % 7 === 6) b.className = 'friday';
        b.setAttribute('aria-label', J.toFa(day) + ' ' + J.MONTHS[view[1] - 1] + ' ' + J.toFa(view[0]));
        b.onclick = () => {
          input.value = J.toFa(`${view[0]}/${String(view[1]).padStart(2, '0')}/${String(day).padStart(2, '0')}`);
           input.setCustomValidity(''); panel.hidden = true; input.focus();
           input.dispatchEvent(new Event('change', { bubbles: true }));
        };
        grid.append(b);
      }
      panel.append(grid);
      const close = document.createElement('button'); close.type = 'button'; close.className = 'abtn'; close.textContent = 'بستن تقویم';
      close.onclick = () => { panel.hidden = true; input.focus(); }; panel.append(close);
    };
    input.addEventListener('click', () => {
      const parsed = J.parse(input.value); if (parsed) view = parsed;
      panel.hidden = !panel.hidden; if (!panel.hidden) render();
    });
    input.addEventListener('input', () => { input.setCustomValidity(input.value && !J.parse(input.value) ? 'تاریخ شمسی معتبر وارد کنید.' : ''); });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape') panel.hidden = true; });
  });

  // Native time controls use Latin digits on many browsers. Human input stays
  // Persian; PHP normalizes it before validating/storing HH:MM.
  if (J) document.querySelectorAll('input[type="time"]').forEach((input) => {
    input.type = 'text'; input.inputMode = 'numeric'; input.maxLength = 5;
    input.value = J.toFa(input.value); input.placeholder = '۱۲:۰۰';
    input.addEventListener('blur', () => { input.value = J.toFa(input.value); });
  });

  document.querySelectorAll('[data-admin-booking]').forEach(form => {
    const date = form.querySelector('[name=date_fa]');
    const service = form.querySelector('[name=service_id]');
    const time = form.querySelector('[name=time]');
    const status = form.querySelector('[data-slot-status]');
    const options = form.querySelector('[data-slot-options]');
    let sequence = 0;
    async function refresh() {
      const current = ++sequence;
      options.replaceChildren();
      if (!J.parse(date.value) || !service.value) { status.textContent = 'ابتدا خدمت و تاریخ معتبر را انتخاب کنید.'; return; }
      status.textContent = 'در حال بررسی ساعت‌های آزاد…';
      try {
        const response = await fetch('appointments.php?' + new URLSearchParams({action:'slots',date_fa:date.value,service_id:service.value}), {headers:{Accept:'application/json'}});
        const data = await response.json();
        if (current !== sequence) return;
        if (!data.ok) throw Error(data.error);
        status.textContent = data.slots.length ? 'یکی از ساعت‌های آزاد را انتخاب کنید؛ هنگام ثبت دوباره بررسی می‌شود.' : 'ساعت آزادی نیست؛ روز دیگری انتخاب کنید یا ساعت کاری و تعطیلی را بررسی کنید.';
        data.slots.forEach(value => {
          const button = document.createElement('button'); button.type = 'button'; button.className = 'abtn sm'; button.textContent = J.toFa(value);
          button.onclick = () => { time.value = J.toFa(value); options.querySelectorAll('button').forEach(b => b.classList.remove('primary')); button.classList.add('primary'); };
          options.append(button);
        });
      } catch (error) { if (current === sequence) status.textContent = 'دریافت ساعت‌ها انجام نشد؛ اتصال را بررسی و دوباره تلاش کنید.'; }
    }
    date.addEventListener('change', () => { time.value = ''; refresh(); });
    service.addEventListener('change', () => { time.value = ''; refresh(); });
    form.querySelector('[data-refresh-slots]').onclick = refresh;
    if (date.value && service.value) refresh();
  });

  // -------------------------------------------------------- phone normalization
  document.querySelectorAll('input[name="phone"]').forEach((input) => {
    if (!(input instanceof HTMLInputElement)) return;
    input.addEventListener('blur', () => {
      const converted = input.value
        .replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
        .replace(/[^\d+]/g, '');
      if (converted !== input.value) input.value = converted;
    });
  });
})();
