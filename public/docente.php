<?php
// Accesso riservato: senza sessione docente si viene indirizzati al login dedicato.
require_once __DIR__ . '/../php/auth.php';
header('Cache-Control: no-store, no-cache, must-revalidate');
if (!teacherSession()) { header('Location: /login_docente.php'); exit; }
?>
<!doctype html>
<html lang="it">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/png" href="/favicon.png">
  <title>Area docente - Colloqui ITT Fermi</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand">
        <div class="brand-logo"><img src="/logo.png" alt="Logo ITT Fermi"></div>
        <div>
          <h1>Colloqui scuola-famiglia</h1>
          <p>ITT Fermi · Area docente</p>
        </div>
      </div>
      <nav class="topbar-nav">
        <button id="themeToggle" class="theme-toggle" type="button" aria-label="Modalità scura">🌙</button>
        <a href="/">Famiglie</a>
        <a href="/docente" class="is-active">Area docente</a>
        <a href="/login_admin">Amministrazione</a>
        <a href="/tv">Schermo TV</a>
      </nav>
    </div>
  </header>

  <main class="page page-narrow">
    <div class="hero">
      <div class="hero-copy">
        <div class="hero-school"><img src="/logo.png" alt="Logo ITT Fermi"><span>ITT Fermi · Colloqui scuola-famiglia</span></div>
        <h2>Gestione coda</h2>
        <p>Indica la materia e lo stato, poi chiama i numeri delle famiglie in arrivo.</p>
      </div>
      <img class="hero-logo-watermark" src="/logo.png" alt="" aria-hidden="true">
    </div>

    <div id="notice" class="notice" role="status" aria-live="polite" style="display:none"></div>

    <!-- COMPLETAMENTO PROFILO OBBLIGATORIO ALL'INGRESSO -->
    <section class="card card-warn needs-setup" id="setupCard" style="display:none;">
      <div class="card-header">
        <div class="card-title">
          <span class="step-badge amber">!</span>
          <div>
            <h3>Completa il tuo profilo</h3>
            <p>Le famiglie spesso non sanno a quale docente rivolgersi: indica materia e stato prima di iniziare.</p>
          </div>
        </div>
      </div>
      <div class="field">
        <label for="setupSubject">Materia che insegni *</label>
        <div class="input-wrap">
          <span class="input-icon" aria-hidden="true">▤</span>
          <input type="text" id="setupSubject" placeholder="Es. Matematica, Italiano, Scienze..." maxlength="120">
        </div>
        <div class="help">Verrà mostrata accanto al tuo nome nella lista per le famiglie e sul cartello QR.</div>
      </div>
      <div class="field">
        <label>Stato visibile alle famiglie</label>
        <div class="segmented" id="setupStatusSegment">
          <button class="btn btn-sm" type="button" data-setup-status="presente">Presente</button>
          <button class="btn btn-sm" type="button" data-setup-status="assente">Assente</button>
          <button class="btn btn-sm" type="button" data-setup-status="torna_subito">Torna subito</button>
        </div>
      </div>
      <button class="btn btn-primary btn-lg" id="setupSaveBtn">Salva e continua</button>
    </section>

    <!-- DASHBOARD -->
    <section id="dashboard" style="display:none">
      <div class="card card-accent" id="profileCard">
        <div class="card-header">
          <div class="teacher-identity">
            <div class="avatar avatar-lg" id="teacherAvatar" aria-hidden="true">D</div>
            <div>
              <h3 id="teacherName">Docente</h3>
              <p id="teacherRoom" class="muted">&nbsp;</p>
              <div id="teacherStatusPill" style="margin-top:8px;"></div>
            </div>
          </div>
          <div class="btn-row">
            <span class="pill pill-green" id="liveBadge"><span class="live-dot"></span>In tempo reale</span>
            <button class="btn btn-ghost btn-sm" id="logoutBtn">Esci</button>
          </div>
        </div>

        <div class="notice notice-warn" id="subjectReminder" style="display:none;">
          <strong>Manca la tua materia.</strong> Inseriscila qui sotto: senza materia le famiglie faticano a riconoscerti.
        </div>

        <div class="grid-2" style="align-items:end;">
          <div class="field" style="margin-bottom:0;">
            <label for="subjectInput">Materia che insegni *</label>
            <div class="input-wrap">
              <span class="input-icon" aria-hidden="true">▤</span>
              <input type="text" id="subjectInput" placeholder="Es. Matematica, Italiano..." maxlength="120">
            </div>
          </div>
          <div>
            <label>Stato visibile alle famiglie</label>
            <div class="segmented" id="statusSegment">
              <button class="btn btn-sm" type="button" data-status="presente">Presente</button>
              <button class="btn btn-sm" type="button" data-status="assente">Assente</button>
              <button class="btn btn-sm" type="button" data-status="torna_subito">Torna subito</button>
            </div>
          </div>
        </div>
        <div class="btn-row" style="margin-top:16px;">
          <button class="btn btn-primary btn-sm" id="saveSubjectBtn">Salva materia</button>
          <span class="small muted" id="subjectSavedMsg"></span>
        </div>
      </div>

      <div class="card card-accent">
        <div class="notice notice-info" id="avgNotice" style="display:none; margin-bottom:16px;"></div>
        <div class="notice notice-warn" id="closedNotice" style="display:none; margin-bottom:16px;"></div>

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
    let teacherId = null;
    let pollTimer = null;
    let setupStatus = 'presente';

    function stopLive() {
      if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    }

    function startLive() {
      stopLive();
      if (!teacherId) return;
      // PHP usa polling leggero: nessun worker bloccato da connessioni SSE.
      pollTimer = setInterval(() => refreshQueue().catch(() => {}), 3000);
    }

    async function logout() {
      try { await API.post('/api/logout', {}); } catch {}
      stopLive();
      location.href = '/login_docente.php';
    }

    function renderQueue(data) {
      const t = data.teacher;
      const q = data.queue;
      $('teacherName').textContent = t.name;
      $('teacherRoom').textContent = [t.subject ? `Materia: ${t.subject}` : 'Materia non indicata', t.room ? `Aula/locale: ${t.room}` : ''].filter(Boolean).join(' · ');
      $('teacherStatusPill').innerHTML = statusPill(t.status || 'presente');
      $('teacherAvatar').textContent = initialsOf(t.name);

      // Non sovrascrivere il testo mentre il docente sta digitando la materia.
      const subj = $('subjectInput');
      if (document.activeElement !== subj) subj.value = t.subject || '';
      const missing = !t.subject || t.subject.trim() === '';
      $('subjectReminder').style.display = missing ? 'block' : 'none';
      $('profileCard').classList.toggle('needs-setup', missing);
      document.querySelectorAll('[data-status]').forEach(btn => {
        btn.classList.toggle('is-active', btn.dataset.status === (t.status || 'presente'));
      });

      $('curNumber').textContent = q.current ? fmtNum(q.current.number) : '—';
      $('curSub').textContent = q.current ? 'numero attuale' : 'nessun numero chiamato';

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
      return t;
    }

    async function refreshQueue() {
      if (!teacherId) return null;
      const data = await API.get(`/api/teachers/${teacherId}/queue`);
      return renderQueue(data);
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
        if (e.message.toLowerCase().includes('autorizz')) await logout();
      }
    }

    async function enterDashboard() {
      $('setupCard').style.display = 'none';
      $('dashboard').style.display = 'block';
      const t = await refreshQueue();
      startLive();
      return t;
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

    async function saveSubject() {
      if (!teacherId) return;
      const subject = $('subjectInput').value.trim();
      if (!subject) {
        showNotice($('notice'), 'Inserisci la materia che insegni.', 'warn');
        $('subjectInput').focus();
        return;
      }
      const btn = $('saveSubjectBtn');
      setLoading(btn, true, 'Salvataggio...');
      try {
        await API.post(`/api/teachers/${teacherId}/subject`, { subject });
        $('subjectSavedMsg').textContent = 'Materia salvata.';
        showNotice($('notice'), 'Materia aggiornata: le famiglie la vedono nella lista.', 'success');
        await refreshQueue();
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      } finally {
        setLoading(btn, false);
      }
    }

    async function completeSetup() {
      if (!teacherId) return;
      const subject = $('setupSubject').value.trim();
      if (!subject) {
        showNotice($('notice'), 'Inserisci la materia che insegni per continuare.', 'warn');
        $('setupSubject').focus();
        return;
      }
      const btn = $('setupSaveBtn');
      setLoading(btn, true, 'Salvataggio...');
      try {
        await API.post(`/api/teachers/${teacherId}/subject`, { subject });
        await API.post(`/api/teachers/${teacherId}/status`, { status: setupStatus });
        await enterDashboard();
        showNotice($('notice'), 'Profilo completato. Ora puoi gestire la coda.', 'success');
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      } finally {
        setLoading(btn, false);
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
    $('logoutBtn').addEventListener('click', logout);
    $('nextBtn').addEventListener('click', () => doAction('next'));
    $('recallBtn').addEventListener('click', () => doAction('recall'));
    $('skipBtn').addEventListener('click', () => doAction('skip', 'Saltare il numero attuale? Passerai al prossimo con "Chiama prossimo".'));
    $('resetBtn').addEventListener('click', () => doAction('reset', 'Azzerare tutta la coda di questo docente? I numeri verranno cancellati.'));
    document.querySelectorAll('[data-status]').forEach(btn => {
      btn.addEventListener('click', () => setStatus(btn.dataset.status));
    });
    document.querySelectorAll('[data-setup-status]').forEach(btn => {
      btn.addEventListener('click', () => {
        setupStatus = btn.dataset.setupStatus;
        document.querySelectorAll('[data-setup-status]').forEach(b => b.classList.toggle('is-active', b === btn));
      });
    });
    document.querySelector('[data-setup-status="presente"]').classList.add('is-active');
    $('saveSubjectBtn').addEventListener('click', saveSubject);
    $('setupSaveBtn').addEventListener('click', completeSetup);
    $('setupSubject').addEventListener('keydown', (e) => { if (e.key === 'Enter') completeSetup(); });
    $('endColloquiBtn').addEventListener('click', () => setColloquiOpen(false));
    $('reopenColloquiBtn').addEventListener('click', () => setColloquiOpen(true));

    // Init: la sessione docente è verificata dal server; chiedi materia e stato se mancano.
    (async () => {
      try {
        const s = await API.get('/api/session');
        if (!s.authenticated || s.role !== 'teacher' || !s.teacherId) { await logout(); return; }
        teacherId = s.teacherId;
        const t = await refreshQueue();
        if (t && (!t.subject || !t.subject.trim())) {
          $('dashboard').style.display = 'none';
          $('setupCard').style.display = 'block';
          $('setupSubject').focus();
        } else {
          await enterDashboard();
        }
      } catch (err) {
        showNotice($('notice'), err.message, 'error');
      }
    })();
  </script>
</body>
</html>
