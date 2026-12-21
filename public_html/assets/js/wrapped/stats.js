// Wrapped del año: las estadísticas, a partir de los mismos datos que usa el tablero
// (inscripciones de /api/bootstrap o del modo invitado, curriculum de la carrera y
// plan de cuatrimestres). Sin DOM, para poder testearlo (tests/js/wrapped.test.mjs).
//
// "El año" es todo lo que tiene año de cursada = year, más los finales con fecha en
// ese año (de materias cursadas antes). No se separa por cuatrimestre: la app guarda
// el año de cursada de cada materia, no el cuatrimestre.

import { curriculumUniverse, normalizePlan, paceEstimate, realState, simulate, nextTerm } from '../planner.js';

// Semanas de cursada que se usan para estimar las horas de clase del año.
export const WEEKS = { anual: 32, cuatrimestral: 16 };

const PROMO = 'Promocionada';
const APROB = 'Aprobada';
const REGULAR = 'Regularizada';
const DESAPROB = 'Desaprobada';

// El wrapped de un año se ve hasta febrero del siguiente (el año lectivo cierra con
// las mesas de febrero).
export function wrappedYear(now = new Date()) {
  return now.getMonth() + 1 >= 3 ? now.getFullYear() : now.getFullYear() - 1;
}

function yearOf(dateStr) {
  const m = /^(\d{4})-/.exec(String(dateStr || ''));
  return m ? Number(m[1]) : null;
}

function approveMin(enrollment) {
  const n = enrollment && enrollment.schemeConfig && enrollment.schemeConfig.approve && enrollment.schemeConfig.approve.min_note;
  return Number.isFinite(Number(n)) ? Number(n) : 6;
}

// Nota con la que quedó aprobada una materia (misma cuenta que el promedio del
// tablero): el primer final aprobado, o el promedio redondeado de los parciales si
// promocionó. null si no hay nota.
export function subjectGrade(enrollment) {
  if (!enrollment) return null;
  if (enrollment.status === APROB) {
    const f = approvingFinal(enrollment);
    return f ? f.grade : null;
  }
  if (enrollment.status === PROMO) {
    const n = (enrollment.schemeConfig && enrollment.schemeConfig.partials) ?? 2;
    let sum = 0;
    let count = 0;
    for (let p = 1; p <= n; p++) {
      const eff = effectivePartial(enrollment.partials && enrollment.partials[p]);
      if (eff !== null) { sum += eff; count++; }
    }
    return count ? Math.round(sum / count) : null;
  }
  return null;
}

function effectivePartial(attempts) {
  if (!attempts) return null;
  for (let a = 3; a >= 1; a--) {
    const g = attempts[a];
    if (g !== null && g !== undefined) return Number(g);
  }
  return null;
}

function sortedFinals(enrollment) {
  return (Array.isArray(enrollment && enrollment.finals) ? enrollment.finals : [])
    .slice()
    .sort((a, b) => a.attemptNumber - b.attemptNumber);
}

function approvingFinal(enrollment) {
  const min = approveMin(enrollment);
  return sortedFinals(enrollment).find(f => f && f.grade !== null && f.grade !== undefined && f.grade >= min) || null;
}

// Año en que quedó aprobada la materia (null si no está aprobada o no se sabe).
export function approvalYear(enrollment) {
  if (!enrollment) return null;
  if (enrollment.status === PROMO) return enrollment.enrollmentYear || null;
  if (enrollment.status === APROB) {
    const f = approvingFinal(enrollment);
    return (f && yearOf(f.examDate)) || enrollment.enrollmentYear || null;
  }
  return null;
}

// Finales rendidos (con nota) en el año: los que tienen fecha en el año, o sin fecha
// si la materia es del año.
function finalsOfYear(enrollments, year) {
  const out = [];
  enrollments.forEach(e => {
    const min = approveMin(e);
    sortedFinals(e).forEach(f => {
      if (!f || f.grade === null || f.grade === undefined) return;
      const y = yearOf(f.examDate);
      if (y === year || (y === null && e.enrollmentYear === year)) {
        out.push({ subjectCode: e.subjectCode, grade: Number(f.grade), approved: f.grade >= min });
      }
    });
  });
  return out;
}

function requirementId(r) {
  return typeof r === 'string' ? r : (r && (r.id || r.code)) || null;
}

function requirementMet(r, stateOf) {
  const state = stateOf(requirementId(r));
  if (r && typeof r === 'object' && r.type === 'regularizada') return state === 'regular' || state === 'approved';
  return state === 'approved';
}

