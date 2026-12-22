// Secciones del panel de admin (assets/js/adminNav.js).
import test from 'node:test';
import assert from 'node:assert/strict';
import { SECTIONS, sectionFromHash, viewFor } from '../../public_html/assets/js/adminNav.js';

test('sectionFromHash acepta solo secciones conocidas', () => {
  assert.equal(sectionFromHash('#mails'), 'mails');
  assert.equal(sectionFromHash('#Usuarios'), 'usuarios');
  assert.equal(sectionFromHash('pedidos'), 'pedidos');
  assert.equal(sectionFromHash('#nada'), null);
  assert.equal(sectionFromHash(''), null);
  assert.equal(sectionFromHash(undefined), null);
});

test('viewFor: sin hash, Resumen en escritorio y la lista en el celular', () => {
  assert.equal(viewFor('', false), 'resumen');
  assert.equal(viewFor('', true), 'list');
  assert.equal(viewFor('#cualquiera', true), 'list');
  assert.equal(viewFor('#guarani', true), 'guarani');
  assert.equal(viewFor('#guarani', false), 'guarani');
});

test('cada sección del HTML está en SECTIONS y al revés', async () => {
  const { readFile } = await import('node:fs/promises');
  const html = await readFile(new URL('../../public_html/admin.html', import.meta.url), 'utf8');
  const inHtml = [...html.matchAll(/data-adm-section="([^"]+)"/g)].map((m) => m[1]);
  const inNav = [...html.matchAll(/data-adm-nav="([^"]+)"/g)].map((m) => m[1]);
  assert.deepEqual(inHtml, SECTIONS);
  assert.deepEqual(inNav, SECTIONS);
});

test('subrutas: #usuarios/12 es la sección Usuarios con «12»', async () => {
  const { subFromHash } = await import('../../public_html/assets/js/adminNav.js');
  assert.equal(sectionFromHash('#usuarios/12'), 'usuarios');
  assert.equal(subFromHash('#usuarios/12'), '12');
  assert.equal(subFromHash('#usuarios'), null);
  assert.equal(subFromHash('#nada/12'), null);
  assert.equal(viewFor('#usuarios/12', true), 'usuarios');
});
