// Store para el modo invitado (sin sesión): persiste en localStorage con el MISMO shape
// que devuelve la API (ver EnrollmentRepository::hydrate en el backend), para que el resto
// de la app (modal, render, stats) pueda usar siempre la misma interfaz de "store" sin
// ramificar por estado de auth. Ver assets/js/apiStore.js para la contraparte remota.
//
// Las inscripciones están linkeadas a la MATERIA, no a la carrera (una materia común
// aprobada cuenta para cualquier carrera que la incluya), por eso `subjectData:<code>`
// ya no lleva el código de carrera. Las electivas sí mantienen el scope por carrera.
//
// Claves de localStorage usadas:
//  - `subjectData:<subjectCode>` -> raw enrollment (ver `hydrate()` abajo)
//  - `subjectRetakes` -> objeto JSON { subjectCode: recursedCount, ... }. Separado
//    de `subjectData:<code>` a propósito: "recursar"/"dar de baja" borran esa clave
//    entera, pero el conteo de recursadas tiene que sobrevivir a eso.
//  - `electives` -> array JSON [{careerCode, subjectCode, columnIndex}, ...]
//  - `enrolledCareers` -> array JSON [{careerCode, showIntermediateTitle}, ...]
//  - `preferences` -> objeto JSON (mismo shape que GET /api/preferences)
//  - `examDates` -> array JSON con las fechas de parciales de la agenda (mismo shape que GET /api/exam-dates)
//  - `classSchedule` -> array JSON con el horario semanal (mismo shape que GET /api/class-schedule)

import { computeStatus } from './statusEngine.js';
import { getEvaluationSchemes } from './evaluationSchemes.js';
import { configForCode } from './schemeStructure.js';
import { getCareers } from './careers.js';

const ENROLLMENT_PREFIX = 'subjectData:';
const RETAKES_KEY = 'subjectRetakes';
const ELECTIVES_KEY = 'electives';
const ENROLLED_CAREERS_KEY = 'enrolledCareers';
const PREFERENCES_KEY = 'preferences';
const EXAM_DATES_KEY = 'examDates';
const CLASS_SCHEDULE_KEY = 'classSchedule';
// '1' cuando el invitado eligió sus carreras a mano (ver getUserCareers).
const CAREERS_CHOSEN_KEY = 'careersChosen';

const DEFAULT_SELECTED_STATS = ['horasSemanales', 'promedio', 'materiasAprobadas', 'finalesPendientes', 'materiasCursables'];

function nowIso() {
  return new Date().toISOString();
}

function enrollmentKey(subjectCode) {
  return `${ENROLLMENT_PREFIX}${subjectCode}`;
}

function readJson(key, fallback) {
  try {
    const raw = localStorage.getItem(key);
    if (!raw) return fallback;
    const parsed = JSON.parse(raw);
    return parsed === null || parsed === undefined ? fallback : parsed;
  } catch (e) {
    console.warn(`Error leyendo '${key}' de localStorage`, e);
    return fallback;
  }
}

function writeJson(key, value) {
  try {
    localStorage.setItem(key, JSON.stringify(value));
  } catch (e) {
    console.error(`Error guardando '${key}' en localStorage`, e);
  }
}

function readRawEnrollment(subjectCode) {
  return readJson(enrollmentKey(subjectCode), null);
}

function writeRawEnrollment(subjectCode, raw) {
  writeJson(enrollmentKey(subjectCode), raw);
}

function readRetakes() {
  return readJson(RETAKES_KEY, {});
}

function writeRetakes(map) {
  writeJson(RETAKES_KEY, map);
}

function trimNumbered(map, max) {
  const out = {};
  for (const [k, v] of Object.entries(map || {})) {
    if (Number(k) <= max) out[k] = v;
  }
  return out;
}

