// Ficha de un usuario en el panel de admin (assets/js/adminUser.js).
import test from 'node:test';
import assert from 'node:assert/strict';
import { userIdFromSub, mailBadge, renderUserDetail } from '../../public_html/assets/js/adminUser.js';
import { escapeHtml, formatDate, formatDateTime, relativeTime, FEEDBACK_KINDS, FEEDBACK_STATUSES } from '../../public_html/assets/js/admin.js';

const helpers = { escapeHtml, formatDate, formatDateTime, relativeTime, FEEDBACK_KINDS, FEEDBACK_STATUSES };

test('userIdFromSub acepta solo ids numéricos', () => {
  assert.equal(userIdFromSub('12'), 12);
  assert.equal(userIdFromSub(null), null);
  assert.equal(userIdFromSub('12abc'), null);
  assert.equal(userIdFromSub('-1'), null);
});

test('mailBadge: lo que avisó SES pisa a «Enviado»', () => {
  assert.equal(mailBadge({ status: 'sent' }).label, 'Enviado');
  assert.equal(mailBadge({ status: 'failed', error: 'SMTP' }).title, 'SMTP');
  assert.equal(mailBadge({ status: 'sent', outcome: 'bounced', outcomeDetail: 'No existe' }).label, 'Rebotó');
  assert.equal(mailBadge({ status: 'sent', outcome: 'bounced', outcomeDetail: 'No existe' }).title, 'No existe');
});

test('renderUserDetail escapa lo que viene de los usuarios y muestra lo vacío', () => {
  const html = renderUserDetail({
    id: 1, email: 'a@b.c', name: '<b>Ana</b>', avatar: null, createdAt: '2026-12-01 10:00:00', lastSeenAt: null,
    yearStarted: 2024, activeCareer: null, isPublic: true, shareToken: 'abc', emailNews: false, unsubscribedAt: '2026-12-10 10:00:00', suppressed: { reason: 'bounce', at: '2026-12-11 10:00:00' },
    careers: [], usage: [{ key: 'enrollments', label: 'Materias cargadas', count: 3 }],
    activity: { daysTotal: 0, days30: 0, weekly: [] }, events: [], sessions: [], mails: [],
    feedback: [{ id: 1, kind: 'bug', status: 'new', message: '<script>x</script>', createdAt: '2026-12-02 10:00:00' }],
  }, helpers);
  assert.ok(html.includes('&lt;b&gt;Ana&lt;/b&gt;'));
  assert.ok(!html.includes('<script>'));
  assert.ok(html.includes('share.html?uid=abc'));
  assert.ok(html.includes('Se dio de baja'));
  assert.ok(html.includes('su dirección rebotó'));
  assert.ok(html.includes('No se le mandó ningún mail.'));
});
