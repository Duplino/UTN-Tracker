// Ficha de un usuario en el panel de admin (sección Usuarios, admin.html#usuarios/12):
// cuenta, carreras, qué funciones usa, actividad, sesiones abiertas, mails que se le
// mandaron y pedidos que hizo. Sale de GET /api/admin/users/{id}, que nunca trae notas
// ni el detalle académico (ver src/Repositories/AdminUserRepository.php).

import { api, ApiError } from './apiClient.js';

const MAIL_STATUS = {
  sent: ['text-bg-success', 'Enviado'],
  failed: ['text-bg-danger', 'Falló'],
};
// Lo que avisa SES después de mandarlo (cuando está): pisa a «Enviado».
const MAIL_OUTCOME = {
  delivered: ['text-bg-success', 'Entregado'],
  bounced: ['text-bg-danger', 'Rebotó'],
  complained: ['text-bg-danger', 'Marcado como spam'],
  rejected: ['text-bg-danger', 'Rechazado'],
  delayed: ['text-bg-warning', 'Demorado'],
};

// '12' -> 12; cualquier otra cosa -> null.
export function userIdFromSub(sub) {
  return /^\d{1,10}$/.test(String(sub ?? '')) ? Number(sub) : null;
}

export function mailBadge(m) {
  const [cls, label] = (m.outcome && MAIL_OUTCOME[m.outcome]) || MAIL_STATUS[m.status] || ['text-bg-secondary', m.status];
  return { cls, label, title: m.outcomeDetail || m.error || '' };
}

