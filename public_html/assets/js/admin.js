// Panel de superadmin (admin.html): pide /api/admin/overview y /api/admin/users y los
// dibuja. Si la API responde 404 (no es superadmin o no hay sesión) muestra "No
// encontrado", igual que una página que no existe.
//
// Las fechas de la base vienen sin zona ("2026-12-20 22:15:00") y están en UTC (la
// zona de MySQL en el contenedor): se muestran en la hora local del navegador.

import { api, ApiError } from './apiClient.js';
import { REPO } from './version.js';
import { initMailSection } from './adminMail.js';
import { initAdminNav, setPedidosBadge } from './adminNav.js';
import { initUserDetail, userIdFromSub } from './adminUser.js';
// Wrapped del año (se saca junto con el wrapped).
import { initWrappedProfiles } from './wrapped/adminProfiles.js';

const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

export function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

// "2026-12-20 22:15:00" (UTC) -> Date
export function parseDbDate(value) {
  if (!value) return null;
  const d = new Date(String(value).replace(' ', 'T') + (/[zZ]|[+-]\d\d:?\d\d$/.test(value) ? '' : 'Z'));
  return Number.isNaN(d.getTime()) ? null : d;
}

export function formatDate(value) {
  const d = value instanceof Date ? value : parseDbDate(value);
  if (!d) return '—';
  return `${d.getDate()} ${MONTHS[d.getMonth()]} ${d.getFullYear()}`;
}