// Materias obligatorias que no se cursaron todavía (ni este año) y que ahora tienen las
// correlativas para cursar, pero no las tenían al empezar el año.
function unlockedThisYear(universe, byCode, year) {
  const now = code => realState(byCode[code]);
  const before = code => {
    const e = byCode[code];
    if (!e) return 'none';
    if (e.enrollmentYear >= year) return 'none';
    const state = realState(e);
    // Cursada antes pero aprobada este año (final): al empezar el año estaba regular.
    if (state === 'approved' && approvalYear(e) >= year) return 'regular';
    return state;
  };
  return universe.required.filter(s => {
    const e = byCode[s.code];
    // Ya cursada (o cursada este año y desaprobada): no es algo nuevo que se destrabó.
    if (realState(e) !== 'none' || (e && e.enrollmentYear >= year)) return false;
    const reqs = (s.requirements && Array.isArray(s.requirements.cursar)) ? s.requirements.cursar : [];
    if (!reqs.length) return false;
    return reqs.every(r => requirementMet(r, now)) && !reqs.every(r => requirementMet(r, before));
  });
}

// Personalidad del año: la primera regla que se cumple. Los textos son neutros.
function personality(s) {
  // Al menos 2 promocionadas y que sean la mitad de las materias del año
  // (WrappedProfile::PROMO_SHARE en PHP).
  if (s.statuses.promocionadas >= 2 && s.statuses.promocionadas * 2 >= s.subjects.count) {
    return { title: 'Promoción serial', text: 'Para vos los finales son una leyenda urbana.' };
  }
  if (s.comeback && s.comeback.success) {
    return { title: 'Revancha cumplida', text: 'Volviste por lo que era tuyo. Y lo trajiste.' };
  }
  if (s.finals.approved >= 3) {
    return { title: 'Máquina de rendir finales', text: 'Mesa que se abría, mesa a la que ibas.' };
  }
  if (s.partials.recoveries >= 3) {
    return { title: 'Especialista en remontadas', text: 'Si no sale a la primera, sale en el recuperatorio.' };
  }
  if (s.subjects.count >= 7) {
    return { title: 'Modo maratón', text: 'Cursaste como si el plan de estudios se fuera a terminar.' };
  }
  if (s.average.year !== null && s.average.year >= 8) {
    return { title: 'Cuadro de honor', text: 'Notas de las que se cuentan en el asado familiar.' };
  }
  return { title: 'Constancia pura', text: 'Paso a paso, pero sin frenar nunca.' };
}

function round1(n) {
  return Math.round(n * 10) / 10;
}

function average(list) {
  return list.length ? list.reduce((a, b) => a + b, 0) / list.length : null;
}

