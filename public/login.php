<?php
// Scelta del tipo di accesso: docente oppure amministratore.
require_once __DIR__ . '/../php/auth.php';
header('Cache-Control: no-store, no-cache, must-revalidate');
?>
<!doctype html>
<html lang="it">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/png" href="/favicon.png">
  <title>Accesso - Colloqui ITT Fermi</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand">
        <div class="brand-logo"><img src="/logo.png" alt="Logo ITT Fermi"></div>
        <div>
          <h1>Colloqui scuola-famiglia</h1>
          <p>ITT Fermi · Accesso riservato</p>
        </div>
      </div>
      <nav class="topbar-nav">
        <button id="themeToggle" class="theme-toggle" type="button" aria-label="Modalità scura">🌙</button>
        <a href="/">Famiglie</a>
        <a href="/login" class="is-active">Accesso</a>
        <a href="/tv">Schermo TV</a>
      </nav>
    </div>
  </header>

  <main class="page page-narrow">
    <div class="hero">
      <div class="hero-copy">
        <div class="hero-school"><img src="/logo.png" alt="Logo ITT Fermi"><span>ITT Fermi · Colloqui scuola-famiglia</span></div>
        <h2>Scegli come entrare</h2>
        <p>Le famiglie non devono accedere: basta inquadrare il QR o aprire la pagina pubblica.</p>
      </div>
      <img class="hero-logo-watermark" src="/logo.png" alt="" aria-hidden="true">
    </div>

    <div class="grid-2">
      <section class="card card-accent">
        <div class="card-header">
          <div class="card-title">
            <span class="step-badge">●</span>
            <div>
              <h3>Area docente</h3>
              <p>Imposta materia e stato, chiama i numeri.</p>
            </div>
          </div>
        </div>
        <a class="btn btn-primary btn-block" href="/login_docente">Entra come docente</a>
      </section>

      <section class="card card-warn">
        <div class="card-header">
          <div class="card-title">
            <span class="step-badge amber">★</span>
            <div>
              <h3>Amministrazione</h3>
              <p>Gestisci docenti, QR e impostazioni.</p>
            </div>
          </div>
        </div>
        <a class="btn btn-secondary btn-block" href="/login_admin">Entra come amministratore</a>
      </section>
    </div>

    <p class="footer-note">Sistema locale della scuola: nessun dato personale delle famiglie viene salvato.</p>
  </main>

  <script src="/common.js"></script>
</body>
</html>
