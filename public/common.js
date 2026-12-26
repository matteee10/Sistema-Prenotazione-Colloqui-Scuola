const API = {
  async get(path) {
    const res = await fetch(path, { headers: { 'Accept': 'application/json' } });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || `Errore (${res.status})`);
    return data;
  },
  async post(path, body) {
    const res = await fetch(path, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || `Errore (${res.status})`);
    return data;
  },
  async put(path, body) {
    const res = await fetch(path, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || `Errore (${res.status})`);
    return data;
  },
  async del(path) {
    const res = await fetch(path, { method: 'DELETE', headers: { 'Accept': 'application/json' } });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || `Errore (${res.status})`);
    return data;
  }
};

function $(id) { return document.getElementById(id); }

function escapeHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function fmtNum(n) {
  if (n === null || n === undefined) return '—';
  const num = Number(n);
  if (!Number.isFinite(num)) return '—';
  return String(num).padStart(2, '0');
}

function showNotice(el, message, type = 'info') {
  if (!el) return;
  el.className = `notice notice-${type}`;
  el.textContent = message;
  el.style.display = message ? 'block' : 'none';
}

function clearNotice(el) {
  if (!el) return;
  el.textContent = '';
  el.className = 'notice';
  el.style.display = 'none';
}

function setLoading(btn, loading, loadingText = 'Attendere...') {
  if (!btn) return;
  if (loading) {
    btn.dataset.originalText = btn.textContent;
    btn.textContent = loadingText;
    btn.disabled = true;
  } else {
    btn.textContent = btn.dataset.originalText || btn.textContent;
    btn.disabled = false;
  }
}

function teacherLabel(t) {
  if (!t) return '';
  let label = String(t.name || '');
  if (t.subject) label += ` · ${t.subject}`;
  if (t.room) label += ` (${t.room})`;
  return label;
}

function subjectBadge(subject) {
  if (!subject) return '';
  return `<span class="subject-tag">${escapeHtml(subject)}</span>`;
}

function initialsOf(name) {
  return String(name || '')
    .replace(/^(prof\.?|prof\.ssa|sig\.?|sig\.ra|dott\.?|dott\.ssa)\s*/i, '')
    .trim().split(/\s+/).map(w => w[0] || '').join('').slice(0, 2).toUpperCase() || 'D';
}

function statusLabel(status) {
  switch (status) {
    case 'presente': return 'Presente';
    case 'assente': return 'Assente';
    case 'torna_subito': return 'Torna subito';
    default: return 'Presente';
  }
}

function statusPill(status) {
  const s = status || 'presente';
  const label = statusLabel(s);
  const cls = s === 'presente' ? 'pill-green' : (s === 'assente' ? 'pill-red' : 'pill-amber');
  return `<span class="pill ${cls}"><span class="status-dot ${escapeHtml(s)}"></span>${escapeHtml(label)}</span>`;
}

function fmtMinutes(min) {
  const n = Number(min);
  if (!Number.isFinite(n) || n <= 0) return null;
  if (n < 1) return '< 1 min';
  if (n < 10) return `${n.toFixed(1).replace('.', ',')} min`;
  return `${Math.round(n)} min`;
}

function formatAvgText(avgMinutes, avgSample) {
  const m = fmtMinutes(avgMinutes);
  if (!m || !avgSample) return 'Tempo medio non ancora disponibile (servono alcuni colloqui completati).';
  const n = Number(avgSample);
  const base = `Tempo medio di questo docente: circa ${m} per colloquio`;
  const sample = n === 1 ? ' (stima su 1 colloquio completato' : ` (stima su ${n} colloqui completati`;
  return base + sample + ', può variare).';
}

function formatDateTime(isoOrNow) {
  const d = isoOrNow ? new Date(isoOrNow) : new Date();
  return d.toLocaleString('it-IT', { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit', year: 'numeric' });
}

// Modalità scura: preferenza di sistema, salvata nel browser, commutabile in ogni pagina.
function initTheme() {
  const key = 'colloqui_theme';
  let theme;
  try { theme = localStorage.getItem(key); } catch { theme = null; }
  if (theme !== 'dark' && theme !== 'light') {
    theme = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }
  const apply = (t) => {
    document.documentElement.dataset.theme = t;
    const btn = $('themeToggle');
    if (btn) {
      btn.textContent = t === 'dark' ? '☀️' : '🌙';
      btn.setAttribute('aria-label', t === 'dark' ? 'Attiva modalità chiara' : 'Attiva modalità scura');
      btn.title = t === 'dark' ? 'Modalità chiara' : 'Modalità scura';
      btn.setAttribute('aria-pressed', t === 'dark' ? 'true' : 'false');
    }
  };
  apply(theme);
  const btn = $('themeToggle');
  if (btn) btn.addEventListener('click', () => {
    const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem(key, next); } catch { /* ignore */ }
    apply(next);
  });
}

initTheme();