async function hydrate(subjectCode, raw) {
  if (!raw) return null;
  const schemes = await getEvaluationSchemes();
  // Un código "custom-…" (estructura armada a mano) se interpreta solo, sin
  // necesidad de que exista en la lista de esquemas del servidor.
  const config = configForCode(raw.schemeCode, schemes) || {};
  const partials = raw.partials || {};
  const finals = Array.isArray(raw.finals) ? raw.finals : [];
  const checklist = raw.checklist || {};
  const override = raw.statusOverride || null;
  const status = computeStatus(config, partials, finals, checklist, override);
  return {
    subjectCode,
    schemeCode: raw.schemeCode || null,
    schemeConfig: config,
    enrollmentYear: raw.enrollmentYear ?? new Date().getFullYear(),
    // Fuente de verdad: el mapa `subjectRetakes`, no `raw.recursedCount` — sobrevive
    // a recursar/dar de baja (que borran esta clave `raw` entera).
    recursedCount: readRetakes()[subjectCode] || 0,
    statusOverride: override,
    status,
    clockHoursDone: Number.isFinite(raw.clockHoursDone) ? raw.clockHoursDone : null,
    partials,
    finals,
    checklist,
    updatedAt: raw.updatedAt || nowIso(),
  };
}

function listAllEnrollmentCodes() {
  const out = [];
  for (let i = 0; i < localStorage.length; i++) {
    const k = localStorage.key(i);
    if (!k || !k.startsWith(ENROLLMENT_PREFIX)) continue;
    const rest = k.slice(ENROLLMENT_PREFIX.length);
    if (rest.includes(':')) continue; // formato viejo (subjectData:<plan>:<code>) - se ignora
    out.push(rest);
  }
  return out;
}

// Carreras del invitado. Quien entra por primera vez no tiene ninguna, así el tablero
// arranca con la bienvenida y la elección de carrera (index.js, renderWelcome). Antes
// se anotaba solo al invitado en todas las carreras del catálogo: esa lista automática
// (la que no se eligió a mano, sin CAREERS_CHOSEN_KEY) solo se respeta si el invitado
// ya tenía materias cargadas, para no esconderle su tablero.
async function readEnrolledCareers() {
  const stored = readJson(ENROLLED_CAREERS_KEY, null);
  const list = Array.isArray(stored) ? stored : [];
  if (localStorage.getItem(CAREERS_CHOSEN_KEY) === '1') return list;
  if (listAllEnrollmentCodes().length === 0) return [];
  if (list.length) return list;
  const catalog = await getCareers();
  const all = catalog.map((c) => ({ careerCode: c.code, showIntermediateTitle: false }));
  writeJson(ENROLLED_CAREERS_KEY, all);
  return all;
}

function normalizeFinalsInput(finals) {
  // Acepta el mismo shape que el body de PUT /results: {"1": {"grade":7,"examDate":"..."}, ...}
  const obj = finals || {};
  return Object.keys(obj)
    .map((k) => ({
      attemptNumber: parseInt(k, 10),
      grade: obj[k] && obj[k].grade !== undefined ? obj[k].grade : null,
      examDate: obj[k] && obj[k].examDate !== undefined ? obj[k].examDate : null,
    }))
    .filter((f) => Number.isFinite(f.attemptNumber))
    // Un intento sin nota ni fecha es uno que se borró en el modal.
    .filter((f) => !((f.grade === null || f.grade === undefined) && !f.examDate))
    .sort((a, b) => a.attemptNumber - b.attemptNumber);
}

// Pasa una fecha de final vieja de la agenda (examDates) a las mesas de la
// inscripción. Devuelve true si la entrada ya no tiene que quedar en la agenda:
// porque se pasó, porque la materia ya tenía esa fecha, o porque no hay dónde
// ponerla (sin inscripción o con las 4 mesas ocupadas, igual que el servidor).
function mergeLegacyFinalDate(entry) {
  if (!entry || entry.kind !== 'final') return false;
  const raw = readRawEnrollment(entry.subjectCode);
  if (!raw) return false;
  const finals = Array.isArray(raw.finals) ? raw.finals : [];
  if (finals.some((f) => f && f.examDate === entry.date)) return true;
  const used = new Set(finals.map((f) => f && Number(f.attemptNumber)));
  const attempt = [1, 2, 3, 4].find((n) => !used.has(n));
  if (!attempt) return false;
  raw.finals = [...finals, { attemptNumber: attempt, grade: null, examDate: entry.date }]
    .sort((a, b) => a.attemptNumber - b.attemptNumber);
  writeRawEnrollment(entry.subjectCode, raw);
  return true;
}

