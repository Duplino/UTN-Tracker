// Helpers del panel de superadmin (assets/js/admin.js).
import test from 'node:test';
import assert from 'node:assert/strict';
import { escapeHtml, parseDbDate, relativeTime, weekLabel, percent, formatDate, githubIssueUrl } from '../../public_html/assets/js/admin.js';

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

test('githubIssueUrl arma el issue sin datos personales', () => {
  const url = new URL(githubIssueUrl({
    id: 7,
    kind: 'bug',
    message: 'No se actualiza el estado al cargar el final\nde Física I',
    appVersion: '89',
    device: 'mobile',
    careerCode: 'sistemas',
    userName: 'Ana Pérez',
    userEmail: 'ana@example.com',
  }, 'Duplino/UTN-Tracker'));
  assert.equal(url.origin + url.pathname, 'https://github.com/Duplino/UTN-Tracker/issues/new');
  assert.equal(url.searchParams.get('title'), '[Error] No se actualiza el estado al cargar el final');
  assert.equal(url.searchParams.get('labels'), 'bug');
  const body = url.searchParams.get('body');
  assert.match(body, /> No se actualiza el estado al cargar el final\n> de Física I/);
  assert.match(body, /Versión: 89 · Dispositivo: celular · Carrera: sistemas/);
  assert.match(body, /#7/);
  assert.doesNotMatch(body + url.searchParams.get('title'), /Ana|ana@example/);
});

test('githubIssueUrl recorta títulos largos y no pone label a "otra cosa"', () => {
  const url = new URL(githubIssueUrl({ id: 1, kind: 'other', message: 'x'.repeat(200) }, 'a/b'));
  assert.equal(url.searchParams.get('title').length, '[Otra cosa] '.length + 70);
  assert.equal(url.searchParams.get('labels'), null);
});
