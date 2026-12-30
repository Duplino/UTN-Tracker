// Corre con: node --test tests/js/
// Estructura de los esquemas de evaluación: códigos canónicos, ida y vuelta con el
// config y elección del esquema precargado cuando la estructura coincide.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import {
  normalizeStructure, structureOf, configFromStructure, customCode, structureFromCode,
  schemeCodeFor, configForCode, describeStructure,
} from '../../public_html/assets/js/schemeStructure.js';

const cases = JSON.parse(readFileSync(new URL('../fixtures/status-cases.json', import.meta.url), 'utf8'));
const presets = [...new Map(cases.map((c) => [c.scheme, { code: c.scheme, config: c.config }])).values()];

test('cada esquema precargado se elige por su propia estructura', () => {
  for (const scheme of presets.filter((s) => s.config.kind !== 'pps')) {
    assert.equal(schemeCodeFor(structureOf(scheme.config), presets), scheme.code, scheme.code);
  }
});

test('una estructura nueva usa el código canónico', () => {
  const s = { partials: 3, tp: 2, tpFor: 'promotion', labs: 0 };
  assert.equal(schemeCodeFor(s, presets), 'custom-p3-tp2p-lab0');
  assert.deepEqual(configForCode('custom-p3-tp2p-lab0', presets), {
    partials: 3, tp: 2, labs: 0, tp_required_for: ['promotion'], labs_required_for: [],
  });
});

test('código canónico: ida y vuelta', () => {
  for (const s of [
    { partials: 0 },
    { partials: 1, tp: 1 },
    { partials: 2, tp: 3, tpFor: 'promotion', labs: 4, labsFor: 'both' },
    { partials: 3, labs: 10, labsFor: 'promotion' },
  ]) {
    const code = customCode(s);
    assert.deepEqual(structureFromCode(code), normalizeStructure(s), code);
    assert.deepEqual(structureOf(configFromStructure(s)), normalizeStructure(s), code);
  }
});

test('códigos no canónicos o fuera de rango no se aceptan', () => {
  for (const code of ['custom-p4-tp0-lab0', 'custom-p2-tp0r-lab0', 'custom-p2-tp1-lab0', 'custom-p2-tp01r-lab0', 'custom-p0-tp1r-lab0', 'custom-p2-tp11r-lab0', '2-partials', '']) {
    assert.equal(structureFromCode(code), null, code);
  }
});

test('libre no tiene TP ni laboratorios', () => {
  assert.deepEqual(normalizeStructure({ partials: 0, tp: 2, labs: 1 }), { partials: 0, tp: 0, tpFor: 'both', labs: 0, labsFor: 'both' });
});

test('descripción sin notas', () => {
  assert.equal(describeStructure({ partials: 0 }), 'Libre (solo final)');
  assert.equal(describeStructure({ partials: 1, tp: 1 }), '1 parcial + 1 TP');
  assert.equal(describeStructure({ partials: 2, tp: 2, tpFor: 'promotion', labs: 4 }), '2 parciales + 2 TP (solo para promocionar) + 4 laboratorios');
});
