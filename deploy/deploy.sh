#!/usr/bin/env bash
#
# Puts the newest code from GitHub live. Run it on the server as the app user:
#
#     sudo -u kurdtype /var/www/kurdtype-api/deploy/deploy.sh
#
# It stops at the first error, and it is safe to run again after fixing one:
# every step does nothing if there is nothing to do.

# -e stops at the first failing command, -u treats a typo in a variable name as
# an error, and pipefail catches a failure in the middle of a pipe.
set -euo pipefail

APP_DIR="/var/www/kurdtype-api"
BRANCH="main"

# This runs as one function because the next step can replace this very file.
# Bash reads a script as it goes, but it reads a function whole before starting.
main() {
    if [[ "$(id -u)" -eq 0 ]]; then
        echo "Do not run this as root: it would leave files the app cannot write." >&2
        echo "Use: sudo -u kurdtype $APP_DIR/deploy/deploy.sh" >&2
        exit 1
    fi

    cd "$APP_DIR"

    if [[ ! -f .env ]]; then
        echo "There is no .env file in $APP_DIR. See docs/DEPLOY.md." >&2
        exit 1
    fi

    echo "==> Getting the newest code"
    # --ff-only refuses to continue if the server has local changes in the way.
    git pull --ff-only origin "$BRANCH"

    echo "==> Installing PHP packages"
    composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

    echo "==> Updating the database"
    php artisan migrate --force

    echo "==> Caching config, routes and events"
    php artisan optimize

    echo "==> Restarting the background workers and Reverb"
    # Both finish what they are doing and exit. Supervisor starts them again.
    php artisan queue:restart
    php artisan reverb:restart

    echo "==> Deployed $(git rev-parse --short HEAD)"
}

main "$@"
exit 0
