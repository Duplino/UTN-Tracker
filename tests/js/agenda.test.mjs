// Tests de los helpers de la agenda de parciales y finales (assets/js/agenda.js).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { daysUntil, examLabel, finalEntries, gradeFor, needsGrade, nextInstance, resultsWithFinalDate, resultsWithGrade, resultsWithoutFinalDate, relativeLabel, splitAgenda, subjectOptions } from '../../public_html/assets/js/agenda.js';

const today = new Date(2026, 9, 30); // 30/10/2026

test('cuenta los días en fecha local, sin correrse por el huso horario', () => {
  assert.equal(daysUntil('2026-10-30', today), 0);
  assert.equal(daysUntil('2026-10-31', today), 1);
  assert.equal(daysUntil('2026-11-30', today), 31);
  assert.equal(daysUntil('2026-10-20', today), -10);
  assert.equal(daysUntil('no-es-fecha', today), null);
});

test('etiquetas relativas', () => {
  assert.equal(relativeLabel(0), 'Hoy');
  assert.equal(relativeLabel(1), 'Mañana');
  assert.equal(relativeLabel(5), 'En 5 días');
  assert.equal(relativeLabel(21), 'En 3 semanas');
  assert.equal(relativeLabel(-3), 'Hace 3 días');
});

test('nombre del examen', () => {
  assert.equal(examLabel({ kind: 'parcial', partialNumber: 2, attemptNumber: 1 }), 'Parcial 2 · Primera fecha');
  assert.equal(examLabel({ kind: 'parcial', partialNumber: 1, attemptNumber: 3 }), 'Parcial 1 · 2do recuperatorio');
  assert.equal(examLabel({ kind: 'final', partialNumber: null, attemptNumber: null }), 'Final');
});

test('separa próximas (la más cercana primero) de pasadas (la más reciente primero)', () => {
  const entries = [
    { id: 1, kind: 'parcial', partialNumber: 1, attemptNumber: 2, date: '2026-11-20' },
    { id: 2, kind: 'parcial', partialNumber: 1, attemptNumber: 1, date: '2026-10-01' },
    { id: 3, kind: 'final', date: '2026-10-30' },
    { id: 4, kind: 'parcial', partialNumber: 2, attemptNumber: 1, date: '2026-10-15' },
  ];
  const { upcoming, past } = splitAgenda(entries, today);
  assert.deepEqual(upcoming.map(e => e.id), [3, 1]);
  assert.deepEqual(past.map(e => e.id), [4, 2]);
});

test('muestra la nota de la instancia si ya está cargada', () => {
  const enrollment = { partials: { 1: { 1: 4, 2: 7 } }, finals: [{ attemptNumber: 1, grade: 9, examDate: '2026-12-10' }] };
  assert.equal(gradeFor({ kind: 'parcial', partialNumber: 1, attemptNumber: 2 }, enrollment), 7);
  assert.equal(gradeFor({ kind: 'parcial', partialNumber: 1, attemptNumber: 3 }, enrollment), null);
  assert.equal(gradeFor({ kind: 'final', date: '2026-12-10' }, enrollment), 9);
  assert.equal(gradeFor({ kind: 'final', date: '2026-12-17' }, enrollment), null);
});

test('ofrece las materias sin aprobar, con la cantidad de parciales de su esquema', () => {
  const opts = subjectOptions([
    { subjectCode: 'AM2', status: 'Faltan notas', schemeConfig: { partials: 2 } },
    { subjectCode: 'PDP', status: 'Regularizada', schemeConfig: { partials: 3 } },
    { subjectCode: 'AM1', status: 'Aprobada', schemeConfig: { partials: 2 } },
    { subjectCode: 'TPF', status: 'Faltan notas', schemeConfig: { partials: 0 } },
  ], c => ({ AM2: 'Análisis II', PDP: 'Paradigmas', TPF: 'Proyecto Final' }[c]));
  assert.deepEqual(opts.map(o => [o.code, o.partials]), [['AM2', 2], ['PDP', 3], ['TPF', 0]]);
});

