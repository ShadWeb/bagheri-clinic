(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  const form = $('#bf');
  if (!form) return;

  // ---------- Persian digits ----------
  const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
  const toFa = (value) => String(value).replace(/\d/g, (d) => FA_DIGITS[Number(d)]);
  const toEn = (value) => String(value)
    .replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
    .replace(/[٠-٩]/g, (d) => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)));

  // ---------- Jalali <-> Gregorian ----------
  const div = (a, b) => Math.trunc(a / b);
  const MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];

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

  function j2g(jy, jm, jd) {
    jy += 1595;
    let days = -355668 + (365 * jy) + (div(jy, 33) * 8) + div((jy % 33) + 3, 4) + jd + (jm < 7 ? (jm - 1) * 31 : ((jm - 7) * 30) + 186);
    let gy = 400 * div(days, 146097);
    days %= 146097;
    if (days > 36524) {
      days--;
      gy += 100 * div(days, 36524);
      days %= 36524;
      if (days >= 365) days++;
    }
    gy += 4 * div(days, 1461);
    days %= 1461;
    if (days > 365) {
      gy += div(days - 1, 365);
      days = (days - 1) % 365;
    }
    let gd = days + 1;
    const leap = (gy % 4 === 0 && gy % 100 !== 0) || gy % 400 === 0;
    const md = [0, 31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    let gm = 0;
    while (gm < 13 && gd > md[gm]) {
      gd -= md[gm];
      gm++;
    }
    return [gy, gm, gd];
  }

  function isLeapJalali(jy) {
    const [gy, gm, gd] = j2g(jy, 12, 30);
    const [jy2, jm2, jd2] = g2j(gy, gm, gd);
    return jy2 === jy && jm2 === 12 && jd2 === 30;
  }

  function jalaliMonthDays(jy, jm) {
    if (jm <= 6) return 31;
    if (jm <= 11) return 30;
    return isLeapJalali(jy) ? 30 : 29;
  }

  const iso = (y, m, d) => String(y).padStart(4, '0') + '-' + String(m).padStart(2, '0') + '-' + String(d).padStart(2, '0');
  const addDays = (isoDate, days) => {
    const [y, m, d] = isoDate.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1, d + days));
    return iso(dt.getUTCFullYear(), dt.getUTCMonth() + 1, dt.getUTCDate());
  };

  const todayG = (form.dataset.today || '').match(/^\d{4}-\d{2}-\d{2}$/) ? form.dataset.today : new Date().toISOString().slice(0, 10);
  const [ty, tm, td] = todayG.split('-').map(Number);
  const todayJ = g2j(ty, tm, td);
  const maxDays = Math.max(1, Number(form.dataset.maxDays) || 30);
  const maxG = addDays(todayG, maxDays);

  const dateInput = $('#bk-date');
  const dateHidden = $('#bk-date-g');
  const cal = $('#bk-cal');
  const slotsBox = $('#bk-slots');
  const slotsHint = $('#bk-slots-hint');
  const timeHidden = $('#bk-time');
  const submitBtn = $('#bk-submit');
  const successCard = $('#bk-success');
  const summary = $('#bk-summary');
  const serviceSelect = $('#bk-service');

  const state = {
    dateG: '',
    selectedJ: null,
    time: '',
    viewY: todayJ[0],
    viewM: todayJ[1],
    loading: false,
  };

  // ---------- toast ----------
  let toastTimer = null;
  function toast(message, isError) {
    const el = $('#ts');
    if (!el) return;
    el.textContent = message;
    el.classList.toggle('err', !!isError);
    el.classList.add('on');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.classList.remove('on'), 4500);
  }

  // ---------- calendar ----------
  function closeCal() {
    cal.hidden = true;
    dateInput.setAttribute('aria-expanded', 'false');
  }

  function openCal() {
    if (!cal.hidden) return;
    const base = state.selectedJ || todayJ;
    state.viewY = base[0];
    state.viewM = base[1];
    renderCal();
    cal.hidden = false;
    dateInput.setAttribute('aria-expanded', 'true');
  }

  function monthStartG(y, m) {
    const [gy, gm, gd] = j2g(y, m, 1);
    return iso(gy, gm, gd);
  }

  function renderCal() {
    const y = state.viewY;
    const m = state.viewM;
    const firstG = monthStartG(y, m);
    const [fy, fm, fd] = firstG.split('-').map(Number);
    const startCol = (new Date(Date.UTC(fy, fm - 1, fd)).getUTCDay() + 1) % 7;
    const daysInMonth = jalaliMonthDays(y, m);
    const prevDisabled = (y === todayJ[0] && m === todayJ[1]) || firstG <= todayG;
    const nextFirst = m === 12 ? monthStartG(y + 1, 1) : monthStartG(y, m + 1);
    const nextDisabled = nextFirst > maxG;

    let html = '<div class="cal-head">';
    html += '<button type="button" class="cal-nav" data-nav="-1" aria-label="ماه قبل"' + (prevDisabled ? ' disabled' : '') + '>›</button>';
    html += '<span class="cal-title">' + MONTHS[m - 1] + ' ' + toFa(y) + '</span>';
    html += '<button type="button" class="cal-nav" data-nav="1" aria-label="ماه بعد"' + (nextDisabled ? ' disabled' : '') + '>‹</button>';
    html += '</div>';
    html += '<div class="cal-week"><span>ش</span><span>ی</span><span>د</span><span>س</span><span>چ</span><span>پ</span><span>ج</span></div>';
    html += '<div class="cal-grid">';
    for (let i = 0; i < startCol; i++) html += '<button type="button" class="cal-day empty" tabindex="-1"></button>';
    for (let day = 1; day <= daysInMonth; day++) {
      const [gy, gm, gd] = j2g(y, m, day);
      const dateG = iso(gy, gm, gd);
      const disabled = dateG < todayG || dateG > maxG;
      const selected = state.dateG === dateG;
      const current = dateG === todayG;
      html += '<button type="button" class="cal-day" data-date="' + dateG + '" data-day="' + day + '"'
        + (disabled ? ' disabled' : '')
        + (selected ? ' aria-selected="true"' : '')
        + (current ? ' aria-current="date"' : '')
        + ' aria-label="' + toFa(day) + ' ' + MONTHS[m - 1] + '">' + toFa(day) + '</button>';
    }
    html += '</div><div class="cal-foot"><span>تا ' + toFa(maxDays) + ' روز آینده</span><button type="button" data-today>برو به امروز</button></div>';
    cal.innerHTML = html;

    $$('[data-nav]', cal).forEach((btn) => btn.addEventListener('click', () => {
      let nm = m + Number(btn.dataset.nav);
      let ny = y;
      if (nm < 1) { nm = 12; ny--; }
      if (nm > 12) { nm = 1; ny++; }
      state.viewY = ny;
      state.viewM = nm;
      renderCal();
    }));
    $$('.cal-day[data-date]', cal).forEach((btn) => btn.addEventListener('click', () => selectDate(btn.dataset.date, Number(btn.dataset.day))));
    const todayBtn = $('[data-today]', cal);
    if (todayBtn) todayBtn.addEventListener('click', () => {
      state.viewY = todayJ[0];
      state.viewM = todayJ[1];
      renderCal();
    });
  }

  function selectDate(dateG, day) {
    const [gy, gm, gd] = dateG.split('-').map(Number);
    const [jy, jm] = g2j(gy, gm, gd);
    state.dateG = dateG;
    state.selectedJ = [jy, jm, day];
    state.time = '';
    timeHidden.value = '';
    dateHidden.value = dateG;
    dateInput.value = toFa(day) + ' ' + MONTHS[jm - 1] + ' ' + toFa(jy);
    dateInput.classList.remove('invalid');
    closeCal();
    loadSlots(dateG);
  }

  // ---------- slots ----------
  function setSlotsMessage(message, isError) {
    slotsBox.innerHTML = '';
    slotsHint.textContent = message || '';
    slotsHint.style.color = isError ? '#b23b3b' : '';
  }

  async function loadSlots(dateG) {
    state.time = '';
    timeHidden.value = '';
    setSlotsMessage('');
    slotsBox.innerHTML = '<span class="loading"><span class="spinner"></span> در حال دریافت ساعت‌های آزاد…</span>';
    try {
      const res = await fetch('api/slots.php?date=' + encodeURIComponent(dateG), { headers: { Accept: 'application/json' } });
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'خطا');
      if (!Array.isArray(data.slots) || data.slots.length === 0) {
        setSlotsMessage(data.reason || 'برای این روز ساعت آزادی ثبت نشده است.');
        return;
      }
      slotsHint.textContent = toFa(data.slots.length) + ' ساعت آزاد';
      slotsHint.style.color = '';
      slotsBox.innerHTML = '';
      data.slots.forEach((time) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'slot';
        btn.dataset.time = time;
        btn.textContent = toFa(time);
        btn.setAttribute('aria-pressed', 'false');
        btn.addEventListener('click', () => {
          state.time = time;
          timeHidden.value = time;
          $$('.slot', slotsBox).forEach((b) => b.setAttribute('aria-pressed', 'false'));
          btn.setAttribute('aria-pressed', 'true');
        });
        slotsBox.appendChild(btn);
      });
    } catch (err) {
      setSlotsMessage('دریافت ساعت‌های آزاد ناموفق بود. دوباره تلاش کنید.', true);
    }
  }

  // ---------- submit ----------
  function markInvalid(input) {
    if (!input) return;
    input.classList.add('invalid');
    input.focus({ preventScroll: false });
  }

  function collect() {
    const name = $('#bk-name');
    const phone = $('#bk-phone');
    const service = serviceSelect;
    const nameValue = name.value.trim();
    const phoneValue = toEn(phone.value).replace(/[^\d]/g, '');
    if (nameValue.length < 2) { markInvalid(name); return { error: 'نام و نام خانوادگی را وارد کنید.' }; }
    if (!/^09\d{9}$/.test(phoneValue)) { markInvalid(phone); return { error: 'شماره موبایل باید با ۰۹ شروع شود و ۱۱ رقم باشد.' }; }
    if (!service.value) { markInvalid(service); return { error: 'نوع خدمت را انتخاب کنید.' }; }
    if (!state.dateG) { markInvalid(dateInput); return { error: 'تاریخ نوبت را انتخاب کنید.' }; }
    if (!state.time) { toast('ساعت نوبت را انتخاب کنید.', true); return { error: 'ساعت نوبت را انتخاب کنید.' }; }
    return {
      payload: {
        name: nameValue,
        phone: phoneValue,
        service_id: Number(service.value),
        date: state.dateG,
        time: state.time,
        note: $('#bk-note').value.trim(),
        csrf: $('#bk-csrf').value,
        website: form.querySelector('[name="website"]').value,
      },
      local: {
        name: nameValue,
        service: service.options[service.selectedIndex].textContent.trim(),
        date_fa: dateInput.value,
        time_fa: toFa(state.time),
      },
    };
  }

  function showSuccess(appointment, local) {
    const a = appointment || {};
    const rows = [
      ['نام', a.name || local.name],
      ['خدمت', a.service || local.service],
      ['تاریخ', a.date_fa || local.date_fa],
      ['ساعت', a.time_fa || local.time_fa],
      ['وضعیت', a.status_fa || 'در انتظار تأیید'],
    ];
    if (a.id) rows.push(['شماره پیگیری', toFa(a.id)]);
    summary.innerHTML = rows.map(([k, v]) => '<dt>' + k + '</dt><dd>' + String(v) + '</dd>').join('');
    form.hidden = true;
    successCard.hidden = false;
    successCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
    toast('درخواست نوبت با موفقیت ثبت شد.');
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    $$('.invalid', form).forEach((el) => el.classList.remove('invalid'));
    const collected = collect();
    if (!collected.payload) {
      if (collected.error) toast(collected.error, true);
      return;
    }
    submitBtn.disabled = true;
    const original = submitBtn.textContent;
    submitBtn.textContent = 'در حال ثبت…';
    try {
      const res = await fetch('api/book.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify(collected.payload),
      });
      let data = null;
      try { data = await res.json(); } catch (err) { data = null; }
      if (!data) throw new Error('پاسخ سرور نامعتبر بود.');
      if (!res.ok || !data.ok) {
        const errors = data.errors || {};
        if (errors.name) markInvalid($('#bk-name'));
        else if (errors.phone) markInvalid($('#bk-phone'));
        else if (errors.service_id) markInvalid(serviceSelect);
        else if (errors.date) markInvalid(dateInput);
        if (errors.time) {
          toast(errors.time, true);
          loadSlots(state.dateG);
        } else {
          toast(data.error || Object.values(errors)[0] || 'ثبت نوبت انجام نشد.', true);
        }
        return;
      }
      showSuccess(data.appointment, collected.local);
    } catch (err) {
      toast('ارتباط با سرور برقرار نشد. اتصال اینترنت را بررسی کنید.', true);
    } finally {
      submitBtn.disabled = false;
      submitBtn.textContent = original;
    }
  });

  // Reset / book again
  const again = $('#bk-again');
  if (again) again.addEventListener('click', () => {
    form.reset();
    state.dateG = '';
    state.selectedJ = null;
    state.time = '';
    dateInput.value = '';
    dateHidden.value = '';
    timeHidden.value = '';
    dateInput.classList.remove('invalid');
    setSlotsMessage('اول تاریخ را انتخاب کنید.');
    successCard.hidden = true;
    form.hidden = false;
    const booking = $('#booking');
    if (booking) booking.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });

  // Date field interactions
  dateInput.addEventListener('click', () => (cal.hidden ? openCal() : closeCal()));
  dateInput.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      cal.hidden ? openCal() : closeCal();
    }
    if (e.key === 'Escape') closeCal();
  });
  document.addEventListener('click', (e) => {
    if (cal.hidden) return;
    if (e.target.closest('.date-field') || e.target.closest('#bk-cal')) return;
    closeCal();
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !cal.hidden) closeCal();
  });

  // Phone: keep Latin digits while typing, allow Persian input
  const phoneInput = $('#bk-phone');
  if (phoneInput) phoneInput.addEventListener('input', () => {
    const start = phoneInput.selectionStart;
    const converted = toEn(phoneInput.value);
    if (converted !== phoneInput.value) {
      phoneInput.value = converted;
      try { phoneInput.setSelectionRange(start, start); } catch (err) { /* noop */ }
    }
  });

  // Service cards / chips preselect the service
  $$('[data-pick-service]').forEach((link) => {
    link.addEventListener('click', () => {
      const id = link.dataset.pickService;
      if (!id || !serviceSelect) return;
      const option = Array.from(serviceSelect.options).find((o) => o.value === id);
      if (option) {
        serviceSelect.value = id;
        serviceSelect.classList.remove('invalid');
        if (!state.dateG) toast('تاریخ و ساعت نوبت را هم انتخاب کنید.', false);
      }
    });
  });

  setSlotsMessage('اول تاریخ را انتخاب کنید.');
})();