export function renderUserDetail(u, h) {
  const { escapeHtml: e, formatDate, formatDateTime, relativeTime, FEEDBACK_KINDS, FEEDBACK_STATUSES } = h;
  const fmt = (n) => Number(n || 0).toLocaleString('es-AR');
  const empty = (text) => `<p class="small text-body-secondary mb-0">${e(text)}</p>`;
  const card = (title, body, extra = '') => `<div class="card h-100"><div class="card-body">
      <h3 class="h6 card-title d-flex align-items-center gap-2">${title}${extra}</h3>${body}</div></div>`;

  const shareUrl = u.isPublic && u.shareToken ? `share.html?uid=${encodeURIComponent(u.shareToken)}` : null;
  const SUPPRESSED = { bounce: 'su dirección rebotó', complaint: 'marcó un mail como spam' };
  const badges = [
    u.suppressed
      ? `<span class="badge text-bg-danger" title="${e(formatDateTime(u.suppressed.at))}"><i class="bi bi-envelope-x me-1" aria-hidden="true"></i>No se le mandan más mails: ${e(SUPPRESSED[u.suppressed.reason] || u.suppressed.reason)}</span>`
      : '',
    u.emailNews
      ? '<span class="badge bg-success-subtle text-success-emphasis"><i class="bi bi-envelope-check me-1" aria-hidden="true"></i>Recibe mails</span>'
      : `<span class="badge text-bg-secondary" title="${e(formatDateTime(u.unsubscribedAt))}"><i class="bi bi-envelope-slash me-1" aria-hidden="true"></i>Se dio de baja de los mails${u.unsubscribedAt ? ` el ${e(formatDate(u.unsubscribedAt))}` : ''}</span>`,
    shareUrl
      ? `<a class="badge text-bg-primary text-decoration-none" href="${e(shareUrl)}" target="_blank" rel="noopener"><i class="bi bi-globe me-1" aria-hidden="true"></i>Perfil público</a>`
      : '<span class="badge bg-body-secondary border text-body-secondary">Perfil privado</span>',
  ].filter(Boolean).join(' ');

  const facts = [
    ['Alta', `${formatDate(u.createdAt)}`],
    ['Última actividad', relativeTime(u.lastSeenAt)],
    ['Año de ingreso', u.yearStarted ?? '—'],
    ['Carrera abierta', u.activeCareer || '—'],
  ].map(([k, v]) => `<div><div class="small text-body-secondary">${e(k)}</div><div>${e(v)}</div></div>`).join('');

  const header = `<div class="card mb-3"><div class="card-body">
    <div class="d-flex flex-wrap align-items-center gap-3">
      ${u.avatar ? `<img class="adm-avatar adm-avatar-lg" src="${e(u.avatar)}" alt="" referrerpolicy="no-referrer">` : '<span class="adm-avatar adm-avatar-lg d-inline-block"></span>'}
      <div class="me-auto lh-sm">
        <div class="h5 mb-1">${e(u.name || '(sin nombre)')}</div>
        <div class="text-body-secondary">${e(u.email)}</div>
      </div>
      <div class="d-flex flex-wrap gap-1">${badges}</div>
    </div>
    <div class="adm-user-facts mt-3">${facts}</div>
  </div></div>`;

  const careers = u.careers.length
    ? `<ul class="list-unstyled mb-0">${u.careers.map((c) => `<li class="d-flex align-items-baseline gap-2 py-1 border-bottom">
        <span class="me-auto">${e(c.name)}</span>
        <span class="small text-body-secondary text-nowrap">${fmt(c.enrollments)} materias · desde ${e(formatDate(c.enrolledAt))}</span></li>`).join('')}</ul>`
    : empty('No está anotado en ninguna carrera.');

  const usage = `<dl class="adm-user-usage mb-0">${u.usage.map((x) => `<dt>${e(x.label)}</dt><dd class="${x.count ? '' : 'text-body-secondary'}">${fmt(x.count)}</dd>`).join('')}</dl>`;

  const a = u.activity;
  const activity = `<div class="d-flex gap-4 mb-2">
      <div><div class="adm-kpi-value">${fmt(a.days30)}</div><div class="small text-body-secondary">días en los últimos 30</div></div>
      <div><div class="adm-kpi-value">${fmt(a.daysTotal)}</div><div class="small text-body-secondary">días en total</div></div>
    </div>
    <div class="adm-columns" id="adm-user-activity"></div>`;

  const events = u.events.length
    ? `<div class="table-responsive"><table class="table table-sm align-middle mb-0"><tbody>${u.events.map((ev) => `<tr>
        <td>${e(ev.label)}</td><td class="text-end text-nowrap">${fmt(ev.count)} ${ev.count === 1 ? 'vez' : 'veces'}</td>
        <td class="text-end text-body-secondary small text-nowrap" title="${e(formatDateTime(ev.lastAt))}">${e(relativeTime(ev.lastAt))}</td></tr>`).join('')}</tbody></table></div>`
    : empty('Todavía no usó ninguna de las funciones que se registran.');

  const sessionItem = (s) => `<li class="d-flex align-items-center gap-2 py-1 border-bottom">
        <i class="bi ${s.device === 'mobile' ? 'bi-phone' : 'bi-laptop'} fs-5" aria-hidden="true"></i>
        <div class="me-auto lh-sm"><div>${e([s.browser, s.os].filter(Boolean).join(' en ') || (s.device === 'mobile' ? 'Celular' : 'Computadora'))}</div>
          <div class="small text-body-secondary">Abierta el ${e(formatDate(s.createdAt))} · vence el ${e(formatDate(s.expiresAt))}</div></div>
        <span class="small text-body-secondary text-nowrap" title="${e(formatDateTime(s.lastUsedAt))}">${e(relativeTime(s.lastUsedAt))}</span></li>`;
  // Las más usadas a la vista; el resto, plegado.
  const SESSIONS_SHOWN = 5;
  const moreSessions = u.sessions.slice(SESSIONS_SHOWN);
  const sessions = u.sessions.length
    ? `<ul class="list-unstyled mb-0">${u.sessions.slice(0, SESSIONS_SHOWN).map(sessionItem).join('')}</ul>${moreSessions.length
      ? `<details class="small mt-1"><summary class="text-body-secondary">${moreSessions.length === 1 ? 'Ver 1 más' : `Ver ${moreSessions.length} más`}</summary>
          <ul class="list-unstyled mb-0 fs-6">${moreSessions.map(sessionItem).join('')}</ul></details>` : ''}`
    : empty('No tiene sesiones abiertas (al cerrar sesión se borran).');

  const mails = u.mails.length
    ? `<div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th scope="col">Cuándo</th><th scope="col">Asunto</th><th scope="col">Estado</th></tr></thead>
        <tbody>${u.mails.map((m) => {
          const b = mailBadge(m);
          return `<tr><td class="text-nowrap">${e(formatDateTime(m.sentAt))}</td>
            <td>${e(m.subject)}${m.kind === 'test' ? ' <span class="badge bg-body-secondary border text-body-secondary">Prueba</span>' : ''}</td>
            <td><span class="badge ${b.cls}"${b.title ? ` title="${e(b.title)}"` : ''}>${e(b.label)}</span></td></tr>`;
        }).join('')}</tbody></table></div>`
    : empty('No se le mandó ningún mail.');

  const feedback = u.feedback.length
    ? u.feedback.map((f) => {
      const kind = FEEDBACK_KINDS[f.kind] || FEEDBACK_KINDS.other;
      return `<div class="border-bottom py-2">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
          <span class="badge ${kind.badge}"><i class="bi ${kind.icon} me-1" aria-hidden="true"></i>${kind.label}</span>
          <span class="small">${e(FEEDBACK_STATUSES[f.status] || f.status)}</span>
          ${f.githubIssueUrl ? `<a class="small" href="${e(f.githubIssueUrl)}" target="_blank" rel="noopener"><i class="bi bi-github" aria-hidden="true"></i> issue</a>` : ''}
          <span class="small text-body-secondary ms-auto" title="${e(formatDateTime(f.createdAt))}">${e(relativeTime(f.createdAt))}</span>
        </div>
        <div class="adm-fb-message adm-clamp small">${e(f.message)}</div></div>`;
    }).join('')
    : empty('No mandó ningún pedido.');

  const count = (n) => (n ? ` <span class="text-body-secondary fw-normal">(${fmt(n)})</span>` : '');
  return `${header}
    <div class="row g-3 mb-3">
      <div class="col-xl-6">${card('Carreras', careers)}</div>
      <div class="col-xl-6">${card('Qué tiene cargado', usage)}</div>
    </div>
    <div class="row g-3 mb-3">
      <div class="col-xl-6">${card('Actividad', activity)}</div>
      <div class="col-xl-6">${card('Funciones que usó', events)}</div>
    </div>
    <div class="row g-3 mb-3">
      <div class="col-xl-6">${card(`Mails${count(u.mails.length)}`, mails)}</div>
      <div class="col-xl-6">${card(`Sesiones abiertas${count(u.sessions.length)}`, sessions)}</div>
    </div>
    <div class="row g-3">
      <div class="col-12">${card(`Mejoras y requests${count(u.feedback.length)}`, feedback)}</div>
    </div>`;
}

