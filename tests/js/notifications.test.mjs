// Tests de los helpers de Configuración > Notificaciones (assets/js/notifications.js).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { pushSupport, urlBase64ToUint8Array, sameKey } from '../../public_html/assets/js/notifications.js';

const base = { hasServiceWorker: true, hasPushManager: true, hasNotification: true, ios: false, standalone: false, secure: true };

test('pushSupport: anda en un navegador con push y en iPhone solo con la app instalada', () => {
  assert.equal(pushSupport(base), 'ok');
  assert.equal(pushSupport({ ...base, ios: true }), 'ios-install');
  assert.equal(pushSupport({ ...base, ios: true, standalone: true }), 'ok');
  assert.equal(pushSupport({ ...base, hasPushManager: false }), 'unsupported');
  assert.equal(pushSupport({ ...base, secure: false }), 'insecure');
});

test('urlBase64ToUint8Array decodifica la clave VAPID (base64url sin relleno)', () => {
  const bytes = urlBase64ToUint8Array('AQID_-8');
  assert.deepEqual([...bytes], [1, 2, 3, 255, 239]);
});

test('sameKey compara la clave con la que se suscribió el navegador', () => {
  const key = 'AQID_-8';
  const sub = (bytes) => ({ options: { applicationServerKey: new Uint8Array(bytes).buffer } });
  assert.equal(sameKey(sub([1, 2, 3, 255, 239]), key), true);
  assert.equal(sameKey(sub([1, 2, 3, 255, 238]), key), false);
  assert.equal(sameKey({ options: {} }, key), true);
});