test('después de agregar una fecha pasa a la instancia siguiente', () => {
  assert.deepEqual(nextInstance(1, 1, 2), { partialNumber: 1, attemptNumber: 2 });
  assert.deepEqual(nextInstance(1, 3, 2), { partialNumber: 2, attemptNumber: 1 });
  assert.deepEqual(nextInstance(2, 3, 2), { partialNumber: 2, attemptNumber: 3 });
});

test('pide la nota de las fechas pasadas solo si hace falta', () => {
  const cursando = { status: 'Faltan notas', partials: { 1: { 1: 4 }, 2: { 1: 8 } }, finals: [] };
  const p = (partialNumber, attemptNumber) => ({ kind: 'parcial', partialNumber, attemptNumber });
  assert.equal(needsGrade(p(1, 1), cursando), false, 'ya tiene nota');
  assert.equal(needsGrade(p(1, 2), cursando), true, 'desaprobó la primera fecha');
  assert.equal(needsGrade(p(2, 2), cursando), false, 'aprobó la primera fecha, no rindió el recuperatorio');
  assert.equal(needsGrade(p(1, 3), cursando), false, 'todavía no cargó el primer recuperatorio');
  assert.equal(needsGrade(p(3, 1), cursando), true);
  assert.equal(needsGrade({ kind: 'final', date: '2026-10-01' }, cursando), true);
  assert.equal(needsGrade(p(1, 2), { ...cursando, status: 'Promocionada' }), false);
  assert.equal(needsGrade(p(1, 1), null), false, 'sin inscripción no hay dónde guardarla');
});

test('agrega la nota a los resultados sin tocar el resto', () => {
  const enrollment = {
    partials: { 1: { 1: 4 } },
    finals: [{ attemptNumber: 1, grade: 3, examDate: '2026-07-10' }],
    checklist: { tp: { 1: true } },
  };
  const parcial = resultsWithGrade(enrollment, { kind: 'parcial', partialNumber: 1, attemptNumber: 2 }, 7);
  assert.deepEqual(parcial.partials, { 1: { 1: 4, 2: 7 } });
  assert.deepEqual(parcial.checklist, { tp: { 1: true } });
  assert.deepEqual(enrollment.partials, { 1: { 1: 4 } }, 'no muta la inscripción del cache');

  const nuevaMesa = resultsWithGrade(enrollment, { kind: 'final', date: '2026-12-10' }, 8);
  assert.deepEqual(nuevaMesa.finals, { 1: { grade: 3, examDate: '2026-07-10' }, 2: { grade: 8, examDate: '2026-12-10' } });
  const mismaMesa = resultsWithGrade({ ...enrollment, finals: [{ attemptNumber: 1, grade: null, examDate: '2026-07-10' }] }, { kind: 'final', date: '2026-07-10' }, 6);
  assert.deepEqual(mismaMesa.finals, { 1: { grade: 6, examDate: '2026-07-10' } });
});

test('la PPS no aparece para cargar fechas (no tiene parciales ni finales)', () => {
  const opts = subjectOptions([
    { subjectCode: 'AM2', status: 'Faltan notas', schemeConfig: { partials: 2 } },
    { subjectCode: 'PPS', status: 'Faltan notas', schemeConfig: { kind: 'pps', partials: 0 } },
  ]);
  assert.deepEqual(opts.map(o => o.code), ['AM2']);
});

// --- Finales: una sola fuente de verdad (las mesas de la inscripción) ---

