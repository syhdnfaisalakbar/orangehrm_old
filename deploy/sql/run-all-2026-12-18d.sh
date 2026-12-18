#!/usr/bin/env bash
#
# Jalankan SQL rilis release-2026-12-18d (role baru Admin PMS).
#
# Pakai di server prod (setelah backup DB, SEBELUM checkout kode baru):
#   cd /var/www/orangehrm && mkdir -p /tmp/sql && git archive release-2026-12-18d deploy/sql \
#     | tar -x -C /tmp/sql --strip-components=2 && cd /tmp/sql
#   ./run-all-2026-12-18d.sh
#
# Override koneksi bila perlu:
#   DB_HOST=127.0.0.1 DB_USER=orangehrm DB_NAME=orangehrm_backup ./run-all-2026-12-18d.sh
#
# Semua file idempotent (sudah diuji 2x di DB lokal), password ditanyakan sekali.

set -euo pipefail

cd "$(dirname "$0")"

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_USER="${DB_USER:-orangehrm}"
DB_NAME="${DB_NAME:-}"

if [ -z "$DB_NAME" ]; then
  PHP_BIN="${PHP_BIN:-}"
  if [ -z "$PHP_BIN" ]; then
    for c in php php8.2 php8.1 php8.0; do
      command -v "$c" >/dev/null 2>&1 && { PHP_BIN="$c"; break; }
    done
  fi
  if [ -n "$PHP_BIN" ] && [ -f ../../lib/confs/Conf.php ]; then
    DB_NAME="$("$PHP_BIN" -r 'require "../../lib/confs/Conf.php"; echo (new Conf())->getDbName();' 2>/dev/null || true)"
  fi
  DB_NAME="${DB_NAME:-orangehrm}"
fi

FILES=(
  # role Admin PMS + izin screen/menu + home/module default page
  kpi-role-admin-pms.sql
)

read -rsp "Password MySQL user ${DB_USER}: " MYSQL_PWD
echo
export MYSQL_PWD

for f in "${FILES[@]}"; do
  echo "==> ${f}"
  mysql -h "$DB_HOST" -u "$DB_USER" "$DB_NAME" < "$f"
done

unset MYSQL_PWD
echo "==> Selesai. Verifikasi:"
echo "SELECT id, name FROM ohrm_user_role WHERE name='Admin PMS';"
