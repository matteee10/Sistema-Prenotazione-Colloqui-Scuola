<!doctype html>
<html lang="it">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%230f766e'/%3E%3Ctext x='32' y='44' font-size='38' font-family='sans-serif' font-weight='800' fill='white' text-anchor='middle'%3EC%3C/text%3E%3C/svg%3E">
  <title>Area docente - Colloqui</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand">
        <div class="brand-mark">C</div>
        <div>
          <h1>Colloqui scuola-famiglia</h1>
          <p>Area docente</p>
        </div>
      </div>
      <nav class="topbar-nav">
        <a href="/">Famiglie</a>
        <a href="/docente" class="is-active">Area docente</a>
        <a href="/admin">Amministrazione</a>
        <a href="/tv">Schermo TV</a>
      </nav>
    </div>
  </header>

  <main class="page page-narrow">
    <div class="hero">
      <span class="hero-kicker">Area riservata ai docenti</span>
      <h2>Gestione coda</h2>
      <p>Accedi con la tua password per chiamare il numero successivo e gestire la fila.</p>
    </div>

    <div id="notice" class="notice" role="status" aria-live="polite" style="display:none"></div>

    <!-- LOGIN -->
    <section class="card card-accent login-wrap" id="loginCard">
      <div class="card-header">
        <div class="card-title">
          <span class="step-badge">●</span>
          <div>
            <h3>Accesso docente</h3>
            <p>Seleziona il tuo nome e inserisci la password.</p>
          </div>
        </div>
      </div>
      <div class="field">
        <label for="loginTeacher">Docente</label>
        <select id="loginTeacher">
          <option value="">Caricamento...</option>
        </select>
      </div>
      <div class="field">
        <label for="loginPin">Password</label>
        <div class="input-wrap">
          <span class="input-icon" aria-hidden="true">✦</span>
          <input type="password" id="loginPin" autocomplete="current-password" placeholder="Password docente">
        </div>
      </div>
      <button class="btn btn-primary btn-block" id="loginBtn">Entra</button>
      <p class="help" style="margin-top:14px;">La password viene fornita dall'amministratore. Se l'hai dimenticata, chiedi all'admin di reimpostarla.</p>
    </section>

    <!-- DASHBOARD -->
    <section id="dashboard" style="display:none">
      <div class="card card-accent">
        <div class="card-header">
          <div class="teacher-identity">
            <div class="avatar avatar-lg" id="teacherAvatar" aria-hidden="true">D</div>
            <div>
              <h3 id="teacherName">Docente</h3>
              <p id="teacherRoom" class="muted"> </p>
              <div id="teacherStatusPill" style="margin-top:8px;"></div>
            </div>
          </div>
          <div class="btn-row">
            <span class="pill pill-green" id="liveBadge"><span class="live-dot"></span>In tempo reale</span>
            <button class="btn btn-ghost btn-sm" id="logoutBtn">Esci</button>
          </div>
        </div>

        <div class="notice notice-info" style="display:block; margin-bottom:18px;">
          <strong>Stato visibile alle famiglie:</strong>
          <div class="segmented" style="margin-top:10px;">
            <button class="btn btn-sm" data-status="presente">Presente</button>
            <button class="btn btn-sm" data-status="assente">Assente</button>
            <button class="btn btn-sm" data-status="torna_subito">Torna subito</button>
          </div>
          <div class="small muted" style="margin-top:8px;">Le famiglie vedranno questo stato sulla pagina pubblica.</div>
        </div>

        <div class="notice notice-info" id="avgNotice" style="display:none;"></div>
        <div class="notice notice-warn" id="closedNotice" style="display:none;"></div>

        <div class="status-board" aria-live="polite">
          <div class="stat">
            <div class="stat-label">Ora sta parlando</div>
            <div class="stat-value is-current" id="curNumber">—</div>
            <div class="stat-sub" id="curSub">nessun numero chiamato</div>
          </div>
          <div class="stat">
            <div class="stat-label">In attesa</div>
            <div class="stat-value" id="waitingCount">0</div>
            <div class="stat-sub">persone in coda</div>
          </div>
          <div class="stat">
            <div class="stat-label">Prossimo numero</div>
            <div class="stat-value is-muted" id="nextNumber">—</div>
            <div class="stat-sub">da chiamare</div>
          </div>
        </div>

        <div class="btn-row" style="margin-top:8px;">
          <button class="btn btn-primary btn-lg" id="nextBtn" style="flex:2; min-width:220px;">Chiama prossimo</button>
          <button class="btn btn-secondary" id="recallBtn" style="flex:1;">Richiama</button>
          <button class="btn btn-danger" id="skipBtn" style="flex:1;">Salta attuale</button>
        </div>
        <div class="btn-row" style="margin-top:12px;">
          <button class="btn btn-danger" id="endColloquiBtn" style="flex:1;">Termina i miei colloqui</button>
          <button class="btn btn-secondary" id="reopenColloquiBtn" style="flex:1;">Riapri i miei colloqui</button>
        </div>
        <p class="help" style="margin-top:12px;">"Chiama prossimo" chiude il turno attuale e chiama il numero successivo. Usa "Salta attuale" se la persona non si è presentata.</p>
      </div>

      <div class="grid-2">
        <div class="card">
          <div class="card-header">
            <div>
              <h3>In attesa</h3>
              <p>Prossimi numeri in coda</p>
            </div>
            <span class="pill" id="waitingBadge">0</span>
          </div>
          <ul class="queue-list" id="waitingList">
            <li class="empty-state">Nessuno in attesa.</li>
          </ul>
        </div>

        <div class="card">
          <div class="card-header">
            <div>
              <h3>Ultimi chiamati</h3>
              <p>Storico recente (questa sessione)</p>
            </div>
          </div>
          <ul class="queue-list" id="recentList">
            <li class="empty-state">Nessun turno ancora.</li>
          </ul>
        </div>
      </div>

      <div class="card">
        <div class="card-header">
          <div>
            <h3>Azzeramento coda</h3>
            <p>Cancella tutti i numeri di questo docente (da fare a fine colloqui).</p>
          </div>
        </div>
        <button class="btn btn-danger" id="resetBtn">Azzera coda di questo docente</button>
      </div>
    </section>

    <p class="footer-note">I numeri sono solo progressivi (nessun nome). I dati restano nel computer della scuola.</p>
  </main>

  <script src="/common.js"></script>
  <script>
    let session = null;
    let teacherId = null;
    let eventSource = null;
    let pollTimer = null;

    function stopLive() {
      if (eventSource) { eventSource.close(); eventSource = null; }
      if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    }

    function startLive() {
      stopLive();
      if (!teacherId) return;
      // PHP usa polling leggero: nessun worker bloccato da connessioni SSE.
      pollTimer = setInterval(() => refreshQueue().catch(() => {}), 3000);
    }

    async function loadTeachersForLogin() {
      const data = await API.get('/api/teachers');
      const sel = $('loginTeacher');
      const list = data.teachers || [];
      if (list.length === 0) {
        sel.innerHTML = '<option value="">Nessun docente configurato</option>';
        return;
      }
      sel.innerHTML = '<option value="">-- Seleziona il tuo nome --</option>' +
        list.map(t => `<option value="${t.id}">${escapeHtml(teacherLabel(t))}</option>`).join('');
    }

    async function login() {
      clearNotice($('notice'));
      const id = Number($('loginTeacher').value);
      const password = $('loginPin').value;
      if (!id) { showNotice($('notice'), 'Seleziona il docente.', 'warn'); return; }
      if (!password) { showNotice($('notice'), 'Inserisci la password.', 'warn'); return; }
      const btn = $('loginBtn');
      setLoading(btn, true, 'Accesso...');
      try {
        const data = await API.post('/api/teacher/login', { teacherId: id, password });
        teacherId = data.teacher.id;
        session = { role: 'teacher', teacherId };
        $('loginPin').value = '';
        await showDashboard();
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      } finally {
        setLoading(btn, false);
      }
    }

    async function logout() {
      try { await API.post('/api/logout', {}); } catch {}
      stopLive();
      session = null;
      teacherId = null;
      $('dashboard').style.display = 'none';
      $('loginCard').style.display = 'block';
      clearNotice($('notice'));
    }

    async function showDashboard() {
      $('loginCard').style.display = 'none';
      $('dashboard').style.display = 'block';
      await refreshQueue();
      startLive();
    }

    function renderQueue(data) {
      const t = data.teacher;
      const q = data.queue;
      $('teacherName').textContent = t.name;
      $('teacherRoom').textContent = t.room ? `Aula/locale: ${t.room}` : 'Nessuna aula indicata';
      $('teacherStatusPill').innerHTML = statusPill(t.status || 'presente');
      const initials = t.name.replace(/^(prof\.?|prof\.ssa|sig\.?|sig\.ra|dott\.?|dott\.ssa)\s*/i, '')
        .trim().split(/\s+/).map(w => w[0] || '').join('').slice(0, 2).toUpperCase();
      $('teacherAvatar').textContent = initials || 'D';
      document.querySelectorAll('[data-status]').forEach(btn => {
        btn.classList.toggle('is-active', btn.dataset.status === (t.status || 'presente'));
      });

      const current = q.current;
      $('curNumber').textContent = current ? fmtNum(current.number) : '—';
      $('curSub').textContent = current ? 'numero attuale' : 'nessun numero chiamato';

      const avgWrap = $('avgNotice');
      avgWrap.style.display = 'block';
      avgWrap.textContent = formatAvgText(data.avgMinutes, data.avgSample);

      const closed = t.colloquiOpen === false || t.colloquiOpen === 0;
      const closedWrap = $('closedNotice');
      closedWrap.style.display = closed ? 'block' : 'none';
      closedWrap.innerHTML = closed
        ? '<strong>I tuoi colloqui sono terminati.</strong><br>Le famiglie che aprono la pagina vedono l\'avviso di fine colloqui e l\'invito a prenotare tramite il registro. Puoi riaprirli con il pulsante qui sotto.'
        : '';

      $('nextBtn').disabled = closed;
      $('recallBtn').disabled = closed;
      $('skipBtn').disabled = closed;
      $('endColloquiBtn').disabled = closed;
      $('reopenColloquiBtn').disabled = !closed;

      const waiting = q.waiting || [];
      $('waitingCount').textContent = String(waiting.length);
      $('waitingBadge').textContent = String(waiting.length);
      $('nextNumber').textContent = waiting.length > 0 ? fmtNum(waiting[0].number) : '—';

      const waitingList = $('waitingList');
      if (waiting.length === 0) {
        waitingList.innerHTML = '<li class="empty-state">Nessuno in attesa.</li>';
      } else {
        waitingList.innerHTML = waiting.map((item, idx) => `
          <li class="queue-item ${idx === 0 ? 'is-current' : ''}">
            <div>
              <div class="queue-num">${fmtNum(item.number)}</div>
              <div class="queue-meta">${idx === 0 ? 'Prossimo da chiamare' : 'In attesa'}</div>
            </div>
            <span class="pill ${idx === 0 ? 'pill-green' : 'pill-gray'}">${idx === 0 ? 'PROSSIMO' : '#' + (idx + 1)}</span>
          </li>
        `).join('');
      }

      const recent = q.recent || [];
      const recentList = $('recentList');
      if (recent.length === 0) {
        recentList.innerHTML = '<li class="empty-state">Nessun turno ancora.</li>';
      } else {
        recentList.innerHTML = recent.map(item => {
          const label = item.status === 'skipped' ? 'Saltato' : 'Fatto';
          const pillClass = item.status === 'skipped' ? 'pill-amber' : 'pill-gray';
          return `
            <li class="queue-item">
              <div>
                <div class="queue-num" style="font-size:20px;">${fmtNum(item.number)}</div>
                <div class="queue-meta">${label}</div>
              </div>
              <span class="pill ${pillClass}">${label.toUpperCase()}</span>
            </li>
          `;
        }).join('');
      }
    }

    async function refreshQueue() {
      if (!teacherId) return;
      const data = await API.get(`/api/teachers/${teacherId}/queue`);
      renderQueue(data);
    }

    async function doAction(action, confirmMsg) {
      if (!teacherId) return;
      if (confirmMsg && !confirm(confirmMsg)) return;
      clearNotice($('notice'));
      try {
        await API.post(`/api/teachers/${teacherId}/${action}`);
        await refreshQueue();
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
        if (e.message.toLowerCase().includes('autorizz')) {
          await logout();
        }
      }
    }

    async function tryRestoreSession() {
      try {
        const s = await API.get('/api/session');
        if (s.authenticated && s.role === 'teacher' && s.teacherId) {
          teacherId = s.teacherId;
          session = s;
          await showDashboard();
          return true;
        }
      } catch { /* ignore */ }
      return false;
    }

    async function setStatus(status) {
      if (!teacherId) return;
      try {
        await API.post(`/api/teachers/${teacherId}/status`, { status });
        await refreshQueue();
        showNotice($('notice'), `Stato aggiornato: ${statusLabel(status)}.`, 'success');
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      }
    }

    async function setColloquiOpen(open) {
      if (!teacherId) return;
      if (!open && !confirm('Terminare i tuoi colloqui? Le famiglie vedranno l\'avviso di fine colloqui per il tuo docente.')) return;
      try {
        await API.post(`/api/teachers/${teacherId}/colloqui`, { open });
        showNotice($('notice'), open ? 'Colloqui riaperti.' : 'Colloqui terminati per questo docente.', 'success');
        await refreshQueue();
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      }
    }

    // Wire
    $('loginBtn').addEventListener('click', login);
    $('loginPin').addEventListener('keydown', (e) => { if (e.key === 'Enter') login(); });
    $('logoutBtn').addEventListener('click', logout);
    $('nextBtn').addEventListener('click', () => doAction('next'));
    $('recallBtn').addEventListener('click', () => doAction('recall'));
    $('skipBtn').addEventListener('click', () => doAction('skip', 'Saltare il numero attuale? Passerai al prossimo con "Chiama prossimo".'));
    $('resetBtn').addEventListener('click', () => doAction('reset', 'Azzerare tutta la coda di questo docente? I numeri verranno cancellati.'));
    document.querySelectorAll('[data-status]').forEach(btn => {
      btn.addEventListener('click', () => setStatus(btn.dataset.status));
    });
    $('endColloquiBtn').addEventListener('click', () => setColloquiOpen(false));
    $('reopenColloquiBtn').addEventListener('click', () => setColloquiOpen(true));

    // Init
    (async () => {
      await loadTeachersForLogin();
      const restored = await tryRestoreSession();
      if (!restored) {
        // If only one teacher exists, preselect
        const sel = $('loginTeacher');
        if (sel.options.length === 2) sel.selectedIndex = 1;
      }
    })().catch(err => showNotice($('notice'), err.message, 'error'));
  </script>
</body>
</html>
