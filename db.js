import { DatabaseSync } from 'node:sqlite';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import crypto from 'node:crypto';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const dataDir = path.join(__dirname, 'data');
fs.mkdirSync(dataDir, { recursive: true });

const dbPath = process.env.DB_PATH || path.join(dataDir, 'colloqui.db');
export const db = new DatabaseSync(dbPath);

db.exec('PRAGMA journal_mode = WAL;');
db.exec('PRAGMA synchronous = NORMAL;');
db.exec('PRAGMA busy_timeout = 5000;');
db.exec('PRAGMA foreign_keys = ON;');
db.exec('PRAGMA temp_store = MEMORY;');

db.exec(`
  CREATE TABLE IF NOT EXISTS teachers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    room TEXT NOT NULL DEFAULT '',
    pin TEXT NOT NULL,
    active INTEGER NOT NULL DEFAULT 1,
    status TEXT NOT NULL DEFAULT 'presente', -- presente | assente | torna_subito
    colloqui_open INTEGER NOT NULL DEFAULT 1, -- 1=open, 0=closed for this teacher
    created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
  );

  CREATE TABLE IF NOT EXISTS tickets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    teacher_id INTEGER NOT NULL REFERENCES teachers(id) ON DELETE CASCADE,
    number INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'waiting', -- waiting | current | done | skipped
    client_token TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
    called_at TEXT,
    done_at TEXT
  );

  CREATE INDEX IF NOT EXISTS idx_tickets_teacher_status ON tickets(teacher_id, status, number);
  CREATE INDEX IF NOT EXISTS idx_tickets_teacher_number ON tickets(teacher_id, number);

  CREATE TABLE IF NOT EXISTS settings (
    key TEXT PRIMARY KEY,
    value TEXT NOT NULL
  );
`);

// Lightweight migration for existing DBs
try {
  const cols = db.prepare("PRAGMA table_info(teachers)").all();
  const names = new Set(cols.map(c => c.name));
  if (!names.has('status')) db.exec("ALTER TABLE teachers ADD COLUMN status TEXT NOT NULL DEFAULT 'presente'");
  if (!names.has('colloqui_open')) db.exec("ALTER TABLE teachers ADD COLUMN colloqui_open INTEGER NOT NULL DEFAULT 1");
} catch (e) {
  console.error('Migration warning:', e.message);
}
try {
  const cols = db.prepare("PRAGMA table_info(tickets)").all();
  const hasClientToken = cols.some(c => c.name === 'client_token');
  if (!hasClientToken) {
    db.exec("ALTER TABLE tickets ADD COLUMN client_token TEXT");
  }
  db.exec("CREATE INDEX IF NOT EXISTS idx_tickets_teacher_client ON tickets(teacher_id, client_token, status)");
} catch (e) {
  console.error('Migration warning:', e.message);
}

function getSetting(key) {
  const row = db.prepare('SELECT value FROM settings WHERE key = ?').get(key);
  return row ? row.value : null;
}

function setSetting(key, value) {
  db.prepare('INSERT INTO settings(key, value) VALUES(?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value').run(key, value);
}

// Default admin PIN (can be changed via env or admin panel). Stored as plain for local-only simplicity.
const defaultAdminPin = process.env.ADMIN_PIN || '1234';
if (!getSetting('admin_pin')) {
  setSetting('admin_pin', defaultAdminPin);
}

export function verifyAdminPin(pin) {
  const stored = getSetting('admin_pin');
  if (stored == null) return false;
  const ok = verifySecret(String(pin), stored);
  // Transparent migration of legacy plaintext PIN
  if (ok && !isHashedSecret(stored)) {
    setSetting('admin_pin', hashSecret(String(pin)));
  }
  return ok;
}

export function setAdminPin(pin) {
  setSetting('admin_pin', hashSecret(String(pin)));
}

function hashSecret(secret) {
  const salt = crypto.randomBytes(16).toString('hex');
  const hash = crypto.scryptSync(String(secret), salt, 64).toString('hex');
  return `scrypt$${salt}$${hash}`;
}