export function formatDateTime(value) {
  const d = value instanceof Date ? value : parseDbDate(value);
  if (!d) return '—';
  return `${formatDate(d)}, ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
}

export function relativeTime(value, now = new Date()) {
  const d = value instanceof Date ? value : parseDbDate(value);
  if (!d) return 'nunca';
  const minutes = Math.round((now - d) / 60000);
  if (minutes < 1) return 'recién';
  if (minutes < 60) return `hace ${minutes} min`;
  const hours = Math.round(minutes / 60);
  if (hours < 24) return `hace ${hours} h`;
  const days = Math.round(hours / 24);
  if (days < 30) return days === 1 ? 'ayer' : `hace ${days} días`;
  return formatDate(d);
}

// Semana "2026-12-14" (lunes) -> "14 dic"
export function weekLabel(week) {
  const [y, m, d] = String(week).split('-').map(Number);
  return `${d} ${MONTHS[(m || 1) - 1]}`;
}

export function percent(part, total) {
  return total > 0 ? Math.round((part / total) * 100) : 0;
}

const fmt = (n) => Number(n || 0).toLocaleString('es-AR');

// --- Piezas de dibujo ---

function kpi(label, value, hint = '') {
  return `<div class="col-6 col-md-4 col-xl"><div class="card h-100 adm-kpi"><div class="card-body py-2">
    <div class="adm-kpi-value">${value}</div>
    <div class="adm-kpi-label">${escapeHtml(label)}${hint ? ` <span class="text-body-secondary">· ${escapeHtml(hint)}</span>` : ''}</div>
  </div></div></div>`;
}

// Barras horizontales: [{label, value, text?}]. La escala es sobre `max` (o el mayor valor).
function hbars(items, { max = null, empty = 'Sin datos todavía.' } = {}) {
  if (!items.length || items.every((i) => !i.value)) return `<p class="small text-body-secondary mb-0">${escapeHtml(empty)}</p>`;
  const top = max ?? Math.max(...items.map((i) => i.value), 1);
  return `<div class="adm-hbar">${items.map((i) => `
    <div class="adm-hbar-label" title="${escapeHtml(i.label)}">${escapeHtml(i.label)}</div>
    <div class="adm-hbar-track"><div class="adm-hbar-fill" style="width:${Math.max(0, Math.min(100, (i.value / top) * 100))}%"></div></div>
    <div class="adm-hbar-value">${escapeHtml(i.text ?? fmt(i.value))}</div>`).join('')}
  </div>`;
}

// Columnas por semana (SVG), con tooltip al pasar el mouse por cada columna.
function columns(el, series, key, unit) {
  const W = 520;
  const H = 180;
  const padL = 28;
  const padB = 20;
  const plotW = W - padL;
  const plotH = H - padB - 6;
  const max = Math.max(...series.map((s) => s[key]), 1);
  const niceMax = max <= 4 ? 4 : max <= 10 ? 10 : Math.ceil(max / 10) * 10;
  const step = plotW / series.length;
  const barW = Math.max(2, step - 2);
  const y = (v) => 6 + plotH - (v / niceMax) * plotH;

  const grid = [0, niceMax / 2, niceMax].map((v) => `
    <line class="adm-grid" x1="${padL}" x2="${W}" y1="${y(v)}" y2="${y(v)}"></line>
    <text x="${padL - 6}" y="${y(v) + 4}" text-anchor="end">${fmt(Math.round(v))}</text>`).join('');

  const bars = series.map((s, i) => {
    const x = padL + i * step + 1;
    const h = Math.max(0, (s[key] / niceMax) * plotH);
    const top = 6 + plotH - h;
    const r = Math.min(4, barW / 2, h);
    // Rectángulo con las esquinas de arriba redondeadas, apoyado en la base.
    const path = h > 0
      ? `M${x},${6 + plotH} V${top + r} Q${x},${top} ${x + r},${top} H${x + barW - r} Q${x + barW},${top} ${x + barW},${top + r} V${6 + plotH} Z`
      : '';
    return `<rect class="adm-hit" x="${padL + i * step}" y="0" width="${step}" height="${H - padB}" data-i="${i}"></rect>
      <path class="adm-col" d="${path}" data-i="${i}"></path>`;
  }).join('');

  const labels = series.map((s, i) => ((series.length - 1 - i) % 4 === 0)
    ? `<text x="${padL + i * step + step / 2}" y="${H - 4}" text-anchor="middle">${escapeHtml(weekLabel(s.week))}</text>` : '').join('');

  el.innerHTML = `<svg viewBox="0 0 ${W} ${H}" preserveAspectRatio="none" role="img" aria-label="${escapeHtml(unit)} por semana">${grid}${bars}${labels}</svg>
    <details class="small mt-1"><summary class="text-body-secondary">Ver tabla</summary>
      <table class="table table-sm mb-0"><thead><tr><th>Semana del</th><th class="text-end">${escapeHtml(unit)}</th></tr></thead><tbody>
      ${series.slice().reverse().map((s) => `<tr><td>${escapeHtml(weekLabel(s.week))}</td><td class="text-end">${fmt(s[key])}</td></tr>`).join('')}
      </tbody></table></details>`;

  const tooltip = document.getElementById('adm-tooltip');
  const svg = el.querySelector('svg');
  svg.addEventListener('mousemove', (ev) => {
    const hit = ev.target.closest('.adm-hit');
    svg.querySelectorAll('.adm-col.adm-active').forEach((c) => c.classList.remove('adm-active'));
    if (!hit) { tooltip.classList.add('d-none'); return; }
    const s = series[Number(hit.dataset.i)];
    svg.querySelector(`.adm-col[data-i="${hit.dataset.i}"]`)?.classList.add('adm-active');
    tooltip.innerHTML = `<div class="text-body-secondary">Semana del ${escapeHtml(weekLabel(s.week))}</div><strong>${fmt(s[key])}</strong> ${escapeHtml(unit.toLowerCase())}`;
    tooltip.classList.remove('d-none');
    tooltip.style.left = `${Math.min(ev.clientX + 12, window.innerWidth - tooltip.offsetWidth - 8)}px`;
    tooltip.style.top = `${ev.clientY - tooltip.offsetHeight - 10}px`;
  });
  svg.addEventListener('mouseleave', () => {
    tooltip.classList.add('d-none');
    svg.querySelectorAll('.adm-col.adm-active').forEach((c) => c.classList.remove('adm-active'));
  });
}

// --- Secciones ---

function renderOverview(data) {
  const t = data.totals;
  document.getElementById('adm-kpis').innerHTML = [
    kpi('Usuarios', fmt(t.users)),
    kpi('Nuevos en 7 días', fmt(t.new7), `${fmt(t.new30)} en 30`),
    kpi('Activos hoy', fmt(t.active1)),
    kpi('Activos en 7 días', fmt(t.active7)),
    kpi('Activos en 30 días', fmt(t.active30), `${percent(t.active30, t.users)}%`),
    kpi('Con materias cargadas', fmt(t.with_enrollments), `${percent(t.with_enrollments, t.users)}%`),
  ].join('');

  columns(document.getElementById('adm-chart-signups'), data.weekly, 'signups', 'Altas');
  columns(document.getElementById('adm-chart-active'), data.weekly, 'active', 'Activos');

  document.getElementById('adm-careers').innerHTML = hbars(data.careers.map((c) => ({ label: c.name, value: c.users })));
  document.getElementById('adm-features').innerHTML = hbars(
    data.features.map((f) => ({ label: f.label, value: f.users, text: `${fmt(f.users)} · ${percent(f.users, t.users)}%` })),
    { max: Math.max(t.users, 1) },
  );

  document.getElementById('adm-events').innerHTML = `<thead><tr>
      <th scope="col">Evento</th><th scope="col" class="text-end">Veces</th><th scope="col" class="text-end">Usuarios</th><th scope="col" class="text-end">Invitados</th><th scope="col" class="text-end">Total histórico</th>
    </tr></thead><tbody>${data.events.map((e) => `<tr>
      <td>${escapeHtml(e.label)}</td><td class="text-end">${fmt(e.last30)}</td><td class="text-end">${fmt(e.users30)}</td><td class="text-end">${fmt(e.guests30)}</td><td class="text-end">${fmt(e.total)}</td>
    </tr>`).join('')}</tbody>`;

  document.getElementById('adm-cohorts').innerHTML = data.cohorts.length
    ? `<thead><tr><th scope="col">Mes</th><th scope="col" class="text-end">Altas</th><th scope="col" class="text-end">Volvieron</th><th scope="col" class="text-end">Activos (30 d)</th></tr></thead>
      <tbody>${data.cohorts.map((c) => {
        const [y, m] = c.month.split('-').map(Number);
        return `<tr><td>${MONTHS[m - 1]} ${y}</td><td class="text-end">${fmt(c.users)}</td>
          <td class="text-end">${percent(c.returned, c.users)}%</td><td class="text-end">${percent(c.active30, c.users)}%</td></tr>`;
      }).join('')}</tbody>`
    : '<tbody><tr><td class="text-body-secondary small">Sin altas en los últimos 6 meses.</td></tr></tbody>';

  const dv = data.devices;
  document.getElementById('adm-devices').innerHTML = `
    <div><i class="bi bi-phone me-1" aria-hidden="true"></i><strong>${fmt(dv.mobile)}</strong> <span class="text-body-secondary small">celular</span></div>
    <div><i class="bi bi-laptop me-1" aria-hidden="true"></i><strong>${fmt(dv.desktop)}</strong> <span class="text-body-secondary small">computadora</span></div>`;

  document.getElementById('adm-top-subjects').innerHTML = hbars(data.topSubjects.map((s) => ({ label: s.name, value: s.users })));
  document.getElementById('adm-top-retakes').innerHTML = hbars(data.topRetakes.map((s) => ({ label: s.name, value: s.users })));

  renderGuarani(data.guarani);

  const v = data.version;
  document.getElementById('adm-version').textContent = v ? `Versión ${v.version}${v.commit ? ` (${v.commit.slice(0, 7)})` : ''}` : '';
  document.getElementById('adm-updated').textContent = `Actualizado ${formatDateTime(new Date())}`;
}

const TRIGGERS = { scheduler: 'Automática', admin: 'Panel', cli: 'A mano (servidor)' };

function renderGuarani(g) {
  const runs = g.runs.length
    ? `<div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th scope="col">Inicio</th><th scope="col">Origen</th><th scope="col">Resultado</th><th scope="col">Detalle</th></tr></thead>
        <tbody>${g.runs.map((r) => `<tr>
          <td class="text-nowrap">${escapeHtml(formatDateTime(r.startedAt))}</td>
          <td>${escapeHtml(TRIGGERS[r.triggeredBy] || r.triggeredBy)}${r.adminName ? ` <span class="text-body-secondary small">(${escapeHtml(r.adminName)})</span>` : ''}</td>
          <td>${r.ok === null ? '<span class="badge text-bg-secondary"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>En curso</span>'
            : r.ok ? `<span class="badge text-bg-success"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>${fmt(r.saved)} mesas</span>`
            : '<span class="badge text-bg-danger"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Falló</span>'}</td>
          <td class="small text-body-secondary"><div class="adm-run-msg" title="${escapeHtml(r.message || '')}">${escapeHtml(r.message || '')}</div></td>
        </tr>`).join('')}</tbody></table></div>`
    : '<p class="small text-body-secondary mb-0">Todavía no hay corridas registradas.</p>';

  document.getElementById('adm-guarani').innerHTML = `
    <p class="mb-2">Última actualización: <strong>${g.lastFetchedAt ? escapeHtml(formatDateTime(g.lastFetchedAt)) : 'nunca'}</strong>
      · ${fmt(g.upcoming)} mesas de hoy en adelante.</p>${runs}`;
}

// --- Usuarios ---

const usersState = { q: '', sort: 'created', page: 1, total: 0, pageSize: 50 };

const DEVICE = { mobile: ['bi-phone', 'Celular'], desktop: ['bi-laptop', 'Computadora'] };

async function loadUsers() {
  const params = new URLSearchParams({ q: usersState.q, sort: usersState.sort, page: String(usersState.page) });
  const data = await api.get(`/admin/users?${params}`);
  usersState.total = data.total;
  usersState.pageSize = data.pageSize;
  const tbody = document.getElementById('adm-users');
  tbody.innerHTML = data.users.length ? data.users.map((u) => {
    const [icon, label] = DEVICE[u.device] || [null, null];
    return `<tr>
      <td><div class="d-flex align-items-center gap-2">
        ${u.avatar ? `<img class="adm-avatar" src="${escapeHtml(u.avatar)}" alt="" referrerpolicy="no-referrer" loading="lazy">` : '<span class="adm-avatar d-inline-block"></span>'}
        <div class="lh-sm"><a class="adm-user-link" href="#usuarios/${u.id}">${escapeHtml(u.name || '(sin nombre)')}</a><div class="small text-body-secondary">${escapeHtml(u.email)}</div></div>
      </div></td>
      <td class="text-nowrap" title="${escapeHtml(formatDateTime(u.createdAt))}">${escapeHtml(formatDate(u.createdAt))}</td>
      <td class="text-nowrap" title="${escapeHtml(formatDateTime(u.lastSeenAt))}">${escapeHtml(relativeTime(u.lastSeenAt))}</td>
      <td class="small">${escapeHtml(u.careers || '—')}</td>
      <td class="text-end">${fmt(u.enrollments)}</td>
      <td class="text-center">${u.isPublic ? '<i class="bi bi-check-lg" aria-label="Sí"></i>' : '<span class="text-body-secondary" aria-label="No">—</span>'}</td>
      <td class="text-center">${icon ? `<i class="bi ${icon}" title="${label}" aria-label="${label}"></i>` : '<span class="text-body-secondary">—</span>'}</td>
    </tr>`;
  }).join('') : '<tr><td colspan="7" class="text-body-secondary">Ningún usuario coincide.</td></tr>';

  const pages = Math.max(1, Math.ceil(data.total / data.pageSize));
  document.getElementById('adm-users-total').textContent = `(${fmt(data.total)})`;
  document.getElementById('adm-users-page').textContent = `Página ${data.page} de ${pages}`;
  document.getElementById('adm-users-prev').disabled = data.page <= 1;
  document.getElementById('adm-users-next').disabled = data.page >= pages;
}

// --- Mejoras y requests ---

export const FEEDBACK_KINDS = {
  idea: { label: 'Idea', icon: 'bi-lightbulb', badge: 'text-bg-primary', githubLabel: 'enhancement' },
  bug: { label: 'Error', icon: 'bi-bug', badge: 'text-bg-danger', githubLabel: 'bug' },
  other: { label: 'Otra cosa', icon: 'bi-chat-dots', badge: 'text-bg-secondary', githubLabel: null },
};
export const FEEDBACK_STATUSES = { new: 'Nuevo', planned: 'Planeado', done: 'Hecho', dismissed: 'Descartado' };

// Link a "New issue" de GitHub con el pedido ya escrito. El repo es público: no lleva
// el nombre ni el email de quien lo mandó, solo el texto y el contexto técnico.
export function githubIssueUrl(item, repo = REPO) {
  const kind = FEEDBACK_KINDS[item.kind] || FEEDBACK_KINDS.other;
  const firstLine = String(item.message || '').trim().split('\n', 1)[0].replace(/\s+/g, ' ');
  const summary = firstLine.length > 70 ? `${firstLine.slice(0, 69).trimEnd()}…` : firstLine;
  const context = [
    `Tipo: ${kind.label}`,
    item.appVersion ? `Versión: ${item.appVersion}` : null,
    item.device ? `Dispositivo: ${item.device === 'mobile' ? 'celular' : 'computadora'}` : null,
    item.careerCode ? `Carrera: ${item.careerCode}` : null,
  ].filter(Boolean).join(' · ');
  const quoted = String(item.message || '').trim().split('\n').map((l) => `> ${l}`).join('\n');
  const body = `Pedido de un usuario desde la app (#${item.id} en el panel de admin):\n\n${quoted}\n\n${context}\n`;
  const params = new URLSearchParams({ title: `[${kind.label}] ${summary}`, body });
  if (kind.githubLabel) params.set('labels', kind.githubLabel);
  return `https://github.com/${repo}/issues/new?${params}`;
}

const feedbackState = { status: 'new', page: 1 };

function feedbackItemHtml(f) {
  const kind = FEEDBACK_KINDS[f.kind] || FEEDBACK_KINDS.other;
  const meta = [
    f.device ? (f.device === 'mobile' ? 'Celular' : 'Computadora') : null,
    f.appVersion ? `v${f.appVersion}` : null,
    f.careerCode,
  ].filter(Boolean).map(escapeHtml).join(' · ');
  const statusOptions = Object.entries(FEEDBACK_STATUSES)
    .map(([value, label]) => `<option value="${value}"${value === f.status ? ' selected' : ''}>${label}</option>`).join('');
  const github = f.githubIssueUrl
    ? `<a class="btn btn-sm btn-outline-secondary" href="${escapeHtml(f.githubIssueUrl)}" target="_blank" rel="noopener"><i class="bi bi-github me-1" aria-hidden="true"></i>${escapeHtml(f.githubIssueUrl.replace(/^https:\/\/github\.com\//, ''))}</a>
       <button type="button" class="btn btn-sm btn-link text-body-secondary" data-fb-unlink="${f.id}">Quitar link</button>`
    : `<a class="btn btn-sm btn-outline-secondary" href="${escapeHtml(githubIssueUrl(f))}" target="_blank" rel="noopener"><i class="bi bi-github me-1" aria-hidden="true"></i>Crear issue</a>
       <form class="d-flex gap-1" data-fb-link="${f.id}">
         <input type="url" class="form-control form-control-sm adm-fb-url" placeholder="https://github.com/${escapeHtml(REPO)}/issues/…" aria-label="Link del issue" required>
         <button type="submit" class="btn btn-sm btn-outline-primary">Guardar</button>
       </form>`;
  return `<article class="border rounded p-2 mb-2" data-fb-id="${f.id}">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
      ${f.userAvatar ? `<img class="adm-avatar" src="${escapeHtml(f.userAvatar)}" alt="" referrerpolicy="no-referrer" loading="lazy">` : ''}
      <div class="lh-sm me-auto"><div>${escapeHtml(f.userName || '(sin nombre)')}</div><div class="small text-body-secondary">${escapeHtml(f.userEmail)}</div></div>
      <span class="badge ${kind.badge}"><i class="bi ${kind.icon} me-1" aria-hidden="true"></i>${kind.label}</span>
      <span class="small text-body-secondary text-nowrap" title="${escapeHtml(formatDateTime(f.createdAt))}">${escapeHtml(relativeTime(f.createdAt))}</span>
    </div>
    <div class="adm-fb-message mb-2">${escapeHtml(f.message)}</div>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <select class="form-select form-select-sm w-auto" data-fb-status="${f.id}" aria-label="Estado">${statusOptions}</select>
      ${github}
      ${meta ? `<span class="small text-body-secondary ms-auto">${meta}</span>` : ''}
    </div>
  </article>`;
}

async function loadFeedback() {
  const params = new URLSearchParams({ status: feedbackState.status, page: String(feedbackState.page) });
  const data = await api.get(`/admin/feedback?${params}`);
  const box = document.getElementById('adm-feedback');
  box.innerHTML = data.items.length
    ? data.items.map(feedbackItemHtml).join('')
    : '<p class="small text-body-secondary mb-0">No hay pedidos con este estado.</p>';
  const pages = Math.max(1, Math.ceil(data.total / data.pageSize));
  document.getElementById('adm-feedback-total').textContent = data.counts.new ? `(${fmt(data.counts.new)} nuevos)` : '';
  setPedidosBadge(data.counts.new);
  document.getElementById('adm-feedback-page').textContent = `Página ${data.page} de ${pages}`;
  document.getElementById('adm-feedback-prev').disabled = data.page <= 1;
  document.getElementById('adm-feedback-next').disabled = data.page >= pages;
}

function feedbackNote(target, message, variant = 'danger') {
  const note = document.createElement('div');
  note.className = `alert alert-${variant} py-1 px-2 small mt-2 mb-0`;
  note.textContent = message;
  target.closest('article')?.append(note);
}

function initFeedbackSection() {
  const box = document.getElementById('adm-feedback');
  const reload = () => loadFeedback().catch((err) => console.error(err));

  document.getElementById('adm-feedback-status').addEventListener('change', (ev) => {
    feedbackState.status = ev.target.value;
    feedbackState.page = 1;
    reload();
  });
  document.getElementById('adm-feedback-prev').addEventListener('click', () => { feedbackState.page--; reload(); });
  document.getElementById('adm-feedback-next').addEventListener('click', () => { feedbackState.page++; reload(); });

  box.addEventListener('change', async (ev) => {
    const select = ev.target.closest('[data-fb-status]');
    if (!select) return;
    select.disabled = true;
    try {
      await api.patch(`/admin/feedback/${select.dataset.fbStatus}`, { status: select.value });
      await loadFeedback();
    } catch (err) {
      console.error(err);
      select.disabled = false;
      feedbackNote(select, 'No se pudo cambiar el estado.');
    }
  });

  box.addEventListener('submit', async (ev) => {
    const form = ev.target.closest('[data-fb-link]');
    if (!form) return;
    ev.preventDefault();
    const button = form.querySelector('button');
    button.disabled = true;
    try {
      await api.patch(`/admin/feedback/${form.dataset.fbLink}`, { githubIssueUrl: form.querySelector('input').value.trim() });
      await loadFeedback();
    } catch (err) {
      button.disabled = false;
      feedbackNote(form, err instanceof ApiError && err.status === 422
        ? 'Tiene que ser el link de un issue o PR de github.com.'
        : 'No se pudo guardar el link.');
    }
  });

  box.addEventListener('click', async (ev) => {
    const unlink = ev.target.closest('[data-fb-unlink]');
    if (!unlink) return;
    unlink.disabled = true;
    try {
      await api.patch(`/admin/feedback/${unlink.dataset.fbUnlink}`, { githubIssueUrl: null });
      await loadFeedback();
    } catch (err) {
      unlink.disabled = false;
      feedbackNote(unlink, 'No se pudo quitar el link.');
    }
  });
}

// --- Arranque ---

function show(id) {
  ['adm-loading', 'adm-denied', 'adm-content'].forEach((x) => document.getElementById(x).classList.toggle('d-none', x !== id));
}

function toastLike(message, variant = 'secondary') {
  const box = document.getElementById('adm-guarani');
  const note = document.createElement('div');
  note.className = `alert alert-${variant} py-2 small mt-2 mb-0`;
  note.textContent = message;
  box.prepend(note);
}

async function loadOverview() {
  try {
    renderOverview(await api.get('/admin/overview'));
    show('adm-content');
    return true;
  } catch (err) {
    if (err instanceof ApiError && (err.status === 404 || err.status === 401)) {
      show('adm-denied');
    } else {
      console.error(err);
      show('adm-denied');
      document.querySelector('#adm-denied h2').textContent = 'No se pudo cargar el panel';
      document.querySelector('#adm-denied p').textContent = 'Probá de nuevo en un rato.';
    }
    return false;
  }
}

async function main() {
  if (!(await loadOverview())) return;
  const userDetail = initUserDetail({ escapeHtml, formatDate, formatDateTime, relativeTime, columns, FEEDBACK_KINDS, FEEDBACK_STATUSES });
  initAdminNav({
    onRoute: (section, sub) => userDetail.show(section === 'usuarios' ? userIdFromSub(sub) : null),
  });
  await loadUsers().catch((err) => console.error(err));
  initFeedbackSection();
  initWrappedProfiles();
  await loadFeedback().catch((err) => console.error(err));
  const mail = initMailSection({ escapeHtml, formatDateTime, parseDbDate });
  await mail.reload().catch((err) => console.error(err));

  let searchTimer = null;
  document.getElementById('adm-users-q').addEventListener('input', (ev) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
      usersState.q = ev.target.value.trim();
      usersState.page = 1;
      loadUsers().catch((err) => console.error(err));
    }, 300);
  });
  document.getElementById('adm-users-sort').addEventListener('change', (ev) => {
    usersState.sort = ev.target.value;
    usersState.page = 1;
    loadUsers().catch((err) => console.error(err));
  });
  // Toda la fila abre la ficha (el nombre ya es un link, para el teclado y abrir en otra pestaña).
  document.getElementById('adm-users').addEventListener('click', (ev) => {
    if (ev.target.closest('a')) return;
    const link = ev.target.closest('tr')?.querySelector('.adm-user-link');
    if (link) location.hash = link.getAttribute('href');
  });
  document.getElementById('adm-users-prev').addEventListener('click', () => { usersState.page--; loadUsers().catch((err) => console.error(err)); });
  document.getElementById('adm-users-next').addEventListener('click', () => { usersState.page++; loadUsers().catch((err) => console.error(err)); });

  const refresh = document.getElementById('adm-refresh');
  refresh.addEventListener('click', async () => {
    refresh.disabled = true;
    await loadOverview();
    await loadUsers().catch((err) => console.error(err));
    await loadFeedback().catch((err) => console.error(err));
    await mail.reload().catch((err) => console.error(err));
    await userDetail.reload();
    refresh.disabled = false;
  });

  const fetchBtn = document.getElementById('adm-guarani-fetch');
  fetchBtn.addEventListener('click', async () => {
    fetchBtn.disabled = true;
    const original = fetchBtn.innerHTML;
    fetchBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Trayendo…';
    try {
      const res = await api.post('/admin/guarani-fetch');
      renderGuarani(res.guarani);
      toastLike(res.ok ? res.message : `Falló: ${res.message}`, res.ok ? 'success' : 'danger');
    } catch (err) {
      if (err instanceof ApiError && err.status === 429) {
        const min = Math.ceil((err.body?.retryAfter || 60) / 60);
        toastLike(`Hubo una corrida hace poco. Probá de nuevo en ${min} min.`, 'warning');
      } else if (err instanceof ApiError && err.status === 409) {
        toastLike('Ya hay una corrida en curso.', 'warning');
      } else {
        toastLike('No se pudo traer las mesas.', 'danger');
      }
    } finally {
      fetchBtn.disabled = false;
      fetchBtn.innerHTML = original;
    }
  });
}

if (typeof document !== 'undefined' && document.getElementById('admin')) main();
