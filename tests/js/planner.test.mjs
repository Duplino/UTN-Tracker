// Tests de la simulación del planificador de cuatrimestres (assets/js/planner.js).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { curriculumUniverse, normalizePlan, paceEstimate, paceWeights, simulate, termNumber } from '../../public_html/assets/js/planner.js';

const curriculum = {
  modules: [
    {
      id: 'g1', name: 'Primer Nivel', electivas: 0, subjects: [
        { code: 'A', name: 'A', duration: 'cuatrimestral', requirements: { cursar: [] } },
        { code: 'B', name: 'B', duration: 'anual', requirements: { cursar: [] } },
      ],
    },
    {
      id: 'g2', name: 'Segundo Nivel', electivas: 0, subjects: [
        { code: 'C', name: 'C', duration: 'cuatrimestral', requirements: { cursar: [{ id: 'A', type: 'regularizada' }] } },
        { code: 'D', name: 'D', duration: 'cuatrimestral', requirements: { cursar: [{ id: 'A', type: 'aprobada' }] } },
        { code: 'E', name: 'E', duration: 'cuatrimestral', requirements: { cursar: [{ id: 'B', type: 'regularizada' }] } },
      ],
    },
  ],
};
const universe = curriculumUniverse(curriculum);
const start = termNumber(2027, 1);
const cursable = (plan, enrollments, t = start) => simulate({
  universe, plan: normalizePlan(plan), getEnrollment: c => enrollments[c] || null, start,
}).candidatesAt(t).map(c => c.subject.code).sort();

test('lo que se cursa ahora cuenta como regularizado por defecto', () => {
  assert.deepEqual(cursable({}, { A: { status: 'Faltan notas' } }), ['B', 'C']);
});

test('suponer aprobada una materia en curso destraba las que la piden aprobada', () => {
  assert.deepEqual(cursable({ current: { A: 'approved' } }, { A: { status: 'Faltan notas' } }), ['B', 'C', 'D']);
});

test('suponer desaprobada una materia en curso la vuelve a dejar para cursar', () => {
  assert.deepEqual(cursable({ current: { A: 'failed' } }, { A: { status: 'Faltan notas' } }), ['A', 'B']);
});

test('una regularizada se aprueba en el cuatrimestre elegido y destraba ese mismo cuatrimestre', () => {
  const enr = { A: { status: 'Faltan notas' } };
  // Por defecto se supone aprobada un cuatrimestre después del primero posible.
  assert.ok(!cursable({}, enr).includes('D'));
  assert.ok(cursable({}, enr, start + 1).includes('D'));
  // Si se elige aprobarla en 1C 2027, D ya se puede cursar en 1C 2027.
  assert.ok(cursable({ finals: { A: start } }, enr).includes('D'));
});

test('una regularizada real usa el cuatrimestre elegido', () => {
  const enr = { A: { status: 'Regularizada' } };
  assert.ok(cursable({ finals: { A: start } }, enr).includes('D'));
  assert.ok(!cursable({ finals: { A: start + 2 } }, enr, start + 1).includes('D'));
  assert.ok(cursable({ finals: { A: start + 2 } }, enr, start + 2).includes('D'));
});

test('no se puede aprobar antes de terminar de cursarla', () => {
  // A planificada en 1C 2027 queda regularizada para 2C 2027: elegir 1C 2027 no cuenta.
  const plan = { terms: [{ year: 2027, half: 1, subjects: ['A'] }], finals: { A: start } };
  const sim = simulate({ universe, plan: normalizePlan(plan), getEnrollment: () => null, start });
  assert.equal(sim.aprobAt.A, start + 1);
  assert.equal(sim.finalMin.A, start + 1);
});

test('una anual planificada habilita recién dos cuatrimestres después', () => {
  const plan = { terms: [{ year: 2027, half: 1, subjects: ['B'] }] };
  assert.ok(!cursable(plan, {}, start + 1).includes('E'));
  assert.ok(cursable(plan, {}, start + 2).includes('E'));
});

test('normalizePlan descarta resultados inválidos y el valor por defecto', () => {
  assert.deepEqual(normalizePlan({ current: { A: 'approved', B: 'regular', C: 'x' } }).current, { A: 'approved' });
});

test('normalizePlan descarta cuatrimestres de aprobación inválidos', () => {
  assert.deepEqual(normalizePlan({ finals: { A: start, B: 'x', C: 1.5 } }).finals, { A: start });
});

