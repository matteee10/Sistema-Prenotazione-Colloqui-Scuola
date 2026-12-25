<!doctype html>
<html lang="it">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%230f766e'/%3E%3Ctext x='32' y='44' font-size='38' font-family='sans-serif' font-weight='800' fill='white' text-anchor='middle'%3EC%3C/text%3E%3C/svg%3E">
  <title>Colloqui Scuola-Famiglia - Prenota turno</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand">
        <div class="brand-mark">C</div>
        <div>
          <h1>Colloqui scuola-famiglia</h1>
          <p>Prenotazione turno digitale</p>
        </div>
      </div>
      <nav class="topbar-nav">
        <a href="/" class="is-active">Famiglie</a>
        <a href="/docente">Area docente</a>
        <a href="/admin">Amministrazione</a>
        <a href="/tv">Schermo TV</a>
      </nav>
    </div>
  </header>

  <main class="page page-narrow">
    <div class="hero">
      <span class="hero-kicker">Colloqui scuola-famiglia</span>
      <h2>Prendi il tuo turno</h2>
      <p>Scegli il docente, prendi un numero e segui l'avanzamento in tempo reale dal tuo telefono. Nessuna app da installare.</p>
      <div class="stepper">
        <div class="step"><span class="step-num">1</span> Scegli il docente</div>
        <div class="step"><span class="step-num">2</span> Prendi il numero</div>
        <div class="step"><span class="step-num">3</span> Segui la coda</div>
      </div>
    </div>

    <div id="notice" class="notice" role="status" aria-live="polite" style="display:none"></div>

    <section class="card" id="endedCard" style="display:none;">
      <div class="card-header">
        <div>
          <h3>Colloqui terminati</h3>
          <p>I colloqui in presenza sono terminati.</p>
        </div>
      </div>
      <div class="notice notice-warn" style="display:block; margin-bottom:0;">
        <strong>I colloqui sono finiti.</strong><br>
        Se hai bisogno di un colloquio con un docente, prenotalo tramite il <strong>registro elettronico</strong>.
      </div>
      <p class="help" style="margin-top:14px;">Se un singolo docente è ancora disponibile, potrebbe apparire nella lista qui sotto.</p>
    </section>

    <section class="card card-accent" id="selectCard">
      <div class="card-header">
        <div class="card-title">
          <span class="step-badge">1</span>
          <div>
            <h3>Seleziona il docente</h3>
            <p>Inquadra il QR code fuori dall'aula oppure scegli dalla lista.</p>
          </div>
        </div>
      </div>

      <div class="field">
        <label for="teacherFilter">Cerca docente o aula</label>
        <div class="input-wrap">
          <span class="input-icon" aria-hidden="true">⌕</span>
          <input type="text" id="teacherFilter" placeholder="Es. Rossi, Aula 12..." autocomplete="off">
        </div>
      </div>

      <div class="field">
        <label for="teacherSelect">Docente</label>
        <select id="teacherSelect">
          <option value="">Caricamento docenti...</option>
        </select>
        <div class="help" id="teacherHelp">Il turno vale solo per il docente selezionato.</div>
      </div>

      <div id="teacherPublicStatus" style="margin: 4px 0 14px; display:none;"></div>

      <div class="status-board" id="publicStatus" aria-live="polite">
        <div class="stat">
          <div class="stat-label">Ora sta parlando</div>
          <div class="stat-value is-current" id="statCurrent">—</div>
          <div class="stat-sub">numero chiamato</div>
        </div>
        <div class="stat">
          <div class="stat-label">Persone in attesa</div>
          <div class="stat-value" id="statWaiting">0</div>
          <div class="stat-sub">prima del tuo turno</div>
        </div>
        <div class="stat">
          <div class="stat-label">Ultimo numero dato</div>
          <div class="stat-value is-muted" id="statLast">—</div>
          <div class="stat-sub" id="statRoom">&nbsp;</div>
        </div>
      </div>

      <div class="notice notice-info" id="avgNotice" style="display:none; margin-top:10px;"></div>
      <div class="notice notice-warn" id="teacherClosedNotice" role="status" aria-live="polite" style="display:none; margin-top:10px;"></div>

      <div class="btn-row">
        <button class="btn btn-primary btn-lg" id="takeTicketBtn">Prendi numero</button>
        <button class="btn btn-secondary" id="refreshBtn" type="button">Aggiorna</button>
      </div>
      <p class="help" style="margin-top:14px;">Nota: se lasci questa pagina puoi riaprirla dallo stesso telefono per continuare a vedere il tuo turno (finché non chiudi la scheda o cancelli i dati del browser).</p>
    </section>

    <section class="card card-warn" id="myTicketCard" style="display:none">
      <div class="card-header">
        <div class="card-title">
          <span class="step-badge amber">2</span>
          <div>
            <h3>Il tuo turno</h3>
            <p id="myTicketTeacher">Docente</p>
            <div id="myTeacherStatus" style="margin-top:6px;"></div>
          </div>
        </div>
        <span class="pill pill-green" id="liveBadge"><span class="live-dot"></span>Aggiornamento in tempo reale</span>
      </div>

      <div class="notice notice-warn" id="almostNotice" role="status" aria-live="polite" style="display:none;"></div>
      <div class="notice notice-success" id="recallNotice" role="alert" aria-live="assertive" style="display:none;"></div>

      <div class="ticket-card">
        <div class="ticket-label">Il tuo numero</div>
        <div class="ticket-number" id="myNumber">—</div>
        <div class="ticket-meta" id="myPosition">Calcolo posizione...</div>
        <div class="progress-track" aria-hidden="true"><div class="progress-fill" id="myProgress"></div></div>
        <div class="ticket-hint" id="myHint">Tieni questa pagina aperta. Ti basterà guardare il numero "Ora sta parlando".</div>
      </div>

      <div class="status-board" aria-live="polite">
        <div class="stat">
          <div class="stat-label">Ora sta parlando</div>
          <div class="stat-value is-current" id="myCurrent">—</div>
          <div class="stat-sub">numero chiamato</div>
        </div>
        <div class="stat">
          <div class="stat-label">Davanti a te</div>
          <div class="stat-value" id="myAhead">—</div>
          <div class="stat-sub">persone in attesa</div>
        </div>
        <div class="stat">
          <div class="stat-label">Stato</div>
          <div class="stat-value is-muted" id="myState" style="font-size:28px;">In attesa</div>
          <div class="stat-sub" id="myStateSub">aggiornato ora</div>
        </div>
      </div>

      <div class="btn-row">
        <button class="btn btn-secondary" id="changeTeacherBtn" type="button">Scegli un altro docente</button>
        <button class="btn btn-danger" id="cancelTicketBtn" type="button">Rinuncia al turno</button>
        <button class="btn btn-ghost" id="forgetTicketBtn" type="button">Dimentica questo numero</button>
      </div>
      <p class="help" style="margin-top:14px;">Se prendi un numero per un altro docente, questo resterà salvato su questo telefono per quel docente.</p>
    </section>

    <p class="footer-note">Sistema locale della scuola: nessun dato viene inviato su internet. I numeri vengono azzerati a fine colloqui.</p>
  </main>

  <script src="/common.js"></script>
  <script>
    const STORAGE_KEY = 'colloqui_tickets_v1'; // { [teacherId]: { ticketId, number } }
    let teachers = [];
    let selectedTeacherId = null;
    let currentTicket = null; // { id, number }
    let eventSource = null;
    let pollTimer = null;
    let lastAhead = null;
    let globalOpen = true;
    let lastStatus = null;
    let lastRecallAt = 0;

    function loadTicketsMap() {
      try { return JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}'); } catch { return {}; }
    }
    function saveTicketsMap(map) {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(map));
    }
    function saveTicketForTeacher(teacherId, ticket) {
      const map = loadTicketsMap();
      map[String(teacherId)] = { ticketId: ticket.id, number: ticket.number };
      saveTicketsMap(map);
    }
    function getSavedTicket(teacherId) {
      const map = loadTicketsMap();
      return map[String(teacherId)] || null;
    }
    function forgetTicket(teacherId) {
      const map = loadTicketsMap();
      delete map[String(teacherId)];
      saveTicketsMap(map);
    }

    function getQueryTeacherId() {
      const params = new URLSearchParams(location.search);
      const v = params.get('t') || params.get('teacher') || params.get('docente');
      const n = Number(v);
      return Number.isFinite(n) && n > 0 ? n : null;
    }

    function setTeacherInUrl(teacherId) {
      const url = new URL(location.href);
      if (teacherId) url.searchParams.set('t', String(teacherId));
      else url.searchParams.delete('t');
      history.replaceState(null, '', url);
    }

    function renderTeacherOptions() {
      const sel = $('teacherSelect');
      const filter = $('teacherFilter').value.trim().toLowerCase();
      const list = teachers.filter(t => {
        if (!filter) return true;
        const hay = `${t.name || ''} ${t.room || ''}`.toLowerCase();
        return hay.includes(filter);
      });
      if (list.length === 0) {
        sel.innerHTML = '<option value="">Nessun docente trovato</option>';
        $('takeTicketBtn').disabled = true;
        return;
      }
      sel.innerHTML = '<option value="">-- Seleziona un docente --</option>' +
        list.map(t => `<option value="${t.id}">${escapeHtml(teacherLabel(t))}${Number(t.colloqui_open) === 0 ? ' — colloqui chiusi' : ''}</option>`).join('');
      const fromQuery = getQueryTeacherId();
      const preferred = fromQuery || selectedTeacherId;
      if (preferred && list.some(t => t.id === preferred)) {
        sel.value = String(preferred);
      }
      $('takeTicketBtn').disabled = false;
    }

    async function loadTeachers() {
      try {
        const settings = await API.get('/api/settings');
        globalOpen = !!settings.colloquiAperti;
      } catch { globalOpen = true; }

      const data = await API.get('/api/teachers');
      teachers = data.teachers || [];
      $('endedCard').style.display = globalOpen ? 'none' : 'block';
      renderTeacherOptions();

      const anyOpen = teachers.some(t => Number(t.colloqui_open) === 1);
      if (teachers.length === 0) {
        showNotice($('notice'), 'Nessun docente è ancora stato configurato. Chiedi alla scuola di aggiungere i docenti dalla pagina Amministrazione.', 'warn');
        return;
      }
      if (!anyOpen) {
        $('selectCard').style.display = 'none';
        clearNotice($('notice'));
        return;
      }
      $('selectCard').style.display = 'block';
      clearNotice($('notice'));

      const fromQuery = getQueryTeacherId();
      const preferred = fromQuery || selectedTeacherId;
      if (preferred && teachers.some(t => t.id === preferred)) {
        await selectTeacher(preferred, { fromQuery: !!fromQuery });
      }
    }

    function renderPublicStatus(status) {
      if (!status) return;
      lastStatus = status;
      $('statCurrent').textContent = status.current ? fmtNum(status.current.number) : '—';
      $('statWaiting').textContent = String(status.waitingCount ?? 0);
      $('statLast').textContent = status.lastNumber ? fmtNum(status.lastNumber) : '—';
      $('statRoom').textContent = status.teacher && status.teacher.room ? `Aula/locale: ${status.teacher.room}` : '\u00a0';
      const st = status.teacher && status.teacher.status ? status.teacher.status : 'presente';
      const wrap = $('teacherPublicStatus');
      wrap.style.display = 'block';
      wrap.innerHTML = `<span class="muted small">Stato docente: </span>${statusPill(st)}`;

      const avgWrap = $('avgNotice');
      const txt = formatAvgText(status.avgMinutes, status.avgSample);
      avgWrap.style.display = 'block';
      avgWrap.textContent = txt;

      const closedWrap = $('teacherClosedNotice');
      const closed = status.teacher && Number(status.teacher.colloquiOpen) === 0;
      closedWrap.style.display = closed ? 'block' : 'none';
      closedWrap.innerHTML = closed
        ? '<strong>Colloqui terminati per questo docente.</strong><br>Se hai bisogno, prenota tramite il registro elettronico.'
        : '';

      $('takeTicketBtn').disabled = closed || !globalOpen;
    }

    function stopLiveUpdates() {
      if (eventSource) { eventSource.close(); eventSource = null; }
      if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    }

    function startLiveUpdates(teacherId) {
      stopLiveUpdates();
      if (!teacherId) return;

      const apply = (status) => {
        renderPublicStatus(status);
        if (currentTicket) renderMyTicket(status);
      };

      // PHP usa polling leggero: nessun worker bloccato da connessioni SSE.
      pollTimer = setInterval(() => refreshStatus().catch(() => {}), 3000);
    }

    function showRecallIfMine(status) {
      const recall = status && status.recall;
      if (!recall || !currentTicket || Number(recall.number) !== Number(currentTicket.number)) return;
      if (Number(recall.at) <= lastRecallAt) return;
      lastRecallAt = Number(recall.at);
      const n = $('recallNotice');
      n.style.display = 'block';
      n.innerHTML = `<strong>Richiamato dal docente!</strong> Il tuo numero ${fmtNum(recall.number)} è stato chiamato di nuovo alle ${formatDateTime()}.`;
      if (navigator.vibrate) navigator.vibrate([200, 100, 200, 100, 400]);
    }

    async function refreshStatus() {
      if (!selectedTeacherId) return;
      const status = await API.get(`/api/teachers/${selectedTeacherId}/status`);
      renderPublicStatus(status);
      if (currentTicket) renderMyTicket(status);
      showRecallIfMine(status);
    }

    function setProgress(pct) {
      $('myProgress').style.width = Math.max(0, Math.min(100, pct)) + '%';
    }

    function renderMyTicket(status) {
      if (!currentTicket || !status) return;
      $('myNumber').textContent = fmtNum(currentTicket.number);
      $('myTicketTeacher').textContent = teacherLabel(status.teacher);
      $('myTeacherStatus').innerHTML = statusPill(status.teacher ? status.teacher.status : 'presente');
      $('myCurrent').textContent = status.current ? fmtNum(status.current.number) : '—';

      const myNum = Number(currentTicket.number);
      const currentNum = status.current ? Number(status.current.number) : null;

      $('almostNotice').style.display = 'none';
      $('cancelTicketBtn').disabled = false;
      $('myTicketCard').classList.remove('is-now');
      $('myState').classList.remove('is-now');

      if (currentNum !== null && currentNum === myNum) {
        $('myTicketCard').classList.add('is-now');
        $('myState').classList.add('is-now');
        $('myAhead').textContent = '0';
        $('myPosition').textContent = 'È il tuo turno! Vai dal docente.';
        $('myState').textContent = 'TOCCA A TE';
        $('myState').style.color = '#0f766e';
        $('myStateSub').textContent = 'presentati ora';
        setProgress(100);
        $('myHint').textContent = 'Il docente ha chiamato il tuo numero. Se non sei presente, potrebbe passare al successivo.';
        $('cancelTicketBtn').disabled = true;
        return;
      }

      if (currentNum !== null && myNum < currentNum) {
        $('myAhead').textContent = '0';
        $('myPosition').textContent = 'Questo numero è già stato chiamato.';
        $('myState').textContent = 'Concluso';
        $('myState').style.color = '#64748b';
        $('myStateSub').textContent = 'numero passato';
        setProgress(100);
        $('myHint').textContent = 'Se hai ancora bisogno, puoi prendere un nuovo numero.';
        $('cancelTicketBtn').disabled = true;
        return;
      }

      // waiting: compute ahead among waiting with number < mine
      // We approximate from public status: people ahead = (waitingCount) minus those after me.
      // Better: ask server for position. We'll do a lightweight fetch.
      $('myState').textContent = 'In attesa';
      $('myState').style.color = '#8a5a12';
      $('myStateSub').textContent = 'aggiornato ora';
      $('myHint').textContent = 'Tieni questa pagina aperta. Quando il numero "Ora sta parlando" diventa il tuo, tocca a te.';

      // compute ahead: number of waiting tickets with number < myNum
      // Use /ticket/:id endpoint for accuracy.
      API.get(`/api/teachers/${selectedTeacherId}/ticket/${currentTicket.id}`)
        .then(data => {
          // Un turno già chiuso o rinunciato non può tornare "in attesa".
          if (data.ticket && ['done', 'cancelled', 'skipped'].includes(data.ticket.status)) {
            $('myAhead').textContent = '—';
            $('myPosition').textContent = 'Questo turno è concluso.';
            $('myState').textContent = 'Concluso';
            $('myState').style.color = '#64748b';
            $('myStateSub').textContent = 'turno terminato';
            $('myHint').textContent = 'Se hai ancora bisogno, puoi prendere un nuovo numero.';
            $('almostNotice').style.display = 'none';
            $('cancelTicketBtn').disabled = true;
            setProgress(100);
            return;
          }
          const ahead = Number(data.ahead || 0);
          lastAhead = ahead;
          $('myAhead').textContent = String(ahead);
          setProgress(ahead === 0 ? 90 : Math.max(8, 85 - ahead * 12));
          if (ahead === 0) {
            $('myPosition').textContent = 'Sei il prossimo. Preparati ad entrare.';
            const almost = $('almostNotice');
            almost.style.display = 'block';
            almost.innerHTML = '<strong>Sta per toccare a te!</strong> Sei il prossimo numero da chiamare.';
            if (navigator.vibrate) navigator.vibrate([100, 80, 100]);
          } else {
            $('almostNotice').style.display = 'none';
            if (ahead === 1) {
              $('myPosition').textContent = 'C\'è 1 persona davanti a te.';
            } else {
              $('myPosition').textContent = `Ci sono ${ahead} persone davanti a te.`;
            }
          }
        })
        .catch(() => {
          // fallback estimate: if no one is current, ahead = myNum - 1 - done? can't know; show waitingCount
          $('myAhead').textContent = '…';
          $('myPosition').textContent = 'Posizione in aggiornamento...';
        });
    }

    async function selectTeacher(teacherId, { fromQuery = false } = {}) {
      selectedTeacherId = Number(teacherId) || null;
      currentTicket = null;
      $('myTicketCard').style.display = 'none';
      setTeacherInUrl(selectedTeacherId);

      if (!selectedTeacherId) {
        renderPublicStatus({ current: null, waitingCount: 0, lastNumber: null, teacher: null });
        stopLiveUpdates();
        return;
      }

      // Show saved ticket for this teacher if present
      const saved = getSavedTicket(selectedTeacherId);
      if (saved && saved.ticketId) {
        currentTicket = { id: saved.ticketId, number: saved.number };
        $('myTicketCard').style.display = 'block';
      } else {
        $('myTicketCard').style.display = 'none';
      }

      await refreshStatus();
      startLiveUpdates(selectedTeacherId);
    }

    async function takeTicket() {
      if (!selectedTeacherId) {
        showNotice($('notice'), 'Seleziona prima un docente.', 'warn');
        return;
      }
      const btn = $('takeTicketBtn');
      setLoading(btn, true, 'Creazione numero...');
      clearNotice($('notice'));
      try {
        // If user already has a waiting/current ticket for this teacher, reuse it
        const saved = getSavedTicket(selectedTeacherId);
        if (saved && saved.ticketId) {
          // Verify it's still valid
          try {
            const data = await API.get(`/api/teachers/${selectedTeacherId}/ticket/${saved.ticketId}`);
            if (data.ticket && (data.ticket.status === 'waiting' || data.ticket.status === 'current')) {
              currentTicket = { id: data.ticket.id, number: data.ticket.number };
              $('myTicketCard').style.display = 'block';
              renderPublicStatus(data.status);
              renderMyTicket(data.status);
              showNotice($('notice'), `Hai già il numero ${fmtNum(currentTicket.number)} per questo docente.`, 'info');
              return;
            }
          } catch { /* stale ticket, create a new one */ }
        }

        const data = await API.post(`/api/teachers/${selectedTeacherId}/ticket`);
        currentTicket = { id: data.ticket.id, number: data.ticket.number };
        saveTicketForTeacher(selectedTeacherId, currentTicket);
        $('myTicketCard').style.display = 'block';
        renderPublicStatus(data.status);
        renderMyTicket(data.status);
        const when = formatDateTime();
        showNotice($('notice'), `Numero ${fmtNum(currentTicket.number)} preso con successo alle ${when}. Conserva questa pagina aperta: qui vedrai quando tocca a te.`, 'success');
        // scroll to ticket on mobile
        $('myTicketCard').scrollIntoView({ behavior: 'smooth', block: 'start' });
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      } finally {
        setLoading(btn, false);
      }
    }

    async function cancelMyTicket() {
      if (!selectedTeacherId || !currentTicket) return;
      if (!confirm(`Annullare il numero ${fmtNum(currentTicket.number)}? Perderai la tua posizione in coda.`)) return;
      const btn = $('cancelTicketBtn');
      setLoading(btn, true, 'Annullamento...');
      clearNotice($('notice'));
      try {
        const data = await API.post(`/api/teachers/${selectedTeacherId}/ticket/${currentTicket.id}/cancel`);
        forgetTicket(selectedTeacherId);
        currentTicket = null;
        $('myTicketCard').style.display = 'none';
        $('almostNotice').style.display = 'none';
        $('recallNotice').style.display = 'none';
        if (data.status) renderPublicStatus(data.status);
        showNotice($('notice'), 'Turno annullato. Puoi prenderne un altro se necessario.', 'success');
      } catch (e) {
        showNotice($('notice'), e.message, 'error');
      } finally {
        setLoading(btn, false);
      }
    }

    // Wire up
    $('teacherFilter').addEventListener('input', () => renderTeacherOptions());
    $('teacherSelect').addEventListener('change', (e) => {
      const val = Number(e.target.value);
      selectTeacher(val).catch(err => showNotice($('notice'), err.message, 'error'));
    });
    $('takeTicketBtn').addEventListener('click', takeTicket);
    $('refreshBtn').addEventListener('click', () => refreshStatus().catch(err => showNotice($('notice'), err.message, 'error')));
    $('changeTeacherBtn').addEventListener('click', () => {
      $('myTicketCard').style.display = 'none';
      $('selectCard').scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    $('forgetTicketBtn').addEventListener('click', () => {
      if (!selectedTeacherId) return;
      forgetTicket(selectedTeacherId);
      currentTicket = null;
      $('myTicketCard').style.display = 'none';
      $('almostNotice').style.display = 'none';
      $('recallNotice').style.display = 'none';
      showNotice($('notice'), 'Numero rimosso da questo telefono. Puoi prenderne uno nuovo.', 'info');
    });
    $('cancelTicketBtn').addEventListener('click', cancelMyTicket);

    // Init
    loadTeachers().catch(err => {
      showNotice($('notice'), 'Impossibile caricare i docenti: ' + err.message, 'error');
      $('teacherSelect').innerHTML = '<option value="">Errore di caricamento</option>';
    });
  </script>
</body>
</html>
