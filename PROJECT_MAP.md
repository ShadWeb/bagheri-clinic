# PROJECT_MAP — Bagheri Dental Clinic

## Goal
Production-ready RTL Persian landing page + real appointment booking + admin panel for Dr. Reza Bagheri (دندانپزشکی), deployable to Iranian shared hosting (cPanel/DirectAdmin) by uploading `public_html`. Plain PHP + MySQL (SQLite locally behind the same PDO layer). No build step, no CDNs at runtime.

## Stack
- PHP 8.1+ (local: 8.5.12), PDO, MySQL/MariaDB in production, SQLite for local dev.
- Vanilla HTML/CSS/JS, mobile-first, RTL. Vazirmatn self-hosted woff2.
- No Composer, no Node, no framework, no always-on processes.

## Folder tree
```
.
├─ public_html/                 # web root (upload contents)
│  ├─ index.php                 # landing, settings/services from DB w/ clinic.json fallback
│  ├─ install.php               # one-time installer; creates lock file after success
│  ├─ .htaccess                 # HTTPS, headers, deny sensitive paths, caching
│  ├─ robots.txt / sitemap.xml / favicon.svg
│  ├─ assets/css/style.css      # extracted reference CSS + booking/map/mobile additions
│  ├─ assets/css/admin.css      # admin panel styles
│  ├─ assets/js/main.js         # extracted reference JS (nav, reveal, counters, lightbox)
│  ├─ assets/js/booking.js      # Jalali picker, slots fetch, booking submit
│  ├─ assets/js/jalali.js       # single JS converter used by booking/admin
│  ├─ assets/js/admin.js        # admin helpers (confirm dialogs, slot preview)
│  ├─ assets/img/*.webp         # 21 images extracted from reference HTML
│  ├─ assets/fonts/*.woff2      # Vazirmatn 6 weights
│  ├─ api/services.php          # GET active services (JSON)
│  ├─ api/slots.php             # GET free slots for a Gregorian date (JSON)
│  ├─ api/book.php              # POST booking (CSRF, honeypot, rate limit, transaction)
│  ├─ admin/                    # dashboard, appointments, services, settings, password
│  └─ _core/                    # bootstrap/db/auth/helpers/settings; deny via .htaccess
├─ config.php                   # local secret config (gitignored)
├─ config.sample.php            # committed template
├─ lib/jalali.php               # single PHP Gregorian/Jalali converter
├─ schema.sql                   # canonical MySQL schema
├─ content/
│  ├─ clinic.json               # single source of truth (safe/placeholder values where unverified)
│  ├─ TODO-CONFIRM.md           # items the doctor must confirm
│  └─ image-sources.md          # provenance for every image
├─ storage/                     # sqlite db, logs, rate limit, install lock (gitignored)
├─ tools/
│  ├─ extract.py                # one-off image/CSS/JS extractor (reference HTML → assets)
│  ├─ test_jalali.php / .js     # every day 1300–1500; 4,824 cross-language samples
│  ├─ reset_test.php            # restores local test settings, deletes test rows
│  └─ e2e.ps1                   # end-to-end API/admin tests (58 checks)
├─ PROJECT_MAP.md / README.md
└─ bagheri-clinic.html          # original reference (untouched, gitignored, not deployed)
```

## DB schema summary
- `appointments`: id, name, phone, service_id, slot_date (DATE, Gregorian), slot_time (TIME), note, status (pending|confirmed|cancelled|done), active_flag (1 live / NULL cancelled), ip, created_at. `UNIQUE(slot_date, slot_time, active_flag)` blocks double booking; cancelled frees slot.
- `services`: id, title, duration_min, is_active, sort.
- `settings`: key/value (weekly hours JSON, slot length, break, max days ahead, contact, texts).
- `days_off`: date (PK), reason.
- `admins`: id, username, password_hash.
- `login_attempts`: id, ip, username, attempted_at (throttle, pruned).

## API endpoints
- `GET  api/services.php` → `{ok, services:[{id,title,duration_min}]}`
- `GET  api/slots.php?date=YYYY-MM-DD[&service_id=N]` → `{ok, date, date_fa, weekday_fa, slots:["09:00",...]}`
- `POST api/book.php` → JSON; fields name, phone, service_id, date, time, note, csrf, website (honeypot)

