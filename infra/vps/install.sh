#!/usr/bin/env bash
# One-time setup of a fresh Ubuntu 24.04 server for the BTC bot (run as root).
#
#   tar -xzf btc-bot-<commit>.tar.gz
#   sudo bash btc-bot-<commit>/infra/vps/install.sh <domain> <owner-email> btc-bot-<commit>.tar.gz [alert-emails]
#
#   <domain>        e.g. bot.example.com. Its DNS "A" record must already point to this server, for HTTPS.
#   <owner-email>   login for the owner account; also gets the alert emails unless [alert-emails] is given.
#   [alert-emails]  optional, comma-separated, e.g. client@example.com,dev@example.com
#
# What it sets up:
#   * Web app (Laravel) behind nginx with a free HTTPS certificate (Let's Encrypt, auto-renewing).
#   * The paper-trading bot and the order-book recorder as services that start at boot and restart
#     by themselves within seconds if they ever stop.
#   * A once-a-minute health monitor that emails the owner about problems, plus a daily report.
#   * Daily backups (kept 14 days), firewall (only SSH and web open), automatic security updates,
#     protection against SSH password guessing, and a 2 GB swap file.
# Paper trading only: there is no live-trading code on the server.
set -euo pipefail

DOMAIN="${1:?usage: install.sh <domain> <owner-email> <release.tar.gz> [alert-emails]}"
OWNER_EMAIL="${2:?owner email required}"
TARBALL="$(realpath "${3:?release tarball required}")"
ALERT_EMAILS="${4:-}"
APP=/opt/btc-bot
SHARED=$APP/shared
HERE="$(cd "$(dirname "$0")" && pwd)"

[ "$(id -u)" -eq 0 ] || { echo "Run as root (sudo)."; exit 1; }
[ -f "$TARBALL" ] || { echo "Release not found: $TARBALL"; exit 1; }
if [ -f $SHARED/.env ]; then
  echo "Already installed. To update, use: sudo btc-bot deploy <release.tar.gz>"; exit 1
fi

step() { echo; echo "==> $*"; }

step "System packages"
export DEBIAN_FRONTEND=noninteractive
timedatectl set-timezone UTC
apt-get update -q
apt-get upgrade -yq -o Dpkg::Options::=--force-confdef -o Dpkg::Options::=--force-confold
apt-get install -yq nginx certbot python3-certbot-nginx php-fpm php-cli php-sqlite3 php-mbstring php-xml php-curl \
  php-bcmath php-intl php-zip python3-venv python3-pip sqlite3 ufw fail2ban unattended-upgrades curl
PHPV="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
echo "PHP $PHPV, $(python3 --version)"

step "Automatic security updates"
cat > /etc/apt/apt.conf.d/20auto-upgrades <<EOF
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
EOF

step "Swap file (2 GB)"
if ! swapon --show | grep -q /swapfile; then
  fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile >/dev/null && swapon /swapfile
  grep -q /swapfile /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

step "Firewall: SSH, HTTP and HTTPS only"
ufw allow OpenSSH >/dev/null
ufw allow 'Nginx Full' >/dev/null
ufw --force enable
systemctl enable --now fail2ban >/dev/null

step "Service account and folders"
id btcbot >/dev/null 2>&1 || useradd --system --create-home --home-dir /home/btcbot --shell /usr/sbin/nologin btcbot
mkdir -p $APP/releases $SHARED/data/recorder $SHARED/backups $SHARED/keys \
  $SHARED/storage/{app/public,framework/{cache/data,sessions,views},logs}
chown -R btcbot:btcbot $SHARED
chmod 755 $APP $APP/releases
chmod 700 $SHARED/data $SHARED/backups $SHARED/keys

step "Key that encrypts the stored Coinbase key (kept out of the database, .env and backups)"
if [ ! -f $SHARED/keys/exchange.key ]; then
  head -c 32 /dev/urandom | base64 > $SHARED/keys/exchange.key
fi
chown btcbot:btcbot $SHARED/keys/exchange.key
chmod 400 $SHARED/keys/exchange.key

step "Settings file ($SHARED/.env)"
APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
cat > $SHARED/.env <<EOF
APP_NAME="BTC Bot"
APP_ENV=production
APP_KEY=$APP_KEY
APP_DEBUG=false
APP_URL=https://$DOMAIN

LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=sqlite
DB_DATABASE=$SHARED/data/app.sqlite

SESSION_DRIVER=file
SESSION_SECURE_COOKIE=true
CACHE_STORE=file
QUEUE_CONNECTION=sync

# The live paper-trading engine on this server (not the recorded demo).
ENGINE_MODE=live
ENGINE_DB_PATH=$SHARED/data/paper.sqlite

# Encrypts the stored Coinbase key. Not in the backups on purpose: if it is lost, reconnect the key in the app.
EXCHANGE_KEY_FILE=$SHARED/keys/exchange.key

