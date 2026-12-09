(() => {
  'use strict';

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
    if (!button || button.dataset.busy === '1') return;
    button.dataset.busy = '1';
    setTimeout(() => { button.dataset.busy = '0'; }, 4000);
  });

  // ------------------------------------------------------------- Jalali preview
  const FA = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
  const toFa = (value) => String(value).replace(/\d/g, (d) => FA[Number(d)]);
  const div = (a, b) => Math.trunc(a / b);
  const MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
  const WEEKDAYS = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];

  function g2j(gy, gm, gd) {
    const gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    const gy2 = gm > 2 ? gy + 1 : gy;
    let days = 355666 + (365 * gy) + div(gy2 + 3, 4) - div(gy2 + 99, 100) + div(gy2 + 399, 400) + gd + gdm[gm - 1];
    let jy = -1595 + 33 * div(days, 12053);
    days %= 12053;
    jy += 4 * div(days, 1461);
    days %= 1461;
    if (days > 365) {
      jy += div(days - 1, 365);
      days = (days - 1) % 365;
    }
    let jm;
    let jd;
    if (days < 186) {
      jm = 1 + div(days, 31);
      jd = 1 + (days % 31);
    } else {
      jm = 7 + div(days - 186, 30);
      jd = 1 + ((days - 186) % 30);
    }
    return [jy, jm, jd];
  }

  function describe(isoDate) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(isoDate || '');
    if (!match) return '';
    const [gy, gm, gd] = [Number(match[1]), Number(match[2]), Number(match[3])];
    const [jy, jm, jd] = g2j(gy, gm, gd);
    const weekday = WEEKDAYS[new Date(Date.UTC(gy, gm - 1, gd)).getUTCDay()];
    return weekday + '، ' + toFa(jd) + ' ' + MONTHS[jm - 1] + ' ' + toFa(jy);
  }

  document.querySelectorAll('[data-jalali]').forEach((input) => {
    if (!(input instanceof HTMLInputElement)) return;
    let output = input.parentElement ? input.parentElement.querySelector('[data-jalali-out]') : null;
    if (!output) {
      output = document.createElement('span');
      output.className = 'hint';
      output.setAttribute('data-jalali-out', '');
      input.insertAdjacentElement('afterend', output);
    }
    const render = () => {
      output.textContent = input.value ? describe(input.value) : '';
    };
    input.addEventListener('input', render);
    input.addEventListener('change', render);
    render();
  });

  // -------------------------------------------------------- phone normalization
  document.querySelectorAll('input[inputmode="numeric"], input[name="phone"]').forEach((input) => {
    if (!(input instanceof HTMLInputElement)) return;
    input.addEventListener('blur', () => {
      const converted = input.value
        .replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
        .replace(/[^\d+]/g, '');
      if (converted !== input.value) input.value = converted;
    });
  });
})();
