<?php
require_once __DIR__ . '/../php/auth.php';
// Gate segreto opzionale: ?k=CHIAVE lo salva in sessione.
// Verifica la chiave con confronto a tempo costante; qualsiasi altro valore => 404.
if (ADMIN_KEY !== '' && !adminGateValid()) { http_response_code(404); exit('Pagina non trovata'); }
?>
<!doctype html>
<html lang="it">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%230f766e'/%3E%3Ctext x='32' y='44' font-size='38' font-family='sans-serif' font-weight='800' fill='white' text-anchor='middle'%3EC%3C/text%3E%3C/svg%3E">
  <title>Amministrazione - Colloqui</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <header class="topbar no-print">
    <div class="topbar-inner">
      <div class="brand">
        <div class="brand-mark">C</div>
        <div>
          <h1>Colloqui scuola-famiglia</h1>
          <p>Amministrazione</p>
        </div>
      </div>
      <nav class="topbar-nav">
        <a href="/">Famiglie</a>
        <a href="/docente">Area docente</a>
        <a href="/admin" class="is-active">Amministrazione</a>
        <a href="/tv">Schermo TV</a>
      </nav>
    </div>
  </header>

  <main class="page">
    <div class="hero no-print">
      <span class="hero-kicker">Pannello di controllo</span>
      <h2>Amministrazione</h2>
      <p>Configura i docenti, genera i QR code da stampare e azzera le code a fine serata.</p>
    </div>

    <div id="notice" class="notice no-print" style="display:none"></div>

    <!-- LOGIN -->
    <section class="card card-accent login-wrap no-print" id="loginCard">
      <div class="card-header">
        <div class="card-title">
          <span class="step-badge">★</span>
          <div>
            <h3>Accesso amministratore</h3>
            <p>Inserisci il PIN admin per gestire il sistema.</p>
          </div>
        </div>
      </div>
      <div class="field">
        <label for="adminPin">PIN amministratore</label>
        <div class="input-wrap">
          <span class="input-icon" aria-hidden="true">✦</span>
          <input type="password" id="adminPin" inputmode="numeric" autocomplete="current-password" placeholder="PIN admin">
        </div>
        <div class="help">PIN iniziale predefinito: <span class="mono">1234</span> (cambialo dopo il primo accesso). Se l'area admin è protetta da chiave, apri questa pagina con il link riservato fornito alla scuola.</div>
      </div>
      <button class="btn btn-primary btn-block" id="loginBtn">Entra</button>
    </section>

    <!-- DASHBOARD -->
    <div id="dashboard" style="display:none">

      <div class="card card-accent no-print">
        <div class="card-header">
          <div class="card-title">
            <span class="step-badge">◈</span>
            <div>
              <h3>Stato sistema</h3>
              <p id="networkInfo">Rilevamento indirizzo di rete...</p>
            </div>
          </div>
          <div class="btn-row">
            <button class="btn btn-secondary btn-sm" id="refreshBtn">Aggiorna</button>
            <button class="btn btn-ghost btn-sm" id="logoutBtn">Esci</button>
          </div>
        </div>
        <div class="status-board">
          <div class="stat">
            <div class="stat-label">Docenti attivi</div>
            <div class="stat-value" id="statTeachers">0</div>
            <div class="stat-sub">configurati</div>
          </div>
          <div class="stat">
            <div class="stat-label">In attesa ora</div>
            <div class="stat-value" id="statWaiting">0</div>
            <div class="stat-sub">totale in coda</div>
          </div>
          <div class="stat">
            <div class="stat-label">Colloqui fatti</div>
            <div class="stat-value is-muted" id="statDone">0</div>
            <div class="stat-sub">numeri chiusi</div>
          </div>
        </div>
      </div>

      <div class="card card-accent no-print">
        <div class="card-header">
          <div class="card-title">
            <span class="step-badge">+</span>
            <div>
              <h3>Aggiungi docente</h3>
              <p>Crea un docente con una password che userà per chiamare i numeri.</p>
            </div>
          </div>
        </div>
        <div class="grid-2">
          <div class="field">
            <label for="newName">Nome docente *</label>
            <div class="input-wrap">
              <span class="input-icon" aria-hidden="true">◉</span>
              <input type="text" id="newName" placeholder="Es. Prof. Rossi">
            </div>
          </div>
          <div class="field">
            <label for="newRoom">Aula / locale</label>
            <div class="input-wrap">
              <span class="input-icon" aria-hidden="true">⌖</span>
              <input type="text" id="newRoom" placeholder="Es. Aula 12">
            </div>
          </div>
        </div>
        <div class="grid-2">
          <div class="field">
            <label for="newPassword">Password docente *</label>
            <div class="input-wrap">
              <span class="input-icon" aria-hidden="true">✦</span>
              <input type="text" id="newPassword" placeholder="Es. Rossi2026!" autocomplete="off">
            </div>
            <div class="help">Minimo 6 caratteri, con lettere e almeno un numero o simbolo. Il docente la userà per entrare in /docente.</div>
          </div>
          <div class="field">
            <label for="newStatus">Stato iniziale</label>
            <select id="newStatus">
              <option value="presente">Presente</option>
              <option value="assente">Assente</option>
              <option value="torna_subito">Torna subito</option>
            </select>
          </div>
        </div>
        <div class="btn-row">
          <button class="btn btn-primary" id="addTeacherBtn">Aggiungi docente</button>
        </div>
      </div>

      <div class="card no-print">
        <div class="card-header">
          <div>
            <h3>Elenco docenti</h3>
            <p>Modifica, disattiva o genera il QR code per ogni docente.</p>
          </div>
        </div>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Docente</th>
                <th>Aula</th>
                <th>Password</th>
                <th>Stato coda</th>
                <th>Presenza</th>
                <th>Colloqui</th>
                <th>Azioni</th>
              </tr>
            </thead>
            <tbody id="teachersBody">
              <tr><td colspan="7" class="muted">Caricamento...</td></tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- QR / print area -->
      <div class="card print-area" id="qrCard" style="display:none">
        <div class="card-header">
          <div>
            <h3 id="qrTitle">QR code docente</h3>
            <p id="qrSubtitle">Stampalo e appendilo fuori dall'aula.</p>
          </div>
          <div class="btn-row no-print">
            <button class="btn btn-primary" id="printQrBtn">Stampa QR</button>
            <button class="btn btn-secondary" id="closeQrBtn">Chiudi</button>
          </div>
        </div>
        <div class="qr-panel">
          <div class="qr-box">
            <div id="qrCode"></div>
          </div>
          <div class="qr-panel-info">
            <p style="margin-top:0;"><strong>Link per le famiglie:</strong></p>
            <div class="qr-url mono" id="qrUrl"></div>
            <p class="small muted" style="margin-bottom:6px;">Suggerimento: stampa questo riquadro e scrivi a mano il nome dell'aula in grande. Le famiglie inquadrano il QR con la fotocamera e si apre la pagina per prendere il numero.</p>
            <div class="field no-print" style="margin-top:16px;">
              <label for="qrBaseUrl">Indirizzo base (modifica se necessario)</label>
              <input type="text" id="qrBaseUrl" placeholder="https://nome.duckdns.org">
              <div class="help">Lascia vuoto per usare l'indirizzo pubblico HTTPS del sito, oppure inserisci l'IP del Raspberry se i genitori sono solo in rete locale.</div>
            </div>
            <div class="btn-row no-print">
              <button class="btn btn-secondary btn-sm" id="regenQrBtn">Rigenera QR con questo indirizzo</button>
            </div>
          </div>
        </div>
      </div>

      <div class="card card-accent no-print">
        <div class="card-header">
          <div class="card-title">
            <span class="step-badge">▣</span>
            <div>
              <h3>Schermo TV all'ingresso</h3>
              <p>Mostra il QR code a schermo intero: le famiglie inquadrano e arrivano sul sito.</p>
            </div>
          </div>
          <div class="btn-row">
            <a class="btn btn-primary btn-sm" href="/tv" target="_blank" rel="noopener">Apri schermo TV</a>
          </div>
        </div>
        <div class="field" style="max-width:520px; margin-bottom:0;">
          <label for="publicUrlInput">Indirizzo pubblico del QR (opzionale)</label>
          <div class="input-wrap">
            <span class="input-icon" aria-hidden="true">↗</span>
            <input type="text" id="publicUrlInput" placeholder="https://nome.duckdns.org">
          </div>
          <div class="help">Se vuoto, la pagina /tv usa l'indirizzo con cui è aperta. Impostalo se la TV è collegata in locale ma il QR deve portare al dominio pubblico HTTPS.</div>
        </div>
        <div class="btn-row" style="margin-top:14px;">
          <button class="btn btn-secondary btn-sm" id="savePublicUrlBtn">Salva indirizzo pubblico</button>
          <span class="small muted" id="publicUrlStatus"></span>
        </div>
      </div>

      <div class="card card-danger no-print">
        <div class="card-header">
          <div class="card-title">
            <span class="step-badge amber">!</span>
            <div>
              <h3>Operazioni di fine colloqui</h3>
              <p>Azzeramento, sicurezza e impostazioni.</p>
            </div>
          </div>
        </div>
        <div class="btn-row" style="margin-bottom:20px;">
          <button class="btn btn-danger" id="resetAllBtn">Azzera TUTTE le code</button>
          <span class="small muted">Cancella tutti i numeri di tutti i docenti (da fare a fine serata).</span>
        </div>
        <div class="divider"></div>
        <div class="btn-row" style="margin-bottom:20px;">
          <button class="btn btn-danger" id="endAllBtn">Fine colloqui per TUTTI</button>
          <button class="btn btn-secondary" id="reopenAllBtn">Riapri colloqui per TUTTI</button>
          <span class="small muted">La home mostrerà l'avviso di fine colloqui con invito a prenotare tramite il registro.</span>
        </div>
        <div class="divider"></div>
        <div class="btn-row" style="margin-bottom:20px;">
          <button class="btn btn-secondary" id="backupBtn">Scarica backup DB</button>
          <span class="small muted">Scarica una copia pulita del database (utile prima della cancellazione finale).</span>
        </div>
        <div class="divider"></div>
        <h4 style="margin:0 0 10px; color:#334155;">Auto reset programmato</h4>
        <div class="grid-2">
          <div class="field">
            <label for="autoResetEnabled">Abilita azzeramento automatico</label>
            <select id="autoResetEnabled">
              <option value="0">Disabilitato</option>
              <option value="1">Abilitato</option>
            </select>
          </div>
          <div class="field">
            <label for="autoResetTime">Orario (HH:MM)</label>
            <input type="text" id="autoResetTime" placeholder="Es. 23:30">
            <div class="help">Esegue una sola volta al giorno (data locale). Azzera le code, non chiude i colloqui.</div>
          </div>
        </div>
        <div class="btn-row" style="margin-bottom:20px;">
          <button class="btn btn-secondary" id="saveAutoResetBtn">Salva impostazioni auto reset</button>
          <span class="small muted" id="autoResetStatus"></span>
        </div>
        <div class="divider"></div>
        <h4 style="margin:0 0 10px; color:#334155;">Cambia PIN amministratore</h4>
        <div class="grid-2">
          <div class="field">
            <label for="curAdminPin">PIN attuale</label>
            <input type="password" id="curAdminPin" inputmode="numeric">
          </div>
          <div class="field">
            <label for="newAdminPin">Nuovo PIN (4-8 cifre)</label>
            <input type="password" id="newAdminPin" inputmode="numeric">
          </div>
        </div>
        <button class="btn btn-secondary" id="changeAdminPinBtn">Cambia PIN admin</button>
      </div>
    </div>

    <p class="footer-note no-print">Sistema locale. I dati restano nel Raspberry Pi della scuola. Nessun account, nessun cloud.</p>
  </main>

  <script src="/qrcode.min.js"></script>
  <script src="/common.js"></script>
  <script>
    let teachers = [];
    let currentQrTeacher = null;
    let baseUrl = '';

    async function login() {
      clearNotice($('notice'));
      const pin = $('adminPin').value;
      if (!pin) { showNotice($('notice'), 'Inserisci il PIN admin.', 'warn'); return; }
      setLoading($('loginBtn'), true, 'Accesso...');
      try {
        await API.post('/api/admin/login', { pin });
        $('adminPin').value = '';
        await showDashboard();
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      } finally {
        setLoading($('loginBtn'), false);
      }
    }

    async function logout() {
      try { await API.post('/api/logout', {}); } catch {}
      $('dashboard').style.display = 'none';
      $('loginCard').style.display = 'block';
    }

    async function showDashboard() {
      $('loginCard').style.display = 'none';
      $('dashboard').style.display = 'block';
      await Promise.all([loadTeachers(), loadStats(), loadInfo(), loadAutoResetConfig()]);
    }

    async function loadStats() {
      try {
        const data = await API.get('/api/admin/stats');
        $('statTeachers').textContent = data.stats.activeTeachers;
        $('statWaiting').textContent = data.stats.waiting;
        $('statDone').textContent = data.stats.done;
      } catch (e) { /* ignore */ }
    }

    async function loadPublicUrl() {
      try {
        const s = await API.get('/api/settings');
        $('publicUrlInput').value = s.publicUrl || '';
      } catch { /* ignora */ }
    }

    async function savePublicUrl() {
      clearNotice($('notice'));
      const url = $('publicUrlInput').value.trim();
      setLoading($('savePublicUrlBtn'), true, 'Salvataggio...');
      try {
        await API.post('/api/admin/settings', { publicUrl: url });
        $('publicUrlStatus').textContent = 'Salvato.';
        showNotice($('notice'), 'Indirizzo pubblico aggiornato.', 'success');
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      } finally {
        setLoading($('savePublicUrlBtn'), false);
      }
    }

    async function loadInfo() {
      try {
        await loadPublicUrl();
        const info = await API.get('/api/info');
        const urls = info.urls || [];
        if (urls.length > 0) {
          baseUrl = urls[0];
          $('networkInfo').innerHTML = 'Apri da telefono sulla rete Wi‑Fi della scuola: <span class="mono">' + escapeHtml(urls[0]) + '</span>'
            + (urls.length > 1 ? '<br><span class="small muted">Altri indirizzi: ' + urls.slice(1).map(u => escapeHtml(u)).join(', ') + '</span>' : '');
          $('qrBaseUrl').value = baseUrl;
        } else {
          baseUrl = location.origin;
          $('networkInfo').textContent = 'Indirizzo: ' + location.origin;
          $('qrBaseUrl').value = baseUrl;
        }
      } catch {
        baseUrl = location.origin;
        $('qrBaseUrl').value = baseUrl;
      }
    }

    async function loadTeachers() {
      const data = await API.get('/api/admin/teachers');
      teachers = data.teachers || [];
      renderTeachers();
      $('statTeachers').textContent = String(teachers.filter(t => t.active).length);
    }

    function renderTeachers() {
      const tbody = $('teachersBody');
      if (teachers.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="muted">Nessun docente. Aggiungine uno qui sopra.</td></tr>';
        return;
      }
      tbody.innerHTML = teachers.map(t => {
        const initials = escapeHtml(t.name.replace(/^(prof\.?|prof\.ssa|sig\.?|sig\.ra|dott\.?|dott\.ssa)\s*/i, '')
          .trim().split(/\s+/).map(w => w[0] || '').join('').slice(0, 2).toUpperCase() || 'D');
        return `
        <tr>
          <td><div class="cell-teacher"><span class="avatar" aria-hidden="true">${initials}</span><strong>${escapeHtml(t.name)}</strong></div></td>
          <td>${escapeHtml(t.room || '—')}</td>
          <td><span class="pill pill-gray">Impostata</span></td>
          <td>${t.active ? '<span class="pill pill-green">Attivo</span>' : '<span class="pill pill-gray">Disattivo</span>'}</td>
          <td>${statusPill(t.status || 'presente')}</td>
          <td>${Number(t.colloquiOpen) === 1 ? '<span class="pill pill-green">Aperti</span>' : '<span class="pill pill-red">Terminati</span>'}</td>
          <td class="actions-cell">
            <div class="btn-row" style="gap:6px;">
              <button class="btn btn-secondary btn-sm" data-action="qr" data-id="${t.id}">QR</button>
              <button class="btn btn-secondary btn-sm" data-action="edit" data-id="${t.id}">Modifica</button>
              <button class="btn btn-secondary btn-sm" data-action="status" data-id="${t.id}">Stato</button>
              <button class="btn btn-secondary btn-sm" data-action="toggle" data-id="${t.id}">${t.active ? 'Disattiva' : 'Attiva'}</button>
              <button class="btn btn-danger btn-sm" data-action="delete" data-id="${t.id}">Elimina</button>
            </div>
          </td>
        </tr>
      `;
      }).join('');
    }

    function validPassword(pw) {
      return pw.length >= 6 && /[A-Za-z]/.test(pw) && /[^A-Za-z\s]/.test(pw);
    }

    async function addTeacher() {
      clearNotice($('notice'));
      const name = $('newName').value.trim();
      const room = $('newRoom').value.trim();
      const password = $('newPassword').value.trim();
      const status = $('newStatus').value;
      if (!name) { showNotice($('notice'), 'Inserisci il nome del docente.', 'warn'); return; }
      if (!validPassword(password)) { showNotice($('notice'), 'La password deve avere almeno 6 caratteri e contenere lettere e almeno un numero o simbolo.', 'warn'); return; }
      setLoading($('addTeacherBtn'), true, 'Salvataggio...');
      try {
        await API.post('/api/admin/teachers', { name, room, password, status });
        $('newName').value = '';
        $('newRoom').value = '';
        $('newPassword').value = '';
        $('newStatus').value = 'presente';
        showNotice($('notice'), `Docente "${name}" aggiunto.`, 'success');
        await loadTeachers();
        await loadStats();
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      } finally {
        setLoading($('addTeacherBtn'), false);
      }
    }

    function showQr(teacher) {
      currentQrTeacher = teacher;
      const base = ($('qrBaseUrl').value.trim() || baseUrl || location.origin).replace(/\/+$/, '');
      const url = `${base}/?t=${teacher.id}`;
      $('qrTitle').textContent = `Cartello QR: ${teacher.name}`;
      $('qrSubtitle').textContent = teacher.room ? `Aula/locale: ${teacher.room} — stampa il cartello e appendilo fuori dall'aula.` : 'Stampa il cartello e appendilo fuori dall\'aula.';
      $('qrUrl').textContent = url;
      $('qrCode').innerHTML = '';
      const oldHeader = $('qrCard').querySelector('.print-header');
      if (oldHeader) oldHeader.remove();

      const printHeader = document.createElement('div');
      printHeader.className = 'print-header no-screen';
      printHeader.innerHTML = `
        <div class="print-school">COLLIQUI SCUOLA-FAMIGLIA</div>
        <div class="print-teacher">${escapeHtml(teacher.name)}</div>
        <div class="print-room">${teacher.room ? escapeHtml(teacher.room) : ''}</div>
      `;
      const printSteps = document.createElement('div');
      printSteps.className = 'print-steps no-screen';
      printSteps.innerHTML = `
        <ol>
          <li>Inquadra il QR con la fotocamera del telefono</li>
          <li>Scegli il docente (se richiesto) e premi <strong>Prendi numero</strong></li>
          <li>Tieni la pagina aperta: vedrai quando tocca a te</li>
        </ol>
      `;
      $('qrCard').insertBefore(printHeader, $('qrCard').firstChild);
      $('qrCode').appendChild(printSteps);

      try {
        // qrcode-generator (loaded from local qrcode.min.js)
        const qr = qrcode(0, 'M');
        qr.addData(url);
        qr.make();
        // Create an img for easy printing
        const imgTag = qr.createImgTag(6, 8);
        $('qrCode').innerHTML = imgTag;
        const img = $('qrCode').querySelector('img');
        if (img) {
          img.alt = `QR code per ${teacher.name}`;
          img.style.width = '220px';
          img.style.height = '220px';
        }
      } catch (e) {
        $('qrCode').innerHTML = '<p class="notice notice-error">Errore nella generazione del QR.</p>';
        console.error(e);
      }

      $('qrCard').style.display = 'block';
      $('qrCard').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    async function editTeacher(teacher) {
      const name = prompt('Nome docente:', teacher.name);
      if (name === null) return;
      const room = prompt('Aula/locale:', teacher.room || '');
      if (room === null) return;
      const password = prompt('Nuova password (lascia vuoto per non cambiarla). Min 6 caratteri, lettere + numero/simbolo:', '');
      if (password === null) return;
      const payload = { name: name.trim(), room: room.trim() };
      if (password.trim()) {
        if (!validPassword(password.trim())) {
          showNotice($('notice'), 'Password non valida: minimo 6 caratteri, con lettere e almeno un numero o simbolo.', 'warn');
          return;
        }
        payload.password = password.trim();
      }
      try {
        await API.put(`/api/admin/teachers/${teacher.id}`, payload);
        showNotice($('notice'), 'Docente aggiornato.', 'success');
        await loadTeachers();
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      }
    }

    async function changeStatus(teacher) {
      const choice = prompt('Stato docente (scrivi: presente, assente, torna_subito):', teacher.status || 'presente');
      if (choice === null) return;
      const normalized = choice.trim().toLowerCase();
      if (!['presente','assente','torna_subito'].includes(normalized)) {
        showNotice($('notice'), 'Stato non valido. Usa: presente, assente, torna_subito.', 'warn');
        return;
      }
      try {
        await API.put(`/api/admin/teachers/${teacher.id}`, { status: normalized });
        showNotice($('notice'), 'Stato aggiornato.', 'success');
        await loadTeachers();
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      }
    }

    async function toggleTeacher(teacher) {
      try {
        await API.put(`/api/admin/teachers/${teacher.id}`, { active: !teacher.active });
        await loadTeachers();
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      }
    }

    async function deleteTeacher(teacher) {
      if (!confirm(`Eliminare il docente "${teacher.name}" e tutti i suoi numeri di coda? Questa azione non si può annullare.`)) return;
      try {
        await API.del(`/api/admin/teachers/${teacher.id}`);
        showNotice($('notice'), 'Docente eliminato.', 'success');
        if (currentQrTeacher && currentQrTeacher.id === teacher.id) {
          $('qrCard').style.display = 'none';
          currentQrTeacher = null;
        }
        await loadTeachers();
        await loadStats();
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      }
    }

    async function resetAll() {
      if (!confirm('Azzerare TUTTE le code di tutti i docenti? I numeri in attesa verranno cancellati.')) return;
      if (!confirm('Confermi? Questa operazione è adatta a fine colloqui.')) return;
      try {
        await API.post('/api/admin/reset-all', {});
        showNotice($('notice'), 'Tutte le code sono state azzerate.', 'success');
        await loadStats();
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      }
    }

    async function setAllColloqui(open) {
      if (!open && !confirm('Terminare i colloqui per TUTTI i docenti? La home mostrerà l\'avviso di fine colloqui.')) return;
      try {
        await API.post('/api/admin/colloqui-open', { open });
        showNotice($('notice'), open ? 'Colloqui riaperti per tutti.' : 'Colloqui terminati per tutti.', 'success');
        await loadTeachers();
        await loadStats();
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      }
    }

    async function loadAutoResetConfig() {
      try {
        const data = await API.get('/api/admin/auto-reset');
        $('autoResetEnabled').value = data.config.enabled ? '1' : '0';
        $('autoResetTime').value = data.config.time || '';
        $('autoResetStatus').textContent = data.config.lastRunDate
          ? `Ultimo azzeramento automatico: ${data.config.lastRunDate}`
          : 'Nessun azzeramento automatico effettuato.';
      } catch { /* ignore */ }
    }

    async function saveAutoResetConfig() {
      clearNotice($('notice'));
      try {
        await API.post('/api/admin/auto-reset', {
          enabled: $('autoResetEnabled').value === '1',
          time: $('autoResetTime').value.trim(),
        });
        showNotice($('notice'), 'Impostazioni auto reset salvate.', 'success');
        await loadAutoResetConfig();
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      }
    }

    function downloadBackup() {
      const link = document.createElement('a');
      link.href = '/api/admin/backup';
      link.download = 'colloqui-backup.db';
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
    }

    async function changeAdminPin() {
      clearNotice($('notice'));
      const currentPin = $('curAdminPin').value;
      const newPin = $('newAdminPin').value;
      if (!currentPin || !newPin) { showNotice($('notice'), 'Compila entrambi i campi PIN.', 'warn'); return; }
      try {
        await API.post('/api/admin/change-pin', { currentPin, newPin });
        $('curAdminPin').value = '';
        $('newAdminPin').value = '';
        showNotice($('notice'), 'PIN amministratore aggiornato.', 'success');
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      }
    }

    // Event delegation for teacher actions
    $('teachersBody').addEventListener('click', (e) => {
      const btn = e.target.closest('[data-action]');
      if (!btn) return;
      const id = Number(btn.dataset.id);
      const teacher = teachers.find(t => t.id === id);
      if (!teacher) return;
      const action = btn.dataset.action;
      if (action === 'qr') showQr(teacher);
      else if (action === 'edit') editTeacher(teacher);
      else if (action === 'status') changeStatus(teacher);
      else if (action === 'toggle') toggleTeacher(teacher);
      else if (action === 'delete') deleteTeacher(teacher);
    });

    // Wire
    $('loginBtn').addEventListener('click', login);
    $('adminPin').addEventListener('keydown', (e) => { if (e.key === 'Enter') login(); });
    $('logoutBtn').addEventListener('click', logout);
    $('refreshBtn').addEventListener('click', () => { loadTeachers(); loadStats(); loadInfo(); });
    $('addTeacherBtn').addEventListener('click', addTeacher);
    $('printQrBtn').addEventListener('click', () => window.print());
    $('closeQrBtn').addEventListener('click', () => { $('qrCard').style.display = 'none'; currentQrTeacher = null; });
    $('regenQrBtn').addEventListener('click', () => { if (currentQrTeacher) showQr(currentQrTeacher); });
    $('resetAllBtn').addEventListener('click', resetAll);
    $('endAllBtn').addEventListener('click', () => setAllColloqui(false));
    $('reopenAllBtn').addEventListener('click', () => setAllColloqui(true));
    $('backupBtn').addEventListener('click', downloadBackup);
    $('saveAutoResetBtn').addEventListener('click', saveAutoResetConfig);
    $('changeAdminPinBtn').addEventListener('click', changeAdminPin);
    $('savePublicUrlBtn').addEventListener('click', savePublicUrl);

    // Init
    (async () => {
      try {
        const s = await API.get('/api/session');
        if (s.authenticated && s.role === 'admin') {
          await showDashboard();
          return;
        }
      } catch { /* ignore */ }
      // show login (default)
    })().catch(err => showNotice($('notice'), err.message, 'error'));
  </script>
</body>
</html>
