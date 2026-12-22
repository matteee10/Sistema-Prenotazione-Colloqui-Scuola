import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import os from 'node:os';
import crypto from 'node:crypto';
import {
  db,
  verifyAdminPin,
  setAdminPin,
  listTeachers,
  getTeacher,
  createTeacher,
  updateTeacher,
  deleteTeacher,
  getTeacherStatus,
  createTicket,
  getTicket,
  getTicketPosition,
  listTeacherQueue,
  callNext,
  skipCurrent,
  recallCurrent,
  resetTeacherQueue,
  resetAllQueues,
  resetAllQueuesAndCompact,
  getStats,
  setTeacherStatus,
  verifyTeacherPassword,
  cancelTicket,
  setTeacherColloquiOpen,
  setAllColloquiOpen,
  areColloquiOpenGlobally,
  getSettingsPublic,
  setAutoResetConfig,
  getAutoResetConfig,
  markAutoResetRun,
  getDbPath,
} from './db.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const publicDir = path.join(__dirname, 'public');
const PORT = Number(process.env.PORT || 3000);
const HOST = process.env.HOST || '0.0.0.0';
// Admin area protection: if ADMIN_KEY is set, /admin and /api/admin/* require it.
// Access by opening /admin?k=<ADMIN_KEY> once (sets an HttpOnly gate cookie).
// This hides the admin panel from casual discovery on the school network.
const ADMIN_KEY = String(process.env.ADMIN_KEY || '').trim();
const ADMIN_GATE_COOKIE = 'admin_gate';
const ADMIN_GATE_MAX_AGE = 60 * 60 * 12; // 12h

// --- simple in-memory sessions (fine for local, single-process use) ---
const sessions = new Map(); // token -> { role: 'admin'|'teacher', teacherId?, createdAt }
const SESSION_TTL_MS = 1000 * 60 * 60 * 12; // 12h

// --- simple in-memory rate limiting (single-process, local use) ---
const rateBuckets = new Map(); // key -> { count, resetAt, blockedUntil }
function rateLimit(key, { windowMs, max, blockMs = windowMs }) {
  const now = Date.now();
  const b = rateBuckets.get(key) || { count: 0, resetAt: now + windowMs, blockedUntil: 0 };
  if (b.blockedUntil && now < b.blockedUntil) {
    return { ok: false, retryAfterMs: b.blockedUntil - now };
  }
  if (now > b.resetAt) {
    b.count = 0;
    b.resetAt = now + windowMs;
    b.blockedUntil = 0;
  }
  b.count += 1;
  if (b.count > max) {
    b.blockedUntil = now + blockMs;
    rateBuckets.set(key, b);
    return { ok: false, retryAfterMs: b.blockedUntil - now };
  }
  rateBuckets.set(key, b);
  return { ok: true };
}
function clientIp(req) {
  // Local network app; ignore XFF by default to avoid spoofing.
  return (req.socket && req.socket.remoteAddress) || 'unknown';
}
function cleanupRateBuckets() {
  const now = Date.now();
  for (const [k, b] of rateBuckets) {
    if (now > b.resetAt && now > (b.blockedUntil || 0)) rateBuckets.delete(k);
  }
}
setInterval(cleanupRateBuckets, 60_000).unref();

function cleanSessions() {
  const now = Date.now();
  for (const [k, v] of sessions) {
    if (now - v.createdAt > SESSION_TTL_MS) sessions.delete(k);
  }
}
setInterval(cleanSessions, 60_000).unref();

function makeToken() {
  return crypto.randomBytes(24).toString('hex');
}

function parseCookies(req) {
  const header = req.headers.cookie || '';
  const out = {};
  header.split(';').forEach(part => {
    const idx = part.indexOf('=');
    if (idx === -1) return;
    const k = part.slice(0, idx).trim();
    const v = part.slice(idx + 1).trim();
    if (k) out[k] = decodeURIComponent(v);
  });
  return out;
}

function getOrSetClientToken(req, res) {
  const cookies = parseCookies(req);
  let token = cookies.ctok;
  if (!token || !/^[a-f0-9]{32}$/i.test(token)) {
    token = crypto.randomBytes(16).toString('hex');
    // Session cookie (no Max-Age) - per browser session; enough for anti-double-click/idempotency.
    appendSetCookie(res, `ctok=${encodeURIComponent(token)}; HttpOnly; Path=/; SameSite=Lax`);
  }
  return token;
}

