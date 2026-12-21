// Rutas con hash para los modales grandes (agenda, horario, planificador, etc.).
//
// La app sigue siendo una sola página: cada vista grande es un modal de Bootstrap.
// Este módulo solo sincroniza esos modales con la URL:
//   - Abrir el modal agrega `#agenda` (o la ruta que sea) al historial.
//   - El botón atrás (navegador, Android, PWA instalada) cierra el modal en vez de
//     salir de la app.
//   - Entrar a `/#horario` abre el horario directo, así los links se pueden compartir.
//   - Cerrar el modal con la X o Escape saca el hash (volviendo una entrada en el
//     historial si la agregamos nosotros, para no dejar entradas repetidas).
//
// Configuración (`#configuracion`) además tiene subrutas por sección, como
// `#configuracion/notificaciones`: ver navigateSub() y settings.js.
//
// Los modales chicos (confirmaciones, la materia, ayuda) no tienen ruta y siguen igual.

export const ROUTES = {
  agenda: 'agendaModal',
  horario: 'scheduleModal',
  planificador: 'plannerModal',
  juntos: 'togetherModal',
  estadisticas: 'statsModal',
  configuracion: 'settingsModal',
};

const MODAL_TO_ROUTE = Object.fromEntries(Object.entries(ROUTES).map(([route, id]) => [id, route]));

function hashParts(hash) {
  let raw = String(hash || '').replace(/^#\/?/, '');
  try { raw = decodeURIComponent(raw); } catch (e) { /* hash mal formado: se usa tal cual */ }
  return raw.trim().toLowerCase().split('/');
}

// '#agenda' -> 'agenda', '#configuracion/cuenta' -> 'configuracion'; cualquier otra
// cosa (vacío, '#', rutas desconocidas) -> null.
export function routeFromHash(hash) {
  const name = hashParts(hash)[0];
  return Object.prototype.hasOwnProperty.call(ROUTES, name) ? name : null;
}

// '#configuracion/cuenta' -> 'cuenta'; sin subruta (o sin ruta conocida) -> null.
export function subFromHash(hash) {
  if (!routeFromHash(hash)) return null;
  return hashParts(hash)[1] || null;
}

export function routeForModal(id) {
  return MODAL_TO_ROUTE[id] || null;
}

// Arranca el router. Devuelve openFromUrl(), que abre el modal de un link directo:
// se llama cuando la app ya dibujó el tablero, así abre con los datos cargados.
//
// navigateSub(sub, { push }) cambia la subruta del modal abierto (`#configuracion/cuenta`).
// Con push agrega una entrada al historial (en el celular, entrar a una sección desde la
// lista, así atrás vuelve a la lista); sin push la reemplaza. Al cerrar el modal se
// vuelve atrás todas las entradas que agregamos.
export function initRouter() {
  if (!window.bootstrap || !window.history || !history.pushState) return { openFromUrl() {}, navigateSub() {} };

  let current = null;      // ruta del modal abierto (o null)
  let pushed = false;      // si la entrada del historial de `current` la agregamos nosotros
  let depth = 0;           // entradas de subrutas agregadas encima de la del modal
  let pendingBack = false; // history.back() en curso (al cerrar con la X)
  let cleanAfterBack = false; // al terminar ese back, sacar el hash (link directo)
  let queuedPush = null;   // ruta a agregar cuando termine ese back()

  const urlWithout = () => location.pathname + location.search;
  const modalEl = route => document.getElementById(ROUTES[route]);
  const instance = el => bootstrap.Modal.getOrCreateInstance(el);

  function push(route) {
    history.pushState({ utnModal: route }, '', '#' + route);
    pushed = true;
    depth = 0;
  }

  document.addEventListener('show.bs.modal', (e) => {
    const route = routeForModal(e.target.id);
    if (!route) return;
    current = route;
    if (routeFromHash(location.hash) === route) {
      // Abierto desde la URL: si la entrada es nuestra (adelante/atrás), hay a dónde
      // volver; si es un link directo, no.
      pushed = !!(history.state && history.state.utnModal === route);
      depth = pushed ? (history.state.utnDepth || 0) : 0;
      return;
    }
    if (pendingBack) { queuedPush = route; return; }
    // Si se pasa de una vista a otra sin cerrar (ej. onboarding -> horario), se
    // reemplaza la entrada en vez de apilar una nueva.
    if (routeFromHash(location.hash)) {
      history.replaceState({ utnModal: route }, '', '#' + route);
    } else {
      push(route);
    }
  });

  document.addEventListener('hidden.bs.modal', (e) => {
    const route = routeForModal(e.target.id);
    if (!route || route !== current) return;
    current = null;
    if (queuedPush === route) queuedPush = null;
    // Si el hash ya no es el del modal, lo cerró el botón atrás: no hay nada que hacer.
    if (routeFromHash(location.hash) !== route) return;
    const steps = (pushed ? 1 : 0) + depth;
    depth = 0;
    if (steps > 0) {
      cleanAfterBack = !pushed;
      pushed = false;
      pendingBack = true;
      history.go(-steps);
    } else {
      // Entró por un link directo: no hay a dónde volver dentro de la app.
      history.replaceState(null, '', urlWithout());
    }
  });

  window.addEventListener('popstate', () => {
    if (pendingBack) {
      pendingBack = false;
      if (cleanAfterBack) {
        cleanAfterBack = false;
        history.replaceState(null, '', urlWithout());
      }
      if (queuedPush && queuedPush === current) push(queuedPush);
      queuedPush = null;
      return;
    }
    const target = routeFromHash(location.hash);
    if (current && current === target) {
      // Atrás/adelante entre subrutas del mismo modal (ej. de una sección a la lista).
      depth = (history.state && history.state.utnModal === current && history.state.utnDepth) || 0;
      return;
    }
    if (current && current !== target) {
      // Atrás con un modal abierto: se cierra todo lo que haya encima (una
      // confirmación cuenta como "Cancelar").
      document.querySelectorAll('.modal.show').forEach(el => {
        const inst = bootstrap.Modal.getInstance(el);
        if (inst) inst.hide();
      });
    }
    if (target && target !== current) {
      const el = modalEl(target);
      if (el) instance(el).show();
    }
  });

  return {
    // Link directo (`/#agenda`).
    openFromUrl() {
      const initial = routeFromHash(location.hash);
      if (!initial || current) return;
      const el = modalEl(initial);
      if (el) instance(el).show();
    },
    navigateSub(sub, { push: addEntry = false } = {}) {
      if (!current || routeFromHash(location.hash) !== current) return;
      const hash = '#' + current + (sub ? '/' + sub : '');
      if (location.hash === hash) return;
      // Una entrada que no agregamos (link directo) no se apila: no habría a dónde
      // volver al cerrar sin salir de la app.
      if (addEntry) {
        depth += 1;
        history.pushState({ utnModal: current, utnDepth: depth }, '', hash);
      } else {
        const state = pushed || depth ? { utnModal: current, utnDepth: depth } : history.state;
        history.replaceState(state, '', hash);
      }
    },
  };
}
