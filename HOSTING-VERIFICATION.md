# Bagheri Clinic 1.1.0 — production verification

Production URL: **https://baghericlinic.com**. Target: Iranian Linux shared hosting (cPanel/DirectAdmin, Apache or LiteSpeed), PHP 8.1+, dedicated MySQL/MariaDB database.

## Application and browser checks

Command: `powershell -NoProfile -ExecutionPolicy Bypass -File tools/run-tests.ps1 -Chat -Browser`

Verified on Windows with PHP 8.5.12 and Chrome:

| Suite | Result |
| --- | --- |
| Rate limiter, storage failures and concurrent requests | 60 passed |
| Installer authorization, sessions and OTP outage security | 52 passed |
| Signed updater, replacement, rollback and interrupted recovery | 42 passed |
| API/admin end-to-end checks | 62 passed |
| Booking concurrency and service-duration checks | 15 passed |
| Assistant with local provider | 30 passed |
| Patient/OTP APIs with local SMS provider | 46 passed |
| Patient browser journeys | 57 passed |
| Four-step installer browser journey | 11 passed |
| Admin updater upload, rollback and successful upgrade | 16 passed |
| Layout checks at 360/390/430/1280 pixels | Passed |
| PHP and JavaScript Jalali round trips | 73,414 each; 4,824 parity samples passed |
| PHP lint / JavaScript syntax | 50 / 14 files passed |

All tests use separate fixtures; they do not edit the existing private config or local clinic database. Screenshots and fixture logs are under ignored `storage/test-*`, `storage/installer-*` and `storage/updater-browser-*` directories.

## Hosting requirements

- Extract the release **one directory above `public_html`**. Keep `config.php`, `lib`, `content`, `storage`, the manifest and documentation outside the web root.
- PHP extensions: PDO/MySQL, mbstring, OpenSSL, cURL, ZIP and JSON. The application needs no Composer, Node, shell commands, cron or background worker.
- The PHP account must read private siblings of `public_html` under `open_basedir`, write `storage`, and own/write the application files and their parent directories for automatic updates. Do not use `0777`.
- ZIP file modes: public files and `.htaccess` `0644`; private files `0640`; public key `0644`. Existing file modes are preserved by updates and rollback. Public directories need `0755`; private directories may be `0750` or `0700` for an account-owned PHP process.
- Use a dedicated InnoDB database with table-level SELECT/INSERT/UPDATE/DELETE/CREATE/DROP/ALTER/INDEX/REFERENCES permissions. No server-wide permissions or CREATE DATABASE are needed by the web installer/updater. Views, triggers and generated columns require manual database backup/update.
- Enable HTTPS and `.htaccess` overrides for rewrite, access control, headers, caching and compression. If `Options -Indexes` is forbidden by the provider, disable just that directive and turn off directory listing in the hosting panel.
- Configure `upload_max_filesize=64M`, `post_max_size=68M` (or larger), at least `memory_limit=128M`, and allow up to 120 seconds for update requests. A hard provider timeout can interrupt an update; reopen the admin updater with the same authenticated session to recover from the private journal.
- PHP's `upload_tmp_dir` must be writable and included in `open_basedir`. A private `storage/tmp` directory can be configured in the hosting PHP settings when the system temporary directory is restricted.
- Provision `BAGHERI_INSTALL_TOKEN` privately or use `install_token` in private config. Complete `/install.php`, remove the installer and clear the token. The installer writes `base_url`; production defaults already use baghericlinic.com.
- Backups and signing keys are not public files. Release signing uses the existing key under ignored `_build/signing`; the private key is excluded from the ZIP. Keep an offline copy for future releases.

## Linux integration

Command: `sudo bash tools/test-linux.sh`

Verified on Ubuntu 26.04 (WSL2, native Linux filesystem), PHP 8.5.4, Apache 2.4.66 and MariaDB 11.8.6 as the unprivileged `www-data` account:

| Suite | Result |
| --- | --- |
| Rate limiter / security | 60 / 52 passed |
| Updater on SQLite / MariaDB | 42 / 42 passed |
| Apache shared-host installation and update | 22 passed |
| Booking on MariaDB, including concurrent overlap attempts | 15 passed |
| PHP Jalali dates | 73,414 passed |

The web checks enforce `open_basedir`, disable process-execution functions, use a database user limited to its two temporary databases, and set memory to 128 MB. They verify HTTPS redirection, private-core denial, security headers, first installation, installer self-deletion, signed upload, failed MySQL DDL rollback, subsequent successful update, patient/config preservation, and continued PHP/CSS/font access. Test databases/users and the isolated Apache process are removed afterward. Linux artifacts: `/var/lib/bagheri-clinic-tests/20261212-173101-12378`.

## Release ZIP validation

Build and verify with `powershell -NoProfile -ExecutionPolicy Bypass -File tools/package.ps1 -Output _build/bagheri-clinic-1.1.0-production.zip`. The builder checks PHP syntax and the finished signature/checksums. `php tools/verify-release.php PATH.zip` additionally checks source parity, Linux permissions, excluded private files and production-domain defaults. The adjacent `.sha256` file verifies transfer integrity.

The final package can be tested after Linux extraction using `sudo env BAGHERI_RELEASE_ZIP=/absolute/path/release.zip bash tools/test-linux.sh`. In this mode the runner verifies the exact ZIP, extracts its declared permissions, and installs/updates that copy through Apache/MariaDB, then tests booking concurrency. No signing key or local config/database is required in the deployment ZIP. Extract one level above `public_html`.

## Scope of verification

This report does not claim access to the actual baghericlinic.com hosting account, its certificate or SMS delivery; those depend on the provider configuration and credentials. Runtime checks used PHP 8.5 on Windows and Linux; PHP 8.1 is the code's minimum requirement and was not separately executed. Apache was tested; LiteSpeed's configuration must be checked on the provider account.
