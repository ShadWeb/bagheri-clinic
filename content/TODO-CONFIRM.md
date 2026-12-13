# TODO — confirm with the doctor before publishing

Identity could not be verified against **کد نظام پزشکی ۵۸۸۴۳** because the official
Medical Council lookup (`membersearch.irimc.org`) was unreachable. Everything below is
therefore **not displayed** on the site (or shown as an explicit placeholder).

## 1. Identity & credentials
- [ ] Confirm full name: **دکتر رضا باقری**
- [ ] Confirm medical council code: **۵۸۸۴۳** (currently hidden; set `show_council_code=1` in admin settings after confirming)
- [ ] Confirm specialty/exact field (general dentist vs. specialist)
- [ ] Confirm education, memberships, fellowships (none are currently claimed)
- [ ] Confirm years of experience (the reference design's «+۱۰ سال» was removed)
- [ ] Confirm implant brands used (the reference marquee list is decorative, not a claim)

## 2. Contact & location (placeholders on site)
- [ ] Exact clinic name
- [ ] Full address (candidate: تهران، خیابان ستارخان — from a Google Maps listing that could not be identity-verified)
- [ ] Landline phone(s)
- [ ] Mobile / WhatsApp number
- [ ] Instagram handle
- [ ] Exact coordinates (candidate: 35.7218454, 51.3426007 — unverified)
- [ ] Working hours (candidate: شنبه تا چهارشنبه ۱۲–۲۰، پنجشنبه/جمعه تعطیل — unverified)
- [ ] Parking / metro / accessibility notes

## 3. Claims to confirm or keep removed
- [ ] «۱۰٬۰۰۰+ بیمار» and «۹۹٪ رضایت» — removed
- [ ] «۲۴/۷ پاسخگویی» — removed
- [ ] Testimonials — section removed until real, consented patient reviews are provided
- [ ] Insurance contracts (Bank Mellat / Tejarat / Iran / Tose'e / Saderat logos) — section removed until confirmed
- [ ] «گارانتی درمان» and «پرداخت اقساطی» — kept as generic service notes; confirm policy
- [ ] Gallery/before-after images — currently the owner-provided reference images; confirm they are the clinic's own and that patients consented
- [ ] Prices — not shown anywhere

## 4. Technical
- [x] Production domain `https://baghericlinic.com` configured in deployment defaults, sitemap and robots; the installer writes the private `base_url`.
- [ ] After `install.php` succeeds: delete `public_html/install.php` from the server (the lock file alone is not a substitute)
- [ ] Enter the real landline/mobile in admin «تنظیمات» (display text **and** the digits used for `tel:` links); until then the site shows ۰۲۱-XXXXXXXX
- [ ] Enter real coordinates in admin «تنظیمات» to enable the click-to-load map
- [ ] SMS notifications (hook `notify_new_appointment()` is ready, logs only)
- [ ] Email/Telegram notification for new bookings (optional)
- [ ] Verify the installer's MySQL schema against the actual host once (local tests used SQLite)