function verifySecret(secret, stored) {
  const raw = String(secret ?? '');
  const saved = String(stored ?? '');
  if (saved.startsWith('scrypt$')) {
    const parts = saved.split('$');
    if (parts.length !== 3) return false;
    const [, salt, expected] = parts;
    try {
      const actual = crypto.scryptSync(raw, salt, 64);
      const expBuf = Buffer.from(expected, 'hex');
      if (actual.length !== expBuf.length) return false;
      return crypto.timingSafeEqual(actual, expBuf);
    } catch {
      return false;
    }
  }
  // Legacy plaintext fallback (migrate on successful check by caller)
  if (raw.length !== saved.length) return false;
  try {
    return crypto.timingSafeEqual(Buffer.from(raw), Buffer.from(saved));
  } catch {
    return false;
  }
}

function isHashedSecret(stored) {
  return String(stored || '').startsWith('scrypt$');
}

export function listTeachers({ includeInactive = false, includePin = false } = {}) {
  if (includeInactive) {
    if (includePin) {
      return db.prepare('SELECT id, name, room, pin, active, status, colloqui_open, created_at FROM teachers ORDER BY active DESC, name COLLATE NOCASE').all();
    }
    return db.prepare('SELECT id, name, room, active, status, colloqui_open, created_at FROM teachers ORDER BY active DESC, name COLLATE NOCASE').all();
  }
  return db.prepare('SELECT id, name, room, active, status, colloqui_open FROM teachers WHERE active = 1 ORDER BY name COLLATE NOCASE').all();
}

export function getTeacher(id) {
  return db.prepare('SELECT id, name, room, pin, active, status, colloqui_open FROM teachers WHERE id = ?').get(id) || null;
}

function normalizePassword(pw) {
  return String(pw ?? '').trim();
}

function validatePassword(pw) {
  const clean = normalizePassword(pw);
  if (clean.length < 6) throw new Error('La password deve avere almeno 6 caratteri');
  if (clean.length > 64) throw new Error('La password è troppo lunga (max 64 caratteri)');
  if (!/[A-Za-z]/.test(clean) || !/[^A-Za-z\s]/.test(clean)) {
    throw new Error('La password deve contenere lettere e almeno un numero o simbolo');
  }
  return clean;
}

export const TEACHER_STATUSES = ['presente', 'assente', 'torna_subito'];

export function normalizeStatus(status) {
  const s = String(status || '').trim().toLowerCase();
  return TEACHER_STATUSES.includes(s) ? s : null;
}

export function createTeacher({ name, room = '', pin, password, status }) {
  const cleanName = String(name || '').trim();
  const cleanRoom = String(room || '').trim();
  const cleanPw = validatePassword(password ?? pin);
  const cleanStatus = normalizeStatus(status) || 'presente';
  if (!cleanName) throw new Error('Nome docente obbligatorio');
  const info = db.prepare('INSERT INTO teachers(name, room, pin, active, status) VALUES(?, ?, ?, 1, ?)').run(cleanName, cleanRoom, hashSecret(cleanPw), cleanStatus);
  return getTeacher(Number(info.lastInsertRowid));
}

export function updateTeacher(id, { name, room, pin, password, active, status }) {
  const existing = getTeacher(id);
  if (!existing) throw new Error('Docente non trovato');
  const cleanName = name !== undefined ? String(name).trim() : existing.name;
  const cleanRoom = room !== undefined ? String(room).trim() : existing.room;
  let cleanPw = existing.pin;
  const incomingPw = password !== undefined ? password : pin;
  if (incomingPw !== undefined && String(incomingPw).trim() !== '') {
    cleanPw = hashSecret(validatePassword(incomingPw));
  }
  const cleanActive = active !== undefined ? (active ? 1 : 0) : existing.active;
  let cleanStatus = existing.status || 'presente';
  if (status !== undefined) {
    const normalized = normalizeStatus(status);
    if (!normalized) throw new Error('Stato non valido');
    cleanStatus = normalized;
  }
  if (!cleanName) throw new Error('Nome docente obbligatorio');
  db.prepare('UPDATE teachers SET name=?, room=?, pin=?, active=?, status=? WHERE id=?').run(cleanName, cleanRoom, cleanPw, cleanActive, cleanStatus, id);
  return getTeacher(id);
}

