// Helpers de la sección Mails del panel de admin (assets/js/adminMail.js).
import test from 'node:test';
import assert from 'node:assert/strict';
import { wrappedTemplate, statusBadge, localInputToIso, audienceLabel, TEMPLATES, AUDIENCE_FILTERS, insertAt, CATEGORIES, CHANNEL_TEXT } from '../../public_html/assets/js/adminMail.js';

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

test('audienceLabel describe los filtros', () => {
  assert.equal(audienceLabel(null), 'Todos');
  assert.equal(audienceLabel({ subjects: 'any', activity: 'any' }), 'Todos');
  assert.equal(audienceLabel({ subjects: 'none', activity: 'inactive_30' }), 'Sin ninguna materia · hace más de 30 días');
});

test('las plantillas traen texto y filtros válidos', () => {
  for (const [key, t] of Object.entries(TEMPLATES)) {
    const d = t.build(2026);
    assert.ok(d.subject && d.body, key);
    assert.ok(AUDIENCE_FILTERS.subjects.options[d.audience.subjects], key);
    assert.ok(AUDIENCE_FILTERS.activity.options[d.audience.activity], key);
    assert.ok(CATEGORIES[d.category], key);
    assert.ok(CHANNEL_TEXT[d.channel], key);
    // Push no tiene botón: el link es a dónde lleva al tocarla.
    if (d.channel === 'mail') assert.equal(Boolean(d.ctaLabel), Boolean(d.ctaUrl), key);
    assert.ok(d.subject.length <= CHANNEL_TEXT[d.channel].subjectMax && d.body.length <= CHANNEL_TEXT[d.channel].bodyMax, key);
  }
  assert.equal(TEMPLATES.siu.build().audience.subjects, 'none');
  assert.equal(TEMPLATES.siu.build().category, 'suggestions');
});

test('insertAt pone variables en el lugar y bloques en su propia línea', () => {
  assert.deepEqual(insertAt('Hola !', 5, 5, '{nombre}'), { text: 'Hola {nombre}!', cursor: 13 });
  assert.equal(insertAt('Texto', 5, 5, '---', { block: true }).text, 'Texto\n---');
  assert.equal(insertAt('AB', 1, 1, '---', { block: true }).text, 'A\n---\nB');
  assert.equal(insertAt('', 0, 0, '---', { block: true }).text, '---');
});
