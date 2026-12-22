#!/usr/bin/env bash
set -euo pipefail

# Installazione rapida su Raspberry Pi / Linux con systemd
# Uso:
#   sudo bash install/install.sh /home/pi/colloqui

TARGET_DIR="${1:-/home/pi/colloqui}"
SERVICE_NAME="colloqui"
SERVICE_FILE="/etc/systemd/system/${SERVICE_NAME}.service"
SRC_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [[ $EUID -ne 0 ]]; then
  echo "Esegui come root: sudo bash install/install.sh [cartella_destinazione]" >&2
  exit 1
fi

echo "==> Copio il progetto in: ${TARGET_DIR}"
mkdir -p "${TARGET_DIR}"
# copia file (esclude data DB locale se presente nel sorgente? manteniamo data dir)
rsync -a --exclude 'data/*.db' --exclude 'data/*.db-wal' --exclude 'data/*.db-shm' "${SRC_DIR}/" "${TARGET_DIR}/"

echo "==> Installo il servizio systemd"
cp "${TARGET_DIR}/install/colloqui.service" "${SERVICE_FILE}"

echo "==> Ricarico systemd e avvio il servizio"
systemctl daemon-reload
systemctl enable --now "${SERVICE_NAME}"

echo ""
echo "Servizio installato e avviato."
echo "Controlla lo stato con:  sudo systemctl status ${SERVICE_NAME}"
echo "Log:                     sudo journalctl -u ${SERVICE_NAME} -f"
echo ""
echo "IMPORTANTE:"
echo " - Modifica ADMIN_KEY in ${SERVICE_FILE} (poi: sudo systemctl daemon-reload && sudo systemctl restart ${SERVICE_NAME})"
echo " - Apri l'admin solo con: http://IP_RASPBERRY:3000/admin?k=LA_TUA_CHIAVE_SEGRETA"
