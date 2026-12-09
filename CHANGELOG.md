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
