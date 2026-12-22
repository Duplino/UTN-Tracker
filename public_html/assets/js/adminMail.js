// Sección "Mails y push" del panel de admin (admin.html): prueba a una persona y envío
// a todos, por mail o por push, ahora o programado. Cada envío es de una categoría de
// Configuración > Notificaciones y le llega solo a quien la tiene prendida en ese canal.
// El envío a todos lo manda el servicio `mailer` del servidor (bin/mail-worker.php);
// acá solo se arma y se sigue el progreso.

import { api, ApiError } from './apiClient.js';

const STATUS = {
  scheduled: ['Programado', 'secondary'],
  sending: ['Enviando', 'primary'],
  sent: ['Enviado', 'success'],
  cancelled: ['Cancelado', 'secondary'],
  failed: ['Falló', 'danger'],
};

const ERRORS = {
  invalid_subject: 'Falta el asunto (máximo 200 caracteres).',
  invalid_body: 'Falta el mensaje (máximo 10.000 caracteres).',
  invalid_cta: 'El botón necesita texto y un link que empiece con https://.',
  invalid_to: 'La dirección de la prueba no es válida.',
  invalid_scheduled_at: 'La fecha programada no es válida (hasta un año para adelante).',
  unsubscribed: 'Esa persona se dio de baja de los mails.',
  not_cancellable: 'Ese envío ya terminó.',
  invalid_audience: 'Los filtros de a quién le llega no son válidos.',
  invalid_preview_user: 'No encontré al usuario de «Ver como».',
  suppressed: 'Esa dirección rebotó o marcó un mail como spam: no se le manda más.',
  invalid_channel: 'El canal tiene que ser mail o push.',
  invalid_category: 'Elegí una categoría.',
  invalid_push_title: 'Falta el título del push (máximo 80 caracteres).',
  invalid_push_body: 'Falta el texto del push (máximo 250 caracteres).',
  invalid_push_url: 'El link del push tiene que ser de la app: un camino como /#agenda o https://app.utntracker.com.ar/…',
  push_unknown_user: 'La prueba de push va a una cuenta: poné el mail de un usuario de la app.',
  push_no_devices: 'Esa cuenta no tiene push activado en ningún dispositivo (Configuración > Notificaciones).',
};

// Categorías que se mandan a mano (Concepts::MANUAL). Las manda el servidor en
// GET /admin/mail; esto es por si todavía no cargó.
export const CATEGORIES = { academic_dates: 'Fechas de la facultad', suggestions: 'Sugerencias', news: 'Novedades y eventos' };

// Textos del formulario según el canal.
export const CHANNEL_TEXT = {
  mail: { subject: 'Asunto', body: 'Mensaje', ctaUrl: 'Link del botón', subjectMax: 200, bodyMax: 10000, urlPlaceholder: 'https://app.utntracker.com.ar/…', noun: 'mail' },
  push: { subject: 'Título', body: 'Texto', ctaUrl: 'Al tocarla abre (opcional)', subjectMax: 80, bodyMax: 250, urlPlaceholder: '/#agenda', noun: 'push' },
};

// Filtros de a quién le llega un envío a todos (EmailRepository::AUDIENCE_FILTERS).
export const AUDIENCE_FILTERS = {
  subjects: {
    label: 'Materias cargadas',
    options: { any: 'Con o sin materias', none: 'Sin ninguna materia', some: 'Con al menos una materia' },
  },
  activity: {
    label: 'Última vez que entró',
    options: { any: 'Cuando sea', active_30: 'En los últimos 30 días', inactive_30: 'Hace más de 30 días', inactive_90: 'Hace más de 90 días' },
  },
};