// enrollments: inscripciones hidratadas (con status). curriculum: el de la carrera
// activa. plan: el plan de cuatrimestres de esa carrera (preferences.semesterPlans[code]).
export function computeWrapped({ enrollments = [], curriculum = null, plan = null, yearStarted = null, userName = null, now = new Date() } = {}) {
  const year = wrappedYear(now);
  const universe = curriculumUniverse(curriculum || {});
  const byCode = {};
  enrollments.forEach(e => { if (e && e.subjectCode) byCode[e.subjectCode] = e; });
  const nameOf = code => (universe.byCode[code] && universe.byCode[code].name) || code;
  const subjectOf = code => universe.byCode[code] || null;

  const ofYear = enrollments.filter(e => e && e.enrollmentYear === year);

  // Materias del año (todas: anuales y cuatrimestrales juntas).
  const subjects = {
    count: ofYear.length,
    names: ofYear.map(e => nameOf(e.subjectCode)),
  };

  const statuses = { promocionadas: 0, aprobadas: 0, regularizadas: 0, abiertas: 0, desaprobadas: 0 };
  ofYear.forEach(e => {
    if (e.status === PROMO) statuses.promocionadas++;
    else if (e.status === APROB) statuses.aprobadas++;
    else if (e.status === REGULAR) statuses.regularizadas++;
    else if (e.status === DESAPROB || e.status === 'Libre') statuses.desaprobadas++;
    else statuses.abiertas++;
  });

  // Parciales: cada intento con nota es un parcial rendido; los intentos 2 y 3 son
  // recuperatorios.
  const partials = { count: 0, recoveries: 0, best: null };
  ofYear.forEach(e => {
    Object.entries(e.partials || {}).forEach(([, attempts]) => {
      Object.entries(attempts || {}).forEach(([attempt, grade]) => {
        if (grade === null || grade === undefined) return;
        partials.count++;
        if (Number(attempt) >= 2) partials.recoveries++;
        if (!partials.best || grade > partials.best.grade) {
          partials.best = { grade: Number(grade), subject: nameOf(e.subjectCode) };
        }
      });
    });
  });

  const finalList = finalsOfYear(enrollments, year);
  const bestFinal = finalList.filter(f => f.approved).sort((a, b) => b.grade - a.grade)[0] || null;
  const finals = {
    count: finalList.length,
    approved: finalList.filter(f => f.approved).length,
    best: bestFinal ? { grade: bestFinal.grade, subject: nameOf(bestFinal.subjectCode) } : null,
  };

  // Promedio de las materias aprobadas en el año contra el de toda la carrera.
  const approved = enrollments.filter(e => e && (e.status === PROMO || e.status === APROB));
  const approvedThisYear = approved.filter(e => approvalYear(e) === year);
  const gradesOf = list => list.map(subjectGrade).filter(g => g !== null && Number.isFinite(g));
  const yearAvg = average(gradesOf(approvedThisYear));
  const allAvg = average(gradesOf(approved));
  const avgAdvantage = (yearAvg !== null && allAvg !== null && approvedThisYear.length < approved.length)
    ? round1(yearAvg - allAvg) : null;
  const averageStats = {
    year: yearAvg !== null ? round1(yearAvg) : null,
    overall: allAvg !== null ? round1(allAvg) : null,
    diff: avgAdvantage,
  };

  // Revancha: la materia del año que más veces se recursó.
  const retaken = ofYear.filter(e => (e.recursedCount || 0) > 0)
    .sort((a, b) => (b.recursedCount || 0) - (a.recursedCount || 0))[0] || null;
  const comeback = retaken ? {
    subject: nameOf(retaken.subjectCode),
    attempt: (retaken.recursedCount || 0) + 1,
    success: [PROMO, APROB, REGULAR].includes(retaken.status),
    status: retaken.status,
  } : null;

  // TPs y laboratorios tildados en las materias del año.
  let checklistDone = 0;
  ofYear.forEach(e => {
    Object.values(e.checklist || {}).forEach(items => {
      Object.values(items || {}).forEach(done => { if (done) checklistDone++; });
    });
  });

  // Horas de clase estimadas: horas semanales de la materia en el plan por las
  // semanas de cursada. No cuenta PPS ni proyecto final.
  let hours = 0;
  ofYear.forEach(e => {
    const s = subjectOf(e.subjectCode);
    if (!s || (s.kind && s.kind !== 'materia')) return;
    const weekly = Number(s.weekHours);
    if (!Number.isFinite(weekly) || weekly <= 0) return;
    hours += weekly * (WEEKS[s.duration] || WEEKS.cuatrimestral);
  });
  const classHours = { hours, days: Math.round(hours / 24) };

  // Avance de la carrera.
  const getEnrollment = code => byCode[code] || null;
  const pace = paceEstimate({ universe, getEnrollment, yearStarted, now });
  const progress = {
    approvedThisYear: approvedThisYear.length,
    done: pace.done,
    total: pace.total,
    percent: pace.total ? Math.round((pace.done / pace.total) * 100) : null,
    unlocked: unlockedThisYear(universe, byCode, year).map(s => s.name),
  };

  // Lo que viene: materias planificadas para el año siguiente y año estimado de
  // egreso (con el plan si está completo, si no al ritmo actual).
  const normalized = normalizePlan(plan || {});
  const nextYearSubjects = new Set();
  normalized.terms.filter(t => t.year === year + 1).forEach(t => t.subjects.forEach(c => nextYearSubjects.add(c)));
  let graduationYear = null;
  if (pace.reason !== 'done' && universe.required.length) {
    const sim = simulate({ universe, plan: normalized, getEnrollment, start: nextTerm(now) });
    if (normalized.terms.length && sim.pendingToPlan === 0) graduationYear = Math.floor(sim.graduationTerm / 2);
    else if (pace.term !== null) graduationYear = Math.floor(pace.term / 2);
  }
  const next = {
    year: year + 1,
    plannedCount: nextYearSubjects.size,
    graduationYear,
    graduated: pace.reason === 'done',
  };

  const firstName = userName ? String(userName).trim().split(/\s+/)[0] : null;

  const stats = {
    year,
    firstName,
    subjects,
    statuses,
    partials,
    finals,
    average: averageStats,
    comeback,
    checklistDone,
    classHours,
    progress,
    next,
  };
  stats.personality = personality(stats);
  return stats;
}
