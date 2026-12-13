#!/usr/bin/env bash
# Isolated Linux integration checks. Requires PHP, Apache and MariaDB packages.
set -euo pipefail
if [[ $(id -u) != 0 ]]; then echo 'Run as root to provision the isolated Apache/MariaDB test environment.' >&2; exit 1; fi
source_root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
run_base=${BAGHERI_LINUX_TEST_BASE:-/var/lib/bagheri-clinic-tests}
run="$run_base/$(date +%Y%m%d-%H%M%S)-$RANDOM"
mkdir -p "$run/project/storage" "$run/site/storage/tmp" "$run/runtime"
for folder in public_html lib content tools; do cp -R "$source_root/$folder" "$run/project/"; done
for file in version.json config.sample.php schema.sql README.md CHANGELOG.md PROJECT_MAP.md; do cp "$source_root/$file" "$run/project/"; done
if [[ -n ${BAGHERI_RELEASE_ZIP:-} ]]; then
    php "$source_root/tools/verify-release.php" "$BAGHERI_RELEASE_ZIP"
    python3 - "$BAGHERI_RELEASE_ZIP" "$run/site" <<'PY'
import pathlib, sys, zipfile
destination = pathlib.Path(sys.argv[2])
with zipfile.ZipFile(sys.argv[1]) as archive:
    archive.extractall(destination)
    for entry in archive.infolist():
        (destination / entry.filename).chmod((entry.external_attr >> 16) & 0o777)
print('PASS: production ZIP extracted on Linux with declared file modes.')
PY
else
    for folder in public_html lib content; do cp -R "$source_root/$folder" "$run/site/"; done
    cp "$source_root/version.json" "$run/site/"
fi
find "$run" -type d -exec chmod 0755 {} +
find "$run/project" -type f -exec chmod 0640 {} +
find "$run/project/public_html" -type f -exec chmod 0644 {} +
if [[ -z ${BAGHERI_RELEASE_ZIP:-} ]]; then
    find "$run/site" -type f -exec chmod 0640 {} +
    find "$run/site/public_html" -type f -exec chmod 0644 {} +
fi
export BAGHERI_LINUX_TEST_ROOT="$run"
apache_started=0
fixture_created=0
cleanup() {
    if [[ $apache_started == 1 ]]; then apache2 -f "$run/apache.conf" -k stop; fi
    if [[ $fixture_created == 1 ]]; then php "$run/project/tools/hosting-fixture.php" cleanup; fi
    printf 'Linux artifacts: %s\n' "$run"
}
trap cleanup EXIT
service mariadb start
php "$run/project/tools/hosting-fixture.php"
fixture_created=1
token=$(php -r '$fixture = require $argv[1]; echo $fixture["token"];' "$run/hosting.php")
cat > "$run/apache.conf" <<CONF
ServerRoot /etc/apache2
ServerName localhost
PidFile "$run/apache.pid"
DefaultRuntimeDir "$run/runtime"
Listen 127.0.0.1:18080
User www-data
Group www-data
IncludeOptional /etc/apache2/mods-enabled/*.load
IncludeOptional /etc/apache2/mods-enabled/*.conf
ErrorLog "$run/apache-error.log"
LogLevel warn
DocumentRoot "$run/site/public_html"
<Directory "$run/site/public_html">
    AllowOverride All
    Require all granted
    SetEnv BAGHERI_INSTALL_TOKEN "$token"
    php_admin_value open_basedir "$run/site:/var/lib/php/sessions:/etc/ssl/certs"
    php_admin_value disable_functions "exec,passthru,shell_exec,system,proc_open,popen,pcntl_exec"
    php_admin_value memory_limit 128M
    php_admin_value upload_max_filesize 64M
    php_admin_value post_max_size 68M
    php_admin_value upload_tmp_dir "$run/site/storage/tmp"
    php_admin_value sys_temp_dir "$run/site/storage/tmp"
    php_admin_flag display_errors Off
</Directory>
CONF
chmod 0600 "$run/apache.conf"
chown -R www-data:www-data "$run/project" "$run/site" "$run/hosting.php" "$run/mysql-updater.php"
a2enmod rewrite headers expires >/dev/null
apache2 -f "$run/apache.conf" -t
apache2 -f "$run/apache.conf" -k start
apache_started=1
if [[ -z ${BAGHERI_RELEASE_ZIP:-} ]]; then
    runuser -u www-data -- php "$run/project/tools/test_rate_limit.php"
    runuser -u www-data -- php "$run/project/tools/test_phase1.php"
    runuser -u www-data -- php "$run/project/tools/test_updates.php"
    runuser -u www-data -- env BAGHERI_MYSQL_TEST_CONFIG="$run/mysql-updater.php" php "$run/project/tools/test_updates.php"
fi
runuser -u www-data -- env BAGHERI_HOSTING_FIXTURE="$run/hosting.php" php "$run/project/tools/test_hosting.php"
install -d -o www-data -g www-data -m 0750 "$run/site/tools"
install -o www-data -g www-data -m 0640 "$run/project/tools/test_booking.php" "$run/site/tools/test_booking.php"
runuser -u www-data -- env BAGHERI_TEST_CONFIG="$run/site/config.php" php "$run/site/tools/test_booking.php"
runuser -u www-data -- php "$run/project/tools/test_jalali.php"
echo 'PASS: Linux filesystem, SQLite and MariaDB updater recovery, and Apache shared-host configuration.'