// "Todos" o los filtros puestos, en palabras (para la lista y la confirmación).
export function audienceLabel(audience) {
  const parts = Object.entries(AUDIENCE_FILTERS)
    .map(([key, f]) => (audience && audience[key] && audience[key] !== 'any' ? f.options[audience[key]] : null))
    .filter(Boolean);
  return parts.length ? parts.join(' · ').toLowerCase().replace(/^./, (c) => c.toUpperCase()) : 'Todos';
}

const WRAPPED_URL = 'https://app.utntracker.com.ar/wrapped';
// Abre Configuración > Carrera, donde está «Importar del SIU».
const SIU_IMPORT_URL = 'https://app.utntracker.com.ar/index.html#configuracion/carrera';

// Borradores que se cargan desde «Plantillas» y se editan antes de mandar.
// audience: filtros que se ponen solos con la plantilla; channel y category también.
export const TEMPLATES = {
  wrapped: {
    label: 'Wrapped del año',
    build: (year = new Date().getFullYear()) => ({
      subject: `Tu ${year} en la facu, en UTN Tracker`,
      body: `Hola {nombre},\n\nYa está tu Wrapped ${year}: un resumen de tu año en la facu, listo para compartir.\n\n¡Gracias por usar UTN Tracker!`,
      ctaLabel: `Ver mi Wrapped ${year}`,
      ctaUrl: WRAPPED_URL,
      channel: 'mail',
      category: 'news',
      audience: { subjects: 'some', activity: 'any' },
    }),
  },
  siu: {
    label: 'Cargá tus materias desde el SIU',
    build: () => ({
      subject: '{nombre|Hola}, cargá tus materias en un minuto',
      body: 'Hola {nombre},\n\nVimos que todavía no cargaste materias en UTN Tracker. No hace falta hacerlo una por una: podés importar tu historia académica del SIU Guaraní y se cargan solas tus materias, notas y recursadas.\n\n- Entrá a Historia académica en el SIU: https://guarani.frba.utn.edu.ar/autogestion/grado/historia_academica\n- En **Filtros**, marcá **Todos** y descargá el PDF.\n- En UTN Tracker, tocá **Importar del SIU** y subí el PDF. Se lee en tu navegador y no se sube a ningún lado.\n\nDespués vas a ver qué materias tenés habilitadas, tus correlativas y cuánto te falta para recibirte.',
      ctaLabel: 'Cargar mis materias',
      ctaUrl: SIU_IMPORT_URL,
      channel: 'mail',
      category: 'suggestions',
      audience: { subjects: 'none', activity: 'any' },
    }),
  },
  maintenance: {
    label: 'Aviso de mantenimiento',
    build: () => ({
      subject: 'UTN Tracker va a estar en mantenimiento',
      body: 'Hola {nombre},\n\nTe avisamos que UTN Tracker va a estar en mantenimiento el **[día] de [hora] a [hora]**. Durante ese rato la app puede no cargar o no guardar cambios.\n\nTus datos no se tocan: cuando termine, todo va a estar como lo dejaste.\n\n¡Gracias por la paciencia!',
      ctaLabel: '',
      ctaUrl: '',
      channel: 'mail',
      category: 'news',
      audience: { subjects: 'any', activity: 'any' },
    }),
  },
  pushGrades: {
    label: 'Push: cargá tus notas',
    build: () => ({
      subject: '¿Cómo te fue este cuatrimestre?',
      body: 'Cargá tus notas en UTN Tracker y mirá qué materias te quedaron habilitadas.',
      ctaLabel: '',
      ctaUrl: '/',
      channel: 'push',
      category: 'suggestions',
      audience: { subjects: 'some', activity: 'any' },
    }),
  },
};

// Lo mismo que antes como función suelta (lo usan los tests).
export function wrappedTemplate(year = new Date().getFullYear()) {
  return TEMPLATES.wrapped.build(year);
}

// Fragmentos que insertan los botones de arriba del mensaje.
export const SNIPPETS = {
  list: '- Primer punto\n- Segundo punto',
  separator: '---',
  image: '![Descripción de la imagen](https://)',
};

