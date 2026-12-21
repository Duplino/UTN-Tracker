// Formulario de mejoras y requests (assets/js/feedback.js).
import test from 'node:test';
import assert from 'node:assert/strict';
import { buildFeedbackPayload, errorMessage } from '../../public_html/assets/js/feedback.js';
import { ApiError } from '../../public_html/assets/js/apiClient.js';

test('buildFeedbackPayload arma lo que se manda', () => {
  const { payload } = buildFeedbackPayload({ kind: 'idea', message: '  Exportar el horario al calendario  ', appVersion: '89', mobile: true, careerCode: 'sistemas' });
  assert.deepEqual(payload, { kind: 'idea', message: 'Exportar el horario al calendario', appVersion: '89', device: 'mobile', careerCode: 'sistemas' });
  assert.equal(buildFeedbackPayload({ kind: 'bug', message: 'Algo no anda bien acá' }).payload.device, 'desktop');
});

test('buildFeedbackPayload valida tipo y largo', () => {
  assert.ok(buildFeedbackPayload({ kind: 'spam', message: 'un mensaje largo' }).error);
  assert.ok(buildFeedbackPayload({ kind: 'idea', message: 'corto   ' }).error);
  assert.ok(buildFeedbackPayload({ kind: 'idea', message: 'x'.repeat(2001) }).error);
  assert.ok(buildFeedbackPayload({ kind: 'idea', message: 'x'.repeat(2000) }).payload);
});

test('errorMessage explica el límite diario', () => {
  assert.match(errorMessage(new ApiError(429, { error: 'rate_limited' })), /mañana/);
  assert.match(errorMessage(new Error('x')), /No se pudo enviar/);
});
