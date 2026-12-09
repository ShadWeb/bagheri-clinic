/* Shared Jalali converter. Keep this file in sync with /lib/jalali.php. */
(() => {
  'use strict';
  const div = (a, b) => Math.trunc(a / b);
  const MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
  const WEEKDAYS = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];
  const faDigits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
  const toFa = (value) => String(value).replace(/\d/g, (d) => faDigits[Number(d)]);
  const toEn = (value) => String(value)
    .replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
    .replace(/[٠-٩]/g, (d) => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)));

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
    if (days < 186) return [jy, 1 + div(days, 31), 1 + (days % 31)];
    return [jy, 7 + div(days - 186, 30), 1 + ((days - 186) % 30)];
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
    while (gm < 13 && gd > md[gm]) { gd -= md[gm]; gm++; }
    return [gy, gm, gd];
  }

  function monthDays(jy, jm) {
    if (jm <= 6) return 31;
    if (jm <= 11) return 30;
    const [gy, gm, gd] = j2g(jy, 12, 30);
    const back = g2j(gy, gm, gd);
    return back[0] === jy && back[1] === 12 && back[2] === 30 ? 30 : 29;
  }

  function parse(value) {
    const m = /^(\d{4})\s*[\/-]\s*(\d{1,2})\s*[\/-]\s*(\d{1,2})$/.exec(toEn(String(value).trim()));
    if (!m) return null;
    const jy = Number(m[1]);
    const jm = Number(m[2]);
    const jd = Number(m[3]);
    if (jy < 1300 || jy > 1500 || jm < 1 || jm > 12 || jd < 1 || jd > monthDays(jy, jm)) return null;
    return [jy, jm, jd];
  }

  function isoFromJalali(value) {
    const parsed = Array.isArray(value) ? value : parse(value);
    if (!parsed) return '';
    const [gy, gm, gd] = j2g(parsed[0], parsed[1], parsed[2]);
    return `${String(gy).padStart(4, '0')}-${String(gm).padStart(2, '0')}-${String(gd).padStart(2, '0')}`;
  }

  function describe(iso) {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || '');
    if (!m) return '';
    const gy = Number(m[1]); const gm = Number(m[2]); const gd = Number(m[3]);
    const [jy, jm, jd] = g2j(gy, gm, gd);
    return WEEKDAYS[new Date(Date.UTC(gy, gm - 1, gd)).getUTCDay()] + '، ' + toFa(jd) + ' ' + MONTHS[jm - 1] + ' ' + toFa(jy);
  }

  window.BagheriJalali = { MONTHS, WEEKDAYS, toFa, toEn, g2j, j2g, monthDays, parse, isoFromJalali, describe };
})();