## Admin routes
- `/admin/login.php`, `/admin/logout.php`
- `/admin/index.php` dashboard (today / pending / this week)
- `/admin/appointments.php` filters, pagination, status actions, manual create, call/WhatsApp
- `/admin/services.php` CRUD
- `/admin/settings.php` weekly hours, slot length, break, max days, days off, contact/texts
- `/admin/password.php`

## Current phase / status
- Phase 0 research: DONE (identity NOT code-verified → placeholders + TODO-CONFIRM).
- Phase 1 structure: DONE.
- Phase 2 DB + installer: DONE (SQLite tested, MySQL DDL written but not run locally).
- Phase 3 landing + booking: DONE.
- Phase 4 APIs + Jalali picker: DONE.
- Phase 5 admin panel: DONE.
- Phase 6 SEO/hardening/deploy docs: DONE.
- Phase 7 automated E2E: DONE — `tools/e2e.ps1` 54/54 local checks after the Phase A regression additions.
- Phase A focused audit: DONE — fixed Tehran timezone consistency, service-duration slot guards, malformed JSON handling, login throttling, logout CSRF, and private-path hosting fallback.
- Phase B Jalali: DONE — shared PHP/JS converters, admin Jalali pickers/filters/holidays, Persian timestamps and time controls, Saturday-first calendar and highlighted Fridays. PHP+JS each pass 73,414 round trips; 4,824 samples match. E2E 58/58.
- Phase C launch upgrades: DONE — safe confirmation rendering, .ics download, service slot refresh/recovery, Jalali UTF-8 BOM CSV export, quick filters and creation timestamps; keyboard gallery, mobile overflow fixes and higher contrast controls. E2E 60/60, Chrome at 360/390/430/1280px, Lighthouse A11y/BP/SEO 100/100/100.
- Phase D assistant, patient OTP/account and four-step installer: implemented; existing suites verify these features without rebuilding them.
- Signed updater: file replacement, rollback of files/database, interrupted recovery and release packaging implemented. See `HOSTING-VERIFICATION.md` for release validation.
- Three.js: intentionally skipped (kept the page light; revisit only if requested).

## Implemented notes
- Booking flow: `slots_for_date()` builds slots from weekly hours minus break, days off, active bookings and a 15-minute lead; when a service is selected it also requires the full service duration to fit. `create_appointment()` re-checks inside a transaction and relies on `UNIQUE(slot_date, slot_time, active_flag)` as the final guard.
- Admin can backfill past dates (`isAdmin` bypass in `date_is_bookable`); public API cannot.
- Cancelling sets `active_flag = NULL` (frees the slot, keeps history); deleting is limited to cancelled rows.
- Settings page edits contact info, map coords, weekly hours (2 ranges/day), break, slot length, booking window, days off, council-code visibility, SEO.
- `.htaccess` handles HTTPS, `_core` denial, sensitive-extension denial, headers, compression, static caching.
- `install.php` creates tables/seeds/locks itself; README says to delete it after install.

## TODO (remaining, non-code)
- [ ] Owner confirms TODO-CONFIRM items (address/phone/hours/coords/code/claims).
- [x] Production domain `https://baghericlinic.com` in sitemap, robots, seed data and config template; installer writes private config.
- [ ] Run `schema.sql`/installer against the real MySQL host once (staging check).
- [ ] Wire `notify_new_appointment()` to the chosen SMS provider.
- [ ] Replace sample gallery images/claims with owner-confirmed assets.

## Known issues / assumptions
- Production domain: `https://baghericlinic.com/`; private local config is preserved and excluded from ZIP.
- Official medical-council lookup unreachable; council code hidden until owner confirms. Candidate Google Maps listing (Sattar Khan, Tehran) recorded but not used in UI.
- Reference images are generic/stock-like; owner supplied them; provenance recorded.
- Patient login uses SMS OTP; appointment notifications remain a hook. No payment, multi-doctor or blog.
- Application time is intentionally fixed to `Asia/Tehran`, regardless of the hosting account timezone; MySQL session timezone is set where the host permits it and timestamps are explicitly written by the application.
- Test-only Playwright/Lighthouse dependencies are installed outside the repo; application deployment has no Node dependencies. Initial local performance score 85; static caching needs Apache/LiteSpeed rather than the PHP test server.