function getSession(req) {
  const cookies = parseCookies(req);
  const token = cookies.session;
  if (!token) return null;
  const s = sessions.get(token);
  if (!s) return null;
  if (Date.now() - s.createdAt > SESSION_TTL_MS) {
    sessions.delete(token);
    return null;
  }
  return { token, ...s };
}

function appendSetCookie(res, value) {
  const prev = res.getHeader('Set-Cookie');
  if (!prev) {
    res.setHeader('Set-Cookie', value);
  } else if (Array.isArray(prev)) {
    res.setHeader('Set-Cookie', [...prev, value]);
  } else {
    res.setHeader('Set-Cookie', [prev, value]);
  }
}

function setSessionCookie(res, token) {
  appendSetCookie(res, `session=${encodeURIComponent(token)}; HttpOnly; Path=/; SameSite=Lax; Max-Age=${60 * 60 * 12}`);
}

function clearSessionCookie(res) {
  appendSetCookie(res, 'session=; HttpOnly; Path=/; SameSite=Lax; Max-Age=0');
}

function makeAdminGateToken() {
  // Derive a stable-ish token from the key so we don't need to store it; key comparison is constant-time.
  return crypto.createHash('sha256').update('colloqui-admin-gate:' + ADMIN_KEY).digest('hex');
}

function hasAdminGate(req) {
  if (!ADMIN_KEY) return true; // no key configured => gate disabled (backward compat)
  const cookies = parseCookies(req);
  const token = cookies[ADMIN_GATE_COOKIE];
  if (!token) return false;
  const expected = makeAdminGateToken();
  try {
    return crypto.timingSafeEqual(Buffer.from(token), Buffer.from(expected));
  } catch {
    return false;
  }
}

function setAdminGateCookie(res) {
  const token = makeAdminGateToken();
  appendSetCookie(res, `${ADMIN_GATE_COOKIE}=${encodeURIComponent(token)}; HttpOnly; Path=/; SameSite=Strict; Max-Age=${ADMIN_GATE_MAX_AGE}`);
}

function requireAdminGate(req, res) {
  if (hasAdminGate(req)) return true;
  // Hide existence: return 404
  notFound(res);
  return false;
}

function json(res, status, data) {
  const body = JSON.stringify(data);
  res.writeHead(status, {
    'Content-Type': 'application/json; charset=utf-8',
    'Content-Length': Buffer.byteLength(body),
    'Cache-Control': 'no-store',
  });
  res.end(body);
}

function notFound(res) {
  json(res, 404, { error: 'Not found' });
}

function badRequest(res, message) {
  json(res, 400, { error: message || 'Bad request' });
}

function unauthorized(res, message = 'Non autorizzato') {
  json(res, 401, { error: message });
}

async function readBody(req, limitBytes = 1_000_000) {
  return await new Promise((resolve, reject) => {
    let size = 0;
    const chunks = [];
    req.on('data', chunk => {
      size += chunk.length;
      if (size > limitBytes) {
        reject(new Error('Body too large'));
        req.destroy();
        return;
      }
      chunks.push(chunk);
    });
    req.on('end', () => {
      if (chunks.length === 0) return resolve(null);
      const raw = Buffer.concat(chunks).toString('utf8');
      try {
        resolve(JSON.parse(raw));
      } catch {
        reject(new Error('JSON non valido'));
      }
    });
    req.on('error', reject);
  });
}

function requireAdmin(req, res) {
  const s = getSession(req);
  if (!s || s.role !== 'admin') {
    unauthorized(res);
    return null;
  }
  return s;
}

function requireTeacher(req, res, teacherId) {
  const s = getSession(req);
  if (!s) { unauthorized(res); return null; }
  if (s.role === 'admin') return s;
  if (s.role === 'teacher' && Number(s.teacherId) === Number(teacherId)) return s;
  unauthorized(res, 'Non autorizzato per questo docente');
  return null;
}

// --- SSE (real-time updates) ---
const sseClients = new Map(); // teacherId -> Set<res>

