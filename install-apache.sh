#!/usr/bin/env bash
set -e

# Installazione minima e sicura per Apache + PHP + SQLite su Raspberry Pi.
sudo apt update
sudo apt install -y apache2 php libapache2-mod-php php-sqlite3
sudo a2enmod rewrite headers
sudo systemctl enable --now apache2

DEST=/var/www/colloqui
sudo mkdir -p "$DEST" "$DEST/data"
sudo cp -a public php "$DEST/"
sudo chown -R www-data:www-data "$DEST/data"
sudo chmod 750 "$DEST/data"

sudo tee /etc/apache2/sites-available/colloqui.conf >/dev/null <<'APACHE'
ServerTokens Prod
TraceEnable Off

<VirtualHost *:80>
    ServerName NOME.duckdns.org
    DocumentRoot /var/www/colloqui/public

    # Dopo Certbot, sostituire questo blocco con install/apache-colloqui.conf.
    <Directory /var/www/colloqui/public>
        AllowOverride All
        Require all granted
        php_admin_flag expose_php off
        php_admin_flag allow_url_fopen off
        php_admin_flag display_errors off
        php_admin_value session.use_strict_mode 1
    </Directory>

    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "DENY"
    Header always set Referrer-Policy "no-referrer"

    # Nessun log degli IP delle famiglie (privacy by design).
    CustomLog /dev/null combined
    LogLevel warn
</VirtualHost>
APACHE

sudo a2dissite 000-default.conf >/dev/null 2>&1 || true
sudo a2ensite colloqui.conf
sudo systemctl restart apache2
