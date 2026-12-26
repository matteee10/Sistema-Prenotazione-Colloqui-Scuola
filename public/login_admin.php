<?php
// Login riservato all'amministratore: dopo l'accesso si entra in /admin.php.
require_once __DIR__ . '/../php/auth.php';
header('Cache-Control: no-store, no-cache, must-revalidate');
// Gate segreto opzionale: ?k=CHIAVE lo salva in sessione (confronto a tempo costante).
if (ADMIN_KEY !== '' && !adminGateValid()) { http_response_code(404); exit('Pagina non trovata'); }
if (!empty($_SESSION['admin'])) { header('Location: /admin.php'); exit; }
?>
<!doctype html>
<html lang="it">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/png" href="/favicon.png">
  <title>Accesso amministratore - Colloqui ITT Fermi</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand">
        <div class="brand-logo"><img src="/logo.png" alt="Logo ITT Fermi"></div>
        <div>
          <h1>Colloqui scuola-famiglia</h1>
          <p>ITT Fermi · Accesso amministratore</p>
        </div>
      </div>
      <nav class="topbar-nav">
        <button id="themeToggle" class="theme-toggle" type="button" aria-label="Modalità scura">🌙</button>
        <a href="/">Famiglie</a>
        <a href="/login_docente">Area docente</a>
        <a href="/login_admin" class="is-active">Amministrazione</a>
        <a href="/tv">Schermo TV</a>
      </nav>
    </div>
  </header>

  <main class="page page-narrow">
    <div class="hero">
      <div class="hero-copy">
        <div class="hero-school"><img src="/logo.png" alt="Logo ITT Fermi"><span>ITT Fermi · Colloqui scuola-famiglia</span></div>
        <h2>Amministrazione</h2>
        <p>Gestisci docenti, materie, QR code, schermo TV e azzeramento delle code.</p>
      </div>
      <img class="hero-logo-watermark" src="/logo.png" alt="" aria-hidden="true">
    </div>

    <div id="notice" class="notice" role="status" aria-live="polite" style="display:none"></div>

    <section class="card card-accent login-wrap">
      <div class="card-header">
        <div class="card-title">
          <span class="step-badge">★</span>
          <div>
            <h3>Accesso amministratore</h3>
            <p>Inserisci il PIN amministratore per gestire il sistema.</p>
          </div>
        </div>
      </div>
      <div class="field">
        <label for="adminPin">PIN amministratore</label>
        <div class="input-wrap">
          <span class="input-icon" aria-hidden="true">✦</span>
          <input type="password" id="adminPin" inputmode="numeric" autocomplete="current-password" placeholder="PIN admin">
        </div>
        <div class="help">PIN iniziale predefinito: <span class="mono">1234</span> (cambialo dopo il primo accesso). Puoi sbagliare al massimo 5 volte; poi occorre ricaricare la pagina. Se l'area è protetta da chiave, apri questa pagina con il link riservato fornito alla scuola.</div>
      </div>
      <div class="btn-row">
        <button class="btn btn-primary btn-block" id="loginBtn">Entra</button>
        <button class="btn btn-secondary btn-block" id="reloadBtn" type="button" style="display:none;">Ricarica la pagina</button>
      </div>
    </section>

    <p class="footer-note">Sistema locale. I dati restano nel Raspberry Pi della scuola. Nessun account, nessun cloud.</p>
  </main>

  <script src="/common.js"></script>
  <script>
    const MAX_ATTEMPTS = 5;
    let failed = 0;
    let locked = false;

    function lockForm(message) {
      locked = true;
      $('adminPin').disabled = true;
      $('loginBtn').disabled = true;
      $('loginBtn').textContent = 'Accesso bloccato';
      $('reloadBtn').style.display = 'inline-flex';
      showNotice($('notice'), message, 'error');
    }

    async function login() {
      if (locked) return;
      clearNotice($('notice'));
      const pin = $('adminPin').value;
      if (!pin) { showNotice($('notice'), 'Inserisci il PIN admin.', 'warn'); return; }
      setLoading($('loginBtn'), true, 'Accesso...');
      try {
        await API.post('/api/admin/login', { pin });
        location.href = '/admin.php';
      } catch (e) {
        failed++;
        if (failed >= MAX_ATTEMPTS || e.message.toLowerCase().includes('troppi tentativi')) {
          lockForm('Hai inserito il PIN errato ' + MAX_ATTEMPTS + ' volte. Per riprovare devi ricaricare la pagina.');
        } else {
          showNotice($('notice'), `${e.message} (tentativo ${failed} di ${MAX_ATTEMPTS}).`, 'error');
        }
      } finally {
        if (!locked) setLoading($('loginBtn'), false);
      }
    }

    $('loginBtn').addEventListener('click', login);
    $('adminPin').addEventListener('keydown', (e) => { if (e.key === 'Enter') login(); });
    $('reloadBtn').addEventListener('click', () => location.reload());
  </script>
</body>
</html>