test('los finales de la agenda son las mesas con fecha de cada inscripción', () => {
  const entries = finalEntries([
    { subjectCode: 'AM2', finals: [
      { attemptNumber: 1, grade: 2, examDate: '2026-07-10' },
      { attemptNumber: 2, grade: null, examDate: '2026-12-10' },
      { attemptNumber: 3, grade: 4, examDate: null },
    ] },
    { subjectCode: 'PDP', finals: [] },
    null,
  ]);
  assert.deepEqual(entries.map(e => [e.id, e.subjectCode, e.kind, e.finalAttempt, e.date]), [
    ['final:AM2:1', 'AM2', 'final', 1, '2026-07-10'],
    ['final:AM2:2', 'AM2', 'final', 2, '2026-12-10'],
  ]);
});

test('una fecha de final cambiada en el modal sigue mostrando su nota en la agenda', () => {
  // Antes la agenda buscaba la nota por fecha: si la mesa se movía en el modal,
  // la agenda la volvía a pedir y guardarla creaba un segundo final.
  const enrollment = { status: 'Regularizada', partials: {}, finals: [{ attemptNumber: 1, grade: 7, examDate: '2026-07-17' }] };
  const [entry] = finalEntries([{ subjectCode: 'AM2', ...enrollment }]);
  assert.equal(entry.date, '2026-07-17');
  assert.equal(gradeFor(entry, enrollment), 7);
  assert.equal(needsGrade(entry, enrollment), false);
});

test('la nota cargada desde la agenda va en la misma mesa', () => {
  const enrollment = { partials: {}, finals: [
    { attemptNumber: 1, grade: 2, examDate: '2026-07-10' },
    { attemptNumber: 2, grade: null, examDate: '2026-12-10' },
  ] };
  const entry = finalEntries([{ subjectCode: 'AM2', ...enrollment }])[1];
  const res = resultsWithGrade(enrollment, entry, 8);
  assert.deepEqual(res.finals, { 1: { grade: 2, examDate: '2026-07-10' }, 2: { grade: 8, examDate: '2026-12-10' } });
});

test('agregar un final en la agenda lo agrega como mesa de la materia', () => {
  const enrollment = { partials: { 1: { 1: 7 } }, finals: [{ attemptNumber: 1, grade: 2, examDate: '2026-07-10' }], checklist: {} };
  const res = resultsWithFinalDate(enrollment, '2026-12-10');
  assert.deepEqual(res.finals, { 1: { grade: 2, examDate: '2026-07-10' }, 2: { grade: null, examDate: '2026-12-10' } });
  assert.deepEqual(res.partials, { 1: { 1: 7 } });
  assert.equal(res.clearOverride, false, 'agregar una fecha no borra el estado forzado');
  assert.equal(resultsWithFinalDate(enrollment, '2026-07-10'), null, 'misma fecha: no se duplica');
  const llena = { finals: [1, 2, 3, 4].map(n => ({ attemptNumber: n, grade: 2, examDate: `2026-0${n}-10` })) };
  assert.equal(resultsWithFinalDate(llena, '2026-12-10'), null, 'no hay más de 4 mesas');
  assert.deepEqual(resultsWithFinalDate({ finals: [] }, '2026-12-10').finals, { 1: { grade: null, examDate: '2026-12-10' } });
});

test('borrar un final de la agenda borra la mesa, o solo la fecha si ya tiene nota', () => {
  const enrollment = { partials: {}, finals: [
    { attemptNumber: 1, grade: 2, examDate: '2026-07-10' },
    { attemptNumber: 2, grade: null, examDate: '2026-12-10' },
  ] };
  const [conNota, sinNota] = finalEntries([{ subjectCode: 'AM2', ...enrollment }]);
  assert.deepEqual(resultsWithoutFinalDate(enrollment, sinNota).finals, {
    1: { grade: 2, examDate: '2026-07-10' }, 2: { grade: null, examDate: null },
  });
  assert.deepEqual(resultsWithoutFinalDate(enrollment, conNota).finals, {
    1: { grade: 2, examDate: null }, 2: { grade: null, examDate: '2026-12-10' },
  });
});
