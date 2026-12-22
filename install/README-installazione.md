# Installazione su Raspberry Pi (systemd)

Questa cartella contiene i file pronti per avviare "Progetto Colloqui" come servizio.

## Opzione A — installazione automatica

```bash
# dalla cartella del progetto
sudo bash install/install.sh /home/pi/colloqui
```

Lo script copia il progetto in `/home/pi/colloqui`, installa il servizio e lo avvia.

## Opzione B — manuale

1. Copia il progetto sul Raspberry (es. `/home/pi/colloqui`).
2. Copia il service file:

   ```bash
   sudo cp /home/pi/colloqui/install/colloqui.service /etc/systemd/system/colloqui.service
   ```

3. Modifica il file `/etc/systemd/system/colloqui.service`:
   - `WorkingDirectory` / `User` (se diverso da `pi`)
   - `ADMIN_PIN` (PIN iniziale admin)
   - `ADMIN_KEY` (**importante**: chiave segreta per nascondere l'admin)

4. Abilita e avvia:

   ```bash
   sudo systemctl daemon-reload
   sudo systemctl enable --now colloqui
   sudo systemctl status colloqui
   ```

## Accesso area admin (nascosta)

Se `ADMIN_KEY` è impostata, `/admin` **non è visibile** senza la chiave (risponde 404).

Per entrare la prima volta dal browser dell'amministratore:

```
http://IP_RASPBERRY:3000/admin?k=LA_TUA_CHIAVE_SEGRETA
```

Questo imposta un cookie locale sul browser; poi puoi usare `/admin` normalmente su quel browser.
Per "nasconderlo" di nuovo, cancella i cookie del sito o usa una finestra privata.

## Tunnel (consigliato per accesso admin remoto/ultra-riservato)

Se vuoi che l'admin sia raggiungibile solo via tunnel (e non dalla LAN), puoi:

- tenere il servizio in ascolto solo su localhost: `Environment=HOST=127.0.0.1`
- esporre la porta pubblica/famiglie con un reverse proxy locale oppure usare un tunnel solo per l'admin.

Esempio semplice con SSH tunnel (dal PC admin):

```bash
ssh -L 3000:127.0.0.1:3000 pi@IP_RASPBERRY
# poi apri http://localhost:3000/admin?k=LA_TUA_CHIAVE_SEGRETA
```

In questo modo la pagina admin è raggiungibile solo da chi ha accesso SSH al Raspberry.
(Le pagine per famiglie/docenti, se servono sulla rete Wi‑Fi della scuola, richiedono `HOST=0.0.0.0`; in quel caso la protezione pratica è la `ADMIN_KEY` + il fatto che `/admin` risponde 404 senza chiave.)