// Carrera para el ritmo ponderado por horas: A (3 h, cuatrimestral) pesa 3,
// B (5 h, anual) pesa 10, C (6 h) 6, D (4 h) 4, PF y PPS no cuentan y cada una de
// las 2 electivas pesa el promedio de las electivas con horas: (4 + 3×2) / 2 = 5.
const paceCurriculum = {
  modules: [
    {
      id: 'g1', name: 'Primer Nivel', electivas: 1, subjects: [
        { code: 'A', name: 'A', weekHours: 3, duration: 'cuatrimestral', requirements: { cursar: [] } },
        { code: 'B', name: 'B', weekHours: 5, duration: 'anual', requirements: { cursar: [] } },
        { code: 'C', name: 'C', weekHours: 6, duration: 'cuatrimestral', requirements: { cursar: [] } },
      ],
    },
    {
      id: 'g2', name: 'Segundo Nivel', electivas: 1, subjects: [
        { code: 'D', name: 'D', weekHours: 4, duration: 'cuatrimestral', requirements: { cursar: [] } },
        { code: 'PF', name: 'Proyecto Final', weekHours: 6, duration: 'anual', kind: 'proyecto_final', requirements: { cursar: [] } },
        { code: 'PPS', name: 'PPS', weekHours: 0, duration: 'anual', kind: 'pps', requirements: { cursar: [] } },
      ],
    },
    {
      id: 'electives', name: 'Electivas', render: false, subjects: [
        { code: 'E1', name: 'E1', weekHours: 4, duration: 'cuatrimestral', requirements: { cursar: [] } },
        { code: 'E2', name: 'E2', weekHours: 3, duration: 'anual', requirements: { cursar: [] } },
        { code: 'E3', name: 'E3', weekHours: 0, duration: 'cuatrimestral', requirements: { cursar: [] } },
      ],
    },
  ],
};
const paceUniverse = curriculumUniverse(paceCurriculum);
const estimate = (enr, now, yearStarted = 2025) => paceEstimate({
  universe: paceUniverse, getEnrollment: c => enr[c] || null, yearStarted, now,
});

test('cada materia pesa horas semanales × cuatrimestres, sin PPS ni Proyecto Final', () => {
  const w = paceWeights(paceUniverse);
  assert.deepEqual(w.required.map(s => s.code), ['A', 'B', 'C', 'D']);
  assert.deepEqual(w.weight, { A: 3, B: 10, C: 6, D: 4 });
  // Todas las electivas pesan lo mismo; E3 no tiene horas y no entra al promedio.
  assert.equal(w.electiveWeight, 5);
  // 3 + 10 + 6 + 4 + 2 electivas × 5.
  assert.equal(estimate({}, new Date(2026, 9, 30)).total, 33);
});

test('una anual de 5 horas pesa lo mismo que una cuatrimestral de 10', () => {
  const now = new Date(2026, 9, 30);
  // B (anual, 5 h) = 10; C (6 h) + D (4 h) = 10.
  assert.equal(estimate({ B: { status: 'Aprobada' } }, now).done, estimate({ C: { status: 'Aprobada' }, D: { status: 'Aprobada' } }, now).done);
});

test('las regularizadas cuentan la mitad y la PPS aprobada no suma', () => {
  const est = estimate({
    B: { status: 'Regularizada' },
    D: { status: 'Aprobada' },
    PPS: { status: 'Aprobada' },
    PF: { status: 'Aprobada' },
  }, new Date(2026, 9, 30));
  assert.equal(est.done, 5 + 4);
});

test('las electivas cuentan hasta las que pide la carrera, primero las aprobadas', () => {
  const est = estimate({
    E1: { status: 'Aprobada' }, E2: { status: 'Aprobada' }, E3: { status: 'Regularizada' },
  }, new Date(2026, 9, 30));
  assert.equal(est.done, 10);
});

test('el ritmo son horas-cuatrimestre por cuatrimestre, contando el actual entero', () => {
  // Ingreso 2025, octubre de 2026: 1C y 2C 2025, 1C y 2C 2026 → 4 cuatrimestres.
  // Hecho: B (10) + C (6) = 16 → 4 por cuatrimestre. Faltan 33 − 16 = 17 → 4,25
  // cuatrimestres, se redondea a 5 desde 1C 2027 → 1C 2029.
  const est = estimate({ B: { status: 'Aprobada' }, C: { status: 'Aprobada' } }, new Date(2026, 9, 30));
  assert.equal(est.terms, 4);
  assert.equal(est.pace, 4);
  assert.equal(est.term, termNumber(2029, 1));
});

test('en marzo a julio el cuatrimestre en curso es el primero', () => {
  const est = estimate({ B: { status: 'Aprobada' } }, new Date(2026, 3, 10));
  assert.equal(est.terms, 3);
});

test('enero y febrero cuentan como parte del segundo cuatrimestre anterior', () => {
  const est = estimate({ A: { status: 'Aprobada' } }, new Date(2026, 1, 15));
  assert.equal(est.terms, 2);
});

test('sin aprobadas ni regularizadas no hay ritmo', () => {
  assert.equal(estimate({ PPS: { status: 'Aprobada' } }, new Date(2026, 9, 30)).reason, 'no-approved');
});
