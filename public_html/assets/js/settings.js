// Configuración: un modal grande con secciones (Cuenta, Carrera, Tablero, Notificaciones,
// App y ayuda). En escritorio el menú de secciones va a la izquierda y el contenido a la
// derecha; en el celular (pantalla completa) primero se ve la lista de secciones y al
// tocar una se entra a esa sección, con la flecha (o el botón atrás) para volver.
//
// Cada sección tiene su subruta: `#configuracion/notificaciones` abre directo ahí (sirve
// para linkear desde un mail). El router (router.js) se encarga del historial.
//
// Para abrir Configuración en una sección desde un botón:
//   <button data-bs-toggle="modal" data-bs-target="#settingsModal" data-settings-open="cuenta">

import { routeFromHash, subFromHash } from './router.js';

export const SECTIONS = ['cuenta', 'carrera', 'tablero', 'notificaciones', 'app'];
export const DEFAULT_SECTION = 'cuenta';

// 'Cuenta' o 'notificaciones' -> la sección si existe; cualquier otra cosa -> null.
export function normalizeSection(name) {
  const s = String(name || '').trim().toLowerCase();
  return SECTIONS.includes(s) ? s : null;
}

const MOBILE_QUERY = '(max-width: 991.98px)'; // igual que modal-fullscreen-lg-down

export function initSettings({ router } = {}) {
  const modal = document.getElementById('settingsModal');
  if (!modal) return;
  const layout = modal.querySelector('.settings-layout');
  const title = document.getElementById('settingsModalLabel');
  const back = document.getElementById('settings-back');
  const navButtons = [...modal.querySelectorAll('[data-settings-nav]')];
  const sections = [...modal.querySelectorAll('[data-settings-section]')];
  const media = window.matchMedia ? window.matchMedia(MOBILE_QUERY) : { matches: false, addEventListener() {} };
  const isMobile = () => media.matches;

  let active = DEFAULT_SECTION;
  let openedAt = null; // sección pedida al abrir (botón o link directo)

  function render(view) {
    // view: 'list' (solo en el celular) o el nombre de una sección.
    const showList = view === 'list' && isMobile();
    if (!showList) active = normalizeSection(view) || active;
    layout.dataset.view = showList ? 'list' : 'section';
    sections.forEach((el) => { el.hidden = el.dataset.settingsSection !== active; });
    navButtons.forEach((b) => {
      const on = b.dataset.settingsNav === active && !isMobile();
      b.classList.toggle('active', on);
      if (on) b.setAttribute('aria-current', 'page'); else b.removeAttribute('aria-current');
    });
    const inSection = isMobile() && !showList;
    back.classList.toggle('d-none', !inSection);
    const label = navButtons.find((b) => b.dataset.settingsNav === active)?.dataset.settingsTitle;
    title.textContent = inSection && label ? label : 'Configuración';
    const body = modal.querySelector('.modal-body');
    if (body) body.scrollTop = 0;
  }

  const currentView = () => (layout.dataset.view === 'list' ? 'list' : active);

  // Abre una sección desde el menú. En el celular, entrar desde la lista agrega una
  // entrada al historial para que atrás vuelva a la lista.
  function go(section) {
    const fromList = isMobile() && layout.dataset.view === 'list';
    render(section);
    router?.navigateSub(active, { push: fromList });
  }

  navButtons.forEach((b) => b.addEventListener('click', () => go(b.dataset.settingsNav)));

  back.addEventListener('click', () => {
    // Si la sección tiene su entrada en el historial, volver atrás (así el botón atrás
    // del teléfono y esta flecha hacen lo mismo); si no (link directo), ir a la lista.
    if (history.state && history.state.utnModal === 'configuracion' && history.state.utnDepth) {
      history.back();
    } else {
      render('list');
      router?.navigateSub(null);
    }
  });

  modal.addEventListener('show.bs.modal', (e) => {
    const fromButton = normalizeSection(e.relatedTarget?.dataset?.settingsOpen);
    const fromHash = normalizeSection(subFromHash(location.hash));
    openedAt = fromButton || fromHash;
    if (openedAt) render(openedAt);
    else render(isMobile() ? 'list' : active);
  });

  modal.addEventListener('shown.bs.modal', () => {
    // El router ya puso `#configuracion`: sumarle la sección si se abrió en una.
    if (openedAt) router?.navigateSub(openedAt);
    else if (!isMobile()) router?.navigateSub(active);
  });

  // Atrás/adelante del navegador mientras está abierto: seguir al hash.
  window.addEventListener('popstate', () => {
    if (!modal.classList.contains('show')) return;
    if (routeFromHash(location.hash) !== 'configuracion') return;
    render(normalizeSection(subFromHash(location.hash)) || 'list');
  });

  // Rotar el teléfono o achicar la ventana: pasar de un diseño al otro sin perder la sección.
  media.addEventListener?.('change', () => render(currentView() === 'list' && !isMobile() ? active : currentView()));
}
