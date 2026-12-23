// Bienvenida de quien todavía no eligió ninguna carrera (invitado que entra por
// primera vez en el dispositivo, o cuenta nueva). La dibuja index.js en lugar del
// tablero. Dos pasos:
//   1. Qué carreras estudia (una o más) y, opcional, en qué año empezó.
//   2. Solo para invitados: qué gana con una cuenta, el botón de Google y la
//      aclaración de que al crearla acepta los términos. También se puede seguir
//      sin cuenta (todo queda en el navegador).
// Quien ya tiene cuenta puede saltar directo al paso 2 para iniciar sesión.

const TERMS_URL = 'https://utntracker.com.ar/terminos/';

export const WELCOME_BENEFITS = [
  { icon: 'bi-phone', title: 'En todos tus dispositivos', text: 'Tu tablero se sincroniza entre la compu y el celular, y no se pierde si borrás los datos del navegador.' },
  { icon: 'bi-bell', title: 'Recordatorios de parciales y finales', text: 'Por mail o notificación, una semana antes y el día anterior, y un resumen los lunes.' },
  { icon: 'bi-calendar-check', title: 'Aviso de mesas de final', text: 'Te avisamos cuando se publican mesas de las materias que tenés regularizadas.' },
  { icon: 'bi-people', title: 'Perfil para compartir', text: 'Mostrá tu avance con un link y fijate qué materias pueden cursar juntos con un compañero.' },
];

// "Ingeniería en Sistemas de Información - K23" -> { title, plan: 'K23' }.
export function splitCareerName(name) {
  const m = String(name || '').match(/^(.*?)\s+-\s+([A-Z0-9]{2,5})$/);
  return m ? { title: m[1], plan: m[2] } : { title: String(name || ''), plan: '' };
}

// Años que se ofrecen para el año de ingreso: desde octubre ya se ofrece el año que
// viene (inscripción al ingreso), y hacia atrás doce años.
export function yearOptions(now = new Date()) {
  const first = now.getFullYear() + (now.getMonth() >= 9 ? 1 : 0);
  return Array.from({ length: 13 }, (_, i) => first - i);
}

