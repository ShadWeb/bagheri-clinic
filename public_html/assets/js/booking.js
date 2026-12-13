(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  const form = $('#bf');
  if (!form) return;
  const dayOnly = form.dataset.bookingMode === 'day';

  // ---------- Persian digits ----------
  const J = window.BagheriJalali;
  if (!J) return;
  const toFa = J.toFa;
  const toEn = J.toEn;

  const iso = (y, m, d) => String(y).padStart(4, '0') + '-' + String(m).padStart(2, '0') + '-' + String(d).padStart(2, '0');
  const addDays = (isoDate, days) => {
    const [y, m, d] = isoDate.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1, d + days));
    return iso(dt.getUTCFullYear(), dt.getUTCMonth() + 1, dt.getUTCDate());
  };

  const todayG = (form.dataset.today || '').match(/^\d{4}-\d{2}-\d{2}$/) ? form.dataset.today : new Date().toISOString().slice(0, 10);
  const [ty, tm, td] = todayG.split('-').map(Number);
  const todayJ = J.g2j(ty, tm, td);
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
  let slotRequest = 0;
  let confirmedAppointment = null;

  const state = {
    dateG: '',
    selectedJ: null,
    time: '',
    viewY: todayJ[0],
    viewM: todayJ[1],
    loading: false,
    dayAvailable: false,
    slotsLoading: false,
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
    const [gy, gm, gd] = J.j2g(y, m, 1);
    return iso(gy, gm, gd);
  }

  function renderCal() {
    const y = state.viewY;
    const m = state.viewM;
    const firstG = monthStartG(y, m);
    const [fy, fm, fd] = firstG.split('-').map(Number);
    const startCol = (new Date(Date.UTC(fy, fm - 1, fd)).getUTCDay() + 1) % 7;
    const daysInMonth = J.monthDays(y, m);
    const prevDisabled = (y === todayJ[0] && m === todayJ[1]) || firstG <= todayG;
    const nextFirst = m === 12 ? monthStartG(y + 1, 1) : monthStartG(y, m + 1);
    const nextDisabled = nextFirst > maxG;

    let html = '<div class="cal-head">';
    html += '<button type="button" class="cal-nav" data-nav="-1" aria-label="ماه قبل"' + (prevDisabled ? ' disabled' : '') + '>›</button>';
    html += '<span class="cal-title">' + J.MONTHS[m - 1] + ' ' + toFa(y) + '</span>';
    html += '<button type="button" class="cal-nav" data-nav="1" aria-label="ماه بعد"' + (nextDisabled ? ' disabled' : '') + '>‹</button>';
    html += '</div>';
    html += '<div class="cal-week"><span>ش</span><span>ی</span><span>د</span><span>س</span><span>چ</span><span>پ</span><span>ج</span></div>';
    html += '<div class="cal-grid">';
    for (let i = 0; i < startCol; i++) html += '<button type="button" class="cal-day empty" tabindex="-1"></button>';
    for (let day = 1; day <= daysInMonth; day++) {
      const [gy, gm, gd] = J.j2g(y, m, day);
      const dateG = iso(gy, gm, gd);
      const disabled = dateG < todayG || dateG > maxG;
      const selected = state.dateG === dateG;
      const current = dateG === todayG;
      html += '<button type="button" class="cal-day' + ((startCol + day - 1) % 7 === 6 ? ' friday' : '') + '" data-date="' + dateG + '" data-day="' + day + '"'
        + (disabled ? ' disabled' : '')
        + ' aria-pressed="' + String(selected) + '"'
        + (current ? ' aria-current="date"' : '')
         + ' aria-label="' + toFa(day) + ' ' + J.MONTHS[m - 1] + '">' + toFa(day) + '</button>';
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
    const [jy, jm] = J.g2j(gy, gm, gd);
    state.dateG = dateG;
    state.selectedJ = [jy, jm, day];
    state.time = '';
    timeHidden.value = '';
    dateHidden.value = dateG;
    dateInput.value = toFa(day) + ' ' + J.MONTHS[jm - 1] + ' ' + toFa(jy);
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
    const request = ++slotRequest;
    state.time = '';
    timeHidden.value = '';
    state.dayAvailable = false;
    state.slotsLoading = true;
    setSlotsMessage('');
    slotsBox.innerHTML = '<span class="loading"><span class="spinner"></span> در حال دریافت ساعت‌های آزاد…</span>';
    try {
      const serviceParam = serviceSelect && serviceSelect.value ? '&service_id=' + encodeURIComponent(serviceSelect.value) : '';
      const res = await fetch('api/slots.php?date=' + encodeURIComponent(dateG) + serviceParam, { headers: { Accept: 'application/json' } });
      const data = await res.json();
      if (request !== slotRequest || dateG !== state.dateG) return;
      if (!data.ok) throw new Error(data.error || 'خطا');
      if (dayOnly) { state.dayAvailable = !!data.day_available; setSlotsMessage(data.reason || 'ساعت با تماس منشی هماهنگ می‌شود.', !data.day_available); return; }
      if (!Array.isArray(data.slots) || data.slots.length === 0) {
        setSlotsMessage(data.reason || 'برای این روز ساعت آزادی ثبت نشده است.');
        return;
      }
      slotsHint.textContent = toFa(data.slots.length) + ' ساعت آزاد';
      slotsHint.style.color = '';
      slotsBox.innerHTML = '';
      data.slots.forEach((time, index) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'slot';
        btn.dataset.time = time;
        btn.textContent = data.slots_fa && data.slots_fa[index] ? data.slots_fa[index] : toFa(time);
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
      if (request !== slotRequest) return;
      setSlotsMessage('دریافت ساعت‌های آزاد ناموفق بود. دوباره تلاش کنید.', true);
    } finally { if (request === slotRequest) state.slotsLoading = false; }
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
    if (state.slotsLoading) return { error: 'بررسی روز و ساعت هنوز تمام نشده؛ چند لحظه صبر کنید.' };
    if (dayOnly && !state.dayAvailable) { markInvalid(dateInput); return { error: 'این روز برای درخواست باز نیست؛ روز دیگری انتخاب کنید.' }; }
    if (!dayOnly && !state.time) { toast('ساعت نوبت را انتخاب کنید.', true); return { error: 'ساعت نوبت را انتخاب کنید.' }; }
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
    confirmedAppointment = appointment;
    $('#bk-calendar').hidden = !!appointment.day_request;
    const a = appointment || {};
    const rows = [
      ['نام', a.name || local.name],
      ['خدمت', a.service || local.service],
      ['تاریخ', a.date_fa || local.date_fa],
      ['ساعت', a.time_fa || local.time_fa],
      ['وضعیت', a.status_fa || 'در انتظار تأیید'],
    ];
    if (a.id) rows.push(['شماره پیگیری', toFa(a.id)]);
    summary.textContent = '';
    rows.forEach(([key, value]) => {
      const dt = document.createElement('dt');
      const dd = document.createElement('dd');
      dt.textContent = key;
      dd.textContent = String(value);
      summary.append(dt, dd);
    });
    form.hidden = true;
    successCard.hidden = false;
    successCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
    toast('درخواست نوبت با موفقیت ثبت شد.');
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (state.loading) return;
    $$('.invalid', form).forEach((el) => el.classList.remove('invalid'));
    let collected = collect();
    if (!collected.payload) {
      if (collected.error) toast(collected.error, true);
      return;
    }
    submitBtn.disabled = true;
    state.loading = true;
    const original = submitBtn.textContent;
    submitBtn.textContent = 'در حال ثبت…';
    try {
      if (form.dataset.otpRequired === '1') {
        const auth = window.BagheriPatient;
        if (!auth) { toast('برای تأیید شماره، صفحه را دوباره بارگذاری کنید.', true); return; }
        if (!await auth.requireVerification(collected.payload.phone)) return;
        collected = collect();
        if (!collected.payload) { toast(collected.error, true); return; }
      }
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
        if (data.otp_required && window.BagheriPatient) await window.BagheriPatient.refresh();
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
      document.dispatchEvent(new CustomEvent('bagheri:appointment-changed'));
    } catch (err) {
      toast('ارتباط با سرور برقرار نشد. اتصال اینترنت را بررسی کنید.', true);
    } finally {
      submitBtn.disabled = false;
      state.loading = false;
      submitBtn.textContent = original;
    }
  });

  const calendar = $('#bk-calendar');
  if (calendar) calendar.addEventListener('click', () => {
    if (!confirmedAppointment) return;
    const a = confirmedAppointment;
    const escape = (value) => String(value || '').replace(/\\/g, '\\\\').replace(/\r?\n/g, '\\n').replace(/,/g, '\\,').replace(/;/g, '\\;');
    const start = new Date(`${a.date}T${a.time}:00+03:30`);
    const end = new Date(start.getTime() + Math.max(10, a.duration_min || 30) * 60000);
    const stamp = (date) => date.toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '');
    const ics = ['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//Bagheri Clinic//Booking//FA','CALSCALE:GREGORIAN','BEGIN:VEVENT',
      `UID:booking-${a.id}-${stamp(start)}@bagheri-clinic`, `DTSTAMP:${stamp(new Date())}`, `DTSTART:${stamp(start)}`, `DTEND:${stamp(end)}`,
      `SUMMARY:${escape('نوبت کلینیک دکتر باقری — ' + a.service)}`, `DESCRIPTION:${escape(a.date_fa + '، ساعت ' + a.time_fa + '؛ ' + a.status_fa)}`, 'END:VEVENT','END:VCALENDAR',''].join('\r\n');
    const url = URL.createObjectURL(new Blob([ics], { type: 'text/calendar;charset=utf-8' }));
    const link = document.createElement('a'); link.href = url; link.download = 'clinic-appointment.ics'; link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  });

  if (serviceSelect) serviceSelect.addEventListener('change', () => {
    if (state.dateG) loadSlots(state.dateG);
  });

  // Reset / book again
  const again = $('#bk-again');
  if (again) again.addEventListener('click', () => {
    form.reset();
    if (window.BagheriPatient) window.BagheriPatient.syncForm();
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
  // Month navigation replaces its button before the document listener runs.
  cal.addEventListener('click', (event) => event.stopPropagation());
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
        if (state.dateG) loadSlots(state.dateG);
         if (!state.dateG) toast(dayOnly ? 'روز دلخواه را انتخاب کنید؛ ساعت را منشی هماهنگ می‌کند.' : 'تاریخ و ساعت نوبت را هم انتخاب کنید.', false);
      }
    });
  });

  setSlotsMessage('اول تاریخ را انتخاب کنید.');
  document.addEventListener('bagheri:appointment-changed', () => { if (state.dateG && !form.hidden) loadSlots(state.dateG); });
})();
