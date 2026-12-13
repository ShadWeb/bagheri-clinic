(() => {
  'use strict';
  const $ = (selector) => document.querySelector(selector);
  const form = $('#bf');
  const dialog = $('#patient-modal');
  if (!form || !dialog || !window.BagheriJalali) return;
  const { toEn, toFa } = window.BagheriJalali;
  const normalize = (value) => {
    let phone = toEn(String(value || '')).replace(/[\s().-]/g, '');
    if (phone.startsWith('+98')) phone = '0' + phone.slice(3);
    else if (phone.startsWith('0098')) phone = '0' + phone.slice(4);
    return phone;
  };
  const groups = ['otp', 'pm'].map((prefix) => ({
    prefix, phone: $(`#${prefix}-phone`), code: $(`#${prefix}-code`),
    send: $(`#${prefix}-send`), verify: $(`#${prefix}-verify`),
    row: $(`#${prefix}-code-row`), timer: $(`#${prefix}-timer`),
    message: $(prefix === 'pm' ? '#pm-message-auth' : '#otp-message'),
  }));
  let patient = form.dataset.patientMobile ? { mobile: form.dataset.patientMobile, name: form.dataset.patientName || '' } : null;
  let pendingMobile = '';
  let busy = false;
  let page = 1;
  let listVersion = 0;
  let authVersion = 0;
  let waiter = null;
  let cooldownTimer = null;
  const cooldowns = new Map();
  const list = $('#pm-list');
  const message = (element, text = '', error = false) => {
    element.textContent = text;
    element.hidden = !text;
    element.classList.toggle('error', error);
  };

  function setCsrf(token) {
    if (typeof token !== 'string' || !/^[a-f0-9]{64}$/i.test(token)) return;
    document.querySelectorAll('input[name="csrf"]').forEach((input) => { input.value = input.defaultValue = token; });
    const launch = $('#chat-launch');
    if (launch) launch.dataset.csrf = token;
  }
  const csrf = () => $('#bk-csrf').value;

  async function request(path, body) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 25000);
    try {
      const response = await fetch(path, {
        method: body ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store',
        headers: { Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}) },
        ...(body ? { body: JSON.stringify({ ...body, csrf: csrf() }) } : {}), signal: controller.signal,
      });
      let data;
      try { data = await response.json(); } catch { throw new Error('پاسخ سرور معتبر نبود. دوباره تلاش کنید.'); }
      if (data.csrf && body) setCsrf(data.csrf);
      if (!response.ok || !data.ok) {
        const error = new Error(data.error || 'درخواست انجام نشد. دوباره تلاش کنید.');
        error.status = response.status; error.data = data;
        throw error;
      }
      return data;
    } catch (error) {
      if (error.name === 'AbortError' || error instanceof TypeError) throw new Error('ارتباط با سرور برقرار نشد. اتصال اینترنت را بررسی و دوباره تلاش کنید.');
      throw error;
    } finally { clearTimeout(timer); }
  }

  function updateControls() {
    let ticking = false;
    groups.forEach((group) => {
      const mobile = normalize(group.phone.value);
      const wait = Math.max(0, Math.ceil(((cooldowns.get(mobile) || 0) - Date.now()) / 1000));
      ticking = ticking || wait > 0;
      group.phone.disabled = busy;
      group.code.disabled = busy;
      group.send.disabled = busy || wait > 0;
      group.verify.disabled = busy || !pendingMobile || mobile !== pendingMobile;
      group.send.textContent = busy ? 'لطفاً صبر کنید…' : (wait ? `ارسال مجدد (${toFa(wait)})` : (mobile && mobile === pendingMobile ? 'ارسال مجدد کد' : 'ارسال کد'));
      group.timer.hidden = wait === 0;
      group.timer.textContent = wait ? `${toFa(wait)} ثانیه تا ارسال دوباره کد` : '';
      group.row.hidden = mobile !== pendingMobile || !pendingMobile;
      group.send.setAttribute('aria-busy', String(busy));
      group.verify.setAttribute('aria-busy', String(busy));
    });
    ['#otp-logout', '#pm-logout', '#pm-refresh', '#pm-prev', '#pm-next'].forEach((selector) => { $(selector).disabled = busy; });
    if (ticking && !cooldownTimer) cooldownTimer = setInterval(updateControls, 1000);
    if (!ticking && cooldownTimer) { clearInterval(cooldownTimer); cooldownTimer = null; }
  }

  function syncForm() {
    form.dataset.patientMobile = patient ? patient.mobile : '';
    form.dataset.patientName = patient ? patient.name || '' : '';
    $('#otp-box').classList.toggle('verified', !!patient);
    $('#otp-step-auth').hidden = !!patient;
    $('#otp-step-done').hidden = !patient;
    $('#pm-auth').hidden = !!patient;
    $('#pm-panel').hidden = !patient;
    $('#otp-pill').textContent = patient ? 'تأییدشده ✓' : (form.dataset.otpRequired === '1' ? 'الزامی برای ثبت نوبت' : 'ورود سریع');
    $('#otp-verified-mobile').textContent = patient ? toFa(patient.mobile) : '';
    $('#pm-mobile').textContent = patient ? toFa(patient.mobile) : '';
    $('#patient-btn').textContent = patient ? `نوبت‌های من (${toFa(patient.mobile)})` : 'ورود بیمار';
    const phone = $('#bk-phone');
    phone.defaultValue = patient ? patient.mobile : '';
    phone.readOnly = !!patient && form.dataset.otpRequired === '1';
    phone.classList.toggle('verified-input', phone.readOnly);
    if (patient) {
      phone.value = patient.mobile;
      if (!$('#bk-name').value.trim()) $('#bk-name').value = patient.name || '';
      groups.forEach((group) => { group.phone.value = patient.mobile; });
    }
    updateControls();
  }

  function setPatient(next) {
    const previous = patient;
    patient = next && /^09\d{9}$/.test(next.mobile) ? next : null;
    if ((previous && previous.mobile) !== (patient && patient.mobile)) {
      authVersion++;
      listVersion++;
      list.replaceChildren();
      if (previous && !patient) {
        $('#bk-phone').value = '';
        if ($('#bk-name').value === previous.name) $('#bk-name').value = '';
      }
      document.dispatchEvent(new CustomEvent('bagheri:patient-changed', { detail: { patient, changedAccount: !!previous } }));
    }
    syncForm();
  }

  async function recoverSession(error) {
    if (error.status === 401) setPatient(null);
    if (error.status === 419) {
      try { const data = await request('api/patient-appointments.php'); setCsrf(data.csrf); setPatient(data.patient); } catch { /* Keep the original retry message. */ }
    }
  }

  async function send(group) {
    if (busy || group.send.disabled) return;
    const mobile = normalize(group.phone.value);
    if (!/^09\d{9}$/.test(mobile)) { message(group.message, 'شماره موبایل باید با ۰۹ شروع شود و ۱۱ رقم باشد.', true); group.phone.focus(); return; }
    busy = true; updateControls(); message(group.message, 'در حال ارسال کد…');
    try {
      const data = await request('api/otp-send.php', { mobile, website: '' });
      pendingMobile = mobile;
      cooldowns.set(mobile, Date.now() + Math.max(0, Number(data.cooldown) || 0) * 1000);
      groups.forEach((item) => { item.phone.value = mobile; item.code.value = ''; message(item.message, data.message || 'کد تأیید ارسال شد.'); });
    } catch (error) {
      if (error.data && error.data.cooldown) cooldowns.set(mobile, Date.now() + error.data.cooldown * 1000);
      message(group.message, error.message, true);
      await recoverSession(error);
    } finally { busy = false; updateControls(); if (pendingMobile === mobile && !group.row.hidden) group.code.focus(); }
  }

  async function verify(group) {
    if (busy) return;
    const mobile = normalize(group.phone.value);
    const code = toEn(group.code.value.trim());
    if (mobile !== pendingMobile || !/^\d{4,10}$/.test(code)) { message(group.message, 'کد پیامکی دریافت‌شده برای همین شماره را وارد کنید.', true); group.code.focus(); return; }
    busy = true; updateControls(); message(group.message, 'در حال بررسی کد…');
    try {
      const data = await request('api/otp-verify.php', { mobile, code, website: '' });
      pendingMobile = '';
      setPatient(data.patient);
      groups.forEach((item) => { item.code.value = ''; message(item.message, 'شماره موبایل شما تأیید شد.'); });
      if (waiter && waiter.mobile === patient.mobile) {
        const current = waiter; waiter = null; current.resolve(true); dialog.close();
      } else if (dialog.open) {
        message($('#pm-message'), 'با موفقیت وارد شدید.');
        loadAppointments(1);
      }
    } catch (error) {
      if (error.data && error.data.otp_expired) pendingMobile = '';
      message(group.message, error.message, true);
      await recoverSession(error);
    } finally { busy = false; updateControls(); }
  }

  function textElement(tag, text, className) {
    const element = document.createElement(tag);
    element.textContent = text;
    if (className) element.className = className;
    return element;
  }

  function renderAppointments(data) {
    page = data.page || 1;
    list.replaceChildren();
    if (!data.appointments.length) list.append(textElement('p', 'هنوز نوبتی برای این شماره ثبت نشده است.', 'patient-empty'));
    data.appointments.forEach((appointment) => {
      const item = document.createElement('article'); item.className = 'appt-item'; item.dataset.appointmentId = appointment.id;
      const top = document.createElement('div'); top.className = 'appt-item-top';
      const status = ['pending', 'confirmed', 'cancelled', 'done'].includes(appointment.status) ? appointment.status : 'pending';
      top.append(textElement('b', appointment.service || 'نوبت کلینیک'), textElement('span', appointment.status_fa, `appt-badge ${status}`));
      item.append(top, textElement('p', `${appointment.date_fa} · ساعت ${appointment.time_fa}`), textElement('p', `نام: ${appointment.name} · پیگیری: ${toFa(appointment.id)}`));
      if (appointment.can_cancel) {
        const actions = document.createElement('div'); actions.className = 'appt-actions';
        const cancel = textElement('button', 'لغو نوبت', 'btn ghost'); cancel.type = 'button'; cancel.dataset.cancelId = appointment.id;
        cancel.onclick = () => {
          actions.replaceChildren(textElement('span', 'از لغو این نوبت مطمئن هستید؟'));
          const confirm = textElement('button', 'بله، لغو شود', 'btn ghost'); confirm.type = 'button'; confirm.dataset.confirmCancel = appointment.id;
          const back = textElement('button', 'بازگشت', 'btn ghost'); back.type = 'button';
          back.onclick = () => { actions.replaceChildren(cancel); cancel.focus(); };
          confirm.onclick = () => cancelAppointment(appointment.id, actions);
          actions.append(confirm, back); confirm.focus();
        };
        actions.append(cancel); item.append(actions);
      } else if (status === 'pending' || status === 'confirmed') {
        item.append(textElement('p', 'لغو آنلاین این نوبت ممکن نیست؛ با کلینیک تماس بگیرید.', 'patient-note'));
      }
      list.append(item);
    });
    $('#pm-pagination').hidden = page === 1 && !data.has_more;
    $('#pm-prev').hidden = page === 1;
    $('#pm-next').hidden = !data.has_more;
    $('#pm-page').textContent = `صفحه ${toFa(page)}`;
  }

  async function loadAppointments(target = 1) {
    const version = ++listVersion;
    list.setAttribute('aria-busy', 'true');
    list.replaceChildren(textElement('p', 'در حال بارگذاری نوبت‌ها…', 'patient-loading'));
    $('#pm-pagination').hidden = true;
    try {
      const data = await request(`api/patient-appointments.php?page=${target}`);
      if (version !== listVersion) return;
      setCsrf(data.csrf);
      // Updating identity invalidates responses belonging to an earlier login.
      setPatient(data.patient);
      if (data.logged_in) renderAppointments(data);
      else {
        pendingMobile = data.otp_pending ? data.otp_pending.mobile : '';
        message($('#pm-message'), 'برای مشاهده نوبت‌ها با کد پیامکی وارد شوید.');
      }
    } catch (error) {
      if (version !== listVersion) return;
      list.replaceChildren(textElement('p', error.message, 'patient-error'));
      const retry = textElement('button', 'تلاش دوباره', 'btn ghost'); retry.type = 'button'; retry.id = 'pm-retry'; retry.onclick = () => loadAppointments(target); list.append(retry);
      await recoverSession(error);
    } finally { if (version === listVersion) list.setAttribute('aria-busy', 'false'); }
  }

  async function cancelAppointment(id, actions) {
    if (busy) return;
    busy = true; updateControls();
    actions.querySelectorAll('button').forEach((button) => { button.disabled = true; });
    message($('#pm-message'), 'در حال لغو نوبت…');
    try {
      const data = await request('api/patient-appointments.php', { action: 'cancel', id, page });
      renderAppointments(data);
      message($('#pm-message'), data.message);
      document.dispatchEvent(new CustomEvent('bagheri:appointment-changed'));
    } catch (error) {
      message($('#pm-message'), error.message, true);
      await recoverSession(error);
      if (error.status === 422) await loadAppointments(page);
      actions.querySelectorAll('button').forEach((button) => { button.disabled = false; });
    } finally { busy = false; updateControls(); }
  }

  async function logout() {
    if (busy) return;
    busy = true; updateControls();
    try {
      await request('api/patient-appointments.php', { action: 'logout' });
      pendingMobile = '';
      setPatient(null);
      groups.forEach((group) => { group.phone.value = waiter ? waiter.mobile : ''; group.code.value = ''; message(group.message); });
      message($('#pm-message'), 'از حساب خارج شدید. برای ورود دوباره کد دریافت کنید.');
      if (dialog.open) $('#pm-phone').focus(); else $('#otp-phone').focus();
    } catch (error) { message(dialog.open ? $('#pm-message') : $('#otp-message'), error.message, true); await recoverSession(error); }
    finally { busy = false; updateControls(); }
  }

  function open(options = {}) {
    message($('#pm-message'), options.reason || '');
    if (!patient && options.mobile) groups.forEach((group) => { group.phone.value = normalize(options.mobile); });
    if (!dialog.open) dialog.showModal();
    updateControls();
    if (patient) loadAppointments(1);
    else (pendingMobile === normalize($('#pm-phone').value) ? $('#pm-code') : $('#pm-phone')).focus();
  }

  groups.forEach((group) => {
    group.send.onclick = () => send(group);
    group.verify.onclick = () => verify(group);
    group.phone.oninput = () => {
      const mobile = normalize(group.phone.value);
      groups.forEach((other) => { if (other !== group) { other.phone.value = mobile; other.code.value = ''; } });
      group.code.value = '';
      if (!patient) $('#bk-phone').value = mobile;
      updateControls();
    };
    group.phone.addEventListener('keydown', (event) => { if (event.key === 'Enter') { event.preventDefault(); send(group); } });
    group.code.addEventListener('keydown', (event) => { if (event.key === 'Enter') { event.preventDefault(); verify(group); } });
  });
  $('#bk-phone').addEventListener('input', () => {
    if (!patient) groups.forEach((group) => { group.phone.value = normalize($('#bk-phone').value); });
    updateControls();
  });
  $('#patient-btn').onclick = () => open();
  $('#patient-mobile-btn').onclick = () => open();
  $('#bk-my-appts').onclick = () => open();
  $('#otp-my-appts').onclick = () => open();
  $('#patient-close').onclick = () => dialog.close();
  dialog.addEventListener('close', () => { if (waiter) { const current = waiter; waiter = null; current.resolve(false); } });
  $('#otp-logout').onclick = logout;
  $('#pm-logout').onclick = logout;
  $('#pm-refresh').onclick = () => loadAppointments(page);
  $('#pm-prev').onclick = () => loadAppointments(page - 1);
  $('#pm-next').onclick = () => loadAppointments(page + 1);
  $('#pm-go-book').onclick = (event) => {
    event.preventDefault(); dialog.close();
    if (form.hidden) $('#bk-again').click();
    $('#booking').scrollIntoView({ behavior: 'smooth', block: 'start' });
    (patient ? $('#bk-service') : $('#otp-phone')).focus({ preventScroll: true });
  };
  document.addEventListener('bagheri:appointment-changed', () => { if (dialog.open && patient) loadAppointments(page); });
  document.addEventListener('visibilitychange', () => { if (!document.hidden && !busy) refresh(); });

  async function refresh() {
    const version = authVersion;
    try {
      const data = await request('api/patient-appointments.php');
      if (version !== authVersion || busy) return;
      setCsrf(data.csrf);
      setPatient(data.patient);
      if (!patient && data.otp_pending) {
        pendingMobile = data.otp_pending.mobile;
        cooldowns.set(pendingMobile, Date.now() + data.otp_pending.cooldown * 1000);
        groups.forEach((group) => { group.phone.value = pendingMobile; });
        updateControls();
      }
    } catch (error) { message($('#otp-message'), error.message, true); }
  }
  window.BagheriPatient = {
    open, refresh, syncForm, csrf,
    isVerified: (mobile) => !!patient && patient.mobile === normalize(mobile),
    requireVerification(mobile) {
      mobile = normalize(mobile);
      if (patient && patient.mobile === mobile) return Promise.resolve(true);
      if (waiter) waiter.resolve(false);
      return new Promise((resolve) => {
        waiter = { mobile, resolve };
        open({ mobile, reason: patient ? 'شماره حساب با شماره نوبت یکسان نیست. برای تغییر شماره از حساب خارج و شماره نوبت را تأیید کنید.' : 'برای ادامه، شماره موبایل نوبت را با کد پیامکی تأیید کنید.' });
      });
    },
  };
  syncForm();
  refresh();
})();
