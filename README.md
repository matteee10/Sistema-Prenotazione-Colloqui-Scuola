# Sistema di Prenotazione Colloqui Scuola
 
![PHP](https://img.shields.io/badge/PHP-777BB4?logo=php&logoColor=white)
![SQLite](https://img.shields.io/badge/database-SQLite-003B57?logo=sqlite&logoColor=white)
![Apache](https://img.shields.io/badge/server-Apache-D22128?logo=apache&logoColor=white)
![Deployment](https://img.shields.io/badge/deploy-Raspberry%20Pi-C51A4A?logo=raspberrypi&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-green)
 
Sistema locale per la gestione digitale delle code dei colloqui scuola-famiglia.
 
- **Niente app da installare:** i genitori inquadrano semplicemente un QR code.
- **Niente cloud, niente account:** tutto gira sul Raspberry Pi della scuola.
- **Privacy by design:** nelle schermate pubbliche compaiono solo numeri progressivi, mai nomi.
- **Zero costi ricorrenti:** PHP nativo + SQLite locale, senza framework e senza dipendenze commerciali.
 
---
 
## Indice
 
- [Come funziona](#come-funziona)
- [Requisiti](#requisiti)
- [Avvio rapido](#avvio-rapido)
- [Installazione su Raspberry Pi 5](#installazione-su-raspberry-pi-5)
- [Variabili d'ambiente](#variabili-dambiente)
- [Dominio e HTTPS](#dominio-e-https)
- [Struttura del progetto](#struttura-del-progetto)
- [Privacy, dati e sicurezza](#privacy-dati-e-sicurezza)
- [Limitazioni note](#limitazioni-note)
- [Licenza](#licenza)
 
---
 
## Come funziona
 
- **Famiglie (`/`)**: cercano il docente per **nome, materia o aula** (card con materia e stato ben visibili) o arrivano dal QR con `/?t=ID`, visualizzano il tempo medio del docente con avvertenza sulla variabilità, prendono un numero con conferma e monitorano la coda. Possono rinunciare al turno.
- **Accesso riservato (`/login`, `/login_docente`, `/login_admin`)**: pagine di login separate per docenti e amministratore. Aprire `/docente` o `/admin` senza sessione rimanda automaticamente al login dedicato; dopo 5 password errate il modulo si blocca e occorre ricaricare la pagina.
- **Docenti (`/docente`)**: al primo ingresso inseriscono **materia e stato** obbligatoriamente, così le famiglie sanno subito a chi rivolgersi. La materia è modificabile in ogni momento insieme allo stato pubblico (**Presente / Assente / Torna subito**); gestiscono la coda, il tempo medio e chiamano, saltano o richiamano i numeri. Possono terminare o riaprire i propri colloqui.
- **Amministrazione (`/admin`)**: accesso con PIN amministratore opzionalmente protetto da chiave, gestione docenti e materie, generazione/stampa QR (con logo e materia sul cartello), schermo TV, azzeramento code, apertura/chiusura globale, auto-reset, backup SQLite e cambio PIN.
- **Schermo TV (`/tv`, alias `/qr`)**: pagina a schermo intero da lasciare aperta su una TV all'ingresso, con logo ITT Fermi e un QR grande che porta direttamente al sito e 3 istruzioni brevi. L'indirizzo del QR è quello pubblico impostato in `/admin` (oppure l'indirizzo con cui è aperta la TV). Non mostra link ad aree riservate.
- **Interfaccia**: logo ITT Fermi in tutte le pagine e nei cartelli stampati, tema chiaro/scuro commutabile con un pulsante (rispetta la preferenza di sistema e la salva nel browser).
 
Quando i colloqui sono terminati, la home mostra:
 
> **I colloqui sono finiti. Se hai bisogno di un colloquio con un docente, prenotalo tramite il registro elettronico.**
 
---
 
## Requisiti
 
- Raspberry Pi con Raspberry Pi OS
- PHP 8.2 o superiore
- Apache 2.4 con moduli `rewrite`, `headers`, `ssl` ed `env`
- Estensione PHP `pdo_sqlite`
- Nessun framework PHP
- Nessuna dipendenza npm
 
---
 
## Avvio rapido (test locale con PHP)
 
Serve PHP 8.2+ con l'estensione `pdo_sqlite`:
 
```bash
sudo apt install php-sqlite3
cd /percorso/Sistema-Prenotazione-Colloqui-Scuola
ADMIN_KEY="chiave-segreta" php -S localhost:8000 -t public router.php
```
 
Poi apri `http://localhost:8000/`, `/login_docente`, `/login_admin?k=chiave-segreta` e `/tv`.
`router.php` (nella radice del progetto) abilita gli URL puliti anche senza Apache.
 
---
 
## Installazione su Raspberry Pi 5
 
### Preparazione (una volta sola)
 
1. Raspberry Pi con Raspberry Pi OS (Debian 12+), **IP fisso in LAN** e connessione internet.
2. Dominio gratuito su [DuckDNS](https://www.duckdns.org/) (es. `ittfermi.duckdns.org`) e relativo **token**.
3. Sul router inoltra la sola porta TCP **443** verso l'IP del Raspberry (porta 443). Nessun'altra porta è esposta: per l'aggiornamento dinamico del dominio si usa Certbot DNS-01. Se sei in CGNAT, vedi [Cloudflare Tunnel](#cloudflare-tunnel-fallback).
4. Prepara l'accesso SSH con **chiave** (senza password) dal tuo PC:
 
   ```bash
   ssh-keygen -t ed25519 -f ~/.ssh/colloqui_pi
   ssh-copy-id -i ~/.ssh/colloqui_pi.pub pi@IP-DEL-RASPBERRY
   ssh -i ~/.ssh/colloqui_pi pi@IP-DEL-RASPBERRY
   ```
 
### Deploy automatico (consigliato)
 
Sul Raspberry:
 
```bash
git clone https://github.com/matteee10/Sistema-Prenotazione-Colloqui-Scuola.git
cd Sistema-Prenotazione-Colloqui-Scuola
sudo bash install/deploy-raspberry.sh
```
 
Lo script chiede dominio e token DuckDNS e genera chiavi sicure per l'amministratore (puoi anche impostarle tu). Equivalente non interattivo:
 
```bash
DOMAIN="ittfermi.duckdns.org" DUCKDNS_TOKEN="TOKEN" \
ADMIN_KEY="chiave-lunga-almeno-16-caratteri" ADMIN_PIN="PIN-DI-8-CIFRE" \
HARDEN_SSH=1 sudo -E bash install/deploy-raspberry.sh
```
 
Cosa configura automaticamente:
 
- installa Apache, PHP 8.2+, `pdo_sqlite`, Certbot con plugin DuckDNS e UFW;
- aggiorna DuckDNS ogni 5 minuti e richiede il certificato Let's Encrypt via **DNS-01** (rinnovo automatico con `certbot.timer`);
- copia `public/`, `php/` e `install/` in `/var/www/colloqui`, **preservando il database esistente** in `/var/www/colloqui/data`;
- salva `PUBLIC_MODE=1`, `ADMIN_KEY` e `ADMIN_PIN` fuori dalla document root in `/etc/colloqui/colloqui-env.conf` e `coloqui-env.sh` (`root:root`, `600`);
- attiva il VirtualHost con **solo HTTPS**, redirect 80 → 443, header di sicurezza e **nessun log con IP**;
- configura i cron per aggiornamento DuckDNS, auto-reset serale e backup locale giornaliero (`/var/backups/colloqui`, ultimi 7 giorni);
- apre nel firewall solo **SSH (limitato) e 443**; con `HARDEN_SSH=1` disabilita la password SSH **solo se** esiste già una chiave autorizzata;
- verifica `https://DOMINIO/api/health` e il blocco di `/login_admin` senza chiave.
 
A fine deploy lo stampa: URL pubblico, link `/login_admin?k=CHIAVE` e PIN iniziale. **Cambia subito il PIN** da `/admin` e conserva la chiave in un password manager. Lo script è idempotente: rieseguibile dopo un `git pull`; `--rotate-secrets` rigenera chiave e PIN.
 
### Installazione manuale (alternativa)
 
1. Pacchetti:
 
   ```bash
   sudo apt update
   sudo apt install -y apache2 php libapache2-mod-php php-sqlite3 certbot python3-certbot-dns-duckdns
   sudo a2enmod rewrite headers ssl env
   ```
 
2. File e segreti (mai dentro `/var/www`):
 
   ```bash
   sudo install -d -o www-data -g www-data -m 750 /var/www/colloqui/data
   sudo cp -a public php install /var/www/colloqui/
   sudo install -d -m 700 /etc/colloqui
   sudo tee /etc/colloqui/colloqui-env.conf >/dev/null <<'EOF'
   SetEnv PUBLIC_MODE "1"
   SetEnv ADMIN_KEY "CHIAVE-SEGRETA-LUNGA"
   SetEnv ADMIN_PIN "PIN-INIZIALE-NUMERICO"
   EOF
   sudo chmod 600 /etc/colloqui/colloqui-env.conf
   ```
 
3. Dominio e certificato DNS-01 (vedi [Dominio e HTTPS](#dominio-e-https)), poi VirtualHost:
 
   ```bash
   sudo sed 's/__DOMAIN__/ittfermi.duckdns.org/g' install/apache-colloqui.conf \
     | sudo tee /etc/apache2/sites-available/colloqui.conf >/dev/null
   sudo a2dissite 000-default.conf
   sudo a2ensite colloqui.conf
   sudo apache2ctl configtest && sudo systemctl reload apache2
   ```
 
4. Cron (il file d'ambiente è necessario anche a `cron.php`, perché `PUBLIC_MODE=1`):
 
   ```bash
   sudo tee /etc/colloqui/colloqui-env.sh >/dev/null <<'EOF'
   export PUBLIC_MODE=1
   export ADMIN_KEY='CHIAVE-SEGRETA-LUNGA'
   EOF
   sudo chmod 600 /etc/colloqui/colloqui-env.sh
   (crontab -l 2>/dev/null; echo '* * * * * . /etc/colloqui/colloqui-env.sh; php /var/www/colloqui/php/cron.php') | sudo crontab -
   (crontab -l 2>/dev/null; echo '30 23 * * * /bin/bash /var/www/colloqui/install/backup.sh') | sudo crontab -
   ```
 
5. Firewall: `sudo ufw limit 22/tcp`, `sudo ufw allow 443/tcp`, `sudo ufw enable`.
 
### Verifica e aggiornamento
 
```bash
curl -fsS https://ittfermi.duckdns.org/api/health     # {"ok":true}
curl -s -o /dev/null -w '%{http_code}\n' https://ittfermi.duckdns.org/login_admin  # 404 senza ?k=
sudo ufw status
sudo apache2ctl -t
```
 
Per aggiornare il codice senza perdere i dati:
 
```bash
cd Sistema-Prenotazione-Colloqui-Scuola
git pull
sudo bash install/deploy-raspberry.sh
```
 
Per ripristinare un backup: ferma Apache, copia il file `.db` in `/var/www/colloqui/data/colloqui.db`, rimuovi eventuali `-wal`/`-shm`, riavvia Apache.
 
---
 
## Variabili d'ambiente
 
| Variabile | Default | Descrizione |
| :--- | :--- | :--- |
| `ADMIN_PIN` | `1234` | PIN amministratore iniziale, salvato come hash nel database. |
| `ADMIN_KEY` | *(vuoto)* | Chiave che protegge `/admin` e `/api/admin/*` (obbligatoria online). |
| `DB_PATH` | `data/colloqui.db` | Percorso del database SQLite. |
| `TRUST_PROXY` | `0` | Imposta `1` solo se usi HTTPS dietro un proxy/tunnel (es. Cloudflare Tunnel). |
| `PUBLIC_MODE` | `0` | Se `1`, blocca l'avvio (503) finché `ADMIN_KEY` non è impostata e il PIN non è stato cambiato. |
 
Esempio di `/etc/colloqui/colloqui-env.conf` (incluso solo nel VirtualHost HTTPS, `root:root`, `600`):
 
```apache
SetEnv PUBLIC_MODE "1"
SetEnv ADMIN_PIN "PIN-SICURO"
SetEnv ADMIN_KEY "CHIAVE-SEGRETA-LUNGA"
```
 
Il primo accesso all'area amministrativa protetta avviene con:
 
```text
https://NOME.duckdns.org/login_admin?k=CHIAVE-SEGRETA-LUNGA
```
 
La chiave resta nella sessione: dopo il login si entra in `/admin`. Con `PUBLIC_MODE=1`, se `ADMIN_KEY` è vuota o il PIN è ancora `1234`, tutte le risposte sono `503` (fail-closed).
 
---
 
## Dominio e HTTPS
 
La soluzione consigliata è **DuckDNS + Certbot DNS-01**:
 
- dominio gratuito tipo `nome.duckdns.org`;
- certificato HTTPS gratuito Let's Encrypt;
- nessuna porta aperta oltre la `443`;
- URL stabile per i QR stampati.
 
È già configurata da `install/deploy-raspberry.sh`. Per farla a mano:
 
```bash
sudo apt install -y certbot python3-certbot-dns-duckdns
sudo mkdir -p /etc/letsencrypt/duckdns
printf 'dns_duckdns_token = TOKEN\n' | sudo tee /etc/letsencrypt/duckdns/duckdns.ini
sudo chmod 600 /etc/letsencrypt/duckdns/duckdns.ini
 
sudo certbot certonly --dns-duckdns \
  --dns-duckdns-credentials /etc/letsencrypt/duckdns/duckdns.ini \
  -d NOME.duckdns.org
```
 
Sul router, inoltra la porta TCP `443` verso l'IP del Raspberry sulla porta `443`. Il cron `*/5 * * * * /etc/colloqui/duckdns-update.sh` aggiorna l'IP del dominio e `certbot.timer` rinnova il certificato.
 
### Cloudflare Tunnel (fallback CGNAT)
 
Se la rete scolastica è in CGNAT o blocca il port forwarding, Cloudflare Tunnel offre HTTPS senza aprire porte in ingresso:
 
1. Aggiungi un dominio gratuito a Cloudflare DNS e crea un tunnel (`cloudflared tunnel create colloqui`, `cloudflared tunnel route dns colloqui colloqui.TUODOMINIO.it`), instradandolo a `http://127.0.0.1:8080`.
2. In `/etc/colloqui/colloqui-env.conf` aggiungi `SetEnv TRUST_PROXY "1"` (indispensabile: Apache riceve HTTP dal tunnel e deve riconoscere `X-Forwarded-Proto: https` per i cookie `Secure` e il controllo `Origin`).
3. Attiva un VirtualHost locale in ascolto sulla `8080` con lo stesso `DocumentRoot`, lo stesso `Include /etc/colloqui/colloqui-env.conf`, le direttive `<Directory>` e gli header di `install/apache-colloqui.conf`, senza `SSLEngine` (TLS è terminato da Cloudflare; attiva "Always Use HTTPS" nel pannello Cloudflare).
4. Con UFW lascia aperta solo la SSH: il tunnel usa connessioni in uscita.
 
---
 
## Struttura del progetto
 
```text
Sistema-Prenotazione-Colloqui-Scuola/
├── public/
│   ├── index.php       # Pagina famiglie
│   ├── login.php       # Scelta del tipo di accesso
│   ├── login_docente.php  # Login docente
│   ├── login_admin.php    # Login amministratore
│   ├── docente.php     # Pagina docente (materia + stato + coda)
│   ├── admin.php       # Amministrazione
│   ├── tv.php          # Schermo TV con QR all'ingresso
│   ├── api.php         # Router API PHP
│   ├── common.js       # Funzioni JavaScript condivise e tema chiaro/scuro
│   ├── style.css       # Stile responsive e modalità scura
│   ├── logo.png        # Logo ITT Fermi per l'interfaccia
│   ├── favicon.png     # Icona del sito
│   └── qrcode.min.js   # Libreria QR locale
├── php/
│   ├── config.php      # Configurazione e cookie sessione
│   ├── db.php          # Schema SQLite e connessione PDO
│   ├── auth.php        # Login, sessioni e gate admin
│   └── cron.php        # Auto-reset giornaliero
├── install/
│   ├── deploy-raspberry.sh  # Deploy completo (Apache, HTTPS, UFW, cron)
│   ├── apache-colloqui.conf # Template VirtualHost HTTPS
│   └── backup.sh            # Backup SQLite locale (7 giorni)
├── data/               # Database SQLite locale
└── README.md
```
 
---
 
## Privacy, dati e sicurezza
 
- **Nessun dato personale raccolto:** alle famiglie viene chiesto e salvato solo il numero progressivo.
- **Database locale:** i dati sono salvati in `data/colloqui.db`.
- **Pulizia:** a fine serata usare **Azzera tutte le code** oppure scaricare il backup SQLite.
- **Password/PIN:** i segreti sono salvati con `password_hash()`.
- **SQL:** tutte le query dinamiche usano PDO con parametri.
- **Transazioni:** SQLite usa `BEGIN IMMEDIATE` per evitare numeri duplicati.
- **SQLite:** `WAL`, `synchronous=NORMAL` e `busy_timeout=5000`.
- **Sessioni:** cookie `HttpOnly`, `SameSite=Lax`, `Secure` quando arriva HTTPS.
- **Rate limit:** login (max 5 password errate, poi blocco fino al ricaricamento della pagina) e presa turno sono limitati per sessione/IP logica.
- **Idempotenza:** il ticket usa `ctok` per evitare duplicati accidentali.
- **Area admin:** può essere nascosta con `ADMIN_KEY`; dopo il logout la chiave resta valida nello stesso browser. Senza chiave, in locale (`PUBLIC_MODE=0`) `/login_admin` la chiede in un campo; online (`PUBLIC_MODE=1`) risponde 404.
- **Difese per sito pubblico:** verifica `Origin`, richiesta JSON, confronto a tempo costante e rate limit per la chiave admin, rigenerazione dell'ID sessione a login/logout, `PUBLIC_MODE` fail-closed, rate limit condiviso per IP (solo hash giornaliero), cookie `Secure`/`HttpOnly`/`SameSite=Lax`, header CSP/HSTS/X-Frame-Options, `ServerTokens Prod`, `TraceEnable Off`, `expose_php off`, blocco di file nascosti e `.db`.
- **Nessun IP nei log:** Apache non scrive access log né error log con indirizzi IP (`CustomLog`/`ErrorLog` su `/dev/null`).
 
---
 
## Limitazioni note
 
Scelte architetturali volutamente semplici:
 
- **Nessun framework:** manutenzione e lettura del codice sono più semplici.
- **PHP + SQLite:** adatto al tipico utilizzo scolastico su un singolo Raspberry.
- **Sessioni PHP:** in caso di riavvio, docenti/admin devono ripetere il login.
- **Aggiornamento:** il frontend usa polling periodico come fallback leggero.
- **Esposizione internet:** usare HTTPS e chiave amministratore; non esporre direttamente la cartella `php/` o `data/`.
 
---
 
## Licenza
 
Distribuito con licenza MIT.
 