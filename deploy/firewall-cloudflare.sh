#!/usr/bin/env bash
#
# Lets only Cloudflare reach ports 80 and 443, so nobody can skip Cloudflare's
# protection by connecting to the server's own address. SSH (22) stays open.
#
# Run it as root after every change to Cloudflare's address list (the
# cloudflare:check-ranges command warns about those):
#
#     sudo /var/www/kurdtype-api/deploy/firewall-cloudflare.sh
#
# It reads the same list the app trusts, from config/trustedproxy.php, so the
# two never disagree. docs/DEPLOY.md explains how to check it and undo it.

set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/kurdtype-api}"

if [[ $EUID -ne 0 ]]; then
    echo "Run this as root (sudo)." >&2
    exit 1
fi

ranges=$(sudo -u kurdtype php -r '
    $config = require $argv[1];
    echo implode("\n", $config["proxies"]);
' "$APP_DIR/config/trustedproxy.php")

count=$(grep -c . <<< "$ranges" || true)

if [[ "$count" -lt 10 ]]; then
    echo "Read only $count Cloudflare ranges, which looks wrong. Nothing was changed." >&2
    exit 1
fi

# SSH first, so this can never lock you out.
ufw allow 22/tcp >/dev/null

while IFS= read -r range; do
    ufw allow proto tcp from "$range" to any port 80,443 comment 'Cloudflare' >/dev/null
done <<< "$ranges"

# Remove the old rules that let anyone in. Deleting a rule that is not there
# is harmless.
ufw delete allow 80/tcp >/dev/null 2>&1 || true
ufw delete allow 443/tcp >/dev/null 2>&1 || true

ufw --force enable >/dev/null

echo "Ports 80 and 443 now accept only Cloudflare's $count ranges. SSH stays open."