export function deleteTeacher(id) {
  const info = db.prepare('DELETE FROM teachers WHERE id = ?').run(id);
  return info.changes > 0;
}

export function verifyTeacherPassword(teacherId, password) {
  const row = db.prepare('SELECT id, pin FROM teachers WHERE id = ?').get(teacherId);
  if (!row) return { ok: false, reason: 'not_found' };
  const ok = verifySecret(String(password ?? ''), row.pin);
  if (ok && !isHashedSecret(row.pin)) {
    // migrate plaintext legacy password
    try {
      const clean = validatePassword(password);
      db.prepare('UPDATE teachers SET pin = ? WHERE id = ?').run(hashSecret(clean), teacherId);
    } catch {
      // if legacy password doesn't meet new policy, still migrate its hash as-is
      db.prepare('UPDATE teachers SET pin = ? WHERE id = ?').run(hashSecret(String(password)), teacherId);
    }
  }
  return { ok };
}

export function setTeacherStatus(id, status) {
  const normalized = normalizeStatus(status);
  if (!normalized) throw new Error('Stato non valido');
  const info = db.prepare('UPDATE teachers SET status = ? WHERE id = ?').run(normalized, id);
  if (info.changes === 0) throw new Error('Docente non trovato');
  return getTeacher(id);
}

export function getTeacherStatus(teacherId) {
  const teacher = db.prepare('SELECT id, name, room, active, status, colloqui_open FROM teachers WHERE id = ?').get(teacherId);
  if (!teacher) return null;

  const current = db.prepare(`
    SELECT id, number, status, called_at
    FROM tickets
    WHERE teacher_id = ? AND status = 'current'
    ORDER BY called_at DESC, id DESC
    LIMIT 1
  `).get(teacherId) || null;

  const waitingCountRow = db.prepare(`
    SELECT COUNT(*) AS c FROM tickets WHERE teacher_id = ? AND status = 'waiting'
  `).get(teacherId);
  const waitingCount = waitingCountRow ? Number(waitingCountRow.c) : 0;

  const lastNumberRow = db.prepare(`
    SELECT MAX(number) AS m FROM tickets WHERE teacher_id = ?
  `).get(teacherId);
  const lastNumber = lastNumberRow && lastNumberRow.m != null ? Number(lastNumberRow.m) : 0;

  const nextWaiting = db.prepare(`
    SELECT id, number FROM tickets
    WHERE teacher_id = ? AND status = 'waiting'
    ORDER BY number ASC
    LIMIT 1
  `).get(teacherId) || null;

  const avgRow = db.prepare(`
    SELECT AVG((julianday(done_at) - julianday(called_at)) * 24.0 * 60.0) AS avg_min,
           COUNT(*) AS n
    FROM tickets
    WHERE teacher_id = ?
      AND status = 'done'
      AND called_at IS NOT NULL
      AND done_at IS NOT NULL
      AND done_at >= called_at
  `).get(teacherId);
  const avgMinutes = (avgRow && avgRow.avg_min != null) ? Math.max(0.1, Math.round(Number(avgRow.avg_min) * 10) / 10) : null;
  const avgSample = (avgRow && avgRow.n != null) ? Number(avgRow.n) : 0;

  return {
    teacher,
    current: current ? { id: current.id, number: current.number } : null,
    waitingCount,
    lastNumber,
    nextNumber: nextWaiting ? nextWaiting.number : null,
    avgMinutes,
    avgSample,
  };
}

function runTx(fn) {
  db.exec('BEGIN IMMEDIATE');
  try {
    const result = fn();
    db.exec('COMMIT');
    return result;
  } catch (e) {
    try { db.exec('ROLLBACK'); } catch {}
    throw e;
  }
}

