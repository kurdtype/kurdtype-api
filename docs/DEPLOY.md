# Deploying KurdType

This guide takes a new, empty Ubuntu 24.04 server to a live API. Follow the steps in order, because each one depends on the ones before it. Every step ends with **Check it worked**: if your output does not match, stop and fix that step before going on. The [troubleshooting table](#troubleshooting) covers the common failures.

## What you are building

```text
                          Cloudflare                  Your server
                   ┌───────────────────┐   ┌────────────────────────────────────┐
React site  ──────▶│ api.kurdtype.online│──▶│ Nginx ──▶ PHP-FPM ──▶ Laravel      │
(Cloudflare Pages) │ ws.kurdtype.online │──▶│ Nginx ──▶ Reverb (127.0.0.1:8080)  │
                   └───────────────────┘   │                                    │
                                           │ Queue workers ──▶ OTPIQ, Resend    │
                                           │ MySQL and Redis (127.0.0.1 only)   │
                                           └────────────────────────────────────┘
```

| Piece | Its job |
| --- | --- |
| Cloudflare | Sits in front of the server. It handles DNS and hides the server's address. |
| Nginx | The web server. It handles HTTPS and passes requests on. |
| PHP-FPM | Keeps PHP workers ready to answer API requests. |
| MySQL | Stores users, tests and words. |
| Redis | Holds the leaderboard, the queue and the rate limit counters. |
| Reverb | Pushes leaderboard changes to open browsers over WebSockets. |
| Supervisor | Keeps the queue workers and Reverb running, and restarts them if they crash. |
| Certbot | Gets and renews the free HTTPS certificates. |
| Cron | Runs scheduled jobs and the nightly backup. |

## How far this guide has been tested

These steps were rehearsed in a throwaway Ubuntu 24.04 Docker container, with the real packages. That covered package installation, MySQL, Nginx, PHP-FPM, Redis, Supervisor, the queue, Reverb, `deploy.sh`, `backup.sh` and a restore. The expected outputs below come from that rehearsal.

Some things cannot run in a container, so they have **never been tested**: the `ufw` firewall, logging in over real SSH, Certbot talking to Let's Encrypt, systemd starting services at boot, and everything to do with Cloudflare. Take extra care with those steps, and read their checks closely.

## PHP version

This server runs **PHP 8.5** from the `ondrej/php` package archive, not the PHP 8.3 the original plan named. All development and all tests run on 8.5, so production runs what was tested.

## Before you start

- [ ] The pull requests for Phases 2, 3 and 4 are merged into `main`. The server deploys `main`.
- [ ] You have the server's IP address and root password from Contabo. Below, `SERVER_IP` means that address.
- [ ] `kurdtype.online` uses Cloudflare for DNS, and you can log in there.
- [ ] You have your OTPIQ API key.
- [ ] You have a Resend API key with sending access, and `kurdtype.online` is verified in Resend.
- [ ] You have the secret key of the Cloudflare Turnstile widget for `kurdtype.online`.
- [ ] You can open the repository's settings on GitHub.
- [ ] You have a password manager or another safe place for secrets.

`$` lines run on your server unless the step says **on your laptop**.

---

## Part 1: Secure the server

### Step 1: Create your own user with SSH keys

Logging in as `root` is risky, because one mistake can break the whole server. You will make a normal user that can ask for admin rights with `sudo`.

**On your laptop**, create a key if you do not have one. Press Enter at each question.

```bash
ls ~/.ssh/id_ed25519.pub || ssh-keygen -t ed25519
```

Log in to the server as root and update it. If the upgrade asks about a config file, keep the current version.

```bash
ssh root@SERVER_IP
apt update && apt upgrade -y
```

Create your user. `adduser` asks you to choose a password. You will type it when you use `sudo`, so save it.

```bash
adduser alwand
usermod -aG sudo alwand
exit
```

**On your laptop**, copy your key to the new user, then log in as that user.

```bash
ssh-copy-id alwand@SERVER_IP
ssh alwand@SERVER_IP
```

**Check it worked.** The last login did not ask for the account password. If your key has its own passphrase, that prompt is fine. Then run:

```bash
sudo whoami
```

Expected output:

```text
root
```

### Step 2: Turn off password login

Bots try passwords against every server on the internet. With this change, only your SSH key can log in.

**Stay logged in during this step, and keep this window open until the check passes.** If something goes wrong, this open window is your way back in.

The file name starts with `00-` on purpose. SSH uses the first value it finds, and Ubuntu can include a `50-cloud-init.conf` file that turns passwords back on.

```bash
sudo tee /etc/ssh/sshd_config.d/00-kurdtype.conf > /dev/null <<'EOF'
PermitRootLogin no
PasswordAuthentication no
KbdInteractiveAuthentication no
EOF
sudo sshd -t && sudo systemctl restart ssh
```

**Check it worked.**

```bash
sudo sshd -T | grep -E '^(permitrootlogin|passwordauthentication|kbdinteractiveauthentication) '
```

Expected output:

```text
permitrootlogin no
passwordauthentication no
kbdinteractiveauthentication no
```

Now, **on your laptop in a new window**, try these two commands.

```bash
ssh alwand@SERVER_IP 'echo key login works'
ssh -o PubkeyAuthentication=no root@SERVER_IP
```

The first prints `key login works`. The second is refused with `Permission denied (publickey).` Only close your old window after both of these are true.

### Step 3: Turn on the firewall

The firewall blocks every port except SSH (22), HTTP (80) and HTTPS (443). Allow SSH first, because turning on a firewall without it locks you out.

```bash
sudo ufw allow 22/tcp
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw --force enable
```

**Check it worked.**

```bash
sudo ufw status
```

Expected output, with the same lines for `(v6)`:

```text
Status: active

To                         Action      From
--                         ------      ----
22/tcp                     ALLOW       Anywhere
80/tcp                     ALLOW       Anywhere
443/tcp                    ALLOW       Anywhere
```

Then **on your laptop**, in a new window, run `ssh alwand@SERVER_IP 'echo still in'`. It should print `still in`.

---

## Part 2: Install the software

### Step 4: Install the packages

Ubuntu 24.04 only ships PHP 8.3, so PHP 8.5 comes from the `ondrej/php` archive.

```bash
sudo apt install -y software-properties-common curl git unzip
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
sudo apt install -y nginx mysql-server redis-server supervisor certbot \
    php8.5-fpm php8.5-cli php8.5-gd php8.5-redis php8.5-mysql php8.5-mbstring \
    php8.5-xml php8.5-curl php8.5-zip php8.5-bcmath php8.5-intl
```

Install Composer from its official site, not with `apt`, because the `apt` package can pull in a second PHP version. This checks the download's signature before it runs.

```bash
EXPECTED=$(curl -fsSL https://composer.github.io/installer.sig)
curl -fsSL https://getcomposer.org/installer -o composer-setup.php
ACTUAL=$(sha384sum composer-setup.php | cut -d' ' -f1)
[ "$EXPECTED" = "$ACTUAL" ] && sudo php composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm -f composer-setup.php
```

**Check it worked.** The exact numbers after `8.5`, `1.24` and so on may be newer.

```bash
php -v | head -1
php -r 'echo gd_info()["WebP Support"] ? "WebP works\n" : "WebP MISSING\n";'
php -m | grep -E '^(bcmath|curl|exif|gd|intl|mbstring|pcntl|pdo_mysql|redis|xml|zip)$' | wc -l
nginx -v
mysql --version
redis-cli ping
composer --version
```

Expected output:

```text
PHP 8.5.12 (cli) ...
WebP works
11
nginx version: nginx/1.24.0 (Ubuntu)
mysql  Ver 8.0.46-0ubuntu0.24.04.4 for Linux on x86_64 ((Ubuntu))
PONG
Composer version 2.11.1 ...
```

The `11` means all the PHP extensions are there. Profile pictures need `gd` with WebP.

Now check that MySQL and Redis only listen inside the server:

```bash
sudo ss -ltn | grep -E ':(3306|6379) '
```

Every line must show `127.0.0.1` or `[::1]`, never `0.0.0.0`.

### Step 5: Create the database

Generate a password and save it in your password manager. You will use it again in Step 8.

```bash
openssl rand -hex 32
```

Open MySQL. On Ubuntu, `sudo` lets you in without a password.

```bash
sudo mysql
```

Paste this, with your password in place of `PASTE_PASSWORD_HERE`:

```sql
CREATE DATABASE kurdtype CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'kurdtype'@'localhost' IDENTIFIED BY 'PASTE_PASSWORD_HERE';
GRANT ALL PRIVILEGES ON kurdtype.* TO 'kurdtype'@'localhost';
EXIT;
```

`utf8mb4` is what stores Kurdish letters correctly.

**Check it worked.** Type the password when asked.

```bash
mysql -h 127.0.0.1 -u kurdtype -p kurdtype -e 'SELECT @@character_set_database, @@collation_database;'
```

Expected output:

```text
+--------------------------+----------------------+
| @@character_set_database | @@collation_database |
+--------------------------+----------------------+
| utf8mb4                  | utf8mb4_unicode_ci   |
+--------------------------+----------------------+
```

---

## Part 3: Install the app

### Step 6: Create the app user and download the code

The app runs as its own user, `kurdtype`, which has no admin rights. If someone ever broke into the app, they could not take over the server. Using one user for the website, queue, Reverb and cron also prevents the classic "permission denied" error on log files.

```bash
sudo adduser --disabled-password --gecos "" kurdtype
sudo mkdir -p /var/www/kurdtype-api
sudo chown kurdtype:kurdtype /var/www/kurdtype-api
```

The repository is private, so the server needs its own key to download it. Create one:

```bash
sudo -u kurdtype ssh-keygen -t ed25519 -N '' -f /home/kurdtype/.ssh/id_ed25519 -C 'kurdtype server'
sudo cat /home/kurdtype/.ssh/id_ed25519.pub
```

On GitHub, open the `kurdtype-api` repository, then **Settings**, **Deploy keys**, **Add deploy key**. Name it `Contabo server`, paste the line printed above, and leave **Allow write access** off. The server only ever reads.

Then test the key. Answer `yes` to the question about GitHub's fingerprint.

```bash
sudo -iu kurdtype ssh -T git@github.com
```

Expected output:

```text
Hi kurdtype/kurdtype-api! You've successfully authenticated, but GitHub does not provide shell access.
```

Now download the code:

```bash
sudo -iu kurdtype git clone git@github.com:kurdtype/kurdtype-api.git /var/www/kurdtype-api
```

**Check it worked.**

```bash
sudo -iu kurdtype git -C /var/www/kurdtype-api status -sb
ls /var/www/kurdtype-api/deploy
```

Expected output:

```text
## main...origin/main
backup.sh  deploy.sh  nginx-api.conf  nginx-http.conf  nginx-ws.conf  php-fpm-kurdtype.conf  supervisor-queue.conf  supervisor-reverb.conf
```

### Step 7: Work as the app user

Every command in Steps 8 to 13 runs as `kurdtype`. Switch to it now and go to the app's folder:

```bash
sudo -iu kurdtype
cd /var/www/kurdtype-api
```

**Check it worked.**

```bash
whoami && pwd
```

Expected output:

```text
kurdtype
/var/www/kurdtype-api
```

### Step 8: Create the settings file

```bash
cp .env.production.example .env
chmod 640 .env
```

Generate three random values for Reverb:

```bash
for name in ID KEY SECRET; do echo "REVERB_APP_$name=$(openssl rand -hex 16)"; done
```

Open the file with `nano .env`, and fill in these values. Every setting has a comment that says what it does.

| Setting | Value |
| --- | --- |
| `DB_PASSWORD` | The password from Step 5 |
| `OTPIQ_API_KEY` | From your OTPIQ dashboard |
| `RESEND_API_KEY` | From your Resend dashboard (sending access only) |
| `TURNSTILE_SECRET_KEY` | From Cloudflare > Turnstile > your widget |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | The three values you just generated |
| `VITE_REVERB_APP_KEY` | The same value as `REVERB_APP_KEY` |

Leave `APP_KEY` empty, because Step 10 fills it in. In nano, save with Ctrl+O and Enter, then leave with Ctrl+X.

Save the same values in your password manager. **Never commit this file or paste it into a chat.**

**Reverb has two addresses, and they are meant to be different:**

- PHP publishes straight to Reverb on `127.0.0.1:8080`, because they are on the same server. That is what `REVERB_HOST`, `REVERB_PORT` and `REVERB_SCHEME` hold.
- Browsers connect to `wss://ws.kurdtype.online` on port 443. Mohammed sets those values in Cloudflare Pages. Give him the `VITE_REVERB_*` values, never `REVERB_APP_SECRET`.

Do not change `REVERB_HOST` to the public address: Nginx blocks publishing from outside on purpose, so leaderboard updates would stop.

**Check it worked.** This lists anything still empty:

```bash
grep -E '^(DB_PASSWORD|OTPIQ_API_KEY|RESEND_API_KEY|TURNSTILE_SECRET_KEY|REVERB_APP_ID|REVERB_APP_KEY|REVERB_APP_SECRET|VITE_REVERB_APP_KEY)=$' .env
ls -l .env
```

The `grep` prints nothing. `ls` shows `-rw-r-----` and `kurdtype kurdtype`.

### Step 9: Install the PHP packages

`--no-dev` leaves out the test tools, which have no place on a live server.

```bash
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
```

**Check it worked.**

```bash
composer check-platform-reqs --no-dev 2>/dev/null | grep -vc success
ls vendor/fakerphp 2>&1 | tail -1
```

Expected output:

```text
0
ls: cannot access 'vendor/fakerphp': No such file or directory
```

The `0` means no PHP requirement failed. The second line proves that development tools were left out.

### Step 10: Generate the app key

This key encrypts queued verification codes. **Run this once only.** Running it again replaces the key, and any login code waiting in the queue could no longer be read.

```bash
php artisan key:generate --force
```

Laravel asks before changing a production setting, and `--force` answers yes.

**Check it worked.**

```bash
grep -c '^APP_KEY=base64:' .env
```

Expected output: `1`. Copy that `APP_KEY` line into your password manager.

### Step 11: Create the tables

```bash
php artisan migrate --force
```

**Check it worked.**

```bash
php artisan migrate:status | tail -4
```

Every line ends in `Ran`.

### Step 12: Link storage and add the words

`storage:link` makes uploaded profile pictures visible on the web.

```bash
php artisan storage:link
php artisan db:seed --class=WordSeeder --force
```

**Use exactly this seed command.** A plain `db:seed` also runs `DatabaseSeeder`, which creates a fake user and needs the test tools that Step 9 left out.

The seeder is safe to run again: it makes the table match `database/data/words_ckb.txt`.

**Check it worked.**

```bash
ls -l public/storage | awk '{print $9, $10, $11}'
php artisan tinker --execute 'echo App\Models\Word::count(), PHP_EOL;'
```

Expected output, with the number of lines in `words_ckb.txt`:

```text
public/storage -> /var/www/kurdtype-api/storage/app/public
52
```

### Step 13: Cache the settings

Laravel saves a fast copy of its settings and routes. After this, a change to `.env` does nothing until you run `optimize` again.

```bash
php artisan optimize
```

The cached settings file holds your secrets, so close that folder to other users on the server. This does not affect the site:

```bash
sudo chmod o-rwx /var/www/kurdtype-api/bootstrap/cache
```

**Check it worked.**

```bash
php artisan about --only=environment,cache,drivers
```

These lines must match:

```text
Environment ........ production
Debug Mode ......... OFF
URL ................ api.kurdtype.online
Config ............. CACHED
Events ............. CACHED
Routes ............. CACHED
Broadcasting ....... reverb
Cache .............. redis
Database ........... mysql
Logs ............... stack / daily
Queue .............. redis
Session ............ array
```

Then leave the `kurdtype` user and go back to your own:

```bash
exit
```

---

## Part 4: Put it on the web

### Step 14: Set up PHP-FPM

This adds a set of PHP workers for the app, running as `kurdtype`, and turns off Ubuntu's default set, which nothing uses.

```bash
sudo cp /var/www/kurdtype-api/deploy/php-fpm-kurdtype.conf /etc/php/8.5/fpm/pool.d/kurdtype.conf
sudo mv /etc/php/8.5/fpm/pool.d/www.conf /etc/php/8.5/fpm/pool.d/www.conf.disabled
sudo php-fpm8.5 -t
sudo systemctl restart php8.5-fpm
```

**Check it worked.**

```bash
sudo ls -l /run/php/kurdtype.sock
```

The line shows `www-data www-data`. `php-fpm8.5 -t` above printed `configuration file /etc/php/8.5/fpm/php-fpm.conf test is successful`.

### Step 15: Point the domains at the server

In the Cloudflare dashboard, open `kurdtype.online`, then **DNS**, **Records**. Add two records:

| Type | Name | IPv4 address | Proxy status |
| --- | --- | --- | --- |
| A | `api` | `SERVER_IP` | **DNS only** (grey cloud) |
| A | `ws` | `SERVER_IP` | **DNS only** (grey cloud) |

Keep them grey for now. Step 21 turns Cloudflare on, after everything works without it. That way, when something fails here, you know Cloudflare is not the reason.

**Check it worked.** It can take a few minutes.

```bash
dig +short api.kurdtype.online ws.kurdtype.online
```

Both lines show `SERVER_IP`. If `dig` is missing, run `sudo apt install -y bind9-dnsutils`.

### Step 16: Set up Nginx for port 80

Nginx refuses to load a site whose certificate is missing. So `nginx-http.conf` goes first: it needs no certificate, and it lets Certbot prove you own the domains. It stays installed afterwards.

```bash
sudo mkdir -p /var/www/letsencrypt
sudo rm -f /etc/nginx/sites-enabled/default
sudo cp /var/www/kurdtype-api/deploy/nginx-http.conf /etc/nginx/sites-available/kurdtype-http
sudo ln -sf /etc/nginx/sites-available/kurdtype-http /etc/nginx/sites-enabled/kurdtype-http
sudo nginx -t
sudo systemctl reload nginx
```

**Check it worked.** `nginx -t` above printed:

```text
nginx: the configuration file /etc/nginx/nginx.conf syntax is ok
nginx: configuration file /etc/nginx/nginx.conf test is successful
```

Then test the redirect:

```bash
curl -sI http://api.kurdtype.online/api/v1/ping | grep -iE '^(HTTP|location)'
```

Expected output:

```text
HTTP/1.1 301 Moved Permanently
Location: https://api.kurdtype.online/api/v1/ping
```

### Step 17: Get the HTTPS certificates

Use your real email address. Let's Encrypt writes to it if a certificate is about to expire.

```bash
for host in api ws; do
    sudo certbot certonly --webroot -w /var/www/letsencrypt -d "$host.kurdtype.online" \
        --agree-tos --no-eff-email -m you@example.com
done
```

Nginx must reload after each renewal to pick up the new certificate, so add a small script that does that:

```bash
sudo mkdir -p /etc/letsencrypt/renewal-hooks/deploy
sudo tee /etc/letsencrypt/renewal-hooks/deploy/reload-nginx.sh > /dev/null <<'EOF'
#!/bin/sh
systemctl reload nginx
EOF
sudo chmod +x /etc/letsencrypt/renewal-hooks/deploy/reload-nginx.sh
```

**Check it worked.**

```bash
sudo certbot certificates 2>/dev/null | grep -E 'Certificate Name|Expiry'
sudo certbot renew --dry-run 2>&1 | tail -4
systemctl list-timers certbot.timer --no-pager | grep -c certbot.timer
```

You see two certificates, each valid for about 89 days. The dry run ends with `Congratulations, all simulated renewals succeeded`. The last line prints `1`, which means renewal runs by itself twice a day.

### Step 18: Turn on the two sites

```bash
sudo cp /var/www/kurdtype-api/deploy/nginx-api.conf /etc/nginx/sites-available/kurdtype-api
sudo cp /var/www/kurdtype-api/deploy/nginx-ws.conf /etc/nginx/sites-available/kurdtype-ws
sudo ln -sf /etc/nginx/sites-available/kurdtype-api /etc/nginx/sites-enabled/kurdtype-api
sudo ln -sf /etc/nginx/sites-available/kurdtype-ws /etc/nginx/sites-enabled/kurdtype-ws
sudo nginx -t
sudo systemctl reload nginx
```

**Check it worked.**

```bash
curl -s https://api.kurdtype.online/api/v1/ping; echo
curl -s -o /dev/null -w '%{http_code}\n' https://api.kurdtype.online/up
```

Expected output:

```text
{"status":"ok"}
200
```

Now check that private files stay private:

```bash
for path in /dev-tools/leaderboard-live.html /.env /.git/config /composer.json /artisan; do
    printf '%s ' "$path"; curl -s -o /dev/null -w '%{http_code}\n' "https://api.kurdtype.online$path"
done
```

Expected output. Any `200` here is a serious problem, so stop and fix it.

```text
/dev-tools/leaderboard-live.html 404
/.env 403
/.git/config 403
/composer.json 404
/artisan 404
```

`dev-tools/` cannot be served because it sits outside `public/`, the only folder on the web.

---

## Part 5: Background work

### Step 19: Start the queue workers and Reverb

Supervisor needs room for many open connections, so add `minfds` under its `[supervisord]` heading. This command is safe to run again.

```bash
grep -q '^minfds' /etc/supervisor/supervisord.conf || sudo sed -i '/^\[supervisord\]/a minfds=10000' /etc/supervisor/supervisord.conf
sudo cp /var/www/kurdtype-api/deploy/supervisor-queue.conf /etc/supervisor/conf.d/kurdtype-queue.conf
sudo cp /var/www/kurdtype-api/deploy/supervisor-reverb.conf /etc/supervisor/conf.d/kurdtype-reverb.conf
sudo systemctl restart supervisor
```

**Check it worked.** Wait a few seconds first.

```bash
sudo supervisorctl status
```

All three say `RUNNING`:

```text
kurdtype-queue:kurdtype-queue_00   RUNNING   pid 1385, uptime 0:00:10
kurdtype-queue:kurdtype-queue_01   RUNNING   pid 1386, uptime 0:00:10
kurdtype-reverb                    RUNNING   pid 1387, uptime 0:00:10
```

Now test a real WebSocket through Nginx. `timeout` ends the command after 3 seconds, because a WebSocket stays open.

```bash
KEY=$(sudo grep '^REVERB_APP_KEY=' /var/www/kurdtype-api/.env | cut -d= -f2)
timeout 3 curl -si -N --http1.1 -H 'Connection: Upgrade' -H 'Upgrade: websocket' \
    -H 'Sec-WebSocket-Version: 13' -H 'Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==' \
    -H 'Origin: https://kurdtype.online' "https://ws.kurdtype.online/app/$KEY?protocol=7" \
    --output - | head -c 300 | tr -c '[:print:]\n' '.'
```

The output starts with `HTTP/1.1 101 Switching Protocols` and later shows `pusher:connection_established`.

### Step 20: Set up cron and backups

**Scheduled jobs.** Laravel's scheduler removes expired login tokens and old failed jobs, and checks that the Cloudflare address list is current. Every hour it deletes accounts left unconfirmed for a day and codes older than a week. Every night at 00:10 Baghdad time it copies yesterday's visitor counts from Redis into the database.

**The backup's database user.** Create a separate user that can only read. Generate a password with `openssl rand -hex 32`, then run `sudo mysql` and paste this with your password:

```sql
CREATE USER 'kurdtype_backup'@'localhost' IDENTIFIED BY 'PASTE_BACKUP_PASSWORD_HERE';
GRANT SELECT, SHOW VIEW, TRIGGER ON kurdtype.* TO 'kurdtype_backup'@'localhost';
EXIT;
```

**The password file.** This file keeps the password off the command line, where anyone on the server could see it. Replace `PASTE_BACKUP_PASSWORD_HERE`:

```bash
sudo -iu kurdtype bash -c 'umask 077; cat > ~/.my-backup.cnf' <<'EOF'
[client]
host=127.0.0.1
user=kurdtype_backup
password=PASTE_BACKUP_PASSWORD_HERE
EOF
```

**The backup folder.** `kurdtype` writes to it, and your user can read it. That lets you download backups without touching the app user.

```bash
sudo mkdir -p /var/backups/kurdtype
sudo chown kurdtype:alwand /var/backups/kurdtype
sudo chmod 2750 /var/backups/kurdtype
```

**The cron lines.** The first line runs Laravel's scheduler every minute. The second takes a backup at 02:15 every night.

```bash
sudo -u kurdtype crontab - <<'EOF'
* * * * * cd /var/www/kurdtype-api && php artisan schedule:run >> /dev/null 2>&1
15 2 * * * /var/www/kurdtype-api/deploy/backup.sh >> /var/backups/kurdtype/backup.log 2>&1
EOF
```

**Check it worked.** Take a backup now, then look at it:

```bash
sudo -iu kurdtype /var/www/kurdtype-api/deploy/backup.sh
sudo ls -l /var/backups/kurdtype
sudo -u kurdtype crontab -l
sudo -u kurdtype php /var/www/kurdtype-api/artisan schedule:list
```

Expected output, with today's date in the file name:

```text
2026-11-07T17:38:08Z Saved /var/backups/kurdtype/kurdtype-2026-11-07-173808.sql.gz (12K)
total 12
-rw-r----- 1 kurdtype alwand 10608 Nov  7 17:38 kurdtype-2026-11-07-173808.sql.gz
```

After that you see your two cron lines and the six scheduled commands: `cloudflare:check-ranges`, `sanctum:prune-expired`, `queue:prune-failed`, `model:prune`, `tests:prune` and `stats:snapshot`. Every hour `tests:prune` deletes tests that were abandoned. It also empties the keystroke logs of rejected tests after 7 days and of completed tests after 90 days, but the scores stay.

---

## Part 6: Turn on Cloudflare

### Step 21: Proxy through Cloudflare

Do these in this order. If you turn on the proxy before setting the SSL mode, the site can fail with a redirect loop.

1. **SSL/TLS**, **Overview**: set the mode to **Full (strict)**.

    Cloudflare then uses HTTPS to your server and checks its certificate. Do not use **Flexible**: Cloudflare would talk to port 80, port 80 redirects to HTTPS, and the browser loops forever.

2. **Network**: make sure **WebSockets** is on, because `ws.kurdtype.online` needs it.

3. **DNS**, **Records**: click the grey cloud on `api` and on `ws` so both turn orange (**Proxied**).

Cloudflare closes a WebSocket that stays silent for too long. The browser pings every 30 seconds, so a healthy connection is never silent. Cloudflare can still drop a connection when it restarts its own servers, and the website reconnects by itself when that happens.

Certificate renewal keeps working behind the proxy, because both HTTPS sites still answer Let's Encrypt.

**Check it worked.** Run these **on your laptop**.

```bash
curl -sI https://api.kurdtype.online/api/v1/ping | grep -iE '^(HTTP|server|cf-ray)'
```

Expected output, with your own ray ID:

```text
HTTP/2 200
server: cloudflare
cf-ray: 9a1b2c3d4e5f6789-FRA
```

Test the WebSocket through Cloudflare with the command from Step 19, with your real key in place of `$KEY`. The output now starts with `HTTP/1.1 101` or similar, and still shows `pusher:connection_established`.

### Step 22: Check that the real visitor IP arrives

The per-IP rate limits only work if Laravel sees the visitor's address, not Cloudflare's. On the website, use "Forgot password" with your own email or number, so a code is sent. (A request with curl cannot do this, because it has no Turnstile token.)

Then, on the server, see which address was recorded:

```bash
sudo mysql kurdtype -e 'SELECT destination, ip, created_at FROM verification_codes ORDER BY id DESC LIMIT 1;'
```

**Check it worked.** `ip` must be your own public address. To find it, run `curl -s https://api.ipify.org` on your laptop. If your network uses IPv6, you may see an IPv6 address instead. If it starts with `172.`, `162.158.`, `104.` or `2400:cb00:`, see the [troubleshooting table](#troubleshooting).

**How the real IP is protected.** Cloudflare puts the visitor's address in a header called `CF-Connecting-IP`, and recommends that header for this job. `X-Forwarded-For` can also carry whatever the visitor sent. So Nginx passes only the `CF-Connecting-IP` value to PHP, and Laravel believes it only when the connection really comes from a Cloudflare address listed in `config/trustedproxy.php`. Someone who connects straight to the server can send any header they like, and Laravel still uses their real address.

---

### Make yourself the admin

Sign up on the website with your own email or number, and confirm the code. Then, on the server:

```bash
sudo -u kurdtype php /var/www/kurdtype-api/artisan admin:grant <your email, phone or username>
```

**Check it worked.** It prints `<your username> is now an admin.`, and after you log in again the website shows the admin pages. No request to the API can make an admin, so this command is the only way. To undo it, add `--revoke`.

---

## Part 7: Final checks

### Step 23: Production safety checklist

Run the commands **on your laptop**. Do this before announcing the site, and again after any big change.

| What | How to check | Expected |
| --- | --- | --- |
| Debug is off | On the server: `sudo -u kurdtype php /var/www/kurdtype-api/artisan about --only=environment \| grep -i debug` | `OFF` |
| Errors reveal nothing | `curl -s https://api.kurdtype.online/api/v1/nope` | A short JSON `message`, with no file paths |
| Private files are hidden | The loop in Step 18 | No `200` |
| Rate limits are active | Run `curl -s -o /dev/null -w '%{http_code}\n' -H 'Content-Type: application/json' -H 'Accept: application/json' -d '{"login":"ratelimitcheck","password":"x"}' https://api.kurdtype.online/api/v1/auth/login` six times within a minute. It sends nothing to anyone | The first 5 print `422`, the 6th prints `429` |
| CORS allows the real site | `curl -sI -H 'Origin: https://kurdtype.online' https://api.kurdtype.online/api/v1/ping \| grep -i allow-origin` | `https://kurdtype.online` |
| CORS shuts out localhost | The same command with `Origin: http://localhost:5173` | Still `https://kurdtype.online`. See the note below |
| Health checks answer | `curl -s -o /dev/null -w '%{http_code}\n' https://api.kurdtype.online/up` and `/api/v1/ping` | `200` |
| Queue workers run | On the server: `sudo supervisorctl status` | All `RUNNING` |
| Nothing has failed | On the server: `sudo -u kurdtype php /var/www/kurdtype-api/artisan queue:failed` | `No failed jobs found.` |
| Sign-up works by email and by phone | Sign up on the website once with an email and once with a WhatsApp number | Both codes arrive, and each account can then log in with its password |
| The live leaderboard works | Open it in two browsers, and finish a test with a new best score | The score appears on both |

**A note on the localhost CORS check.** With one allowed site, the header always names that site, whoever asks. The browser compares it with the page's own address, sees that `https://kurdtype.online` is not `http://localhost:5173`, and blocks the response. So the protection works even though the header is still there.

---

### Step 24: Check that a reboot brings everything back

This is the one test that could not be rehearsed in a container, so do it now, before real people depend on the site:

```bash
sudo reboot
```

Wait a minute and log in again, then run:

```bash
systemctl is-active nginx php8.5-fpm mysql redis-server supervisor
sudo supervisorctl status
curl -s https://api.kurdtype.online/api/v1/ping; echo
```

**Check it worked.** The first command prints `active` five times, every line of the second says `RUNNING`, and the third prints `{"status":"ok"}`. Then repeat the WebSocket check from Step 19. If something is down, fix it now: it would stay down after any future restart.

## Everyday work

### Deploy new code

Merge your pull request into `main`, then log in to the server and run:

```bash
sudo -u kurdtype /var/www/kurdtype-api/deploy/deploy.sh
```

It stops at the first error, and it is safe to run again once you have fixed the problem. The last line is `==> Deployed` and the commit ID.

If it stops partway, the site may already be running the new code on the old database, for example after a failed migration. Don't try to go back. Read the error, merge a fix into `main`, and run the script again. If the site is broken while you work on it, put it in maintenance mode with `sudo -u kurdtype php /var/www/kurdtype-api/artisan down`, and bring it back with `artisan up`.

After a successful run, check:

```bash
curl -s https://api.kurdtype.online/api/v1/ping; echo
sudo supervisorctl status
```

If a config file in `deploy/` changed, `deploy.sh` does not install it. Copy it to its place again, as in Steps 14, 16, 18 or 19.

### Change a setting

```bash
sudo -iu kurdtype
cd /var/www/kurdtype-api
nano .env
php artisan optimize
php artisan queue:restart
php artisan reverb:restart
exit
```

### Read the logs

| What | Where |
| --- | --- |
| App errors | `/var/www/kurdtype-api/storage/logs/laravel-YYYY-MM-DD.log` |
| Queue workers | `/var/log/supervisor/kurdtype-queue.log` |
| Reverb | `/var/log/supervisor/kurdtype-reverb.log` |
| Nginx | `/var/log/nginx/error.log` |
| Backups | `/var/backups/kurdtype/backup.log` |

To follow today's log as it grows, run `sudo tail -f /var/www/kurdtype-api/storage/logs/laravel-$(date -u +%F).log`.

### Failed background jobs

```bash
cd /var/www/kurdtype-api
sudo -u kurdtype php artisan queue:failed
sudo -u kurdtype php artisan queue:retry all
```

A failed job stays for 7 days, then the scheduler removes it. A code expires after 10 minutes, so retrying an old `SendVerificationCode` job is pointless. Look at why it failed instead: `OTPIQ refused the message` usually means the API key is wrong or the credit has run out, and a Resend error usually means the API key is wrong or the domain is not verified.

### Keep the Cloudflare address list current

`config/trustedproxy.php` holds Cloudflare's published address ranges. It is a committed list, so what the API trusts only changes through a reviewed commit.

Every day, `cloudflare:check-ranges` compares that list with [cloudflare.com/ips](https://www.cloudflare.com/ips/). If they differ, it writes an error to the app log. **Nothing notifies you yet**, so include this in your monthly check:

```bash
sudo -u kurdtype php /var/www/kurdtype-api/artisan cloudflare:check-ranges
```

Expected output: `The trusted proxy list matches Cloudflare.` If it names missing or outdated ranges, update `config/trustedproxy.php`, merge it and deploy.

An out-of-date list is safe, just less precise. Visitors coming through a new Cloudflare address would share one rate limit with everyone else on that address, but nobody gains a way to fake their address.

---

## Lock the server behind Cloudflare

Until this step, anyone who knows the server's own IP address can connect to it directly and skip Cloudflare's protection. That IP can be found in old DNS records. This step lets only Cloudflare reach ports 80 and 443. SSH stays open.

Do it after the site works through Cloudflare (Part 6), because Let's Encrypt renewals then also arrive through Cloudflare.

```bash
sudo /var/www/kurdtype-api/deploy/firewall-cloudflare.sh
```

**Check it worked.**

- `sudo ufw status | grep -c Cloudflare` prints a number above 20.
- `curl -s -o /dev/null -w '%{http_code}\n' https://api.kurdtype.online/api/v1/ping` on your laptop prints `200`.
- `curl -sk --max-time 5 https://SERVER_IP/ -o /dev/null -w '%{http_code}\n'` on your laptop, with the server's real IP, prints `000` (no answer).

**To undo it,** run `sudo ufw allow 80/tcp && sudo ufw allow 443/tcp`.

**When Cloudflare adds ranges,** `cloudflare:check-ranges` warns you. Update `config/trustedproxy.php`, deploy, and run the script again.

**Consider a new server IP.** Old DNS records still show the current one. If the server ever gets attacked directly, moving to a new IP that has only ever been behind Cloudflare closes that gap.

### Optional: keep PHP from changing the code

Today the `kurdtype` user owns the code and also runs PHP. If someone ever found a way to run code through PHP, they could change the app's files for good. A separate owner closes that:

1. Create a deploy user: `sudo adduser --disabled-password deployer`, and add it to the `kurdtype` group.
2. Give it the code: `sudo chown -R deployer:kurdtype /var/www/kurdtype-api`, then give PHP back only what it writes: `sudo chown -R kurdtype:kurdtype /var/www/kurdtype-api/storage /var/www/kurdtype-api/bootstrap/cache`.
3. Run `deploy.sh` as `deployer` from then on: `sudo -u deployer /var/www/kurdtype-api/deploy/deploy.sh`.

This was not rehearsed, so check the site and a deploy straight after.

---

## Backups

### Copy backups off the server

A backup that only lives on the server disappears with the server, so copying it elsewhere is what makes it a real backup. Run this **on your laptop**, at least once a week. It only downloads, and it keeps your older copies.

```bash
mkdir -p ~/kurdtype-backups
rsync -av --exclude backup.log alwand@SERVER_IP:/var/backups/kurdtype/ ~/kurdtype-backups/
```

**Backups contain every user's email and phone number**, so keep them private and do not put them anywhere public. Delete old copies from your laptop when you no longer need them.

**Encrypt the copies on your laptop.** If your laptop is lost or stolen, an encrypted backup is useless to whoever has it. Install [age](https://github.com/FiloSottile/age) (`brew install age` on a Mac) and make a key once. Keep `~/kurdtype-backup-key.txt` in your password manager too, because without it the backups cannot be opened:

```bash
age-keygen -o ~/kurdtype-backup-key.txt
```

Then, after each `rsync`, encrypt the new files and delete the plain ones:

```bash
RECIPIENT=$(grep -o 'age1[0-9a-z]*' ~/kurdtype-backup-key.txt)
for f in ~/kurdtype-backups/*.sql.gz; do age -r "$RECIPIENT" -o "$f.age" "$f" && rm "$f"; done
```

Because `rsync` would download the plain files again, add `--ignore-existing` the next time, or keep the plain copies in a separate folder you empty after encrypting. To open one: `age -d -i ~/kurdtype-backup-key.txt FILE.sql.gz.age > FILE.sql.gz`.

The database backup does not include these, so handle them separately:

- **Profile pictures.** Run `rsync -av alwand@SERVER_IP:/var/www/kurdtype-api/storage/app/public/ ~/kurdtype-backups/storage/` on your laptop.
- **`.env`.** Keep the secrets in your password manager.
- **The leaderboard.** You do not need to back this up, because `leaderboard:rebuild` recreates it from MySQL.

### Check that a backup restores

Try this once now and then. It uses a scratch database, so the live site is not touched.

```bash
FILE=$(sudo ls -t /var/backups/kurdtype/*.sql.gz | head -1)
sudo mysql -e 'CREATE DATABASE kurdtype_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'
sudo gunzip -c "$FILE" | sudo mysql kurdtype_restore_test
sudo mysql --default-character-set=utf8mb4 kurdtype_restore_test -e 'SELECT COUNT(*) AS users FROM users; SELECT word FROM words LIMIT 3;'
sudo mysql -e 'DROP DATABASE kurdtype_restore_test;'
```

Expected output: your number of users, followed by three Kurdish words that display correctly.

### Restore a backup for real

**This replaces the live database with the backup, and everything since that backup is lost.** Stop if you are not sure. Take a fresh backup first if the database still works.

```bash
sudo ls -lt /var/backups/kurdtype
FILE=/var/backups/kurdtype/THE-BACKUP-YOU-CHOSE.sql.gz

sudo -u kurdtype php /var/www/kurdtype-api/artisan down
sudo gunzip -c "$FILE" | sudo mysql kurdtype
sudo -u kurdtype php /var/www/kurdtype-api/artisan leaderboard:rebuild
sudo -u kurdtype php /var/www/kurdtype-api/artisan up
```

`down` makes the API answer `503` while you work. `leaderboard:rebuild` makes Redis match the restored scores.

**Check it worked.**

```bash
curl -s https://api.kurdtype.online/api/v1/ping; echo
sudo mysql kurdtype -e 'SELECT COUNT(*) FROM users;'
```

The first prints `{"status":"ok"}`, and the second shows the number of users you expect.

To restore a backup from your laptop, first copy it to your home folder on the server with `scp`, then use that path in `FILE`.

---

## Troubleshooting

| What you see | Likely cause | What to do |
| --- | --- | --- |
| `nginx -t` says it cannot load a certificate | The site was turned on before Step 17 | Remove that site's link from `/etc/nginx/sites-enabled/`, and finish Step 17 first |
| Certbot fails with an authorization or timeout error | DNS is not ready, or port 80 is blocked | Recheck Steps 3, 15 and 16 |
| Browser says "too many redirects" | Cloudflare SSL mode is on Flexible | Set it to **Full (strict)** |
| Cloudflare error 526 | The certificate on the server is invalid or expired | Run `sudo certbot certificates`, and renew if needed |
| Cloudflare error 521 or 522 | Nginx is down, or the firewall blocks 443 | Run `sudo systemctl status nginx` and `sudo ufw status` |
| Cloudflare error 502, or an Nginx 502 | PHP-FPM is down | Run `sudo systemctl status php8.5-fpm`, and check the socket from Step 14 |
| API answers `500` | Check the app log | Usually a wrong `.env` value. After fixing it, run `php artisan optimize` |
| `Permission denied` in `storage/logs` | A command ran as root and created a file there | Run `sudo chown -R kurdtype:kurdtype /var/www/kurdtype-api/storage /var/www/kurdtype-api/bootstrap/cache` |
| A `.env` change has no effect | Laravel is using its cached settings | Run the commands under [Change a setting](#change-a-setting) |
| `artisan optimize` says `resources/views` does not exist | The code is older than the fix for this | Deploy the newest `main` |
| `db:seed` fails with a Faker error | You ran a plain `db:seed` | Use `db:seed --class=WordSeeder --force` |
| Codes never arrive | Queue workers are down, or OTPIQ or Resend refused them | Run `sudo supervisorctl status`, then `php artisan queue:failed` |
| The leaderboard does not update live | Reverb is down, or the addresses are mixed up | Run `sudo supervisorctl status`, and check that `REVERB_HOST=127.0.0.1` in `.env` |
| WebSocket gets `Origin not allowed` | The site's host is not in `REVERB_ALLOWED_ORIGINS` | Add the host name, without `https://`, then see [Change a setting](#change-a-setting) |
| The recorded IP belongs to Cloudflare | Cloudflare has a new address range | Run `cloudflare:check-ranges`, and update `config/trustedproxy.php` |
| `git pull` says `Not possible to fast-forward` | Someone changed files on the server | Run `git status` as `kurdtype`. Move the changes into a pull request, then undo them on the server |
| A backup fails with `Access denied` | The password in `~/.my-backup.cnf` is wrong | Fix the file, and check Step 20 |
| You are locked out of SSH | A mistake in Step 2 or 3 | Use the VNC console in the Contabo control panel, and undo the change |

Reverb's default event loop can hold about 1,000 connections at once, so `REVERB_APP_MAX_CONNECTIONS` is set to 900. If you ever need more, read "Running Reverb in Production" in the [Laravel docs](https://laravel.com/docs/reverb).
