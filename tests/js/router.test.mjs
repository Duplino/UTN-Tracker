// Tests de las rutas con hash de los modales (assets/js/router.js).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { ROUTES, routeFromHash, routeForModal, subFromHash } from '../../public_html/assets/js/router.js';
import { SECTIONS, normalizeSection } from '../../public_html/assets/js/settings.js';

test('lee la ruta del hash', () => {
  assert.equal(routeFromHash('#agenda'), 'agenda');
  assert.equal(routeFromHash('#/horario'), 'horario');
  assert.equal(routeFromHash('#Planificador'), 'planificador');
});

test('ignora hashes vacíos o desconocidos', () => {
  assert.equal(routeFromHash(''), null);
  assert.equal(routeFromHash('#'), null);
  assert.equal(routeFromHash('#perfil'), null);
  assert.equal(routeFromHash('#toString'), null);
  assert.equal(routeFromHash(undefined), null);
});

test('cada modal ruteado vuelve a su ruta', () => {
  for (const [route, id] of Object.entries(ROUTES)) assert.equal(routeForModal(id), route);
  assert.equal(routeForModal('profileModal'), null);
});

test('configuración tiene subrutas por sección', () => {
  assert.equal(routeFromHash('#configuracion'), 'configuracion');
  assert.equal(routeFromHash('#configuracion/notificaciones'), 'configuracion');
  assert.equal(routeFromHash('#/Configuracion/Cuenta'), 'configuracion');
  assert.equal(routeForModal('settingsModal'), 'configuracion');
  assert.equal(subFromHash('#configuracion/notificaciones'), 'notificaciones');
  assert.equal(subFromHash('#configuracion'), null);
  assert.equal(subFromHash('#perfil/cuenta'), null);
  assert.equal(subFromHash('#%E0%A4%A'), null); // hash mal formado: no rompe
});

test('las secciones de configuración se normalizan', () => {
  for (const s of SECTIONS) assert.equal(normalizeSection(s), s);
  assert.equal(normalizeSection('Cuenta'), 'cuenta');
  assert.equal(normalizeSection('perfil'), null);
  assert.equal(normalizeSection(undefined), null);
});
