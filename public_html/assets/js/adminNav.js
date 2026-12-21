// Secciones del panel de admin (admin.html): Resumen, Uso, Usuarios, Mejoras y requests,
// Mails, Mesas de Guaraní y Wrapped. Mismo esquema que Configuración (settings.js): en
// escritorio el menú va a la izquierda y se ve una sección por vez; en el celular primero
// se ve la lista de secciones y al tocar una se entra, con la flecha (o atrás) para volver.
//
// Cada sección tiene su hash (admin.html#mails) para volver directo ahí o recargar sin
// perder el lugar. Sin hash: Resumen en escritorio, la lista en el celular.

export const SECTIONS = ['resumen', 'uso', 'usuarios', 'pedidos', 'mails', 'guarani', 'wrapped'];
export const DEFAULT_SECTION = 'resumen';

// '#Mails' o 'mails' -> 'mails'; cualquier otra cosa -> null.
export function sectionFromHash(hash) {
  const s = String(hash || '').replace(/^#/, '').trim().toLowerCase();
  return SECTIONS.includes(s) ? s : null;
}

// Qué mostrar para un hash: el nombre de una sección, o 'list' (solo en el celular).
export function viewFor(hash, mobile) {
  return sectionFromHash(hash) || (mobile ? 'list' : DEFAULT_SECTION);
}

const MOBILE_QUERY = '(max-width: 991.98px)'; // debajo de lg, igual que Configuración

export function initAdminNav() {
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
  }

  // Los links del menú son <a href="#seccion">: el navegador agrega la entrada al
  // historial y avisa con hashchange. Solo hace falta volver arriba al cambiar.
  links.forEach((a) => a.addEventListener('click', () => {
    if (a.getAttribute('href') !== location.hash) window.scrollTo(0, 0);
  }));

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
    // Marcar las entradas abiertas desde la lista del celular (ver la flecha de arriba).
    if (isMobile() && sectionFromHash(location.hash) && !sectionFromHash(new URL(ev.oldURL).hash)) {
      history.replaceState({ admFromList: true }, '');
    }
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
