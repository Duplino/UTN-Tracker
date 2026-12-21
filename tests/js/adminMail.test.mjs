// Helpers de la sección Mails del panel de admin (assets/js/adminMail.js).
import test from 'node:test';
import assert from 'node:assert/strict';
import { wrappedTemplate, statusBadge, localInputToIso } from '../../public_html/assets/js/adminMail.js';

test('wrappedTemplate arma el borrador del año con {nombre} y el link al Wrapped', () => {
  const t = wrappedTemplate(2026);
  assert.match(t.subject, /2026/);
  assert.match(t.body, /^Hola \{nombre\},/);
  assert.equal(t.ctaUrl, 'https://app.utntracker.com.ar/wrapped');
  assert.match(t.ctaLabel, /2026/);
});

test('statusBadge traduce el estado', () => {
  assert.match(statusBadge('sent'), /Enviado/);
  assert.match(statusBadge('scheduled'), /Programado/);
  assert.match(statusBadge('raro'), /raro/);
});

test('localInputToIso: vacío es ahora, basura es inválido', () => {
  assert.equal(localInputToIso(''), null);
  assert.equal(localInputToIso('no-es-fecha'), undefined);
  const iso = localInputToIso('2026-12-24T10:00');
  assert.equal(iso, new Date('2026-12-24T10:00').toISOString());
});
