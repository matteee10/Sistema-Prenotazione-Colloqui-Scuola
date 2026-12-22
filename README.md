# Sistema Prenotazione Colloqui Scuola

![Node.js](https://img.shields.io/badge/Node.js-22%2B-339933?logo=node.js&logoColor=white)
![Zero Dependencies](https://img.shields.io/badge/dependencies-0-brightgreen)
![SQLite](https://img.shields.io/badge/database-SQLite%20(node%3Asqlite)-003B57?logo=sqlite&logoColor=white)
![Deployment](https://img.shields.io/badge/deploy-LAN%20%2F%20Raspberry%20Pi-C51A4A?logo=raspberrypi&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-blue)

Sistema locale per la gestione digitale delle file dei colloqui scuola-famiglia.

- **Niente app da installare**: i genitori inquadrano semplicemente un QR code.
- **Niente cloud, niente account**: tutto gira sulla rete locale della scuola (es. Raspberry Pi 5).
- **Privacy by design**: sulle schermate pubbliche compaiono solo numeri progressivi (es. `P04`), mai nomi.
- **Zero costi ricorrenti**: basato su Node.js nativo e SQLite locale, senza dipendenze npm esterne.

---

## Indice

- [Come funziona](#come-funziona)
- [Requisiti](#requisiti)
- [Avvio rapido (sviluppo / test locale)](#avvio-rapido-sviluppo--test-locale)
- [Installazione su Raspberry Pi 5 (rete scuola)](#installazione-su-raspberry-pi-5-rete-scuola)
- [Variabili d'ambiente](#variabili-dambiente)
- [Struttura del progetto](#struttura-del-progetto)
- [Privacy, dati e sicurezza](#privacy-dati-e-sicurezza)
- [Limitazioni note](#limitazioni-note)
- [Licenza](#licenza)

---

## Come funziona

L'aggiornamento in tempo reale avviene tramite **SSE** (Server-Sent Events), con fallback automatico a polling.

- **Famiglie (`/`)**: cercano il docente per nome/aula (o arrivano dal QR con `/?t=ID`), visualizzano il tempo medio del docente (con avvertenza che può variare), prendono un numero con conferma rafforzata (data/ora), monitorano in tempo reale il numero in corso e quante persone hanno davanti, ricevono l'avviso *"sta per toccare a te"* o eventuali richiami del docente, e possono **rinunciare al turno**.
- **Docenti (`/docente`)**: accedono con password alfanumerica, visualizzano coda e tempo medio, impostano lo stato pubblico (**Presente / Assente / Torna subito**), chiamano/saltano/richiamano i numeri e possono **terminare/riaprire i propri colloqui**.
- **Amministrazione (`/admin`)**: accesso con PIN admin (opzionalmente protetto da chiave/tunnel), gestione docenti, generazione e stampa cartelli QR, azzeramento globale delle code, **apertura/chiusura colloqui per tutti**, configurazione **auto reset**, download **backup DB** e cambio PIN admin.

Quando i colloqui sono terminati (per un singolo docente o per tutti), la home mostra un avviso che invita a prenotare tramite il **registro elettronico**.

---

## Requisiti

- **Node.js 22+** (sfrutta il modulo integrato `node:sqlite`)
- Nessuna dipendenza npm esterna

---

## Avvio rapido (sviluppo / test locale)

```bash
git clone https://github.com/TUO-UTENTE/progetto-colloqui.git
cd progetto-colloqui
npm start
```

Apri nel browser:

- **Famiglie:** http://localhost:3000
- **Docenti:** http://localhost:3000/docente
- **Amministrazione:** http://localhost:3000/admin

> **PIN admin iniziale:** `1234` (cambialo subito da `/admin`).
>
> **Area admin nascosta (consigliato):** avvia con `ADMIN_KEY=una-chiave-segreta` e accedi la prima volta da `http://localhost:3000/admin?k=una-chiave-segreta` (imposta un cookie `HttpOnly` sul browser). Senza la chiave, `/admin` risponde `404`.

---

## Installazione su Raspberry Pi 5 (rete scuola)

1. Installa **Node.js 22+** sul Raspberry Pi.
2. Clona o copia il repository sul Raspberry (es. `/home/pi/colloqui`).
3. Avvia il server:
   ```bash
   cd /home/pi/colloqui
   PORT=3000 ADMIN_PIN=1234 npm start
   ```
4. Annota l'indirizzo IP locale del Raspberry (stampato all'avvio dal server, es. `192.168.1.50`).
5. Da un PC sulla stessa rete apri `http://IP_DEL_RASPBERRY:3000/admin`:
   - cambia il PIN admin;
   - crea i docenti (nome, aula, password/PIN);
   - per ogni docente clicca **QR** e stampa il cartello.
6. Appendi i QR fuori dalle aule: i genitori potranno inquadrarli con la fotocamera e prendere il numero.

### Avvio automatico con `systemd` (consigliato)

Nel repository sono inclusi `install/colloqui.service` e `install/install.sh`.

**Installazione rapida:**
```bash
sudo bash install/install.sh /home/pi/colloqui
```

**Installazione manuale:**
Copia `install/colloqui.service` in `/etc/systemd/system/colloqui.service`, personalizza `ADMIN_KEY`, `ADMIN_PIN` e i percorsi, quindi esegui:
```bash
sudo systemctl daemon-reload
sudo systemctl enable --now colloqui
sudo systemctl status colloqui
```

> Dopo il primo accesso cambia il PIN admin da `/admin`. La variabile `ADMIN_PIN` viene usata solo al primo avvio, quando il database è vuoto.

---

## Variabili d'ambiente

| Variabile | Default | Descrizione |
| :--- | :--- | :--- |
| `PORT` | `3000` | Porta HTTP su cui resta in ascolto il server. |
| `HOST` | `0.0.0.0` | Interfaccia di ascolto. |
| `ADMIN_PIN` | `1234` | PIN admin iniziale (usato solo al primo avvio se il DB è vuoto). |
| `ADMIN_KEY` | *(vuoto)* | Se impostata, nasconde `/admin` e `/api/admin/*` (rispondono `404` senza chiave). Accesso iniziale: `/admin?k=CHIAVE`. |
| `DB_PATH` | `data/colloqui.db` | Percorso del file database SQLite. |

---

## Struttura del progetto

```text
progetto-colloqui/
├── server.js            # Server HTTP + API + SSE (Node.js, zero dipendenze)
├── db.js                # Database SQLite (node:sqlite) e logica code
├── package.json
├── install/             # Script di installazione e service file systemd
├── data/                # colloqui.db (creato automaticamente, ignorato da git)
└── public/
    ├── index.html       # Pagina famiglie (prendi numero / stato coda)
    ├── teacher.html     # Pagina docente (login, gestione coda)
    ├── admin.html       # Amministrazione (docenti, QR, reset, backup)
    ├── style.css
    ├── common.js
    └── qrcode.min.js    # Libreria QR locale (generazione offline)
```

---

## Privacy, dati e sicurezza

- **Nessun dato personale raccolto:** alle famiglie non viene richiesto né salvato il nome, ma solo numeri progressivi.
- **Database locale:** tutto è salvato in `data/colloqui.db`.
- **Pulizia e backup:** a fine serata usa **"Azzera TUTTE le code"** in `/admin` (reset + `VACUUM`) oppure scarica un backup pulito tramite **"Scarica backup DB"**. È disponibile anche l'**auto reset** giornaliero (disattivato di default).
- **Solo rete locale:** il sistema è progettato per la LAN scolastica; evita di esporlo direttamente su internet.
- **Protezioni integrate:**
  - Hash password/PIN con `scrypt` (le password docenti non sono esposte alle API admin).
  - Rate limit su login, generazione ticket e cancellazione.
  - Origin check sulle richieste che modificano lo stato e cookie `HttpOnly`.
  - Query SQL parametrizzate e transazioni atomiche per la numerazione dei ticket.
  - Configurazione SQLite con `WAL`, `synchronous` e `busy_timeout`.
  - Idempotenza dei ticket tramite cookie `ctok`.
  - Area admin occultabile con `ADMIN_KEY` (e/o accessibile tramite tunnel SSH).

---

## Limitazioni note

Scelte architetturali volutamente semplici:

- **Sessioni in memoria:** in caso di riavvio del server, docenti e admin devono ripetere il login (i numeri in coda restano al sicuro nel DB).
- **Singolo processo Node.js:** dimensionato per il carico tipico di una scuola durante i colloqui.
- **Broadcast SSE per docente:** più leggero del polling HTTP continuo e limitato agli iscritti del singolo docente.

---

## Licenza

Distribuito con licenza MIT. 