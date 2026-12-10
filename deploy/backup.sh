#!/usr/bin/env bash
#
# Nightly encrypted backup of the database and uploaded evidence files.
# Installed as /usr/local/sbin/elnpt-backup (owned by root). Run from root's crontab, e.g.:
#
#   15 2 * * * /usr/local/sbin/elnpt-backup >> /var/log/elnpt-backup.log 2>&1
#
# Backups are encrypted with age to BACKUP_AGE_RECIPIENT (a public key, in /opt/elnpt/.env).
# The matching PRIVATE key is NOT on this server: keep it offline (password manager, USB).
# So someone who gets into the server, or into wherever the backups are copied, cannot
# read staff data from them.
#
# Restore (on a machine that has the private key):
#   age -d -i key.txt db-YYYYmmdd-HHMM.sql.gz.age | gunzip | \
#     docker compose exec -T db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"'
#   age -d -i key.txt storage-YYYYmmdd-HHMM.tar.gz.age | \
#     docker run --rm -i -v elnpt_app_storage:/data alpine tar -C /data -xz

set -euo pipefail
umask 077

cd /opt/elnpt
# Read only the two values we need from .env (no `source`: the file is data, not a script).
DB_DATABASE="$(sed -n 's/^DB_DATABASE=//p' .env)"
RECIPIENT="$(sed -n 's/^BACKUP_AGE_RECIPIENT=//p' .env)"

if [[ -z "${RECIPIENT}" || "${RECIPIENT}" == "age1..." ]]; then
    echo "BACKUP_AGE_RECIPIENT is not set in /opt/elnpt/.env; refusing to write unencrypted backups." >&2
    exit 1
fi

dir=/var/backups/elnpt
mkdir -p "${dir}"
stamp="$(date +%Y%m%d-%H%M)"

# Database: consistent snapshot without locking tables. The root password stays inside the
# container (MARIADB_ROOT_PASSWORD), never on a command line.
docker compose exec -T db sh -c \
    'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb-dump -uroot --single-transaction --routines --triggers "$MARIADB_DATABASE"' \
    | gzip -9 | age -r "${RECIPIENT}" > "${dir}/db-${stamp}.sql.gz.age"

# Evidence files and other uploads.
docker run --rm -v elnpt_app_storage:/data:ro alpine:3 tar -C /data -cz . \
    | age -r "${RECIPIENT}" > "${dir}/storage-${stamp}.tar.gz.age"

# Keep 14 days here. Copy them off the server too (see docs/deployment.md, "Backups").
find "${dir}" -name '*.age' -mtime +14 -delete

echo "$(date -Is) backup ok: db-${stamp}, storage-${stamp} (database ${DB_DATABASE})"
