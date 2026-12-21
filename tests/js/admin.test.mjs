// Helpers del panel de superadmin (assets/js/admin.js).
import test from 'node:test';
import assert from 'node:assert/strict';
import { escapeHtml, parseDbDate, relativeTime, weekLabel, percent, formatDate } from '../../public_html/assets/js/admin.js';

test('escapeHtml escapa lo que viene de los usuarios', () => {
  assert.equal(escapeHtml('<img src=x onerror="a">'), '&lt;img src=x onerror=&quot;a&quot;&gt;');
  assert.equal(escapeHtml(null), '');
});

test('parseDbDate toma las fechas de la base como UTC', () => {
  assert.equal(parseDbDate('2026-12-20 22:15:00').toISOString(), '2026-12-20T22:15:00.000Z');
  assert.equal(parseDbDate(null), null);
  assert.equal(parseDbDate('basura'), null);
});

test('relativeTime', () => {
  const now = new Date('2026-12-21T12:00:00Z');
  assert.equal(relativeTime('2026-12-21 11:59:50', now), 'recién');
  assert.equal(relativeTime('2026-12-21 11:30:00', now), 'hace 30 min');
  assert.equal(relativeTime('2026-12-21 07:00:00', now), 'hace 5 h');
  assert.equal(relativeTime('2026-12-20 10:00:00', now), 'ayer');
  assert.equal(relativeTime('2026-12-11 12:00:00', now), 'hace 10 días');
  assert.equal(relativeTime(null, now), 'nunca');
});

test('weekLabel, formatDate y percent', () => {
  assert.equal(weekLabel('2026-12-14'), '14 dic');
  assert.equal(formatDate(new Date(2026, 2, 5)), '5 mar 2026');
  assert.equal(percent(1, 3), 33);
  assert.equal(percent(5, 0), 0);
});
