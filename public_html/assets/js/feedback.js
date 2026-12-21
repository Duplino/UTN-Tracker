// Mejoras y requests (menú de usuario > «Mejoras y requests»): un formulario corto
// que manda POST /api/feedback. Solo con sesión, así se sabe quién lo mandó y se le
// puede responder; en modo invitado el modal pide iniciar sesión (las secciones
// .menu-signed-in / .menu-signed-out las muestra auth.js). Los pedidos se revisan en
// el panel de superadmin (admin.html), que puede pasarlos a un issue de GitHub.

import { api, ApiError } from './apiClient.js';
import { toast, setBusy } from './ui.js';
import { readLoadedVersion } from './version.js';

export const KINDS = ['idea', 'bug', 'other'];
export const MIN_LENGTH = 10;
export const MAX_LENGTH = 2000;

// Lo que se manda, o { error } si el formulario no está listo para enviarse.
export function buildFeedbackPayload({ kind, message, appVersion = null, mobile = false, careerCode = null }) {
  const text = String(message || '').trim();
  if (!KINDS.includes(kind)) return { error: 'Elegí de qué se trata.' };
  if (text.length < MIN_LENGTH) return { error: `Contanos un poco más (mínimo ${MIN_LENGTH} caracteres).` };
  if (text.length > MAX_LENGTH) return { error: `Es muy largo: el máximo es ${MAX_LENGTH} caracteres.` };
  return {
    payload: {
      kind,
      message: text,
      appVersion: appVersion || null,
      device: mobile ? 'mobile' : 'desktop',
      careerCode: careerCode || null,
    },
  };
}

export function errorMessage(err) {
  if (err instanceof ApiError) {
    if (err.status === 429) return 'Ya mandaste varios hoy. Probá de nuevo mañana.';
    if (err.status === 401) return 'Tu sesión venció. Iniciá sesión de nuevo para mandarlo.';
    if (err.status === 422) return 'Revisá el mensaje: tiene que tener entre 10 y 2000 caracteres.';
  }
  return 'No se pudo enviar. Probá de nuevo en un rato.';
}

const PLACEHOLDERS = {
  idea: 'Ej.: estaría bueno poder exportar el horario al calendario del celular.',
  bug: 'Qué hiciste, qué esperabas que pasara y qué pasó. Ej.: al cargar el final de Física I no se actualiza el estado.',
  other: 'Lo que quieras contarnos.',
};

export function initFeedback({ getCareerCode = () => null } = {}) {
  const modal = document.getElementById('feedbackModal');
  const form = document.getElementById('feedback-form');
  if (!modal || !form) return;
  const textarea = document.getElementById('feedback-message');
  const counter = document.getElementById('feedback-count');
  const error = document.getElementById('feedback-error');
  const submit = document.getElementById('feedback-submit');

  const selectedKind = () => form.querySelector('input[name="feedback-kind"]:checked')?.value;
  const showError = (msg) => {
    error.textContent = msg || '';
    error.classList.toggle('d-none', !msg);
  };
  const updateCounter = () => {
    const n = textarea.value.trim().length;
    counter.textContent = `${n}/${MAX_LENGTH}`;
    counter.classList.toggle('text-danger', n > MAX_LENGTH);
  };

  form.querySelectorAll('input[name="feedback-kind"]').forEach((radio) => radio.addEventListener('change', () => {
    textarea.placeholder = PLACEHOLDERS[selectedKind()] || PLACEHOLDERS.other;
  }));
  textarea.addEventListener('input', () => { updateCounter(); showError(''); });
  modal.addEventListener('show.bs.modal', () => { showError(''); updateCounter(); });

  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const { payload, error: invalid } = buildFeedbackPayload({
      kind: selectedKind(),
      message: textarea.value,
      appVersion: readLoadedVersion().version,
      mobile: window.matchMedia('(max-width: 767.98px)').matches,
      careerCode: getCareerCode(),
    });
    if (invalid) { showError(invalid); return; }

    setBusy(submit, true);
    try {
      await api.post('/feedback', payload);
      form.reset();
      textarea.placeholder = PLACEHOLDERS.idea;
      bootstrap.Modal.getOrCreateInstance(modal).hide();
      toast('¡Gracias! Lo recibimos y lo vamos a leer.', { variant: 'success' });
    } catch (err) {
      showError(errorMessage(err));
    } finally {
      setBusy(submit, false);
    }
  });
}
