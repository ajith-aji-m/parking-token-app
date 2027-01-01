# Deploying

One Ubuntu 24.04 server running everything: Nginx, PHP-FPM, PostgreSQL, Redis, the queue worker and Reverb. The examples use `parking.example.com` and `/var/www/parking`; change both to yours.

```
browser, phones ──https──▶ Nginx ─┬─ PHP-FPM (web app, /api, /t ticket pages)
                 ──wss────▶       └─ /app/ ─▶ Reverb on 127.0.0.1:8080
                                     queue worker ─▶ Reverb (live updates), report files
```

The gate keeps working while the server is down: phones queue entries and exits and send them later.

## 1. Packages

```bash
sudo apt update
sudo apt install nginx supervisor git unzip postgresql redis-server certbot python3-certbot-nginx \
  php8.3-fpm php8.3-cli php8.3-pgsql php8.3-redis php8.3-intl php8.3-zip php8.3-mbstring \
  php8.3-xml php8.3-curl php8.3-bcmath php8.3-gd
```

`pcntl`, which the worker and Reverb need, is built into `php8.3-cli`. Also install [Composer 2](https://getcomposer.org/download/) and Node 20 or newer (Ubuntu's own Node is older).

Open only ports 22, 80 and 443 in the firewall. PostgreSQL, Redis and Reverb (8080) must not be reachable from outside.

## 2. Database and Redis

```bash
sudo -u postgres createuser --pwprompt parking
sudo -u postgres createdb --owner=parking parking
```

Redis holds the queue and sign-ins as well as the cache, so it must not throw keys away. In `/etc/redis/redis.conf`:

```
maxmemory-policy noeviction
appendonly yes
```

Then `sudo systemctl restart redis-server`.

## 3. The app

This installs `main`, so merge what you want to release into it first.

```bash
sudo mkdir -p /var/www/parking && sudo chown $USER:www-data /var/www/parking
git clone --branch main https://github.com/ajith-aji-m/parking-token-app.git /var/www/parking
cd /var/www/parking
cp .env.example .env
composer install --no-dev --optimize-autoloader
php artisan key:generate
sudo chown -R $USER:www-data storage bootstrap/cache && sudo chmod -R ug+rwX storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod g+s {} +
chmod 640 .env && sudo chgrp www-data .env
```

Set these in `.env`:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://parking.example.com     # also the address in ticket QR codes
LOG_STACK=daily
LOG_LEVEL=warning

DB_PASSWORD=...                         # the one from step 2
SESSION_SECURE_COOKIE=true

REVERB_APP_KEY=...                      # openssl rand -hex 16
REVERB_APP_SECRET=...                   # openssl rand -hex 32

# Reverb listens only on this server, and the app talks to it directly.
REVERB_SERVER_HOST=127.0.0.1
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http

# Browsers reach it through Nginx.
VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST=parking.example.com
VITE_REVERB_PORT=443
VITE_REVERB_SCHEME=https
```

Also set the `MAIL_*` lines to a real mail service, or password reset emails only go to the log.

Keep a copy of `.env` somewhere safe. Don't change `APP_URL`'s domain once slips are printed, or their QR codes stop working.

Build and create the tables. The `VITE_` values are baked in by the build, so set them first.

```bash
npm ci && npm run build
php artisan migrate --force      # never --seed: that adds the demo business and its known password
php artisan optimize
```

## 4. Nginx and TLS

`/etc/nginx/sites-available/parking`:

```nginx
map $http_upgrade $connection_upgrade {
    default upgrade;
    ''      close;
}

server {
    listen 80;
    server_name parking.example.com;
    root /var/www/parking/public;
    index index.php;
    charset utf-8;

    add_header X-Content-Type-Options nosniff always;
    add_header X-Frame-Options SAMEORIGIN always;

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml;

    # Built files have a hash in their name, so they never change.
    location /build/ {
        expires 1y;
        access_log off;
    }

    # WebSockets. The end slash matters: only Reverb's own path goes there.
    location /app/ {
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Host $host;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection $connection_upgrade;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_read_timeout 3600s;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/parking /etc/nginx/sites-enabled/
sudo rm /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d parking.example.com --redirect
```

Certbot adds the certificate, sends http to https and renews by itself. WebSockets use the same certificate, as `wss://parking.example.com/app/...`.

Each open dashboard and phone holds a connection. For more than a few hundred, raise `worker_connections` in `/etc/nginx/nginx.conf`.

**Behind a load balancer or Cloudflare?** Then every visitor seems to come from one address, and the sign-in limits count them together. Add `$middleware->trustProxies(at: [...])` with the proxy's addresses in `bootstrap/app.php`.

## 5. Queue worker and Reverb

`/etc/supervisor/conf.d/parking.conf`:

```ini
[program:parking-queue]
command=php /var/www/parking/artisan queue:work redis --tries=3 --timeout=80 --max-time=3600
process_name=%(program_name)s_%(process_num)02d
numprocs=2
user=www-data
autostart=true
autorestart=true
stopwaitsecs=90
stopasgroup=true
killasgroup=true
redirect_stderr=true
stdout_logfile=/var/log/supervisor/parking-queue.log

[program:parking-reverb]
command=php /var/www/parking/artisan reverb:start
user=www-data
autostart=true
autorestart=true
stopwaitsecs=20
redirect_stderr=true
stdout_logfile=/var/log/supervisor/parking-reverb.log
```

```bash
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl status
```

- Two workers, so a large report doesn't hold up live updates.
- Keep `--timeout` below the queue's `retry_after` (90 seconds). Otherwise a slow job starts again while the first is still running.
- Reverb can hold about 1,000 connections by default. For more, set `minfds=10000` under `[supervisord]` and install PHP's `ev` extension.

## 6. Scheduled tasks

`sudo crontab -u www-data -e`:

```
* * * * * cd /var/www/parking && php artisan schedule:run >> /dev/null 2>&1
```

It removes report files that are a week old.

## 7. Paying from the ticket page (optional)

Without these keys the ticket page only shows the amount. In the [Razorpay dashboard](https://dashboard.razorpay.com), in live mode:

1. Create an API key. Check that payments are captured automatically (the default), or they are sent back after a few days.
2. Add a webhook to `https://parking.example.com/webhooks/payments` for the event `order.paid`, with a long random secret. Without it, a payment is missed if the driver closes the page too early.

```dotenv
RAZORPAY_KEY_ID=rzp_live_...
RAZORPAY_KEY_SECRET=...
RAZORPAY_WEBHOOK_SECRET=...
RAZORPAY_ORGANISATION_ID=1              # whose tickets can be paid: the id in the organisations table
```

Run `php artisan optimize`, then pay a small ticket yourself and look for it under Payments. The keys belong to one business, so its money never mixes with that of others who sign up. Refunds are made in Razorpay and don't show in the app yet.

## 8. Check it

- `https://parking.example.com/up` answers 200.
- Sign up, add a branch and open Today. The "Live" dot turns green; if not, check `supervisorctl status` and the browser's console.
- Download a report. If it never gets ready, the queue worker isn't running.
- `curl -m 5 http://YOUR-SERVER-IP:8080` from another computer must fail.

Anyone who finds the site can sign up and create their own, separate business. To stop that once yours exists, add `location = /register { return 404; }` to the Nginx site and reload Nginx.

## Each new version

```bash
cd /var/www/parking
git pull --ff-only
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan down --retry=15
php artisan migrate --force
php artisan optimize
sudo systemctl reload php8.3-fpm
php artisan up
php artisan queue:restart
php artisan reverb:restart
```

Supervisor starts the worker and Reverb again with the new code. Phones and open dashboards reconnect by themselves.

Back up before a version with new migrations. To go back, check out the earlier commit and run the same steps without `migrate`; restore the backup only if the old code can't use the new tables.

## Backups

Everything that matters is in PostgreSQL, plus `.env`. Run daily and copy the file to another machine:

```bash
pg_dump --format=custom --host=127.0.0.1 --username=parking parking > parking-$(date +%F).dump
pg_restore --clean --if-exists --no-owner --host=127.0.0.1 --username=parking --dbname=parking parking-2027-01-01.dump
```

Try a restore into a spare database once, before you need it. Losing Redis only signs admins out of the web app and drops unfinished reports and live updates; attendants stay signed in on their phones.

## When something is wrong

| What you see | Look at |
|---|---|
| Error page | `storage/logs/laravel-<date>.log` |
| A change in `.env` does nothing | `php artisan optimize`, then restart as for a new version; for `VITE_` values, `npm run build` |
| Dashboard isn't live | `supervisorctl status`, `/var/log/supervisor/parking-reverb.log` |
| Reports stay "being made" | `/var/log/supervisor/parking-queue.log`, `php artisan queue:failed` |
| 502 from Nginx | `systemctl status php8.3-fpm` |