function sseSubscribe(teacherId, res) {
  const key = Number(teacherId);
  if (!sseClients.has(key)) sseClients.set(key, new Set());
  sseClients.get(key).add(res);
  res.on('close', () => {
    const set = sseClients.get(key);
    if (set) {
      set.delete(res);
      if (set.size === 0) sseClients.delete(key);
    }
  });
}

function sseBroadcast(teacherId, event, payload) {
  const key = Number(teacherId);
  const set = sseClients.get(key);
  if (!set || set.size === 0) return;
  const data = `event: ${event}\ndata: ${JSON.stringify(payload)}\n\n`;
  for (const res of set) {
    try { res.write(data); } catch { /* ignore broken pipe */ }
  }
}

function broadcastTeacherStatus(teacherId) {
  const status = getTeacherStatus(teacherId);
  if (status) sseBroadcast(teacherId, 'status', status);
}

// --- static file serving ---
const MIME = {
  '.html': 'text/html; charset=utf-8',
  '.css': 'text/css; charset=utf-8',
  '.js': 'application/javascript; charset=utf-8',
  '.json': 'application/json; charset=utf-8',
  '.svg': 'image/svg+xml',
  '.png': 'image/png',
  '.ico': 'image/x-icon',
  '.txt': 'text/plain; charset=utf-8',
};

function serveStatic(req, res, urlPath) {
  let rel = urlPath === '/' ? '/index.html' : urlPath;
  // prevent path traversal
  const safe = path.normalize(rel).replace(/^([.][.][/\\])+/, '');
  const filePath = path.join(publicDir, safe);
  if (!filePath.startsWith(publicDir)) {
    notFound(res);
    return;
  }
  fs.readFile(filePath, (err, data) => {
    if (err) {
      // SPA-ish fallback for convenience: serve index for unknown top-level pages
      if (rel !== '/index.html' && !path.extname(rel)) {
        fs.readFile(path.join(publicDir, 'index.html'), (e2, d2) => {
          if (e2) return notFound(res);
          res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' });
          res.end(d2);
        });
        return;
      }
      notFound(res);
      return;
    }
    const ext = path.extname(filePath).toLowerCase();
    res.writeHead(200, {
      'Content-Type': MIME[ext] || 'application/octet-stream',
      'Cache-Control': 'no-store',
    });
    res.end(data);
  });
}

function getLocalIPs() {
  const nets = os.networkInterfaces();
  const ips = [];
  for (const name of Object.keys(nets)) {
    for (const net of nets[name] || []) {
      if (net.family === 'IPv4' && !net.internal) ips.push(net.address);
    }
  }
  return ips;
}

// --- Auto reset (manual config, checked by timer) ---
let autoResetTimer = null;

