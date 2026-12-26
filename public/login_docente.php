<?php
// Login riservato ai docenti: dopo l'accesso si entra in /docente.php.
require_once __DIR__ . '/../php/auth.php';
header('Cache-Control: no-store, no-cache, must-revalidate');
if (teacherSession()) { header('Location: /docente.php'); exit; }
?>
<!doctype html>
<html lang="it">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/png" href="/favicon.png">
  <title>Accesso docente - Colloqui ITT Fermi</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand">
        <div class="brand-logo"><img src="/logo.png" alt="Logo ITT Fermi"></div>
        <div>
          <h1>Colloqui scuola-famiglia</h1>
          <p>ITT Fermi · Accesso docente</p>
        </div>
      </div>
      <nav class="topbar-nav">
        <button id="themeToggle" class="theme-toggle" type="button" aria-label="Modalità scura">🌙</button>
        <a href="/">Famiglie</a>
        <a href="/login_docente" class="is-active">Area docente</a>
        <a href="/login_admin">Amministrazione</a>
        <a href="/tv">Schermo TV</a>
      </nav>
    </div>
  </header>

  <main class="page page-narrow">
    <div class="hero">
      <div class="hero-copy">
        <div class="hero-school"><img src="/logo.png" alt="Logo ITT Fermi"><span>ITT Fermi · Colloqui scuola-famiglia</span></div>
        <h2>Area docente</h2>
        <p>Accedi per indicare la tua materia, aggiornare lo stato e chiamare i numeri delle famiglie.</p>
      </div>
      <img class="hero-logo-watermark" src="/logo.png" alt="" aria-hidden="true">
    </div>

    <div id="notice" class="notice" role="status" aria-live="polite" style="display:none"></div>

    <section class="card card-accent login-wrap">
      <div class="card-header">
        <div class="card-title">
          <span class="step-badge">●</span>
          <div>
            <h3>Accedi come docente</h3>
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
        <div class="help">Puoi sbagliare al massimo 5 volte; poi occorre ricaricare la pagina.</div>
      </div>
      <div class="btn-row">
        <button class="btn btn-primary btn-block" id="loginBtn">Entra</button>
        <button class="btn btn-secondary btn-block" id="reloadBtn" type="button" style="display:none;">Ricarica la pagina</button>
      </div>
      <p class="help" style="margin-top:14px;">La password viene fornita dall'amministratore. Se l'hai dimenticata, chiedi all'admin di reimpostarla.</p>
    </section>

    <p class="footer-note">Sistema locale della scuola: nessun dato personale delle famiglie viene salvato.</p>
  </main>

  <script src="/common.js"></script>
  <script>
    const MAX_ATTEMPTS = 5;
    let failed = 0;
    let locked = false;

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
      if (list.length === 1) sel.selectedIndex = 1;
    }

    function lockForm(message) {
      locked = true;
      $('loginTeacher').disabled = true;
      $('loginPin').disabled = true;
      $('loginBtn').disabled = true;
      $('loginBtn').textContent = 'Accesso bloccato';
      $('reloadBtn').style.display = 'inline-flex';
      showNotice($('notice'), message, 'error');
    }

    async function login() {
      if (locked) return;
      clearNotice($('notice'));
      const id = Number($('loginTeacher').value);
      const password = $('loginPin').value;
      if (!id) { showNotice($('notice'), 'Seleziona il docente.', 'warn'); return; }
      if (!password) { showNotice($('notice'), 'Inserisci la password.', 'warn'); return; }
      setLoading($('loginBtn'), true, 'Accesso...');
      try {
        await API.post('/api/teacher/login', { teacherId: id, password });
        location.href = '/docente.php';
      } catch (e) {
        failed++;
        if (failed >= MAX_ATTEMPTS || e.message.toLowerCase().includes('troppi tentativi')) {
          lockForm('Hai inserito la password errata ' + MAX_ATTEMPTS + ' volte. Per riprovare devi ricaricare la pagina.');
        } else {
          showNotice($('notice'), `${e.message} (tentativo ${failed} di ${MAX_ATTEMPTS}).`, 'error');
        }
      } finally {
        if (!locked) setLoading($('loginBtn'), false);
      }
    }

    $('loginBtn').addEventListener('click', login);
    $('loginPin').addEventListener('keydown', (e) => { if (e.key === 'Enter') login(); });
    $('reloadBtn').addEventListener('click', () => location.reload());

    loadTeachersForLogin().catch(err => showNotice($('notice'), err.message, 'error'));
  </script>
</body>
</html>
