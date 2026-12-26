#!/usr/bin/env bash
set -euo pipefail

# Deploy sicuro su Raspberry Pi (Raspberry Pi OS / Debian):
# Apache + PHP + SQLite, PUBLIC_MODE=1, HTTPS DuckDNS/Certbot, UFW e cron.
# Eseguire dalla radice del repository: sudo bash install/deploy-raspberry.sh
# Opzioni: --rotate-secrets, --help. Variabili d'ambiente opzionali:
# DOMAIN, DUCKDNS_TOKEN, ADMIN_KEY, ADMIN_PIN, TRUST_PROXY=1, EMAIL, HARDEN_SSH=1, SSH_PORT.

SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEST=/var/www/colloqui
ENV_DIR=/etc/colloqui
ENV_CONF="$ENV_DIR/colloqui-env.conf"
ENV_SH="$ENV_DIR/colloqui-env.sh"
DUCKDNS_INI="$ENV_DIR/duckdns.ini"
LOG_PREFIX="[colloqui-deploy]"

log()  { printf '%s %s\n' "$LOG_PREFIX" "$*"; }
warn() { printf '%s ATTENZIONE: %s\n' "$LOG_PREFIX" "$*" >&2; }
fail() { printf '%s ERRORE: %s\n' "$LOG_PREFIX" "$*" >&2; exit 1; }

ROTATE=0
for arg in "$@"; do
  case "$arg" in
    --rotate-secrets) ROTATE=1 ;;
    --help|-h)
      sed -n '4,8p' "$0"
      exit 0 ;;
    *) fail "Opzione sconosciuta: $arg" ;;
  esac
done

[[ $EUID -eq 0 ]] || fail "Eseguire come root: sudo bash install/deploy-raspberry.sh"
[[ -f "$SRC/public/index.php" && -f "$SRC/php/db.php" && -f "$SRC/install/apache-colloqui.conf" ]] \
  || fail "Avviare lo script dalla radice del repository clonato."

# --- Dati richiesti -------------------------------------------------------
read_value() {
  local var="$1" prompt="$2" default="${3:-}"
  local current="${!var:-}"
  if [[ -n "$current" ]]; then return; fi
  if [[ -t 0 ]]; then
    if [[ -n "$default" ]]; then
      read -r -p "$prompt [$default]: " current
      current="${current:-$default}"
    else
      read -r -p "$prompt: " current
    fi
  else
    current="$default"
    [[ -n "$current" ]] || fail "Valore richiesto per $var (esegui lo script in modo interattivo o passa la variabile d'ambiente)."
  fi
  printf -v "$var" '%s' "$current"
}

DOMAIN="${DOMAIN:-}"
while [[ ! "$DOMAIN" =~ ^[A-Za-z0-9-]+(\.duckdns\.org)?$ ]]; do
  read_value DOMAIN "Nome dominio DuckDNS (es. ittfermi.duckdns.org)"
  DOMAIN="${DOMAIN%.duckdns.org}.duckdns.org"
done
DUCKDNS_NAME="${DOMAIN%.duckdns.org}"

read_value DUCKDNS_TOKEN "Token DuckDNS (lo trovi su duckdns.org)" ""
[[ "$DUCKDNS_TOKEN" =~ ^[A-Za-z0-9-]+$ ]] || fail "Token DuckDNS non valido."

