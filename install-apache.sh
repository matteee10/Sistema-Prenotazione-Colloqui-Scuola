#!/usr/bin/env bash
set -e

# Installazione minima per Apache + PHP + SQLite su Raspberry Pi.
sudo apt update
sudo apt install -y apache2 php libapache2-mod-php php-sqlite3
sudo a2enmod rewrite headers

DEST=/var/www/colloqui
sudo mkdir -p "$DEST" "$DEST/data"
sudo cp -a public php data "$DEST/"
sudo chown -R www-data:www-data "$DEST/data"
sudo chmod 750 "$DEST/data"

sudo tee /etc/apache2/sites-available/colloqui.conf >/dev/null <<'APACHE'
<VirtualHost *:80>
    ServerName NOME.duckdns.org
    DocumentRoot /var/www/colloqui/public

    <Directory /var/www/colloqui/public>
        AllowOverride All
        Require all granted
    </Directory>

    RewriteEngine On
    RewriteRule ^/$ /index.php [L]
    RewriteRule ^docente/?$ /docente.php [L]
    RewriteRule ^admin/?$ /admin.php [L]
</VirtualHost>
APACHE

sudo a2dissite 000-default.conf >/dev/null 2>&1 || true
sudo a2ensite colloqui.conf
sudo systemctl restart apache2
