# Sistema Prenotazione Colloqui Scuola

Sistema PHP + SQLite per gestire le code dei colloqui scuola-famiglia sul Raspberry Pi.

## Funzionamento

- **Famiglie:** `https://NOME.duckdns.org/`
- **Docenti:** `https://NOME.duckdns.org/docente`
- **Amministrazione:** `https://NOME.duckdns.org/admin?k=CHIAVE`

Le famiglie prendono numeri progressivi senza indicare nome o dati personali.
I dati restano nel file `data/colloqui.db` sul Raspberry.

## Installazione sul Raspberry

```bash
sudo apt update
sudo apt install -y apache2 php libapache2-mod-php php-sqlite3 certbot python3-certbot-dns-duckdns
sudo a2enmod rewrite headers ssl
sudo systemctl enable --now apache2

sudo mkdir -p /var/www/colloqui
sudo cp -a . /var/www/colloqui/
sudo chown -R www-data:www-data /var/www/colloqui/data
sudo chmod 750 /var/www/colloqui/data
```

Configura Apache con `install/apache-colloqui.conf` e abilita HTTPS con Certbot.

## URL gratuito + HTTPS

Consigliata: **DuckDNS + Certbot DNS-01**. È necessario aprire solo la porta 443 sul router.
Se la rete usa CGNAT, usare un Cloudflare Tunnel con dominio Cloudflare.

```bash
sudo certbot certonly --dns-duckdns \
  --dns-duckdns-credentials /etc/letsencrypt/duckdns/duckdns.ini \
  -d NOME.duckdns.org
```

## Sicurezza

- Il database è fuori dalla cartella pubblica Apache.
- Sessioni PHP con cookie `HttpOnly` e `SameSite=Lax`.
- PIN/password salvati con `password_hash()`.
- `PDO` usa query parametrizzate.
- SQLite usa transazioni e numerazione atomica.
- La chiave `ADMIN_KEY` nasconde il portale amministrazione.
- Azzera i ticket a fine serata o abilita l'auto-reset giornaliero.

## Struttura

```text
php/config.php       Configurazione, cookie, risposte JSON
php/db.php           Schema SQLite e connessione
php/auth.php         Login docenti/admin
public/api.php       API PHP
public/index.php     Pagina famiglie
public/docente.php   Pagina docente
public/admin.php     Pagina amministrazione
public/style.css     Stile comune
public/common.js     Chiamate API comuni
public/qrcode.min.js QR locale
```

## Aggiornamento IP DuckDNS

```bash
(crontab -l 2>/dev/null; echo '*/5 * * * * curl -s "https://www.duckdns.org/update?domains=NOME&token=TOKEN&ip="') | crontab -
```