gen_key() { openssl rand -hex 24; }
gen_pin() {
  local pin
  pin="$(openssl rand -base64 32 | tr -dc '0-9' | head -c 8)"
  [[ ${#pin} -eq 8 && "$pin" != "1234" ]] || gen_pin
  printf '%s' "$pin"
}

if [[ -s "$ENV_SH" && $ROTATE -eq 0 ]]; then
  # Rieseguito su un'installazione esistente: mantieni i segreti gia' in uso.
  # shellcheck disable=SC1090
  . "$ENV_SH"
  log "Segreti esistenti mantenuti (per rigenerarli: --rotate-secrets)."
else
  read_value ADMIN_KEY "Chiave segreta per /login_admin (invio = genera)" "$(gen_key)"
  read_value ADMIN_PIN "PIN amministratore iniziale, 6-20 cifre (invio = genera)" "$(gen_pin)"
fi
[[ "$ADMIN_KEY" =~ ^[A-Za-z0-9_.-]{16,128}$ ]] || fail "ADMIN_KEY deve avere 16-128 caratteri alfanumerici, _ . o -."
[[ "$ADMIN_PIN" =~ ^[0-9]{6,20}$ && "$ADMIN_PIN" != "1234" ]] || fail "ADMIN_PIN deve essere numerico (6-20 cifre) e diverso da 1234."

# --- Pacchetti ------------------------------------------------------------
log "Installazione pacchetti..."
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq apache2 php libapache2-mod-php php-sqlite3 certbot ufw curl openssl

if ! dpkg -s python3-certbot-dns-duckdns >/dev/null 2>&1; then
  apt-get install -y -qq python3-certbot-dns-duckdns || {
    warn "Plugin apt non disponibile: installazione via pip."
    apt-get install -y -qq python3-pip
    python3 -m pip install --break-system-packages -q certbot-dns-duckdns
  }
fi

a2enmod -q rewrite headers ssl env

# --- DuckDNS e certificato Let's Encrypt (DNS-01, porta 80 chiusa) --------
log "Configurazione DuckDNS e certificato HTTPS..."
install -d -m 700 "$ENV_DIR"
cat > "$DUCKDNS_INI" <<EOF
DUCKDNS_DOMAIN="$DUCKDNS_NAME"
DUCKDNS_TOKEN="$DUCKDNS_TOKEN"
EOF
chmod 600 "$DUCKDNS_INI"

cat > "$ENV_DIR/duckdns-update.sh" <<'EOF'
#!/usr/bin/env bash
set -euo pipefail
. /etc/colloqui/duckdns.ini
curl -fsS --max-time 15 "https://www.duckdns.org/update?domains=${DUCKDNS_DOMAIN}&token=${DUCKDNS_TOKEN}&ip=" >/dev/null
EOF
chmod 700 "$ENV_DIR/duckdns-update.sh"
"$ENV_DIR/duckdns-update.sh" || fail "Aggiornamento DuckDNS non riuscito: controlla dominio e token."

install -d -m 700 /etc/letsencrypt/duckdns
printf 'dns_duckdns_token = %s\n' "$DUCKDNS_TOKEN" > /etc/letsencrypt/duckdns/duckdns.ini
chmod 600 /etc/letsencrypt/duckdns/duckdns.ini

CERT_ARGS=(--dns-duckdns --dns-duckdns-credentials /etc/letsencrypt/duckdns/duckdns.ini --non-interactive --agree-tos -d "$DOMAIN")
if [[ -n "${EMAIL:-}" ]]; then
  CERT_ARGS+=(--email "$EMAIL")
else
  CERT_ARGS+=(--register-unsafely-without-email)
fi

if [[ ! -f "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" ]]; then
  sleep 3
  certbot certonly "${CERT_ARGS[@]}" || fail "Certbot non e' riuscito a emettere il certificato."
else
  log "Certificato gia' presente: verifico il rinnovo."
  certbot renew --quiet --dns-duckdns --dns-duckdns-credentials /etc/letsencrypt/duckdns/duckdns.ini || true
fi
systemctl enable --now certbot.timer >/dev/null 2>&1 || warn "Controlla il rinnovo automatico dei certificati."

# --- Segreti dell'applicazione (fuori dalla document root) ---------------
# shellcheck disable=SC1090
. "$ENV_SH" 2>/dev/null || true
if [[ $ROTATE -eq 1 || ! -s "$ENV_CONF" ]]; then
  {
    printf 'SetEnv PUBLIC_MODE "1"\n'
    printf 'SetEnv ADMIN_KEY "%s"\n' "$ADMIN_KEY"
    printf 'SetEnv ADMIN_PIN "%s"\n' "$ADMIN_PIN"
    [[ "${TRUST_PROXY:-0}" == "1" ]] && printf 'SetEnv TRUST_PROXY "1"\n'
  } > "$ENV_CONF"
  {
    printf 'export PUBLIC_MODE=1\n'
    printf "export ADMIN_KEY='%s'\n" "$ADMIN_KEY"
    printf "export ADMIN_PIN='%s'\n" "$ADMIN_PIN"
    [[ "${TRUST_PROXY:-0}" == "1" ]] && printf 'export TRUST_PROXY=1\n'
  } > "$ENV_SH"
fi
chmod 600 "$ENV_CONF" "$ENV_SH"

# --- File dell'applicazione (database esistente preservato) --------------
log "Installazione file in $DEST..."
install -d -o www-data -g www-data -m 750 "$DEST/data"
cp -a "$SRC/public" "$SRC/php" "$SRC/install" "$DEST/"
chown -R root:root "$DEST/public" "$DEST/php" "$DEST/install"
chown -R www-data:www-data "$DEST/data"
chmod 750 "$DEST/data"

# --- Apache ---------------------------------------------------------------
log "Attivazione VirtualHost HTTPS..."
sed "s/__DOMAIN__/$DOMAIN/g" "$SRC/install/apache-colloqui.conf" > /etc/apache2/sites-available/colloqui.conf
chmod 644 /etc/apache2/sites-available/colloqui.conf
a2dissite 000-default.conf >/dev/null 2>&1 || true
a2ensite colloqui.conf >/dev/null
apache2ctl configtest || fail "Configurazione Apache non valida."
systemctl enable --now apache2 >/dev/null
systemctl reload apache2

# --- Cron: auto-reset e backup locale ------------------------------------
add_cron() {
  local line="$1" tmp
  tmp="$(mktemp)"
  (crontab -l 2>/dev/null || true) | grep -Fxv "$line" > "$tmp" || true
  printf '%s\n' "$line" >> "$tmp"
  crontab "$tmp"
  rm -f "$tmp"
}
add_cron '*/5 * * * * /bin/bash /etc/colloqui/duckdns-update.sh >/dev/null 2>&1'
add_cron '* * * * * . /etc/colloqui/colloqui-env.sh; php /var/www/colloqui/php/cron.php'
add_cron '30 23 * * * /bin/bash /var/www/colloqui/install/backup.sh'

# --- Firewall: solo SSH e HTTPS ------------------------------------------
SSH_PORT="${SSH_PORT:-22}"
log "Configurazione UFW (SSH $SSH_PORT + HTTPS 443)..."
ufw default deny incoming >/dev/null
ufw default allow outgoing >/dev/null
ufw limit "${SSH_PORT}/tcp" comment 'SSH' >/dev/null
ufw allow 443/tcp comment 'Colloqui HTTPS' >/dev/null
ufw --force enable >/dev/null

# --- SSH con chiave (opzionale, mai senza chiave già autorizzata) --------
if [[ "${HARDEN_SSH:-0}" == "1" ]]; then
  if ! command -v sshd >/dev/null 2>&1; then
    warn "openssh-server non installato: hardening SSH saltato."
  elif [[ -s /root/.ssh/authorized_keys || -s "$HOME/.ssh/authorized_keys" ]]; then
    cat > /etc/ssh/sshd_config.d/99-colloqui-hardening.conf <<'EOF'
PubkeyAuthentication yes
PasswordAuthentication no
KbdInteractiveAuthentication no
PermitRootLogin prohibit-password
EOF
    chmod 600 /etc/ssh/sshd_config.d/99-colloqui-hardening.conf
    if sshd -t; then
      systemctl reload ssh || systemctl reload sshd
      log "Accesso SSH limitato alle chiavi."
    else
      rm -f /etc/ssh/sshd_config.d/99-colloqui-hardening.conf
      warn "Configurazione SSH non valida: ripristinata, nessun blocco applicato."
    fi
  else
    warn "HARDEN_SSH=1 richiesto ma nessuna chiave autorizzata: aggiungi la chiave e riesegui."
  fi
fi

# --- Verifica finale -----------------------------------------------------
log "Verifica del sito pubblico..."
HEALTH="$(curl -fsS --max-time 20 "https://$DOMAIN/api/health" || true)"
[[ "$HEALTH" == *'"ok":true'* ]] || fail "Verifica HTTPS fallita: controlla DNS, port forwarding 443 e 'systemctl status apache2'."
GATE="$(curl -s -o /dev/null -w '%{http_code}' --max-time 15 "https://$DOMAIN/login_admin" || true)"
[[ "$GATE" == "404" ]] || warn "/login_admin senza chiave ha risposto $GATE (atteso 404)."

log "DEPLOY COMPLETATO"
printf '\n  Sito famiglie:   https://%s/\n' "$DOMAIN"
printf '  Schermo TV:      https://%s/tv\n' "$DOMAIN"
printf '  Login docenti:   https://%s/login_docente\n' "$DOMAIN"
printf '  Login admin:     https://%s/login_admin?k=%s\n' "$DOMAIN" "$ADMIN_KEY"
printf '  PIN iniziale:    %s (cambialo subito da /admin)\n\n' "$ADMIN_PIN"
log "Segreti salvati solo in $ENV_CONF e $ENV_SH (root:root, 600)."
log "Backup giornalieri in /var/backups/colloqui (ultimi 7 giorni)."