export function createTicket(teacherId, clientToken = null) {
  const teacher = getTeacher(teacherId);
  if (!teacher || !teacher.active) throw new Error('Docente non disponibile');
  if (Number(teacher.colloqui_open) === 0) throw new Error('I colloqui per questo docente sono terminati');
  const token = clientToken ? String(clientToken) : null;

  return runTx(() => {
    if (token) {
      const existing = db.prepare(`
        SELECT id, number, status
        FROM tickets
        WHERE teacher_id = ? AND client_token = ? AND status IN ('waiting','current')
        ORDER BY id DESC
        LIMIT 1
      `).get(teacherId, token);
      if (existing) {
        return { id: Number(existing.id), number: Number(existing.number), reused: true };
      }
    }

    const row = db.prepare('SELECT COALESCE(MAX(number), 0) AS m FROM tickets WHERE teacher_id = ?').get(teacherId);
    const next = Number(row.m) + 1;
    const info = db.prepare("INSERT INTO tickets(teacher_id, number, status, client_token) VALUES(?, ?, 'waiting', ?)").run(teacherId, next, token);
    return { id: Number(info.lastInsertRowid), number: next, reused: false };
  });
}

export function getTicket(ticketId) {
  return db.prepare('SELECT id, teacher_id, number, status, created_at, called_at, done_at FROM tickets WHERE id = ?').get(ticketId) || null;
}

export function getTicketPosition(teacherId, ticketNumber) {
  const row = db.prepare(`
    SELECT COUNT(*) AS ahead
    FROM tickets
    WHERE teacher_id = ? AND status = 'waiting' AND number < ?
  `).get(teacherId, ticketNumber);
  return row ? Number(row.ahead) : 0;
}

export function listTeacherQueue(teacherId) {
  const waiting = db.prepare(`
    SELECT id, number, status, created_at
    FROM tickets
    WHERE teacher_id = ? AND status = 'waiting'
    ORDER BY number ASC
  `).all(teacherId);
  const current = db.prepare(`
    SELECT id, number, status, called_at
    FROM tickets
    WHERE teacher_id = ? AND status = 'current'
    ORDER BY called_at DESC, id DESC
    LIMIT 1
  `).get(teacherId) || null;
  const recent = db.prepare(`
    SELECT id, number, status, called_at, done_at
    FROM tickets
    WHERE teacher_id = ? AND status IN ('done','skipped')
    ORDER BY COALESCE(done_at, called_at, created_at) DESC, id DESC
    LIMIT 10
  `).all(teacherId);
  return { current, waiting, recent };
}

export function callNext(teacherId) {
  return runTx(() => {
    const teacher = getTeacher(teacherId);
    if (!teacher) throw new Error('Docente non trovato');

    // Mark current as done
    db.prepare(`
      UPDATE tickets
      SET status = 'done', done_at = datetime('now','localtime')
      WHERE teacher_id = ? AND status = 'current'
    `).run(teacherId);

    const next = db.prepare(`
      SELECT id, number FROM tickets
      WHERE teacher_id = ? AND status = 'waiting'
      ORDER BY number ASC
      LIMIT 1
    `).get(teacherId);

    if (!next) {
      return { current: null };
    }

    db.prepare(`
      UPDATE tickets
      SET status = 'current', called_at = datetime('now','localtime')
      WHERE id = ?
    `).run(next.id);

    return { current: { id: next.id, number: next.number } };
  });
}

export function skipCurrent(teacherId) {
  return runTx(() => {
    const current = db.prepare(`
      SELECT id, number FROM tickets
      WHERE teacher_id = ? AND status = 'current'
      ORDER BY called_at DESC, id DESC LIMIT 1
    `).get(teacherId);
    if (!current) return { skipped: null };
    db.prepare(`
      UPDATE tickets SET status = 'skipped', done_at = datetime('now','localtime') WHERE id = ?
    `).run(current.id);
    return { skipped: { id: current.id, number: current.number } };
  });
}

export function recallCurrent(teacherId) {
  // Re-touch called_at so displays can highlight "called again" if desired; keep as current.
  const current = db.prepare(`
    SELECT id, number FROM tickets WHERE teacher_id = ? AND status = 'current'
    ORDER BY called_at DESC, id DESC LIMIT 1
  `).get(teacherId);
  if (!current) return null;
  db.prepare(`UPDATE tickets SET called_at = datetime('now','localtime') WHERE id = ?`).run(current.id);
  return { id: current.id, number: current.number };
}

