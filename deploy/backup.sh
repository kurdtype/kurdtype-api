#!/usr/bin/env bash
#
# Saves a compressed copy of the database and keeps the last 7 days.
# Cron runs it every night, as the app user:
#
#     15 2 * * * /var/www/kurdtype-api/deploy/backup.sh >> /var/backups/kurdtype/backup.log 2>&1
#
# The password is read from a private file, never from the command line, where
# anyone on the server could see it in the list of running programs.
# docs/DEPLOY.md shows how to create that file, copy backups off the server and
# restore one.

set -euo pipefail

DATABASE="${BACKUP_DATABASE:-kurdtype}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/kurdtype}"
CREDENTIALS_FILE="${BACKUP_CREDENTIALS_FILE:-$HOME/.my-backup.cnf}"
DAYS_TO_KEEP=7

# Set below. It is not local to main because the cleanup at exit needs it after
# main has finished.
partial=""

# A failed run must never leave a half-written file behind.
remove_partial_file() {
    if [[ -n "$partial" ]]; then
        rm -f -- "$partial"
    fi
}
trap remove_partial_file EXIT

main() {
    if [[ ! -r "$CREDENTIALS_FILE" ]]; then
        echo "$(date -u +%FT%TZ) Cannot read $CREDENTIALS_FILE. See docs/DEPLOY.md." >&2
        exit 1
    fi

    # New files can be read by the owner and the owner's group, nobody else.
    # Backups hold every phone number on the site.
    umask 027

    local target
    target="$BACKUP_DIR/$DATABASE-$(date -u +%Y-%m-%d-%H%M%S).sql.gz"
    partial="$target.partial"

    # --single-transaction takes a consistent copy without locking the site.
    # utf8mb4 keeps the Kurdish text intact.
    # --no-tablespaces lets a user without admin rights take the backup.
    mysqldump \
        --defaults-extra-file="$CREDENTIALS_FILE" \
        --single-transaction \
        --quick \
        --no-tablespaces \
        --default-character-set=utf8mb4 \
        "$DATABASE" | gzip -9 > "$partial"

    # Only a backup that passes this replaces anything, and old backups are
    # deleted only after it. A broken night cannot cost us the good copies.
    gzip -t "$partial"
    if ! gzip -dc "$partial" | tail -n 1 | grep -q '^-- Dump completed'; then
        echo "$(date -u +%FT%TZ) The dump did not finish, so nothing was changed." >&2
        exit 1
    fi

    mv "$partial" "$target"

    find "$BACKUP_DIR" -maxdepth 1 -type f -name "$DATABASE-*.sql.gz" -mtime "+$((DAYS_TO_KEEP - 1))" -delete

    echo "$(date -u +%FT%TZ) Saved $target ($(du -h "$target" | cut -f1))"
}

main "$@"
