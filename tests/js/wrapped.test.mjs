// Tests del wrapped del año (assets/js/wrapped/stats.js y slides.js).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { computeWrapped, wrappedYear, approvalYear } from '../../public_html/assets/js/wrapped/stats.js';
import { buildSlides } from '../../public_html/assets/js/wrapped/slides.js';
import { demoCurriculum, demoData } from '../../public_html/assets/js/wrapped/demo.js';

const now = new Date(2026, 11, 22);
const demo = () => computeWrapped({ ...demoData(2026), curriculum: demoCurriculum, now });

test('el wrapped de un año se ve hasta febrero del siguiente', () => {
  assert.equal(wrappedYear(new Date(2026, 11, 22)), 2026);
  assert.equal(wrappedYear(new Date(2027, 1, 10)), 2026);
  assert.equal(wrappedYear(new Date(2027, 2, 1)), 2027);
});

test('cuenta todas las materias del año, sin separar por cuatrimestre', () => {
  const s = demo();
  assert.equal(s.year, 2026);
  assert.equal(s.subjects.count, 7);
  assert.deepEqual(s.statuses, { promocionadas: 2, aprobadas: 1, regularizadas: 2, abiertas: 1, desaprobadas: 1 });
});

test('parciales y recuperatorios de las materias del año', () => {
  const s = demo();
  // F1 2, AM2 2, SSOO 2, PdP 3, SySL 3, F2 2, ECO 3
  assert.equal(s.partials.count, 17);
  assert.equal(s.partials.recoveries, 5);
  assert.deepEqual(s.partials.best, { grade: 10, subject: 'Sistemas Operativos' });
});

test('finales con fecha en el año, aunque la materia sea de antes', () => {
  const s = demo();
  // AM1: 4 y 7 en 2026; AyED: 9; SySL: 8.
  assert.equal(s.finals.count, 4);
  assert.equal(s.finals.approved, 3);
  assert.deepEqual(s.finals.best, { grade: 9, subject: 'Algoritmos y Estructuras de Datos' });
});

test('promedio del año contra el histórico', () => {
  const s = demo();
  // Aprobadas en 2026: AM1 7, AyED 9, AM2 9 (8.5 redondeado), SSOO 9, SySL 8 -> 8.4
  assert.equal(s.average.year, 8.4);
  // Más LyED (promoción 2025, 9 redondeado de 8.5) -> 51/6 = 8.5
  assert.equal(s.average.overall, 8.5);
  assert.equal(s.average.diff, -0.1);
});

test('revancha, TPs y horas de clase', () => {
  const s = demo();
  assert.deepEqual(s.comeback, { subject: 'Física I', attempt: 3, success: true, status: 'Regularizada' });
  assert.equal(s.checklistDone, 9);
  // Anuales (F1, AM2, F2): 5*32*3 = 480; cuatrimestrales (SSOO, PdP, SySL 8, ECO 6): 30*16 = 480.
  assert.equal(s.classHours.hours, 960);
  assert.equal(s.classHours.days, 40);
});

test('avance, materias destrabadas y lo que viene', () => {
  const s = demo();
  assert.equal(s.progress.approvedThisYear, 5);
  assert.equal(s.progress.done, 6);
  assert.equal(s.progress.total, 13);
  assert.equal(s.progress.percent, 46);
  // BD (SSOO regular + AyED aprobada), DdS (PdP regular), ECO no (se cursó este año), PyE (AM1 aprobada).
  assert.deepEqual(s.progress.unlocked.sort(), ['Bases de Datos', 'Diseño de Sistemas', 'Probabilidad y Estadística']);
  assert.equal(s.next.year, 2027);
  assert.equal(s.next.plannedCount, 4);
  assert.ok(s.next.graduationYear >= 2027);
});

test('la aprobación por final cuenta en el año del final', () => {
  const e = { status: 'Aprobada', enrollmentYear: 2025, finals: [{ attemptNumber: 1, grade: 7, examDate: '2026-02-20' }] };
  assert.equal(approvalYear(e), 2026);
  assert.equal(approvalYear({ ...e, finals: [{ attemptNumber: 1, grade: 7, examDate: null }] }), 2025);
});

test('sin materias del año arma solo intro, aviso y cierre', () => {
  const s = computeWrapped({ enrollments: [], curriculum: demoCurriculum, now });
  const ids = buildSlides(s).map(x => x.id);
  assert.deepEqual(ids, ['intro', 'empty', 'final']);
});

test('las slides del demo, en orden, terminan con el aviso de app no oficial', () => {
  const slides = buildSlides(demo());
  assert.deepEqual(slides.map(x => x.id), [
    'intro', 'subjects', 'statuses', 'partials', 'recoveries', 'finals', 'average',
    'comeback', 'tps', 'hours', 'progress', 'personality', 'next', 'summary', 'final',
  ]);
  const last = slides[slides.length - 1].html;
  assert.match(last, /No es una app oficial/);
  assert.match(last, /sello_arana\.png/);
});

test('escapa los nombres', () => {
  const s = computeWrapped({ enrollments: [], curriculum: demoCurriculum, userName: '<b>x</b>', now });
  assert.ok(!buildSlides(s)[0].html.includes('<b>x</b>'));
});

test('el botón y el popup solo aparecen en temporada (22/12 a febrero)', async () => {
  const { isWrappedSeason } = await import('../../public_html/assets/js/wrapped/promo.js');
  assert.equal(isWrappedSeason(new Date(2026, 11, 21)), false);
  assert.equal(isWrappedSeason(new Date(2026, 11, 22)), true);
  assert.equal(isWrappedSeason(new Date(2027, 1, 28)), true);
  assert.equal(isWrappedSeason(new Date(2027, 2, 1)), false);
  assert.equal(isWrappedSeason(new Date(2026, 5, 1), '?wrapped-preview'), true);
});

test('promoción serial pide la mitad de las materias del año promocionadas', () => {
  const promo = { status: 'Promocionada', enrollmentYear: 2026, partials: { 1: { 1: 9 }, 2: { 1: 9 } }, schemeConfig: { partials: 2 } };
  const reg = { status: 'Regularizada', enrollmentYear: 2026, partials: {}, schemeConfig: { partials: 2 } };
  const run = list => computeWrapped({ enrollments: list.map((e, i) => ({ ...e, subjectCode: `S${i}` })), now }).personality.title;
  assert.equal(run([promo, promo, reg, reg]), 'Promoción serial');
  assert.notEqual(run([promo, promo, reg, reg, reg]), 'Promoción serial');
});

// Mismos casos que tests/Unit/WrappedProfileTest.php (perfil calculado en el admin).
test('perfiles: mismos casos que el cálculo del admin en PHP', async () => {
  const { readFileSync } = await import('node:fs');
  const cases = JSON.parse(readFileSync(new URL('../fixtures/wrapped-profile-cases.json', import.meta.url), 'utf8'));
  for (const c of cases) {
    const s = computeWrapped({ enrollments: c.enrollments, now: new Date(2026, 11, 22) });
    const title = (s.subjects.count === 0 && s.finals.count === 0) ? null : s.personality.title;
    assert.equal(title, c.expected, c.name);
  }
});
