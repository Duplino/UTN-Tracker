// Secciones del panel de admin (admin.html): Resumen, Uso, Usuarios, Mejoras y requests,
// Mails, Mesas de Guaraní y Wrapped. Mismo esquema que Configuración (settings.js): en
// escritorio el menú va a la izquierda y se ve una sección por vez; en el celular primero
// se ve la lista de secciones y al tocar una se entra, con la flecha (o atrás) para volver.
//
// Cada sección tiene su hash (admin.html#mails) para volver directo ahí o recargar sin
// perder el lugar. Sin hash: Resumen en escritorio, la lista en el celular. Una sección
// puede tener subrutas, como la ficha de un usuario (#usuarios/12): onRoute(sección, sub)
// avisa cada vez que cambia.

export const SECTIONS = ['resumen', 'uso', 'usuarios', 'pedidos', 'mails', 'guarani', 'wrapped'];
export const DEFAULT_SECTION = 'resumen';

// '#Mails' o 'mails' -> 'mails'; '#usuarios/12' -> 'usuarios'; cualquier otra cosa -> null.
export function sectionFromHash(hash) {
  const s = String(hash || '').replace(/^#/, '').split('/')[0].trim().toLowerCase();
  return SECTIONS.includes(s) ? s : null;
}

// Lo que va después de la sección: '#usuarios/12' -> '12'; sin nada -> null.
export function subFromHash(hash) {
  if (!sectionFromHash(hash)) return null;
  const rest = String(hash).replace(/^#/, '').split('/').slice(1).join('/').trim();
  return rest || null;
}

// Qué mostrar para un hash: el nombre de una sección, o 'list' (solo en el celular).
export function viewFor(hash, mobile) {
  return sectionFromHash(hash) || (mobile ? 'list' : DEFAULT_SECTION);
}

const MOBILE_QUERY = '(max-width: 991.98px)'; // debajo de lg, igual que Configuración

export function initAdminNav({ onRoute } = {}) {
  const layout = document.getElementById('adm-content');
  const title = document.getElementById('adm-title');
  const home = document.getElementById('adm-home');
  const back = document.getElementById('adm-back');
  const links = [...layout.querySelectorAll('[data-adm-nav]')];
  const sections = [...layout.querySelectorAll('[data-adm-section]')];
  const media = window.matchMedia ? window.matchMedia(MOBILE_QUERY) : { matches: false, addEventListener() {} };
  const isMobile = () => media.matches;

  function render() {
    const view = viewFor(location.hash, isMobile());
    const showList = view === 'list';
    layout.dataset.view = showList ? 'list' : 'section';
    sections.forEach((el) => { el.hidden = el.dataset.admSection !== view; });
    links.forEach((a) => {
      const on = a.dataset.admNav === view && !isMobile();
      a.classList.toggle('active', on);
      if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
    const inSection = isMobile() && !showList;
    back.classList.toggle('d-none', !inSection);
    home.classList.toggle('d-none', inSection);
    const label = links.find((a) => a.dataset.admNav === view)?.dataset.admTitle;
    title.textContent = inSection && label ? label : 'Panel de admin';
    document.title = `UTN Tracker - ${label && !showList ? `${label} · ` : ''}Panel de admin`;
    onRoute?.(showList ? null : view, showList ? null : subFromHash(location.hash));
  }

  // Los links del menú son <a href="#seccion">: el navegador agrega la entrada al
  // historial y avisa con hashchange.
  // Volver a la sección desde una subruta (por ejemplo, de la ficha de un usuario a la
  // lista): atrás si se llegó desde ahí, así no se apilan entradas en el historial.
  layout.addEventListener('click', (ev) => {
    const up = ev.target.closest('[data-adm-up]');
    if (!up) return;
    ev.preventDefault();
    if (history.state?.admFromSection === up.dataset.admUp) history.back();
    else location.hash = `#${up.dataset.admUp}`;
  });

  back.addEventListener('click', () => {
    // Si se llegó desde la lista, volver atrás (así la flecha y el atrás del teléfono
    // hacen lo mismo); si se entró directo con el hash, ir a la lista sin salir del panel.
    if (history.state?.admFromList) {
      history.back();
    } else {
      history.replaceState(null, '', location.pathname + location.search);
      render();
    }
  });

  window.addEventListener('hashchange', (ev) => {
    const oldHash = new URL(ev.oldURL).hash;
    const section = sectionFromHash(location.hash);
    // Marcar las entradas abiertas desde la lista del celular (ver la flecha de arriba)
    // y las subrutas abiertas desde su sección (ver data-adm-up).
    if (!history.state) {
      if (isMobile() && section && !sectionFromHash(oldHash)) {
        history.replaceState({ admFromList: true }, '');
      } else if (section && subFromHash(location.hash) && sectionFromHash(oldHash) === section && !subFromHash(oldHash)) {
        history.replaceState({ admFromSection: section }, '');
      }
    }
    if (section !== sectionFromHash(oldHash)) window.scrollTo(0, 0);
    render();
  });

  // Rotar el teléfono o achicar la ventana: pasar de un diseño al otro sin perder la sección.
  media.addEventListener?.('change', render);

  render();
}

// Globito con la cantidad de pedidos nuevos en el menú (sección Mejoras y requests).
export function setPedidosBadge(count) {
  const badge = document.getElementById('adm-nav-pedidos-badge');
  if (!badge) return;
  badge.textContent = count > 0 ? String(count) : '';
  badge.classList.toggle('d-none', !(count > 0));
}