// Inserta un fragmento en un textarea donde está el cursor, como bloque propio (en su
// línea) o en el medio del texto (variables). Devuelve el texto nuevo y dónde queda
// el cursor.
export function insertAt(text, start, end, snippet, { block = false } = {}) {
  const before = text.slice(0, start);
  const after = text.slice(end);
  let insert = snippet;
  if (block) {
    if (before !== '' && !before.endsWith('\n')) insert = `\n${insert}`;
    if (after !== '' && !after.startsWith('\n')) insert = `${insert}\n`;
  }
  return { text: before + insert + after, cursor: (before + insert).length };
}

// Qué pasó con cada mail según SES (email_deliveries.outcome).
const OUTCOMES = {
  delivered: ['Entregado', 'success'],
  bounced: ['Rebotó', 'danger'],
  complained: ['Spam', 'danger'],
  rejected: ['Rechazado', 'danger'],
  delayed: ['Demorado', 'warning'],
};

export function outcomeBadge(delivery) {
  if (delivery.status === 'failed') return '<span class="badge text-bg-danger">No salió</span>';
  const [label, variant] = OUTCOMES[delivery.outcome] || ['Enviado', 'secondary'];
  return `<span class="badge text-bg-${variant}">${label}</span>`;
}

// Resumen de los últimos 30 días: "12 enviados · 11 entregados (92%) · 1 rebotó".
export function statsLine(stats, eventsEnabled) {
  if (!stats || !stats.sent && !stats.failed) return 'Todavía no se mandó ningún mail en los últimos 30 días.';
  const pct = (n) => (stats.sent ? ` (${Math.round((n * 100) / stats.sent)}%)` : '');
  const parts = [`${stats.sent} ${stats.sent === 1 ? 'enviado' : 'enviados'}`];
  if (eventsEnabled) {
    parts.push(`${stats.delivered} ${stats.delivered === 1 ? 'entregado' : 'entregados'}${pct(stats.delivered)}`);
    if (stats.bounced) parts.push(`${stats.bounced} ${stats.bounced === 1 ? 'rebotó' : 'rebotaron'}${pct(stats.bounced)}`);
    if (stats.complained) parts.push(`${stats.complained} como spam${pct(stats.complained)}`);
    if (stats.rejected) parts.push(`${stats.rejected} ${stats.rejected === 1 ? 'rechazado' : 'rechazados'}`);
    if (stats.delayed) parts.push(`${stats.delayed} ${stats.delayed === 1 ? 'demorado' : 'demorados'}`);
    if (stats.pending) parts.push(`${stats.pending} sin aviso todavía`);
  }
  if (stats.failed) parts.push(`${stats.failed} no ${stats.failed === 1 ? 'salió' : 'salieron'}`);
  return `Últimos 30 días: ${parts.join(' · ')}.`;
}

export function statusBadge(status) {
  const [label, variant] = STATUS[status] || [status, 'secondary'];
  return `<span class="badge text-bg-${variant}">${label}</span>`;
}

// Valor de un <input type="datetime-local"> (hora local del navegador) -> ISO en UTC.
// Vacío = ahora (null).
export function localInputToIso(value) {
  if (!value) return null;
  const d = new Date(value);
  return Number.isNaN(d.getTime()) ? undefined : d.toISOString();
}

export function errorMessage(err, fallback) {
  if (err instanceof ApiError) {
    const code = err.body?.error;
    if (code === 'send_failed') return `No salió: ${err.body?.detail || 'sin detalle'}`;
    if (code === 'unknown_variable') return `No existe la variable ${err.body?.detail || ''}. Las que hay están en «Variables».`;
    if (ERRORS[code]) return ERRORS[code];
  }
  return fallback;
}

