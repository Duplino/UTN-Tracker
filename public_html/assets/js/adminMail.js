// Sección "Mails" del panel de admin (admin.html): mail de prueba a una persona y
// envío a todos, ahora o programado. El envío a todos lo manda el servicio `mailer`
// del servidor (bin/mail-worker.php); acá solo se arma y se sigue el progreso.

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
};

// Borrador para el Wrapped del año: se carga con un botón y se edita antes de mandar.
export function wrappedTemplate(year = new Date().getFullYear()) {
  return {
    subject: `Tu ${year} en la facu, en UTN Tracker`,
    body: `Hola {nombre},\n\nYa está tu Wrapped ${year}: un resumen de tu año en la facu, listo para compartir.\n\n¡Gracias por usar UTN Tracker!`,
    ctaLabel: `Ver mi Wrapped ${year}`,
    ctaUrl: 'https://app.utntracker.com.ar/wrapped',
  };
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
    if (code === 'send_failed') return `El servidor de mail lo rechazó: ${err.body?.detail || 'sin detalle'}`;
    if (ERRORS[code]) return ERRORS[code];
  }
  return fallback;
}

export function initMailSection({ escapeHtml, formatDateTime, parseDbDate }) {
  const form = document.getElementById('adm-mail-form');
  if (!form) return { reload: async () => {} };
  const field = (name) => form.elements.namedItem(name);
  const note = document.getElementById('adm-mail-note');
  const list = document.getElementById('adm-mail-campaigns');
  const preview = document.getElementById('adm-mail-preview');
  let campaigns = [];
  let audience = 0;
  let pollTimer = null;

  const content = () => ({
    subject: field('subject').value,
    body: field('body').value,
    ctaLabel: field('ctaLabel').value,
    ctaUrl: field('ctaUrl').value,
  });

  const fill = (data) => {
    for (const key of ['subject', 'body', 'ctaLabel', 'ctaUrl']) field(key).value = data[key] || '';
    preview.classList.add('d-none');
  };

  const say = (message, variant = 'success') => {
    note.className = `alert alert-${variant} py-2 small mb-3`;
    note.textContent = message;
  };

  const row = (c) => {
    const when = c.status === 'scheduled' ? c.scheduledAt : (c.finishedAt || c.startedAt || c.scheduledAt);
    const who = c.kind === 'test'
      ? `Prueba a ${escapeHtml(c.testEmail || '—')}`
      : `Todos${c.recipientsTotal ? ` · ${c.sentCount}/${c.recipientsTotal}` : ''}${c.failedCount ? ` · ${c.failedCount} fallidos` : ''}`;
    const actions = [
      `<button type="button" class="btn btn-sm btn-outline-secondary" data-mail-reuse="${c.id}">Reusar</button>`,
      c.kind === 'broadcast' && (c.status === 'scheduled' || c.status === 'sending')
        ? `<button type="button" class="btn btn-sm btn-outline-danger" data-mail-cancel="${c.id}">Cancelar</button>` : '',
    ].join(' ');
    return `<tr>
      <td class="text-nowrap">${escapeHtml(formatDateTime(when))}</td>
      <td>${escapeHtml(c.subject)}</td>
      <td class="small">${who}</td>
      <td>${statusBadge(c.status)}</td>
      <td class="text-end text-nowrap">${actions}</td>
    </tr>`;
  };

  const render = (data) => {
    campaigns = data.campaigns;
    audience = data.audience;
    const status = document.getElementById('adm-mail-status');
    status.innerHTML = data.enabled
      ? `Salen desde <strong>${escapeHtml(data.from)}</strong>. Un envío a todos le llega a <strong>${audience}</strong> ${audience === 1 ? 'persona' : 'personas'}${data.unsubscribed ? ` (${data.unsubscribed} se dieron de baja)` : ''}.`
      : `<span class="text-warning-emphasis">Los mails están apagados en el servidor (MAIL_ENABLED): se anotan en el log pero no sale ninguno.</span>`;
    if (!field('to').value && data.adminEmail) field('to').value = data.adminEmail;
    list.innerHTML = campaigns.length
      ? campaigns.map(row).join('')
      : '<tr><td colspan="5" class="small text-body-secondary">Todavía no se mandó ningún mail.</td></tr>';

    // Mientras haya un envío en curso (o por salir), se actualiza solo.
    const now = Date.now();
    const active = campaigns.some((c) => c.status === 'sending'
      || (c.status === 'scheduled' && (parseDbDate(c.scheduledAt)?.getTime() ?? 0) <= now + 60000));
    clearTimeout(pollTimer);
    if (active) pollTimer = setTimeout(() => reload(), 5000);
  };

  const reload = async () => render(await api.get('/admin/mail'));

  const busy = async (button, task) => {
    button.disabled = true;
    try {
      await task();
    } finally {
      button.disabled = false;
    }
  };

  document.getElementById('adm-mail-wrapped').addEventListener('click', () => fill(wrappedTemplate()));

  document.getElementById('adm-mail-preview-btn').addEventListener('click', (ev) => busy(ev.currentTarget, async () => {
    try {
      const res = await api.post('/admin/mail/preview', content());
      preview.srcdoc = res.html;
      preview.classList.remove('d-none');
    } catch (err) {
      say(errorMessage(err, 'No se pudo armar la vista previa.'), 'danger');
    }
  }));

  document.getElementById('adm-mail-test').addEventListener('click', (ev) => busy(ev.currentTarget, async () => {
    const to = field('to').value.trim();
    try {
      await api.post('/admin/mail/test', { ...content(), to });
      say(`Listo, se mandó la prueba a ${to}.`);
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
      if (!window.confirm(`¿Mandar «${field('subject').value.trim()}» a ${audience} ${audience === 1 ? 'persona' : 'personas'} ${when}?`)) return;
      try {
        await api.post('/admin/mail/broadcast', { ...content(), scheduledAt });
        say(scheduledAt ? `Programado para ${when}.` : 'Arrancó el envío. El progreso se ve en la lista de abajo.');
        field('scheduledAt').value = '';
      } catch (err) {
        say(errorMessage(err, 'No se pudo armar el envío.'), 'danger');
      }
      await reload().catch((e) => console.error(e));
    });
  });

  list.addEventListener('click', async (ev) => {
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