function todayLocalDateStr() {
  const d = new Date();
  const y = d.getFullYear();
  const m = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${y}-${m}-${day}`;
}

function checkAutoReset() {
  try {
    const cfg = getAutoResetConfig();
    if (!cfg.enabled || !cfg.time) return;
    const now = new Date();
    const hhmm = `${String(now.getHours()).padStart(2,'0')}:${String(now.getMinutes()).padStart(2,'0')}`;
    const today = todayLocalDateStr();
    if (hhmm >= cfg.time && cfg.lastRunDate !== today) {
      console.log(`[auto-reset] Triggering auto reset at ${hhmm} (${today})`);
      resetAllQueuesAndCompact();
      markAutoResetRun(today);
      // Also close colloqui globally? No - reset queues only; admin/teachers decide closure.
      for (const teacherId of sseClients.keys()) broadcastTeacherStatus(teacherId);
    }
  } catch (e) {
    console.error('[auto-reset] error:', e.message);
  }
}

function scheduleAutoReset() {
  if (autoResetTimer) { clearInterval(autoResetTimer); autoResetTimer = null; }
  // check every 30 seconds (lightweight)
  autoResetTimer = setInterval(checkAutoReset, 30_000);
  autoResetTimer.unref?.();
  // also check shortly after startup
  setTimeout(checkAutoReset, 2000).unref?.();
}

// --- API routing ---
function isSameOriginMutation(req) {
  const method = (req.method || 'GET').toUpperCase();
  if (method === 'GET' || method === 'HEAD' || method === 'OPTIONS') return true;
  const origin = req.headers.origin;
  if (!origin) return true; // non-browser/older clients; cookie is SameSite Lax
  const host = req.headers.host;
  if (!host) return false;
  try {
    const o = new URL(origin);
    return o.host === host;
  } catch {
    return false;
  }
}

async function handleApi(req, res, url) {
  const method = req.method || 'GET';
  const p = url.pathname;

  if (!isSameOriginMutation(req)) {
    return json(res, 403, { error: 'Richiesta non valida (origine).' });
  }

  // Health/info
  if (method === 'GET' && p === '/api/health') {
    return json(res, 200, { ok: true, time: new Date().toISOString() });
  }

  if (method === 'GET' && p === '/api/info') {
    const ips = getLocalIPs();
    const port = PORT;
    const urls = ips.map(ip => `http://${ip}:${port}`);
    return json(res, 200, { port, ips, urls, hostname: os.hostname() });
  }

  // Public settings (open/closed state)
  if (method === 'GET' && p === '/api/settings') {
    return json(res, 200, getSettingsPublic());
  }

  // Session
  if (method === 'GET' && p === '/api/session') {
    const s = getSession(req);
    if (!s) return json(res, 200, { authenticated: false });
    const payload = { authenticated: true, role: s.role };
    if (s.role === 'teacher') {
      payload.teacherId = s.teacherId;
      const t = getTeacher(s.teacherId);
      payload.teacherName = t ? t.name : null;
    }
    return json(res, 200, payload);
  }

  if (method === 'POST' && p === '/api/logout') {
    const s = getSession(req);
    if (s) sessions.delete(s.token);
    clearSessionCookie(res);
    return json(res, 200, { ok: true });
  }

  // Admin gate for all admin APIs
  if (p.startsWith('/api/admin/')) {
    if (!requireAdminGate(req, res)) return;
  }

  // Admin login
  if (method === 'POST' && p === '/api/admin/login') {
    const ip = clientIp(req);
    const rl = rateLimit(`admin-login:${ip}`, { windowMs: 10 * 60 * 1000, max: 15, blockMs: 5 * 60 * 1000 });
    if (!rl.ok) return json(res, 429, { error: 'Troppi tentativi. Riprova tra poco.' });
    const body = await readBody(req).catch(e => { badRequest(res, e.message); return undefined; });
    if (body === undefined) return;
    const pin = String(body?.pin || '');
    if (!verifyAdminPin(pin)) {
      rateLimit(`admin-login-fail:${ip}`, { windowMs: 10 * 60 * 1000, max: 5, blockMs: 5 * 60 * 1000 });
      return unauthorized(res, 'PIN admin non valido');
    }
    const token = makeToken();
    sessions.set(token, { role: 'admin', createdAt: Date.now() });
    setSessionCookie(res, token);
    return json(res, 200, { ok: true, role: 'admin' });
  }

  if (method === 'POST' && p === '/api/admin/change-pin') {
    if (!requireAdmin(req, res)) return;
    const body = await readBody(req).catch(e => { badRequest(res, e.message); return undefined; });
    if (body === undefined) return;
    const current = String(body?.currentPin || '');
    const next = String(body?.newPin || '');
    if (!verifyAdminPin(current)) return unauthorized(res, 'PIN attuale non valido');
    if (!/^\d{4,8}$/.test(next)) return badRequest(res, 'Il nuovo PIN deve avere 4-8 cifre');
    setAdminPin(next);
    return json(res, 200, { ok: true });
  }

  // Public: list active teachers
  if (method === 'GET' && p === '/api/teachers') {
    return json(res, 200, { teachers: listTeachers({ includeInactive: false }) });
  }

  // Admin: list all teachers
  if (method === 'GET' && p === '/api/admin/teachers') {
    if (!requireAdmin(req, res)) return;
    // Do not expose password hashes to the browser.
    const teachers = listTeachers({ includeInactive: true, includePin: false }).map(t => ({
      id: t.id, name: t.name, room: t.room, active: t.active, status: t.status, created_at: t.created_at,
      colloquiOpen: Number(t.colloqui_open) === 1,
      hasPassword: true,
    }));
    return json(res, 200, { teachers });
  }

  function safeTeacher(t) {
    if (!t) return t;
    return { id: t.id, name: t.name, room: t.room, active: t.active, status: t.status, hasPassword: true };
  }

  // Admin: create teacher
  if (method === 'POST' && p === '/api/admin/teachers') {
    if (!requireAdmin(req, res)) return;
    const body = await readBody(req).catch(e => { badRequest(res, e.message); return undefined; });
    if (body === undefined) return;
    try {
      const teacher = createTeacher({
        name: body?.name,
        room: body?.room,
        password: body?.password ?? body?.pin,
        status: body?.status,
      });
      return json(res, 201, { teacher: safeTeacher(teacher) });
    } catch (e) {
      return badRequest(res, e.message);
    }
  }

  // Admin: stats & reset all
  if (method === 'GET' && p === '/api/admin/stats') {
    if (!requireAdmin(req, res)) return;
    return json(res, 200, { stats: getStats() });
  }

  if (method === 'POST' && p === '/api/admin/reset-all') {
    if (!requireAdmin(req, res)) return;
    resetAllQueuesAndCompact();
    for (const teacherId of sseClients.keys()) broadcastTeacherStatus(teacherId);
    return json(res, 200, { ok: true });
  }

  if (method === 'POST' && p === '/api/admin/colloqui-open') {
    if (!requireAdmin(req, res)) return;
    const body = await readBody(req).catch(e => { badRequest(res, e.message); return undefined; });
    if (body === undefined) return;
    const open = !!body?.open;
    setAllColloquiOpen(open);
    // broadcast updated status to all teachers
    for (const t of listTeachers({ includeInactive: true })) broadcastTeacherStatus(t.id);
    return json(res, 200, { ok: true, colloquiAperti: areColloquiOpenGlobally() });
  }

  if (method === 'GET' && p === '/api/admin/auto-reset') {
    if (!requireAdmin(req, res)) return;
    return json(res, 200, { config: getAutoResetConfig() });
  }

  if (method === 'POST' && p === '/api/admin/auto-reset') {
    if (!requireAdmin(req, res)) return;
    const body = await readBody(req).catch(e => { badRequest(res, e.message); return undefined; });
    if (body === undefined) return;
    try {
      setAutoResetConfig({ enabled: !!body?.enabled, time: body?.time ?? '' });
      scheduleAutoReset();
      return json(res, 200, { ok: true, config: getAutoResetConfig() });
    } catch (e) {
      return badRequest(res, e.message);
    }
  }

  if (method === 'GET' && p === '/api/admin/backup') {
    if (!requireAdmin(req, res)) return;
    // Safe backup using VACUUM INTO into a temp file
    const stamp = new Date().toISOString().replace(/[:.]/g, '-');
    const tmp = path.join(os.tmpdir(), `colloqui-backup-${stamp}.db`);
    try {
      // VACUUM INTO requires a literal or parameter; use parameterized exec via prepare is not supported for VACUUM INTO in this API.
      // Use a safely quoted path (no single quotes).
      const safePath = tmp.replace(/'/g, "''");
      db.exec(`VACUUM INTO '${safePath}'`);
      const data = fs.readFileSync(tmp);
      try { fs.unlinkSync(tmp); } catch {}
      res.writeHead(200, {
        'Content-Type': 'application/octet-stream',
        'Content-Disposition': `attachment; filename="colloqui-backup-${stamp}.db"`,
        'Content-Length': data.length,
        'Cache-Control': 'no-store',
      });
      res.end(data);
      return;
    } catch (e) {
      try { fs.unlinkSync(tmp); } catch {}
      return json(res, 500, { error: 'Impossibile creare il backup' });
    }
  }

  // Teacher login
  if (method === 'POST' && p === '/api/teacher/login') {
    const ip = clientIp(req);
    const rl = rateLimit(`teacher-login:${ip}`, { windowMs: 10 * 60 * 1000, max: 20, blockMs: 2 * 60 * 1000 });
    if (!rl.ok) return json(res, 429, { error: 'Troppi tentativi. Riprova tra poco.' });
    const body = await readBody(req).catch(e => { badRequest(res, e.message); return undefined; });
    if (body === undefined) return;
    const teacherId = Number(body?.teacherId);
    const password = String(body?.password ?? body?.pin ?? '');
    const teacher = getTeacher(teacherId);
    if (!teacher) return badRequest(res, 'Docente non trovato');
    const check = verifyTeacherPassword(teacherId, password);
    if (!check.ok) {
      rateLimit(`teacher-login-fail:${ip}:${teacherId}`, { windowMs: 10 * 60 * 1000, max: 5, blockMs: 2 * 60 * 1000 });
      return unauthorized(res, 'Password non valida');
    }
    const token = makeToken();
    sessions.set(token, { role: 'teacher', teacherId: teacher.id, createdAt: Date.now() });
    setSessionCookie(res, token);
    return json(res, 200, { ok: true, role: 'teacher', teacher: { id: teacher.id, name: teacher.name, room: teacher.room, status: teacher.status || 'presente' } });
  }

  // Teacher-specific routes
  const teacherMatch = p.match(/^\/api\/teachers\/(\d+)(\/.*)?$/);
  if (teacherMatch) {
    const teacherId = Number(teacherMatch[1]);
    const rest = teacherMatch[2] || '';

    // Public status
    if (method === 'GET' && rest === '/status') {
      const status = getTeacherStatus(teacherId);
      if (!status) return notFound(res);
      // hide PIN/password, expose only public info
      return json(res, 200, {
        teacher: {
          id: status.teacher.id,
          name: status.teacher.name,
          room: status.teacher.room,
          active: !!status.teacher.active,
          status: status.teacher.status || 'presente',
          colloquiOpen: Number(status.teacher.colloqui_open) === 1,
        },
        current: status.current,
        waitingCount: status.waitingCount,
        lastNumber: status.lastNumber,
        nextNumber: status.nextNumber,
        avgMinutes: status.avgMinutes,
        avgSample: status.avgSample,
        globalColloquiOpen: areColloquiOpenGlobally(),
      });
    }

    // Public SSE stream
    if (method === 'GET' && rest === '/stream') {
      const status = getTeacherStatus(teacherId);
      if (!status) return notFound(res);
      res.writeHead(200, {
        'Content-Type': 'text/event-stream; charset=utf-8',
        'Cache-Control': 'no-cache, no-transform',
        'Connection': 'keep-alive',
        'X-Accel-Buffering': 'no',
      });
      res.write(`retry: 3000\n\n`);
      res.write(`event: status\ndata: ${JSON.stringify(status)}\n\n`);
      sseSubscribe(teacherId, res);
      // keepalive ping
      const ping = setInterval(() => {
        try { res.write(': ping\n\n'); } catch { /* ignore */ }
      }, 25000);
      res.on('close', () => clearInterval(ping));
      return;
    }

    // Public: take a ticket
    if (method === 'POST' && rest === '/ticket') {
      const ip = clientIp(req);
      const rl = rateLimit(`ticket:${ip}:${teacherId}`, { windowMs: 60 * 1000, max: 10, blockMs: 60 * 1000 });
      if (!rl.ok) return json(res, 429, { error: 'Troppi tentativi. Attendi qualche secondo e riprova.' });
      try {
        const clientToken = getOrSetClientToken(req, res);
        const ticket = createTicket(teacherId, clientToken);
        const status = getTeacherStatus(teacherId);
        broadcastTeacherStatus(teacherId);
        return json(res, 201, { ticket, status });
      } catch (e) {
        return badRequest(res, e.message);
      }
    }

    // Public: cancel own ticket (rinuncia)
    const ticketCancelMatch = rest.match(/^\/ticket\/(\d+)\/cancel$/);
    if (method === 'POST' && ticketCancelMatch) {
      const ticketId = Number(ticketCancelMatch[1]);
      const cookies = parseCookies(req);
      const clientToken = cookies.ctok || null;
      const rl = rateLimit(`cancel:${clientIp(req)}:${teacherId}`, { windowMs: 60 * 1000, max: 20, blockMs: 60 * 1000 });
      if (!rl.ok) return json(res, 429, { error: 'Troppi tentativi. Riprova tra poco.' });
      const result = cancelTicket(teacherId, ticketId, clientToken);
      if (!result.ok) {
        const msg = result.reason === 'not_waiting' ? 'Il numero non è più in attesa (potrebbe essere già stato chiamato).' :
                    result.reason === 'forbidden' ? 'Non puoi annullare questo numero da questo dispositivo.' :
                    'Numero non trovato.';
        return badRequest(res, msg);
      }
      broadcastTeacherStatus(teacherId);
      return json(res, 200, { ok: true, status: getTeacherStatus(teacherId) });
    }

    // Public: ticket position (for a specific ticket the user holds)
    const ticketPosMatch = rest.match(/^\/ticket\/(\d+)$/);
    if (method === 'GET' && ticketPosMatch) {
      const ticketId = Number(ticketPosMatch[1]);
      const ticket = getTicket(ticketId);
      if (!ticket || Number(ticket.teacher_id) !== teacherId) return notFound(res);
      const status = getTeacherStatus(teacherId);
      const ahead = ticket.status === 'waiting' ? getTicketPosition(teacherId, ticket.number) : 0;
      return json(res, 200, { ticket, ahead, status });
    }

    // Teacher/admin: full queue
    if (method === 'GET' && rest === '/queue') {
      if (!requireTeacher(req, res, teacherId)) return;
      const status = getTeacherStatus(teacherId);
      if (!status) return notFound(res);
      const queue = listTeacherQueue(teacherId);
      return json(res, 200, { teacher: { id: status.teacher.id, name: status.teacher.name, room: status.teacher.room, status: status.teacher.status || 'presente', colloquiOpen: Number(status.teacher.colloqui_open) === 1 }, queue, avgMinutes: status.avgMinutes, avgSample: status.avgSample });
    }

    // Teacher/admin actions
    if (method === 'POST' && rest === '/next') {
      if (!requireTeacher(req, res, teacherId)) return;
      const result = callNext(teacherId);
      broadcastTeacherStatus(teacherId);
      return json(res, 200, { ok: true, ...result, status: getTeacherStatus(teacherId) });
    }

    if (method === 'POST' && rest === '/skip') {
      if (!requireTeacher(req, res, teacherId)) return;
      const result = skipCurrent(teacherId);
      broadcastTeacherStatus(teacherId);
      return json(res, 200, { ok: true, ...result, status: getTeacherStatus(teacherId) });
    }

    if (method === 'POST' && rest === '/recall') {
      if (!requireTeacher(req, res, teacherId)) return;
      const result = recallCurrent(teacherId);
      broadcastTeacherStatus(teacherId);
      if (result) {
        sseBroadcast(teacherId, 'recall', { number: result.number, at: new Date().toISOString() });
      }
      return json(res, 200, { ok: true, current: result, status: getTeacherStatus(teacherId) });
    }

    if (method === 'POST' && rest === '/reset') {
      if (!requireTeacher(req, res, teacherId)) return;
      resetTeacherQueue(teacherId);
      broadcastTeacherStatus(teacherId);
      return json(res, 200, { ok: true, status: getTeacherStatus(teacherId) });
    }

    // Teacher/admin: set public status (presente/assente/torna_subito)
    if (method === 'POST' && rest === '/status') {
      if (!requireTeacher(req, res, teacherId)) return;
      const body = await readBody(req).catch(e => { badRequest(res, e.message); return undefined; });
      if (body === undefined) return;
      try {
        const teacher = setTeacherStatus(teacherId, body?.status);
        broadcastTeacherStatus(teacherId);
        return json(res, 200, { ok: true, teacher: { id: teacher.id, name: teacher.name, room: teacher.room, status: teacher.status } });
      } catch (e) {
        return badRequest(res, e.message);
      }
    }

    // Teacher/admin: end or reopen colloqui for THIS teacher
    if (method === 'POST' && rest === '/colloqui') {
      if (!requireTeacher(req, res, teacherId)) return;
      const body = await readBody(req).catch(e => { badRequest(res, e.message); return undefined; });
      if (body === undefined) return;
      try {
        const teacher = setTeacherColloquiOpen(teacherId, !!body?.open);
        broadcastTeacherStatus(teacherId);
        return json(res, 200, { ok: true, teacher: { id: teacher.id, name: teacher.name, room: teacher.room, colloquiOpen: Number(teacher.colloqui_open) === 1 }, globalColloquiOpen: areColloquiOpenGlobally() });
      } catch (e) {
        return badRequest(res, e.message);
      }
    }

    // Admin: update/delete teacher
    if (method === 'PUT' && rest === '') {
      if (!requireAdmin(req, res)) return;
      const body = await readBody(req).catch(e => { badRequest(res, e.message); return undefined; });
      if (body === undefined) return;
      try {
        const teacher = updateTeacher(teacherId, body || {});
        broadcastTeacherStatus(teacherId);
        return json(res, 200, { teacher: safeTeacher(teacher) });
      } catch (e) {
        return badRequest(res, e.message);
      }
    }

    if (method === 'DELETE' && rest === '') {
      if (!requireAdmin(req, res)) return;
      const ok = deleteTeacher(teacherId);
      if (!ok) return notFound(res);
      return json(res, 200, { ok: true });
    }

    return notFound(res);
  }

  // Fallback for admin teacher update/delete under /api/admin/teachers/:id
  const adminTeacherMatch = p.match(/^\/api\/admin\/teachers\/(\d+)$/);
  if (adminTeacherMatch) {
    if (!requireAdmin(req, res)) return;
    const teacherId = Number(adminTeacherMatch[1]);
    if (method === 'PUT') {
      const body = await readBody(req).catch(e => { badRequest(res, e.message); return undefined; });
      if (body === undefined) return;
      try {
        const teacher = updateTeacher(teacherId, body || {});
        broadcastTeacherStatus(teacherId);
        return json(res, 200, { teacher: safeTeacher(teacher) });
      } catch (e) {
        return badRequest(res, e.message);
      }
    }
    if (method === 'DELETE') {
      const ok = deleteTeacher(teacherId);
      if (!ok) return notFound(res);
      return json(res, 200, { ok: true });
    }
  }

  return notFound(res);
}

