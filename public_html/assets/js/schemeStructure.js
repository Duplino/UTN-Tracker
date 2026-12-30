// Estructura de un esquema de evaluación: lo único que cambia de una materia a
// otra (las notas y la regla de promoción son fijas, ver statusEngine.js).
//
//   { partials: 0..3, tp: 0..10, tpFor, labs: 0..10, labsFor }
//
// tpFor / labsFor: 'both' (se piden para regularizar y para promocionar) o
// 'promotion' (solo para promocionar).
//
// Los esquemas precargados (2-partials, physics-labs, …) siguen existiendo con su
// código. Cuando el alumno arma una estructura que no coincide con ninguno, el
// esquema se identifica con un código canónico que la describe entera
// ("custom-p3-tp2p-lab0"): el backend lo crea la primera vez que alguien lo usa, y el
// modo invitado lo puede interpretar sin consultar a nadie.
//
// Espejo de src/Domain/SchemeStructure.php — mantener ambos sincronizados.

export const MAX_PARTIALS = 3;
export const MAX_ITEMS = 10;
export const DEFAULT_STRUCTURE = Object.freeze({ partials: 2, tp: 0, tpFor: 'both', labs: 0, labsFor: 'both' });

const CUSTOM_CODE_RE = /^custom-p(\d)-tp(\d{1,2})([rp]?)-lab(\d{1,2})([rp]?)$/;

function clampInt(value, min, max, fallback) {
  const n = Number.parseInt(value, 10);
  if (!Number.isFinite(n)) return fallback;
  return Math.min(max, Math.max(min, n));
}

export function normalizeStructure(s = {}) {
  const partials = clampInt(s.partials, 0, MAX_PARTIALS, DEFAULT_STRUCTURE.partials);
  // Sin parciales (libre) no hay cursada: tampoco TP ni laboratorios.
  const tp = partials === 0 ? 0 : clampInt(s.tp, 0, MAX_ITEMS, 0);
  const labs = partials === 0 ? 0 : clampInt(s.labs, 0, MAX_ITEMS, 0);
  return {
    partials,
    tp,
    tpFor: tp > 0 && s.tpFor === 'promotion' ? 'promotion' : 'both',
    labs,
    labsFor: labs > 0 && s.labsFor === 'promotion' ? 'promotion' : 'both',
  };
}

const requiredFor = (forValue) => (forValue === 'promotion' ? ['promotion'] : ['regularization', 'promotion']);
const forOf = (list) => (Array.isArray(list) && list.includes('regularization') ? 'both' : 'promotion');

// Estructura de un config de esquema (de la base o armado acá).
export function structureOf(config = {}) {
  return normalizeStructure({
    partials: config.partials ?? DEFAULT_STRUCTURE.partials,
    tp: config.tp ?? 0,
    tpFor: forOf(config.tp_required_for),
    labs: config.labs ?? 0,
    labsFor: forOf(config.labs_required_for),
  });
}

export function configFromStructure(structure) {
  const s = normalizeStructure(structure);
  return {
    partials: s.partials,
    tp: s.tp,
    labs: s.labs,
    tp_required_for: s.tp > 0 ? requiredFor(s.tpFor) : [],
    labs_required_for: s.labs > 0 ? requiredFor(s.labsFor) : [],
  };
}

export function sameStructure(a, b) {
  const x = normalizeStructure(a);
  const y = normalizeStructure(b);
  return x.partials === y.partials && x.tp === y.tp && x.tpFor === y.tpFor && x.labs === y.labs && x.labsFor === y.labsFor;
}

export function customCode(structure) {
  const s = normalizeStructure(structure);
  const letter = (count, forValue) => (count > 0 ? (forValue === 'promotion' ? 'p' : 'r') : '');
  return `custom-p${s.partials}-tp${s.tp}${letter(s.tp, s.tpFor)}-lab${s.labs}${letter(s.labs, s.labsFor)}`;
}

// Estructura de un código "custom-…", o null si no es uno válido y canónico.
export function structureFromCode(code) {
  const m = CUSTOM_CODE_RE.exec(String(code || ''));
  if (!m) return null;
  const structure = normalizeStructure({
    partials: m[1],
    tp: m[2],
    tpFor: m[3] === 'p' ? 'promotion' : 'both',
    labs: m[4],
    labsFor: m[5] === 'p' ? 'promotion' : 'both',
  });
  return customCode(structure) === code ? structure : null;
}

const isPps = (scheme) => scheme?.config?.kind === 'pps';

// Código con el que se guarda una estructura: el del esquema precargado que la
// tenga (así no se multiplican filas iguales) o, si no hay, el código canónico.
export function schemeCodeFor(structure, schemes = []) {
  const preset = (schemes || []).find((s) => !isPps(s) && !String(s.code).startsWith('custom-') && sameStructure(structureOf(s.config), structure));
  if (preset) return preset.code;
  const custom = (schemes || []).find((s) => !isPps(s) && sameStructure(structureOf(s.config), structure));
  return custom ? custom.code : customCode(structure);
}

// Config de un código, buscándolo entre los esquemas conocidos o interpretando
// el código canónico. null si no se reconoce.
export function configForCode(code, schemes = []) {
  const scheme = (schemes || []).find((s) => s.code === code);
  if (scheme) return scheme.config;
  const structure = structureFromCode(code);
  return structure ? configFromStructure(structure) : null;
}

const plural = (n, one, many) => `${n} ${n === 1 ? one : many}`;

// Descripción en castellano, sin notas (son siempre las mismas):
// "2 parciales + 1 TP para promocionar + 4 laboratorios".
export function describeStructure(structure) {
  const s = normalizeStructure(structure);
  if (s.partials === 0) return 'Libre (solo final)';
  const parts = [plural(s.partials, 'parcial', 'parciales')];
  if (s.tp > 0) parts.push(plural(s.tp, 'TP', 'TP') + (s.tpFor === 'promotion' ? ' (solo para promocionar)' : ''));
  if (s.labs > 0) parts.push(plural(s.labs, 'laboratorio', 'laboratorios') + (s.labsFor === 'promotion' ? ' (solo para promocionar)' : ''));
  return parts.join(' + ');
}
