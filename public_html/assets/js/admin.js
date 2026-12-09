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
  function describe(isoDate) {
    return window.BagheriJalali ? window.BagheriJalali.describe(isoDate) : '';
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
