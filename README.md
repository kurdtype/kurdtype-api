# KurdType API

The backend for [KurdType](https://kurdtype.online), a typing test for Sorani Kurdish.

This is a Laravel app that answers in JSON only. People sign up with an email or an Iraqi WhatsApp number, a username and a password, and confirm the address once with a 6-digit code. It gives out typing tests, recalculates every score on the server, and keeps a live leaderboard. The React website is a separate project.

`docs/openapi.yaml` is the contract between this API and the website. Agree a change first, then update that file, then change the code.

| Part | What it does |
| --- | --- |
| Laravel 13 on PHP 8.5 | The API, at `/api/v1` |
| MySQL | Users, tests and words |
| Redis | The leaderboard, the queue and the cache |
| Laravel Reverb | Pushes leaderboard changes to open browsers over WebSockets |
| OTPIQ | Sends codes on WhatsApp |
| Resend | Sends codes by email |
| Cloudflare Turnstile | Checks for bots on sign-up and login |

## Run it locally

You need Docker. Everything runs inside containers through [Sail](https://laravel.com/docs/sail), so you do not need PHP on your machine.

1. Install the PHP packages and create your settings file.

    ```bash
    docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html \
        laravelsail/php84-composer:latest composer install --ignore-platform-reqs
    cp .env.example .env
    ```

2. Open `.env` and give `REVERB_APP_ID`, `REVERB_APP_KEY` and `REVERB_APP_SECRET` any random values. Without them the live leaderboard cannot connect.

3. Start the containers. This starts the app, MySQL, Redis and the Reverb server. The first run takes a few minutes.

    ```bash
    vendor/bin/sail up -d
    ```

4. Set up the app. `storage:link` makes uploaded profile pictures visible on the web.

    ```bash
    vendor/bin/sail artisan key:generate
    vendor/bin/sail artisan migrate
    vendor/bin/sail artisan db:seed --class=WordSeeder
    vendor/bin/sail artisan storage:link
    ```

5. Start a queue worker in its own terminal, and leave it running. Login codes and leaderboard updates are sent from here, so without it they sit waiting.

    ```bash
    vendor/bin/sail artisan queue:work
    ```

6. Check that it works.

    ```bash
    curl http://localhost/api/v1/ping
    ```

    You should see `{"status":"ok"}`.

Locally, codes are not sent to WhatsApp or by email. They are written to `storage/logs/laravel.log`, so you can sign up without an OTPIQ or Resend account. `.env.example` has Cloudflare's test Turnstile secret, which accepts any token.

Reverb runs in its own container, so step 3 already started it. To see updates arrive, open `dev-tools/leaderboard-live.html` in a browser. `dev-tools/` is for local use only, and it is never served on the live site.

If a port is already in use on your machine, set `FORWARD_DB_PORT` or `FORWARD_REVERB_PORT` in `.env`.

## Run the tests

```bash
vendor/bin/sail test
```

The tests use their own `testing` database and Redis database 15, so they never touch your local data. `tests/TestCase.php` refuses to run on any other Redis database.

Format your PHP before committing:

```bash
vendor/bin/sail bin pint --dirty --format agent
```

Artisan commands that you run yourself always use your real local database, even with `--env=testing`. So never use `migrate:fresh` or similar to check something.

## Pull requests

GitHub runs the tests and the code style check on every pull request. Open the pull request and look at the **Checks** box near the bottom of the page, or run `gh pr checks`. Work on a feature branch, because `main` only takes merged pull requests.

## Deploy

[docs/DEPLOY.md](docs/DEPLOY.md) is the full guide to setting up the server, written step by step.

After the first setup, putting new code live is one command on the server:

```bash
sudo -u kurdtype /var/www/kurdtype-api/deploy/deploy.sh
```

| File | What it is for |
| --- | --- |
| `deploy/deploy.sh` | Puts the newest code live |
| `deploy/backup.sh` | Takes the nightly database backup |
| `deploy/nginx-http.conf` | Port 80: certificates and the redirect to HTTPS |
| `deploy/nginx-api.conf` | The API at `api.kurdtype.online` |
| `deploy/nginx-ws.conf` | WebSockets at `ws.kurdtype.online` |
| `deploy/php-fpm-kurdtype.conf` | The PHP workers and their upload limits |
| `deploy/supervisor-queue.conf` | Keeps the queue workers running |
| `deploy/supervisor-reverb.conf` | Keeps Reverb running |
| `.env.production.example` | Every setting the live server needs |