// show(id) abre la ficha (o vuelve a la lista con null). helpers: los de admin.js.
export function initUserDetail(helpers) {
  const list = document.getElementById('adm-users-list');
  const detail = document.getElementById('adm-user-detail');
  const body = document.getElementById('adm-user-body');
  let current = null;

  async function show(id) {
    list.hidden = id !== null;
    detail.hidden = id === null;
    if (id === null || id === current) return;
    current = id;
    body.innerHTML = '<div class="d-flex justify-content-center p-5"><div class="spinner-border text-secondary" role="status"><span class="visually-hidden">Cargando…</span></div></div>';
    try {
      const u = await api.get(`/admin/users/${id}`);
      if (current !== id) return;
      body.innerHTML = renderUserDetail(u, helpers);
      helpers.columns(document.getElementById('adm-user-activity'), u.activity.weekly, 'days', 'Días');
    } catch (err) {
      if (current !== id) return;
      current = null;
      body.innerHTML = `<p class="text-body-secondary p-3 mb-0">${err instanceof ApiError && err.status === 404 ? 'No existe ese usuario.' : 'No se pudo cargar el usuario.'}</p>`;
    }
  }

  return {
    show,
    // «Actualizar» de arriba: volver a pedir la ficha abierta.
    reload: () => { const id = current; current = null; return detail.hidden || id === null ? undefined : show(id); },
  };
}
