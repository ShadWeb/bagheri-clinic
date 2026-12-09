# Changelog

## 2026-12-09
- Fixed booking slot generation to reserve the full selected service duration, including break and booked-interval overlap checks.
- Forced application and explicit database timestamp handling to `Asia/Tehran`.
- Added Jalali weekday fields to slot and booking API responses.
- Rejected malformed or non-UTF-8 JSON request bodies with a JSON 400 response.
- Removed duplicate failed-login throttle consumption and made logout POST+CSRF-only.
- Added a hosting fallback to deny direct access to private application directories.
- Moved the single PHP Jalali converter to `lib/jalali.php` and added the shared browser converter `assets/js/jalali.js`.
- Added regression checks for service duration, Jalali weekday API fields, and malformed JSON.
- Replaced admin Gregorian filters/manual booking/day-off inputs with Jalali pickers; added Persian creation timestamps and Saturday-first, Friday-highlighted calendars.
- Verified all 73,414 days of Jalali 1300–1500 in PHP and JS with 4,824 parity samples and known Esfand leap edges.
- Fixed MySQL TIME values containing seconds, a shared-host MySQL empty-day booking race, and cleared settings incorrectly reverting to seed values.
- Added Jalali booking confirmation, calendar (.ics) download, contact actions, service-aware slot refresh and stale-request protection.
- Added admin quick filters and filtered UTF-8 BOM CSV exports with Jalali dates, Persian timestamps and spreadsheet formula escaping.
- Improved mobile layout, button contrast, keyboard navigation and lightbox focus; verified 360–430px layouts and Lighthouse A11y/BP/SEO 100/100/100.
- Fixed overlapping reactivation of cancelled bookings, nested booking-field validation, private-core denial and safe public error handling.