export function resetTeacherQueue(teacherId) {
  db.prepare('DELETE FROM tickets WHERE teacher_id = ?').run(teacherId);
}

export function resetAllQueues() {
  db.prepare('DELETE FROM tickets').run();
}

export function resetAllQueuesAndCompact() {
  resetAllQueues();
  try { db.exec('VACUUM;'); } catch { /* ignore */ }
}

export function cancelTicket(teacherId, ticketId, clientToken = null) {
  const ticket = getTicket(ticketId);
  if (!ticket || Number(ticket.teacher_id) !== Number(teacherId)) {
    return { ok: false, reason: 'not_found' };
  }
  if (ticket.status !== 'waiting') {
    return { ok: false, reason: 'not_waiting', status: ticket.status };
  }
  // Allow cancel only when caller has the same client token (issued when taking the ticket)
  if (clientToken && ticket.client_token && String(ticket.client_token) !== String(clientToken)) {
    return { ok: false, reason: 'forbidden' };
  }
  // If ticket has no token (legacy), allow cancel only if no token was required by caller? be permissive for legacy but safe.
  if (ticket.client_token && !clientToken) {
    return { ok: false, reason: 'forbidden' };
  }

  const info = db.prepare(`
    UPDATE tickets
    SET status = 'skipped', done_at = datetime('now','localtime')
    WHERE id = ? AND status = 'waiting'
  `).run(ticketId);
  return { ok: info.changes > 0 };
}

export function setTeacherColloquiOpen(teacherId, open) {
  const v = open ? 1 : 0;
  const info = db.prepare('UPDATE teachers SET colloqui_open = ? WHERE id = ?').run(v, teacherId);
  if (info.changes === 0) throw new Error('Docente non trovato');
  return getTeacher(teacherId);
}

export function setAllColloquiOpen(open) {
  const v = open ? 1 : 0;
  db.prepare('UPDATE teachers SET colloqui_open = ?').run(v);
}

export function areColloquiOpenGlobally() {
  const row = db.prepare('SELECT COUNT(*) AS c FROM teachers WHERE active = 1 AND colloqui_open = 1').get();
  // If no teachers configured, keep home usable (shows "no teachers") rather than "ended"
  const active = db.prepare('SELECT COUNT(*) AS c FROM teachers WHERE active = 1').get();
  if (Number(active.c) === 0) return true;
  return Number(row.c) > 0;
}

export function getSettingsPublic() {
  return {
    colloquiAperti: areColloquiOpenGlobally(),
    autoResetTime: getSetting('auto_reset_time') || '',
    autoResetEnabled: getSetting('auto_reset_enabled') === '1',
  };
}

export function setAutoResetConfig({ enabled, time }) {
  if (enabled !== undefined) setSetting('auto_reset_enabled', enabled ? '1' : '0');
  if (time !== undefined) {
    const t = String(time || '').trim();
    if (t && !/^([01]\d|2[0-3]):([0-5]\d)$/.test(t)) throw new Error('Orario non valido (usa HH:MM)');
    setSetting('auto_reset_time', t);
  }
}

export function getAutoResetConfig() {
  return {
    enabled: getSetting('auto_reset_enabled') === '1',
    time: getSetting('auto_reset_time') || '',
    lastRunDate: getSetting('auto_reset_last_run_date') || '',
  };
}

export function markAutoResetRun(dateStr) {
  setSetting('auto_reset_last_run_date', String(dateStr));
}

export function getDbPath() {
  return dbPath;
}

export function getStats() {
  const teachers = db.prepare('SELECT COUNT(*) AS c FROM teachers WHERE active = 1').get().c;
  const waiting = db.prepare("SELECT COUNT(*) AS c FROM tickets WHERE status = 'waiting'").get().c;
  const done = db.prepare("SELECT COUNT(*) AS c FROM tickets WHERE status = 'done'").get().c;
  return { activeTeachers: Number(teachers), waiting: Number(waiting), done: Number(done) };
}

export function formatTicketNumber(n) {
  const num = Number(n);
  if (!Number.isFinite(num) || num < 0) return String(n);
  return String(num).padStart(2, '0');
}

export function makeToken() {
  return crypto.randomBytes(24).toString('hex');
}
