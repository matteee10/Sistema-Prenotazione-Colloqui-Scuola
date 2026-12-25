<!doctype html>
<html lang="it">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%230f766e'/%3E%3Ctext x='32' y='44' font-size='38' font-family='sans-serif' font-weight='800' fill='white' text-anchor='middle'%3EC%3C/text%3E%3C/svg%3E">
  <title>Colloqui scuola-famiglia - Inquadra il QR</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body class="tv-body">
  <header class="tv-topbar">
    <div class="tv-brand">
      <div class="brand-mark">C</div>
      <div>
        <div class="tv-kicker">Colloqui scuola-famiglia</div>
        <div class="tv-brand-sub">Benvenuti</div>
      </div>
    </div>
    <button class="btn btn-secondary btn-sm no-print" id="fullscreenBtn" type="button">Schermo intero</button>
  </header>

  <main class="tv-stage">
    <div class="tv-card" id="tvCard">
      <div class="tv-intro">
        <span class="hero-kicker">Prenotazione turno</span>
        <h1>Inquadra il QR code</h1>
        <p>Con la fotocamera del telefono apri il sito e prendi il tuo numero.</p>
      </div>

      <div class="tv-qr-frame">
        <div id="tvQr" class="tv-qr" role="img" aria-label="QR code per aprire il sito dei colloqui"></div>
      </div>

      <div class="tv-steps">
        <div class="tv-step"><span class="step-num">1</span> Inquadra il QR</div>
        <div class="tv-step"><span class="step-num">2</span> Scegli il docente</div>
        <div class="tv-step"><span class="step-num">3</span> Prendi il numero</div>
      </div>

      <div class="tv-url mono" id="tvUrl"></div>
      <div class="notice notice-warn tv-notice" id="tvClosed" style="display:none;">
        <strong>I colloqui sono terminati.</strong> Se hai bisogno di un colloquio, prenotalo tramite il registro elettronico.
      </div>
    </div>
  </main>

  <footer class="tv-footer">Nessuna app da installare · Nessun dato personale richiesto</footer>

  <script src="/qrcode.min.js"></script>
  <script src="/common.js"></script>
  <script>
    let currentUrl = '';

    function renderQr(url) {
      if (url === currentUrl) return;
      currentUrl = url;
      $('tvUrl').textContent = url;
      const box = $('tvQr');
      box.innerHTML = '';
      try {
        const qr = qrcode(0, 'M');
        qr.addData(url);
        qr.make();
        box.innerHTML = qr.createImgTag(6, 4);
        const img = box.querySelector('img');
        if (img) {
          img.alt = 'QR code del sito per prendere il numero';
          img.className = 'tv-qr-img';
        }
      } catch (e) {
        box.innerHTML = '<p class="notice notice-error">Impossibile generare il QR code.</p>';
      }
    }

    async function refresh() {
      let publicUrl = '';
      try {
        const s = await API.get('/api/settings');
        publicUrl = (s.publicUrl || '').trim();
        $('tvClosed').style.display = s.colloquiAperti === false ? 'block' : 'none';
      } catch { /* usa l'indirizzo del browser */ }
      const url = (publicUrl || location.origin).replace(/\/+$/, '') + '/';
      renderQr(url);
    }

    $('fullscreenBtn').addEventListener('click', async () => {
      try {
        if (document.fullscreenElement) await document.exitFullscreen();
        else await document.documentElement.requestFullscreen();
      } catch { /* il browser può negare il fullscreen */ }
    });

    refresh();
    setInterval(() => refresh().catch(() => {}), 60000);
  </script>
</body>
</html>