export function initMailSection({ escapeHtml, formatDateTime, parseDbDate }) {
  const form = document.getElementById('adm-mail-form');
  if (!form) return { reload: async () => {} };
  const field = (name) => form.elements.namedItem(name);
  const body = field('body');
  const note = document.getElementById('adm-mail-note');
  const list = document.getElementById('adm-mail-campaigns');
  const preview = document.getElementById('adm-mail-preview');
  const previewSubject = document.getElementById('adm-mail-preview-subject');
  const audienceCountEl = document.getElementById('adm-mail-audience-count');
  const viewAs = field('viewAs');
  const viewAsOptions = document.getElementById('adm-mail-view-as-options');
  let campaigns = [];
  let audienceCount = 0;
  let pollTimer = null;
  let usersByEmail = new Map();
  let variablesLoaded = false;

  const audience = () => ({ subjects: field('audienceSubjects').value, activity: field('audienceActivity').value });
  const channel = () => (form.querySelector('input[name="channel"]:checked')?.value === 'push' ? 'push' : 'mail');
  const category = () => field('category').value || 'news';
  const pushPreview = document.getElementById('adm-push-preview');
  let pushEnabled = true;
  let categories = CATEGORIES;

  // "Ver como": el id del usuario elegido (o nada, y la vista previa usa al admin).
  const previewUserId = () => usersByEmail.get(viewAs.value.trim())?.id ?? null;

  const content = () => ({
    channel: channel(),
    category: category(),
    subject: field('subject').value,
    body: body.value,
    ctaLabel: field('ctaLabel').value,
    ctaUrl: field('ctaUrl').value,
    previewUserId: previewUserId(),
  });

  const hidePreview = () => {
    preview.classList.add('d-none');
    previewSubject.classList.add('d-none');
    pushPreview.classList.add('d-none');
  };

  const renderCategories = () => {
    const select = field('category');
    const current = select.value || 'news';
    select.innerHTML = Object.entries(categories)
      .map(([key, label]) => `<option value="${escapeHtml(key)}">${escapeHtml(label)}</option>`).join('');
    select.value = categories[current] ? current : 'news';
  };

  // Mail o push: cambian los textos, los límites y qué campos se ven.
  const applyChannel = () => {
    const ch = channel();
    const t = CHANNEL_TEXT[ch];
    form.querySelectorAll('[data-mail-label]').forEach((el) => { el.textContent = t[el.dataset.mailLabel]; });
    form.querySelectorAll('[data-mail-only]').forEach((el) => el.classList.toggle('d-none', ch === 'push'));
    form.querySelectorAll('[data-push-only]').forEach((el) => el.classList.toggle('d-none', ch !== 'push'));
    field('subject').maxLength = t.subjectMax;
    body.maxLength = t.bodyMax;
    body.rows = ch === 'push' ? 3 : 9;
    field('ctaUrl').placeholder = t.urlPlaceholder;
    field('ctaUrl').type = ch === 'push' ? 'text' : 'url';
    document.getElementById('adm-mail-test').innerHTML = `<i class="bi bi-send me-1" aria-hidden="true"></i>Mandar ${ch === 'push' ? 'push' : 'mail'} de prueba`;
    if (ch === 'push' && !pushEnabled) say('Push está apagado en el servidor: faltan las claves VAPID en el .env (ver .env.example).', 'warning');
    hidePreview();
    refreshAudience();
  };

  const fill = (data) => {
    const ch = data.channel === 'push' ? 'push' : 'mail';
    form.querySelector(`input[name="channel"][value="${ch}"]`).checked = true;
    field('category').value = categories[data.category] ? data.category : 'news';
    applyChannel();
    for (const key of ['subject', 'body', 'ctaLabel', 'ctaUrl']) field(key).value = data[key] || '';
    const a = data.audience || {};
    field('audienceSubjects').value = a.subjects || 'any';
    field('audienceActivity').value = a.activity || 'any';
    hidePreview();
    refreshAudience();
  };

  const say = (message, variant = 'success') => {
    note.className = `alert alert-${variant} py-2 small mb-3`;
    note.textContent = message;
  };

  const people = (n) => `${n} ${n === 1 ? 'persona' : 'personas'}`;

  let audienceTimer = null;
  const refreshAudience = () => {
    clearTimeout(audienceTimer);
    audienceTimer = setTimeout(async () => {
      const a = audience();
      try {
        const res = await api.get(`/admin/mail/audience?channel=${channel()}&category=${encodeURIComponent(category())}&subjects=${encodeURIComponent(a.subjects)}&activity=${encodeURIComponent(a.activity)}`);
        audienceCount = res.count;
        audienceCountEl.textContent = `Le llega a ${people(res.count)}.`;
      } catch (err) {
        console.error(err);
        audienceCountEl.textContent = '';
      }
    }, 150);
  };

  const row = (c) => {
    const when = c.status === 'scheduled' ? c.scheduledAt : (c.finishedAt || c.startedAt || c.scheduledAt);
    const tag = `<span class="badge text-bg-light border me-1"><i class="bi ${c.channel === 'push' ? 'bi-bell' : 'bi-envelope'} me-1" aria-hidden="true"></i>${escapeHtml(categories[c.category] || CATEGORIES[c.category] || c.category || '')}</span>`;
    const who = c.kind === 'test'
      ? `Prueba a ${escapeHtml(c.testEmail || '—')}`
      : `${escapeHtml(audienceLabel(c.audience))}${c.recipientsTotal ? ` · ${c.sentCount}/${c.recipientsTotal}` : ''}${c.failedCount ? ` · ${c.failedCount} fallidos` : ''}`;
    const outcomes = [
      c.deliveredCount ? `${c.deliveredCount} entregados` : '',
      c.bouncedCount ? `<span class="text-danger">${c.bouncedCount} rebotaron</span>` : '',
      c.complainedCount ? `<span class="text-danger">${c.complainedCount} spam</span>` : '',
      c.rejectedCount ? `<span class="text-danger">${c.rejectedCount} rechazados</span>` : '',
    ].filter(Boolean).join(' · ');
    const actions = [
      c.status !== 'scheduled' ? `<button type="button" class="btn btn-sm btn-outline-secondary" data-mail-detail="${c.id}">Detalle</button>` : '',
      `<button type="button" class="btn btn-sm btn-outline-secondary" data-mail-reuse="${c.id}">Reusar</button>`,
      c.kind === 'broadcast' && (c.status === 'scheduled' || c.status === 'sending')
        ? `<button type="button" class="btn btn-sm btn-outline-danger" data-mail-cancel="${c.id}">Cancelar</button>` : '',
    ].join(' ');
    return `<tr>
      <td class="text-nowrap">${escapeHtml(formatDateTime(when))}</td>
      <td>${tag}${escapeHtml(c.subject)}</td>
      <td class="small">${who}${outcomes ? `<div class="text-body-secondary">${outcomes}</div>` : ''}</td>
      <td>${statusBadge(c.status)}</td>
      <td class="text-end text-nowrap">${actions}</td>
    </tr>`;
  };

  const renderVariables = (variables) => {
    if (variablesLoaded || !Array.isArray(variables)) return;
    variablesLoaded = true;
    document.getElementById('adm-mail-variables').innerHTML = '<option value="">Insertar variable…</option>'
      + variables.map((v) => `<option value="${escapeHtml(v.name)}">{${escapeHtml(v.name)}}: ${escapeHtml(v.label)}</option>`).join('');
  };

  const render = (data) => {
    campaigns = data.campaigns;
    pushEnabled = data.pushEnabled !== false;
    if (Array.isArray(data.categories) && data.categories.length) {
      const next = Object.fromEntries(data.categories.map((c) => [c.key, c.label]));
      if (JSON.stringify(next) !== JSON.stringify(categories)) { categories = next; renderCategories(); }
    }
    const status = document.getElementById('adm-mail-status');
    const off = [];
    if (data.unsubscribed) off.push(`${data.unsubscribed} se dieron de baja`);
    if (data.suppressed) off.push(`${data.suppressed} ${data.suppressed === 1 ? 'dirección bloqueada' : 'direcciones bloqueadas'} por rebote o spam`);
    status.innerHTML = (data.enabled
      ? `Salen desde <strong>${escapeHtml(data.from)}</strong>. Hay <strong>${people(data.audience)}</strong> suscriptas a novedades por mail${off.length ? ` (${off.join(', ')})` : ''}.`
      : `<span class="text-warning-emphasis">Los mails están apagados en el servidor (MAIL_ENABLED): se anotan en el log pero no sale ninguno.</span>`)
      + `<br>${escapeHtml(statsLine(data.stats, data.eventsEnabled))}`
      + (data.eventsEnabled ? '' : ' <span class="text-body-secondary">Sin los avisos de SES (MAIL_SNS_TOPIC_ARN) no se sabe si llegaron o rebotaron.</span>');
    if (!field('to').value && data.adminEmail) field('to').value = data.adminEmail;
    renderVariables(data.variables);
    list.innerHTML = campaigns.length
      ? campaigns.map(row).join('')
      : '<tr><td colspan="5" class="small text-body-secondary">Todavía no se mandó nada.</td></tr>';

    // Mientras haya un envío en curso (o por salir), se actualiza solo.
    const now = Date.now();
    const active = campaigns.some((c) => c.status === 'sending'
      || (c.status === 'scheduled' && (parseDbDate(c.scheduledAt)?.getTime() ?? 0) <= now + 60000));
    clearTimeout(pollTimer);
    if (active) pollTimer = setTimeout(() => reload(), 5000);
  };

  const reload = async () => {
    render(await api.get('/admin/mail'));
    refreshAudience();
  };

  const busy = async (button, task) => {
    button.disabled = true;
    try {
      await task();
    } finally {
      button.disabled = false;
    }
  };

  // Canal y categoría.
  renderCategories();
  form.querySelectorAll('input[name="channel"]').forEach((r) => r.addEventListener('change', applyChannel));
  field('category').addEventListener('change', refreshAudience);
  applyChannel();

  // Plantillas.
  const templates = document.getElementById('adm-mail-templates');
  templates.innerHTML = '<option value="">Plantillas…</option>'
    + Object.entries(TEMPLATES).map(([key, t]) => `<option value="${key}">${escapeHtml(t.label)}</option>`).join('');
  templates.addEventListener('change', () => {
    const key = templates.value;
    templates.value = '';
    if (!TEMPLATES[key]) return;
    const hasText = body.value.trim() !== '' || field('subject').value.trim() !== '';
    if (hasText && !window.confirm('¿Reemplazar lo que escribiste por la plantilla?')) return;
    fill(TEMPLATES[key].build());
  });

  // Arriba del mensaje: variables y bloques, donde está el cursor.
  let cursor = { start: 0, end: 0 };
  const remember = () => { cursor = { start: body.selectionStart, end: body.selectionEnd }; };
  ['keyup', 'click', 'select', 'blur'].forEach((type) => body.addEventListener(type, remember));
  const insert = (snippet, opts) => {
    const r = insertAt(body.value, cursor.start, cursor.end, snippet, opts);
    body.value = r.text;
    body.focus();
    body.setSelectionRange(r.cursor, r.cursor);
    remember();
  };
  const variablesSelect = document.getElementById('adm-mail-variables');
  variablesSelect.addEventListener('change', () => {
    const name = variablesSelect.value;
    variablesSelect.value = '';
    if (name) insert(`{${name}}`);
  });
  document.querySelectorAll('[data-mail-snippet]').forEach((button) => {
    button.addEventListener('click', () => insert(SNIPPETS[button.dataset.mailSnippet], { block: true }));
  });

  // Filtros.
  for (const [key, name] of [['subjects', 'audienceSubjects'], ['activity', 'audienceActivity']]) {
    const select = field(name);
    select.innerHTML = Object.entries(AUDIENCE_FILTERS[key].options)
      .map(([value, label]) => `<option value="${value}">${escapeHtml(label)}</option>`).join('');
    select.addEventListener('change', refreshAudience);
  }

  // "Ver como": busca usuarios mientras se escribe.
  let searchTimer = null;
  viewAs.addEventListener('input', () => {
    clearTimeout(searchTimer);
    const q = viewAs.value.trim();
    if (q.length < 2 || usersByEmail.has(q)) return;
    searchTimer = setTimeout(async () => {
      try {
        const res = await api.get(`/admin/mail/users?q=${encodeURIComponent(q)}`);
        usersByEmail = new Map(res.users.map((u) => [u.email, u]));
        viewAsOptions.innerHTML = res.users
          .map((u) => `<option value="${escapeHtml(u.email)}">${escapeHtml(u.name || '')}</option>`).join('');
      } catch (err) {
        console.error(err);
      }
    }, 250);
  });

  document.getElementById('adm-mail-preview-btn').addEventListener('click', (ev) => busy(ev.currentTarget, async () => {
    if (viewAs.value.trim() && previewUserId() === null) {
      say('Elegí un usuario de la lista en «Ver como», o dejalo vacío para verlo con tus datos.', 'warning');
      return;
    }
    try {
      const res = await api.post('/admin/mail/preview', content());
      if (res.push) {
        hidePreview();
        pushPreview.innerHTML = `<div class="adm-push-card">
            <img src="/assets/icons/icon-192.png" alt="">
            <div class="min-w-0"><div class="small text-body-secondary">UTN Tracker · ${escapeHtml(categories[category()] || '')}</div>
              <div class="adm-push-title">${escapeHtml(res.push.title)}</div>
              <div class="adm-push-body">${escapeHtml(res.push.body)}</div>
              <div class="small text-body-secondary mt-1">Al tocarla abre <code>${escapeHtml(res.push.url)}</code>${res.previewUser ? ` · con los datos de ${escapeHtml(res.previewUser.name || res.previewUser.email)}` : ''}</div></div>
          </div>`;
        pushPreview.classList.remove('d-none');
        return;
      }
      preview.srcdoc = res.html;
      previewSubject.innerHTML = `<strong>Asunto:</strong> ${escapeHtml(res.subject)}`
        + (res.previewUser ? ` <span class="text-body-secondary">· con los datos de ${escapeHtml(res.previewUser.name || res.previewUser.email)}</span>` : '');
      preview.classList.remove('d-none');
      previewSubject.classList.remove('d-none');
    } catch (err) {
      say(errorMessage(err, 'No se pudo armar la vista previa.'), 'danger');
    }
  }));

  document.getElementById('adm-mail-test').addEventListener('click', (ev) => busy(ev.currentTarget, async () => {
    const to = field('to').value.trim();
    try {
      await api.post('/admin/mail/test', { ...content(), to });
      say(channel() === 'push' ? `Listo, se mandó el push de prueba a los dispositivos de ${to}.` : `Listo, se mandó la prueba a ${to}.`);
    } catch (err) {
      say(errorMessage(err, 'No se pudo mandar la prueba.'), 'danger');
    }
    await reload().catch((e) => console.error(e));
  }));

  form.addEventListener('submit', (ev) => {
    ev.preventDefault();
    const button = ev.submitter || form.querySelector('[type=submit]');
    busy(button, async () => {
      const scheduledAt = localInputToIso(field('scheduledAt').value);
      if (scheduledAt === undefined) {
        say(ERRORS.invalid_scheduled_at, 'danger');
        return;
      }
      const when = scheduledAt ? `el ${formatDateTime(new Date(scheduledAt))}` : 'ahora';
      const filters = audienceLabel(audience());
      const target = filters === 'Todos' ? people(audienceCount) : `${people(audienceCount)} (${filters.toLowerCase()})`;
      const how = channel() === 'push' ? 'el push' : 'el mail';
      if (!window.confirm(`¿Mandar ${how} «${field('subject').value.trim()}» (${categories[category()] || category()}) a ${target} ${when}?`)) return;
      try {
        const { previewUserId: _ignored, ...data } = content();
        await api.post('/admin/mail/broadcast', { ...data, audience: audience(), scheduledAt });
        say(scheduledAt ? `Programado para ${when}.` : 'Arrancó el envío. El progreso se ve en la lista de abajo.');
        field('scheduledAt').value = '';
      } catch (err) {
        say(errorMessage(err, 'No se pudo armar el envío.'), 'danger');
      }
      await reload().catch((e) => console.error(e));
    });
  });

  const detail = document.getElementById('adm-mail-detail');
  const showDetail = async (id) => {
    const c = campaigns.find((x) => String(x.id) === String(id));
    detail.classList.remove('d-none');
    detail.innerHTML = '<p class="small text-body-secondary mb-0">Cargando…</p>';
    try {
      const res = await api.get(`/admin/mail/${id}`);
      const rows = res.deliveries.map((d) => `<tr>
          <td>${escapeHtml(d.email)}${d.name ? `<div class="small text-body-secondary">${escapeHtml(d.name)}</div>` : ''}</td>
          <td>${outcomeBadge(d)}</td>
          <td class="small text-body-secondary">${escapeHtml(d.status === 'failed' ? (d.error || '') : (d.outcomeDetail || ''))}</td>
          <td class="small text-nowrap">${escapeHtml(formatDateTime(d.outcomeAt || d.sentAt))}</td>
        </tr>`).join('');
      detail.innerHTML = `<div class="d-flex align-items-center gap-2 mb-2">
          <h3 class="h6 mb-0 me-auto">${escapeHtml(c ? c.subject : `Envío #${id}`)}: ${people(res.deliveries.length).replace('persona', 'destinatario')}</h3>
          <button type="button" class="btn-close" aria-label="Cerrar detalle" data-mail-detail-close></button>
        </div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
          <thead><tr><th>Destinatario</th><th>Estado</th><th>Detalle</th><th>Cuándo</th></tr></thead>
          <tbody>${rows || '<tr><td colspan="4" class="small text-body-secondary">Sin destinatarios todavía.</td></tr>'}</tbody>
        </table></div>`;
      detail.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } catch (err) {
      detail.innerHTML = `<p class="small text-danger mb-0">${escapeHtml(errorMessage(err, 'No se pudo cargar el detalle.'))}</p>`;
    }
  };
  detail.addEventListener('click', (ev) => {
    if (ev.target.closest('[data-mail-detail-close]')) detail.classList.add('d-none');
  });

  list.addEventListener('click', async (ev) => {
    const detailBtn = ev.target.closest('[data-mail-detail]');
    if (detailBtn) {
      showDetail(detailBtn.dataset.mailDetail);
      return;
    }
    const reuse = ev.target.closest('[data-mail-reuse]');
    if (reuse) {
      const c = campaigns.find((x) => String(x.id) === reuse.dataset.mailReuse);
      if (c) {
        fill(c);
        form.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
      return;
    }
    const cancel = ev.target.closest('[data-mail-cancel]');
    if (cancel) {
      busy(cancel, async () => {
        try {
          await api.post(`/admin/mail/${cancel.dataset.mailCancel}/cancel`);
          say('Envío cancelado.', 'secondary');
        } catch (err) {
          say(errorMessage(err, 'No se pudo cancelar.'), 'danger');
        }
        await reload().catch((e) => console.error(e));
      });
    }
  });

  return { reload };
}