const server = http.createServer(async (req, res) => {
  try {
    const url = new URL(req.url || '/', `http://${req.headers.host || 'localhost'}`);
    if (url.pathname.startsWith('/api/')) {
      return await handleApi(req, res, url);
    }
    // Friendly routes
    if (url.pathname === '/admin' || url.pathname === '/admin.html') {
      // Hidden admin area: requires ADMIN_KEY gate when configured.
      if (ADMIN_KEY) {
        const key = url.searchParams.get('k') || '';
        if (key) {
          try {
            const ok = crypto.timingSafeEqual(Buffer.from(key), Buffer.from(ADMIN_KEY));
            if (ok) {
              const token = makeAdminGateToken();
              res.writeHead(302, {
                'Set-Cookie': `${ADMIN_GATE_COOKIE}=${encodeURIComponent(token)}; HttpOnly; Path=/; SameSite=Strict; Max-Age=${ADMIN_GATE_MAX_AGE}`,
                'Location': '/admin',
                'Cache-Control': 'no-store',
              });
              res.end();
              return;
            }
          } catch { /* fallthrough */ }
        }
        if (!hasAdminGate(req)) {
          // Hide existence
          return notFound(res);
        }
      }
      return serveStatic(req, res, '/admin.html');
    }
    if (url.pathname === '/docente') return serveStatic(req, res, '/teacher.html');
    return serveStatic(req, res, url.pathname);
  } catch (e) {
    console.error('Request error:', e);
    if (!res.headersSent) json(res, 500, { error: 'Errore interno' });
    else try { res.end(); } catch { /* ignore */ }
  }
});

scheduleAutoReset();

server.listen(PORT, HOST, () => {
  console.log('');
  console.log('==============================================');
  console.log('  PROGETTO "COLLOQUI" - sistema code attivo');
  console.log('==============================================');
  console.log(`  Locale:   http://localhost:${PORT}`);
  const ips = getLocalIPs();
  if (ips.length) {
    console.log('  In rete:');
    ips.forEach(ip => console.log(`            http://${ip}:${PORT}`));
  } else {
    console.log('  In rete:  (nessuna interfaccia di rete rilevata)');
  }
  console.log('');
  console.log('  Pagine:');
  console.log(`    Famiglie:  /            (scegli docente e prendi numero)`);
  console.log(`    Docente:   /docente     (login con PIN docente)`);
  console.log(`    Admin:     /admin       (gestione docenti/QR, PIN admin)`);
  console.log('');
  console.log(`  PIN admin iniziale: ${process.env.ADMIN_PIN || '1234'} (cambialo in /admin)`);
  console.log('  Database:', process.env.DB_PATH || path.join(__dirname, 'data', 'colloqui.db'));
  console.log('==============================================');
  console.log('');
});
