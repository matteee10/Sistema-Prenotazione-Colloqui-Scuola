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
- Apache 2.4 con moduli `rewrite`, `headers` e `ssl`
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

Installazione rapida:

```bash
git clone https://github.com/matteee10/Sistema-Prenotazione-Colloqui-Scuola.git
cd Sistema-Prenotazione-Colloqui-Scuola
sudo bash install-apache.sh
```

Oppure manualmente:

1. Installa Apache, PHP e SQLite:

   ```bash
   sudo apt update
   sudo apt install -y apache2 php libapache2-mod-php php-sqlite3
   sudo a2enmod rewrite headers ssl
   ```

2. Copia il progetto in `/var/www/colloqui`:

   ```bash
   sudo mkdir -p /var/www/colloqui
   sudo cp -a public php data /var/www/colloqui/
   sudo chown -R www-data:www-data /var/www/colloqui/data
   sudo chmod 750 /var/www/colloqui/data
   ```

3. Attiva il VirtualHost:

   ```bash
   sudo cp install/apache-colloqui.conf /etc/apache2/sites-available/colloqui.conf
   sudo a2ensite colloqui.conf
   sudo systemctl restart apache2
   ```

4. Accedi come amministratore, cambia il PIN, crea i docenti e stampa i cartelli QR.

5. Per applicare l'auto-reset giornaliero:

   ```bash
   (crontab -l 2>/dev/null; echo "* * * * * php /var/www/colloqui/php/cron.php") | crontab -
   ```

---

## Variabili d'ambiente

| Variabile | Default | Descrizione |
| :--- | :--- | :--- |
| `ADMIN_PIN` | `1234` | PIN amministratore iniziale, salvato come hash nel database. |
| `ADMIN_KEY` | *(vuoto)* | Chiave che protegge `/admin` e `/api/admin/*` (obbligatoria online). |
| `DB_PATH` | `data/colloqui.db` | Percorso del database SQLite. |
| `TRUST_PROXY` | `0` | Imposta `1` solo se usi HTTPS dietro un proxy/tunnel (es. Cloudflare Tunnel). |
| `PUBLIC_MODE` | `0` | Se `1`, blocca l'avvio (503) finché `ADMIN_KEY` non è impostata e il PIN non è stato cambiato. |

Esempio Apache:

```apache
SetEnv ADMIN_PIN "PIN-SICURO"
SetEnv ADMIN_KEY "CHIAVE-SEGRETA"
```

Il primo accesso all'area amministrativa protetta avviene con:

```text
https://NOME.duckdns.org/login_admin?k=CHIAVE-SEGRETA
```

La chiave resta nella sessione: dopo il login si entra in `/admin`.

---

## Dominio e HTTPS

La soluzione consigliata è **DuckDNS + Certbot DNS-01**:

- dominio gratuito tipo `nome.duckdns.org`;
- certificato HTTPS gratuito Let's Encrypt;
- nessuna porta aperta oltre la `443`;
- URL stabile per i QR stampati.

Installazione DuckDNS + Certbot:

```bash
mkdir -p ~/duckdns
sudo apt install -y certbot python3-certbot-dns-duckdns

(crontab -l 2>/dev/null; echo '*/5 * * * * curl -s "https://www.duckdns.org/update?domains=NOME&token=TOKEN&ip="') | crontab -

sudo mkdir -p /etc/letsencrypt/duckdns
printf 'dns_duckdns_token = TOKEN\n' | sudo tee /etc/letsencrypt/duckdns/duckdns.ini
sudo chmod 600 /etc/letsencrypt/duckdns/duckdns.ini

sudo certbot certonly --dns-duckdns \
  --dns-duckdns-credentials /etc/letsencrypt/duckdns/duckdns.ini \
  -d NOME.duckdns.org
```

Sul router, inoltra la porta TCP `443` verso l'indirizzo IP del Raspberry sulla porta `443`.

Se la rete scolastica usa CGNAT o blocca il port forwarding, usare **Cloudflare Tunnel** con un dominio gratuito aggiunto a Cloudflare DNS.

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
│   └── apache-colloqui.conf
├── install-apache.sh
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
- **Area admin:** può essere nascosta con `ADMIN_KEY`; dopo il logout serve di nuovo `/login_admin?k=CHIAVE`.
- **Difese per sito pubblico:** verifica `Origin`, richiesta JSON, confronto a tempo costante e rate limit per la chiave admin, rigenerazione dell'ID sessione a login/logout, `PUBLIC_MODE` fail-closed, rate limit condiviso per IP (solo hash giornaliero), cookie `Secure`/`HttpOnly`/`SameSite=Lax`, header CSP/HSTS/X-Frame-Options, `ServerTokens Prod`, `TraceEnable Off`, `expose_php off`, blocco di file nascosti e `.db`.
- **Nessun IP nei log:** Apache non scrive l'access log con gli indirizzi delle famiglie.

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
