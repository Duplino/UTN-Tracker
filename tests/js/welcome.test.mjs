import { test } from 'node:test';
import assert from 'node:assert/strict';
import { splitCareerName, yearOptions, WELCOME_BENEFITS } from '../../public_html/assets/js/welcome.js';

test('splitCareerName separa el plan del nombre', () => {
  assert.deepEqual(splitCareerName('Ingeniería en Sistemas de Información - K23'), { title: 'Ingeniería en Sistemas de Información', plan: 'K23' });
  assert.deepEqual(splitCareerName('Ingeniería Civil'), { title: 'Ingeniería Civil', plan: '' });
  assert.deepEqual(splitCareerName(null), { title: '', plan: '' });
});

test('yearOptions ofrece el año que viene desde octubre', () => {
  assert.equal(yearOptions(new Date(2026, 11, 23))[0], 2027);
  assert.equal(yearOptions(new Date(2026, 4, 1))[0], 2026);
  const years = yearOptions(new Date(2026, 4, 1));
  assert.equal(years.length, 13);
  assert.equal(years.at(-1), 2014);
});

test('los beneficios tienen ícono, título y texto', () => {
  assert.ok(WELCOME_BENEFITS.length >= 3);
  for (const b of WELCOME_BENEFITS) assert.ok(b.icon && b.title && b.text);
});