function escapeHtml(s) {
  return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

// container: donde va la bienvenida (se vacía).
// options:
//   careers: catálogo [{ code, name }]
//   signedIn / userName: con sesión no hay paso 2
//   selection: { careers: [code], yearStarted } para volver a dibujarla sin perder lo elegido
//   onSelectionChange(selection): cada vez que cambia lo elegido
//   onStart(selection): "Empezar" / "Seguir sin cuenta"; puede devolver una Promise
//   mountSignin(element): pone ahí el botón de Google (auth.js, mountSigninButtons)
export function renderWelcome(container, {
  careers = [], signedIn = false, userName = '', selection = null,
  onSelectionChange = () => {}, onStart = async () => {}, mountSignin = () => {},
} = {}) {
  if (!container) return null;
  const known = new Set(careers.map((c) => c.code));
  const state = {
    careers: (selection && Array.isArray(selection.careers) ? selection.careers : []).filter((c) => known.has(c)),
    yearStarted: selection && selection.yearStarted ? selection.yearStarted : null,
  };
  const firstName = String(userName || '').split(' ')[0];

  const careerButtons = careers.map((c) => {
    const { title, plan } = splitCareerName(c.name);
    return `
      <button type="button" class="welcome-career" data-career="${escapeHtml(c.code)}" aria-pressed="false">
        <span class="welcome-career-check" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
        <span class="welcome-career-name">${escapeHtml(title)}</span>
        ${plan ? `<span class="welcome-career-plan">Plan ${escapeHtml(plan)}</span>` : ''}
      </button>`;
  }).join('');

  const years = yearOptions().map((y) => `<option value="${y}">${y}</option>`).join('');

  const benefits = WELCOME_BENEFITS.map((b) => `
    <li class="welcome-benefit">
      <span class="welcome-benefit-icon" aria-hidden="true"><i class="bi ${b.icon}"></i></span>
      <span><span class="welcome-benefit-title">${escapeHtml(b.title)}</span><span class="welcome-benefit-text">${escapeHtml(b.text)}</span></span>
    </li>`).join('');

  container.innerHTML = `
    <div class="welcome">
      <header class="welcome-hero">
        <img src="assets/icons/logo-64.png" alt="" width="56" height="56">
        <h1 class="welcome-title">${signedIn && firstName ? `¡Hola, ${escapeHtml(firstName)}!` : '¡Bienvenido/a a UTN Tracker!'}</h1>
        <p class="welcome-lead">Seguí tu carrera materia por materia: correlativas, notas, finales y cuánto te falta para recibirte.</p>
        ${signedIn ? '' : `
        <ol class="welcome-steps" aria-label="Pasos">
          <li data-step-dot="1"><span>1</span>Tu carrera</li>
          <li data-step-dot="2"><span>2</span>Tu cuenta</li>
        </ol>`}
      </header>

      <section class="welcome-card" data-step="1" aria-labelledby="welcome-h-careers">
        <h2 class="welcome-card-title" id="welcome-h-careers">¿Qué carrera estudiás?</h2>
        <p class="welcome-card-sub">Podés elegir más de una. Después las cambiás cuando quieras desde Perfil y carreras.</p>
        <div class="welcome-careers" role="group" aria-labelledby="welcome-h-careers">
          ${careerButtons || '<div class="alert alert-info mb-0">No hay carreras disponibles todavía.</div>'}
          <div class="welcome-career-soon">
            <i class="bi bi-hourglass-split" aria-hidden="true"></i>
            <span class="welcome-career-name">Más carreras en camino</span>
            <span class="welcome-career-plan">Vamos sumando los planes de otras carreras de la UTN.</span>
          </div>
        </div>
        <div class="welcome-year">
          <label for="welcome-year" class="form-label">¿En qué año empezaste? <span class="text-body-secondary">(opcional)</span></label>
          <select id="welcome-year" class="form-select">
            <option value="">Elegir después</option>
            ${years}
          </select>
          <div class="form-text">Sirve para calcular cuánto te falta y tu fecha estimada de egreso.</div>
        </div>
        <div class="welcome-actions">
          ${signedIn ? '<span></span>' : '<button type="button" class="btn btn-link px-0" data-action="has-account">¿Ya tenés cuenta? Iniciá sesión</button>'}
          <button type="button" class="btn btn-primary" data-action="next" disabled>${signedIn ? 'Empezar' : 'Continuar'}</button>
        </div>
      </section>

      ${signedIn ? '' : `
      <section class="welcome-card" data-step="2" aria-labelledby="welcome-h-account" hidden>
        <h2 class="welcome-card-title" id="welcome-h-account" data-account-title></h2>
        <p class="welcome-card-sub" data-account-sub></p>
        <ul class="welcome-benefits" data-benefits>${benefits}</ul>
        <div class="welcome-signin" data-signin></div>
        <p class="welcome-terms">Al crear tu cuenta o iniciar sesión aceptás los <a href="${TERMS_URL}" target="_blank" rel="noopener">términos y condiciones</a>, que explican qué datos guardamos, para qué y cómo borrarlos.</p>
        <div class="welcome-actions welcome-actions-split">
          <button type="button" class="btn btn-link px-0" data-action="back"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Volver</button>
          <div class="text-end" data-guest>
            <button type="button" class="btn btn-outline-secondary" data-action="guest">Seguir sin cuenta</button>
            <div class="welcome-guest-note">Tu tablero queda guardado solo en este navegador.</div>
          </div>
        </div>
      </section>`}
    </div>`;

  const root = container.querySelector('.welcome');
  const nextBtn = root.querySelector('[data-action="next"]');
  const yearSel = root.querySelector('#welcome-year');
  if (state.yearStarted) yearSel.value = String(state.yearStarted);

  function emit() { onSelectionChange({ careers: state.careers.slice(), yearStarted: state.yearStarted }); }

  function syncCareers() {
    root.querySelectorAll('.welcome-career').forEach((btn) => {
      btn.setAttribute('aria-pressed', String(state.careers.includes(btn.dataset.career)));
    });
    nextBtn.disabled = state.careers.length === 0;
  }

  root.querySelectorAll('.welcome-career').forEach((btn) => {
    btn.addEventListener('click', () => {
      const code = btn.dataset.career;
      state.careers = state.careers.includes(code) ? state.careers.filter((c) => c !== code) : [...state.careers, code];
      syncCareers();
      emit();
    });
  });
  yearSel.addEventListener('change', () => {
    const y = parseInt(yearSel.value, 10);
    state.yearStarted = Number.isNaN(y) ? null : y;
    emit();
  });

  let signinMounted = false;
  function showStep(n) {
    root.querySelectorAll('[data-step]').forEach((s) => { s.hidden = s.dataset.step !== String(n); });
    root.querySelectorAll('[data-step-dot]').forEach((d) => {
      d.classList.toggle('active', d.dataset.stepDot === String(n));
      d.classList.toggle('done', Number(d.dataset.stepDot) < n);
    });
    if (n === 2) {
      // Sin carrera elegida es alguien que ya tiene cuenta y viene a iniciar sesión.
      const loginOnly = state.careers.length === 0;
      root.querySelector('[data-account-title]').textContent = loginOnly ? 'Iniciá sesión' : 'Guardá tu progreso con una cuenta';
      root.querySelector('[data-account-sub]').textContent = loginOnly
        ? 'Entrá con tu cuenta de Google y ves tu tablero como lo dejaste.'
        : 'Es gratis y entrás con tu cuenta de Google. Con una cuenta, además:';
      root.querySelector('[data-benefits]').hidden = loginOnly;
      root.querySelector('[data-guest]').hidden = loginOnly;
      if (!signinMounted) { signinMounted = true; mountSignin(root.querySelector('[data-signin]')); }
    }
    const step = root.querySelector(`[data-step="${n}"]`);
    const heading = step && step.querySelector('h2');
    if (heading && n === 2) { heading.setAttribute('tabindex', '-1'); heading.focus({ preventScroll: true }); }
  }

  async function start(btn) {
    btn.disabled = true;
    try {
      await onStart({ careers: state.careers.slice(), yearStarted: state.yearStarted });
    } catch (e) {
      btn.disabled = false;
      throw e;
    }
  }

  nextBtn.addEventListener('click', () => {
    if (!state.careers.length) return;
    if (signedIn) start(nextBtn).catch(() => {});
    else showStep(2);
  });
  root.querySelector('[data-action="has-account"]')?.addEventListener('click', () => showStep(2));
  root.querySelector('[data-action="back"]')?.addEventListener('click', () => showStep(1));
  const guestBtn = root.querySelector('[data-action="guest"]');
  guestBtn?.addEventListener('click', () => start(guestBtn).catch(() => {}));

  syncCareers();
  showStep(1);
  return { showStep };
}
