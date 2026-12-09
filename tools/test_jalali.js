'use strict';
const { execFileSync } = require('node:child_process');
const path = require('node:path');
global.window = {};
require('../public_html/assets/js/jalali.js');
const J = window.BagheriJalali;
const samples = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', [path.join(__dirname, 'test_jalali.php'), '--samples'], { encoding: 'utf8', maxBuffer: 2 * 1024 * 1024 }));
let count = 0;
const equal = (a,b) => JSON.stringify(a) === JSON.stringify(b);
for (let y = 1300; y <= 1500; y++) for (let m = 1; m <= 12; m++) for (let d = 1; d <= J.monthDays(y,m); d++) {
  if (!equal(J.g2j(...J.j2g(y,m,d)), [y,m,d])) throw Error(`Round trip failed at ${y}/${m}/${d}`);
  count++;
}
for (const [j,g] of samples) if (!equal(J.j2g(...j), g) || !equal(J.g2j(...g), j)) throw Error(`PHP/JS differ at ${j}`);
if (J.parse('۱۴۰۴/۱۲/۳۰') || !J.parse('۱۴۰۳/۱۲/۳۰') || J.isoFromJalali('۱۴۰۵/۰۹/۱۸') !== '2026-12-09') throw Error('Jalali validation failed');
console.log(`PASS: ${count} JS round trips; ${samples.length} PHP/JS samples agree; leap-year and digit checks pass.`);
