// Configuración > Cuenta > Mis datos (assets/js/auth.js).
import test from 'node:test';
import assert from 'node:assert/strict';
import { confirmsEmail } from '../../public_html/assets/js/auth.js';

test('confirmsEmail pide el mail de la cuenta, sin importar mayúsculas ni espacios', () => {
  assert.equal(confirmsEmail(' Ana@Gmail.com ', 'ana@gmail.com'), true);
  assert.equal(confirmsEmail('ana@gmail.co', 'ana@gmail.com'), false);
  assert.equal(confirmsEmail('', ''), false);
  assert.equal(confirmsEmail('ana@gmail.com', undefined), false);
});