function guestSessionsFor(subjectCode, data) {
  const text = (v) => (typeof v === 'string' && v.trim() ? v.trim() : null);
  return (Array.isArray(data?.sessions) ? data.sessions : []).map((s) => ({
    subjectCode,
    weekday: Number(s.weekday),
    start: s.start,
    end: s.end,
    commission: text(data.commission),
    campus: text(data.campus),
  }));
}

export const localGuestStore = {
  kind: 'local',

  async getEnrollments() {
    const codes = listAllEnrollmentCodes();
    const results = [];
    for (const subjectCode of codes) {
      const raw = readRawEnrollment(subjectCode);
      const hydrated = await hydrate(subjectCode, raw);
      if (hydrated) results.push(hydrated);
    }
    return results;
  },

  async getEnrollment(subjectCode) {
    const raw = readRawEnrollment(subjectCode);
    return hydrate(subjectCode, raw);
  },

  async createEnrollment(subjectCode, schemeCode) {
    if (readRawEnrollment(subjectCode)) {
      const err = new Error('already_enrolled');
      err.status = 409;
      throw err;
    }
    const raw = {
      schemeCode,
      enrollmentYear: new Date().getFullYear(),
      statusOverride: null,
      partials: {},
      finals: [],
      checklist: {},
      updatedAt: nowIso(),
    };
    writeRawEnrollment(subjectCode, raw);
    return hydrate(subjectCode, raw);
  },

  async updateEnrollmentSettings(subjectCode, { schemeCode, enrollmentYear } = {}) {
    const raw = readRawEnrollment(subjectCode) || {
      schemeCode: null, enrollmentYear: new Date().getFullYear(),
      statusOverride: null, partials: {}, finals: [], checklist: {},
    };
    if (schemeCode !== undefined && schemeCode !== null && schemeCode !== raw.schemeCode) {
      raw.schemeCode = schemeCode;
      // Mismo criterio que el backend: se conservan las notas y solo se descartan las
      // de parciales, TP o laboratorios que el esquema nuevo ya no tiene.
      const config = configForCode(schemeCode, await getEvaluationSchemes()) || {};
      raw.partials = trimNumbered(raw.partials, config.partials ?? 2);
      raw.checklist = {
        ...(raw.checklist || {}),
        tp: trimNumbered(raw.checklist?.tp, config.tp ?? 0),
        lab: trimNumbered(raw.checklist?.lab, config.labs ?? 0),
      };
    }
    if (enrollmentYear !== undefined && enrollmentYear !== null) {
      raw.enrollmentYear = enrollmentYear;
    }
    raw.updatedAt = nowIso();
    writeRawEnrollment(subjectCode, raw);
    return hydrate(subjectCode, raw);
  },

  // Recursar borra la inscripción entera (vuelve a "disponible para cursar") y suma
  // 1 al conteo persistente `subjectRetakes`, que sobrevive a esa baja. Devuelve un
  // objeto liviano (no un enrollment hidratado, porque ya no queda ninguno), mismo
  // shape que la contraparte remota (ver apiStore.recursar).
  async recursar(subjectCode) {
    localStorage.removeItem(enrollmentKey(subjectCode));
    const retakes = readRetakes();
    retakes[subjectCode] = (retakes[subjectCode] || 0) + 1;
    writeRetakes(retakes);
    return { subjectCode, recursedCount: retakes[subjectCode], enrolled: false };
  },

  async setOverride(subjectCode, status) {
    const raw = readRawEnrollment(subjectCode) || {
      schemeCode: null, enrollmentYear: new Date().getFullYear(),
      statusOverride: null, partials: {}, finals: [], checklist: {},
    };
    raw.statusOverride = status || null;
    raw.updatedAt = nowIso();
    writeRawEnrollment(subjectCode, raw);
    return hydrate(subjectCode, raw);
  },

  async saveResults(subjectCode, { partials, finals, checklist, clearOverride, clockHoursDone } = {}) {
    const raw = readRawEnrollment(subjectCode) || {
      schemeCode: null, enrollmentYear: new Date().getFullYear(),
      statusOverride: null, partials: {}, finals: [], checklist: {},
    };
    raw.partials = partials || {};
    raw.finals = normalizeFinalsInput(finals);
    raw.checklist = checklist || {};
    if (clockHoursDone !== undefined) raw.clockHoursDone = Number.isFinite(clockHoursDone) ? clockHoursDone : null;
    if (clearOverride !== false) raw.statusOverride = null;
    raw.updatedAt = nowIso();
    writeRawEnrollment(subjectCode, raw);
    return hydrate(subjectCode, raw);
  },

  // Baja completa: borra la clave entera, la materia vuelve a verse como "no
  // iniciada". A propósito NO toca `subjectRetakes` (el conteo de recursadas
  // persiste, no se pierde por dar de baja).
  async dropEnrollment(subjectCode) {
    localStorage.removeItem(enrollmentKey(subjectCode));
  },

  // --- Conteo de recursadas (independiente de la inscripción activa) ---
  async getSubjectRetakes() {
    return readRetakes();
  },

  async setRecursedCount(subjectCode, recursedCount) {
    const retakes = readRetakes();
    retakes[subjectCode] = Math.max(0, recursedCount);
    writeRetakes(retakes);
    return { subjectCode, recursedCount: retakes[subjectCode] };
  },

  // --- Electivas (scope por carrera) ---
  async getElectives() {
    const arr = readJson(ELECTIVES_KEY, []);
    return Array.isArray(arr) ? arr : [];
  },

  async setElective(careerCode, subjectCode, columnIndex) {
    const arr = await this.getElectives();
    const idx = arr.findIndex((e) => e.careerCode === careerCode && e.subjectCode === subjectCode);
    const entry = { careerCode, subjectCode, columnIndex };
    if (idx >= 0) arr[idx] = entry; else arr.push(entry);
    writeJson(ELECTIVES_KEY, arr);
  },

  async removeElective(careerCode, subjectCode) {
    const arr = await this.getElectives();
    const next = arr.filter((e) => !(e.careerCode === careerCode && e.subjectCode === subjectCode));
    writeJson(ELECTIVES_KEY, next);
  },

  // --- Carreras: en cuáles está "anotado" el invitado (local nada más, ver
  // readEnrolledCareers). ---
  async getUserCareers() {
    const list = await readEnrolledCareers();
    const catalog = await getCareers();
    return list
      .map((entry) => {
        const career = catalog.find((c) => c.code === entry.careerCode);
        if (!career) return null;
        return {
          code: career.code,
          name: career.name,
          hasIntermediateTitle: career.hasIntermediateTitle,
          intermediateTitle: career.intermediateTitle,
          showIntermediateTitle: !!entry.showIntermediateTitle,
        };
      })
      .filter(Boolean);
  },

  async enrollCareer(careerCode) {
    const list = await readEnrolledCareers();
    if (!list.some((e) => e.careerCode === careerCode)) {
      list.push({ careerCode, showIntermediateTitle: false });
    }
    writeJson(ENROLLED_CAREERS_KEY, list);
    localStorage.setItem(CAREERS_CHOSEN_KEY, '1');
    return this.getUserCareers();
  },

  async unenrollCareer(careerCode) {
    const list = await readEnrolledCareers();
    writeJson(ENROLLED_CAREERS_KEY, list.filter((e) => e.careerCode !== careerCode));
    localStorage.setItem(CAREERS_CHOSEN_KEY, '1');
  },

  async setShowIntermediateTitle(careerCode, value) {
    const list = readJson(ENROLLED_CAREERS_KEY, []);
    const idx = list.findIndex((e) => e.careerCode === careerCode);
    if (idx >= 0) {
      list[idx].showIntermediateTitle = !!value;
      writeJson(ENROLLED_CAREERS_KEY, list);
    }
  },

  // --- Agenda (fechas de parciales). Mismas reglas que el backend (ver
  // ExamDateRepository::save): un parcial tiene una sola fecha por instancia y se
  // pisa. Las fechas de final son las mesas de la inscripción (finals), no van acá:
  // las que quedaron de antes se pasan a la inscripción la primera vez que se leen
  // (igual que la migración 0016 en el servidor). ---
  async getExamDates() {
    const arr = readJson(EXAM_DATES_KEY, []);
    if (!Array.isArray(arr)) return [];
    if (arr.some((e) => e && e.kind === 'final')) {
      const rest = arr.filter((e) => !mergeLegacyFinalDate(e));
      writeJson(EXAM_DATES_KEY, rest);
      return rest;
    }
    return arr;
  },

  async saveExamDate({ subjectCode, kind, partialNumber, attemptNumber, date }) {
    if (kind !== 'parcial') throw new Error('Las fechas de final se guardan en la materia (saveResults)');
    const arr = await this.getExamDates();
    const entry = { subjectCode, kind: 'parcial', partialNumber, attemptNumber, date };
    const existing = arr.find((e) => e.subjectCode === subjectCode && e.kind === 'parcial'
      && e.partialNumber === partialNumber && e.attemptNumber === attemptNumber);
    if (existing) {
      existing.date = date;
      writeJson(EXAM_DATES_KEY, arr);
      return { ...existing };
    }
    entry.id = arr.reduce((max, e) => Math.max(max, Number(e.id) || 0), 0) + 1;
    arr.push(entry);
    writeJson(EXAM_DATES_KEY, arr);
    return { ...entry };
  },

  async deleteExamDate(id) {
    const arr = await this.getExamDates();
    writeJson(EXAM_DATES_KEY, arr.filter((e) => e.id !== id));
  },

  // --- Horario semanal. Mismas reglas que el backend (ClassScheduleRepository):
  // se escribe de a una materia entera, o todo junto al importar. ---
  async getClassSchedule() {
    const arr = readJson(CLASS_SCHEDULE_KEY, []);
    return Array.isArray(arr) ? arr : [];
  },

  async saveSubjectSchedule(subjectCode, data) {
    const rest = (await this.getClassSchedule()).filter((s) => s.subjectCode !== subjectCode);
    return this._writeSchedule(rest.concat(guestSessionsFor(subjectCode, data)));
  },

  async replaceClassSchedule(subjects) {
    return this._writeSchedule((subjects || []).flatMap((s) => guestSessionsFor(s.subjectCode, s)));
  },

  _writeSchedule(sessions) {
    const sorted = sessions
      .map((s, i) => ({ ...s, id: i + 1 }))
      .sort((a, b) => a.weekday - b.weekday || a.start.localeCompare(b.start));
    writeJson(CLASS_SCHEDULE_KEY, sorted);
    return sorted.map((s) => ({ ...s }));
  },

  // --- Preferencias ---
  async getPreferences() {
    const defaults = {
      activeCareerCode: null,
      showCorrelativas: true,
      showStatus: false,
      viewMode: 'grid',
      selectedStats: DEFAULT_SELECTED_STATS.slice(),
      yearStarted: null,
      isPublic: false,
      shareToken: null,
    };
    const stored = readJson(PREFERENCES_KEY, {});
    return { ...defaults, ...stored };
  },

  async updatePreferences(fields) {
    const current = await this.getPreferences();
    const next = { ...current, ...(fields || {}) };
    // El modo invitado no puede publicar un tablero público (requiere backend/sesión).
    next.isPublic = false;
    next.shareToken = null;
    writeJson(PREFERENCES_KEY, next);
    return next;
  },
};