# Alert emails. Until SMTP is filled in, emails are only written to storage/logs/mail.log.
# See DEPLOYMENT_GUIDE.md "Alert emails", then run: sudo btc-bot reload && sudo btc-bot test-alert
ALERT_EMAILS=$ALERT_EMAILS
MAIL_MAILER=log
MAIL_LOG_CHANNEL=mail
MAIL_HOST=
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=bot@$DOMAIN
MAIL_FROM_NAME="BTC Bot"
EOF
chown btcbot:btcbot $SHARED/.env
chmod 600 $SHARED/.env
cat > $SHARED/engine.env <<EOF
BOT_DB_PATH=$SHARED/data/paper.sqlite
BOT_MODE=paper
EOF
touch $SHARED/data/app.sqlite
chown btcbot:btcbot $SHARED/engine.env $SHARED/data/app.sqlite

step "Python environment for the bot"
sudo -u btcbot python3 -m venv $SHARED/venv

step "PHP pool running as the service account"
cat > /etc/php/$PHPV/fpm/pool.d/btcbot.conf <<EOF
[btcbot]
user = btcbot
group = btcbot
listen = /run/php/btcbot.sock
listen.owner = www-data
listen.group = www-data
pm = dynamic
pm.max_children = 8
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 3
php_admin_value[expose_php] = Off
EOF
systemctl restart php$PHPV-fpm

step "Background services"
cat > /etc/systemd/system/btc-engine.service <<EOF
[Unit]
Description=BTC bot paper-trading engine
After=network-online.target
Wants=network-online.target
StartLimitIntervalSec=0

[Service]
User=btcbot
WorkingDirectory=$APP/current/engine
EnvironmentFile=$SHARED/engine.env
ExecStart=$SHARED/venv/bin/python -m btcopt
Restart=always
RestartSec=5
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=full

[Install]
WantedBy=multi-user.target
EOF
cat > /etc/systemd/system/btc-recorder.service <<EOF
[Unit]
Description=BTC Perp order-book recorder (data for AI model v3)
After=network-online.target
Wants=network-online.target
StartLimitIntervalSec=0

[Service]
User=btcbot
WorkingDirectory=$APP/current/engine
ExecStart=$SHARED/venv/bin/python tools/perp_recorder.py
Restart=always
RestartSec=10
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=full

[Install]
WantedBy=multi-user.target
EOF
cat > /etc/cron.d/btc-bot <<EOF
# Health monitor and daily report (Laravel scheduler), every minute.
* * * * * btcbot cd $APP/current/backend && php artisan schedule:run >> /dev/null 2>&1
# Daily backup at 03:30 UTC.
30 3 * * * btcbot bash $APP/current/infra/vps/backup.sh >> $SHARED/backups/backup.log 2>&1
EOF
chmod 644 /etc/cron.d/btc-bot
systemctl daemon-reload
systemctl enable btc-engine btc-recorder >/dev/null

step "Web server"
cat > /etc/nginx/sites-available/btc-bot <<'EOF'
server {
    listen 80;
    listen [::]:80;
    server_name __DOMAIN__;
    root /opt/btc-bot/current/backend/public;
    index index.php;
    charset utf-8;
    client_max_body_size 2m;
    server_tokens off;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/btcbot.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }
    location ~ /\.(?!well-known).* { deny all; }
    location ~ \.php$ { return 404; }
}
EOF
sed -i "s/__DOMAIN__/$DOMAIN/" /etc/nginx/sites-available/btc-bot
ln -sf /etc/nginx/sites-available/btc-bot /etc/nginx/sites-enabled/btc-bot
rm -f /etc/nginx/sites-enabled/default
nginx -t

step "Helper command: btc-bot"
install -m 755 "$HERE/btc-bot" /usr/local/bin/btc-bot

step "Installing the release"
bash "$HERE/deploy.sh" "$TARBALL"

step "Owner login"
OWNER_PW="$(python3 -c 'import secrets; print(secrets.token_urlsafe(14))')"
(cd $APP/current/backend && sudo -u btcbot env BOT_USER_PASSWORD="$OWNER_PW"   php artisan bot:create-user "$OWNER_EMAIL" --name=Owner --role=owner --no-ansi --no-interaction)

step "HTTPS certificate"
HTTPS=yes
if ! certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos -m "$OWNER_EMAIL" --redirect; then
  HTTPS=no
fi

step "Sending the saved settings to the bot"
sleep 5
(cd $APP/current/backend && sudo -u btcbot php artisan engine:sync-settings --no-ansi) || true

CRED=/root/btc-bot-credentials.txt
cat > $CRED <<EOF
BTC bot server
Website / app server: https://$DOMAIN
Owner login: $OWNER_EMAIL / $OWNER_PW
Health check (for an uptime monitor): https://$DOMAIN/api/v1/health
EOF
chmod 600 $CRED

echo
echo "================================================================"
echo " Installed. Login details saved in $CRED (only root can read it):"
cat $CRED
echo
[ "$HTTPS" = yes ] || echo " ! HTTPS failed: check the domain's DNS A record points here, then run: certbot --nginx -d $DOMAIN --redirect"
echo " Next: 1) fill in the email (SMTP) settings: see DEPLOYMENT_GUIDE.md 'Alert emails'"
echo "       2) sudo btc-bot status"
echo "       3) build the app with --dart-define=SERVER_URL=https://$DOMAIN"
echo "================================================================"
