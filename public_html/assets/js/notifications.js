// Configuración > Notificaciones: tabla de qué avisos llegan por push y por mail.
//
// Cada fila es una categoría (src/Notifications/Concepts.php) y se guarda en el
// servidor por categoría y canal (GET/PATCH /api/notifications). Parciales y finales
// y el resumen de la semana los manda bin/mail-worker.php; fechas de la facultad,
// sugerencias y novedades, el admin desde el panel. "Novedades y eventos" incluye el
// Wrapped (sin nombrarlo, para no spoilearlo).
//
// Push es por dispositivo: el navegador da una suscripción (una URL de su servicio de
// push más dos claves) que se registra en POST /api/push/subscriptions. Las casillas
// de la columna Push valen para todos los dispositivos de la cuenta; prender una en un
// dispositivo que todavía no recibe push pide el permiso del navegador y lo registra.
// En iPhone/iPad solo anda con la app instalada en la pantalla de inicio (iOS 16.4+).

import { api } from './apiClient.js';
import { toast, toastError, setBusy } from './ui.js';
import { isIOS, isStandalone } from './pwa.js';

export const CONCEPTS = ['exam_reminders', 'weekly_digest', 'exam_tables', 'academic_dates', 'suggestions', 'news'];

// ¿Se puede usar push en este navegador? 'ok', 'ios-install' (iPhone sin instalar la
// app), 'insecure' (http que no es localhost) o 'unsupported'.
export function pushSupport({ hasServiceWorker, hasPushManager, hasNotification, ios, standalone, secure }) {
  if (!secure) return 'insecure';
  if (ios && !standalone) return 'ios-install';
  if (!hasServiceWorker || !hasPushManager || !hasNotification) return 'unsupported';
  return 'ok';
}

// Clave pública VAPID (base64url) al formato que pide pushManager.subscribe().
export function urlBase64ToUint8Array(base64) {
  const padded = String(base64).replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - (base64.length % 4)) % 4);
  const raw = atob(padded);
  const out = new Uint8Array(raw.length);
  for (let i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
  return out;
}

// ¿La suscripción del navegador es de esta clave? Si se cambiaron las claves del
// servidor hay que volver a suscribirse.
export function sameKey(subscription, publicKey) {
  const key = subscription?.options?.applicationServerKey;
  if (!key || !publicKey) return true; // el navegador no lo dice: se asume que sí
  const a = new Uint8Array(key);
  const b = urlBase64ToUint8Array(publicKey);
  return a.length === b.length && a.every((v, i) => v === b[i]);
}

function currentSupport() {
  return pushSupport({
    hasServiceWorker: 'serviceWorker' in navigator,
    hasPushManager: 'PushManager' in window,
    hasNotification: 'Notification' in window,
    ios: isIOS(),
    standalone: isStandalone(),
    secure: window.isSecureContext !== false,
  });
}

// El service worker lo registra pwa.js al cargar la página; acá se espera a que esté
// listo, con un límite para no colgar el botón si no se registró (por ejemplo, http).
function serviceWorkerReady(ms = 8000) {
  return withTimeout(navigator.serviceWorker.ready, ms, 'sw_timeout');
}

function withTimeout(promise, ms, reason) {
  return Promise.race([promise, new Promise((_, reject) => setTimeout(() => reject(new Error(reason)), ms))]);
}

async function currentSubscription() {
  if (currentSupport() !== 'ok') return null;
  try {
    const reg = await serviceWorkerReady(3000);
    return await reg.pushManager.getSubscription();
  } catch (e) {
    return null;
  }
}

export function initNotifications() {
  const table = document.getElementById('settings-notif-table');
  if (!table) return { refresh() {}, forgetDevice() {} };
  const deviceEl = document.getElementById('settings-push-device');
  const pushInputs = [...table.querySelectorAll('input[data-channel="push"]')];
  const mailInputs = [...table.querySelectorAll('input[data-channel="mail"][data-concept]')];

  let loggedIn = false;
  let state = null; // respuesta de /api/notifications
  let subscribedHere = false;
  let loading = null;

  const inputFor = (concept, channel) => table.querySelector(`input[data-concept="${concept}"][data-channel="${channel}"]`);
  const pushAvailable = () => !!(state && state.push && state.push.publicKey) && currentSupport() === 'ok';

  function render() {
    CONCEPTS.forEach((concept) => {
      const s = state?.settings?.[concept];
      const mail = inputFor(concept, 'mail');
      const push = inputFor(concept, 'push');
      if (mail) {
        mail.checked = loggedIn && !!s?.mail;
        mail.disabled = !loggedIn || !state;
      }
      if (push) {
        // Prendida = la cuenta lo quiere por push y hay al menos un dispositivo que lo recibe.
        push.checked = loggedIn && !!s?.push && (state?.push?.devices || 0) > 0;
        push.disabled = !loggedIn || !state || !pushAvailable();
      }
    });
    renderDevice();
  }

  function renderDevice() {
    if (!deviceEl) return;
    const support = currentSupport();
    let html = '';
    if (!loggedIn) {
      html = 'Iniciá sesión para recibir recordatorios.';
    } else if (!state) {
      html = '';
    } else if (!state.push?.publicKey) {
      html = 'Las notificaciones push todavía no están disponibles. Los recordatorios te llegan por mail.';
    } else if (support === 'ios-install') {
      html = 'En iPhone y iPad, para recibir push primero instalá la app: tocá <strong>Compartir</strong> y después <strong>Agregar a inicio</strong>. Abrila desde ahí y activalo en esta pantalla.';
    } else if (support !== 'ok') {
      html = 'Este navegador no puede recibir notificaciones push.';
    } else if (subscribedHere) {
      html = `<i class="bi bi-bell-fill text-success me-1" aria-hidden="true"></i>Este dispositivo recibe push.
        <button type="button" class="btn btn-link btn-sm p-0 ms-2 align-baseline" data-push-action="test">Mandar una de prueba</button>
        <button type="button" class="btn btn-link btn-sm p-0 ms-2 align-baseline" data-push-action="off">Desactivar acá</button>`;
    } else if (typeof Notification !== 'undefined' && Notification.permission === 'denied') {
      html = 'Bloqueaste las notificaciones de UTN Tracker en este navegador. Para recibirlas, habilitalas en los permisos del sitio (el candado al lado de la dirección).';
    } else {
      html = `Este dispositivo no recibe push.
        <button type="button" class="btn btn-outline-primary btn-sm ms-2" data-push-action="on"><i class="bi bi-bell me-1" aria-hidden="true"></i>Activar en este dispositivo</button>`;
    }
    deviceEl.innerHTML = html;
  }

  async function load() {
    if (!loggedIn) { state = null; render(); return; }
    if (loading) return loading;
    loading = (async () => {
      try {
        state = await api.get('/notifications');
        const sub = await currentSubscription();
        subscribedHere = !!sub && sameKey(sub, state.push?.publicKey);
        // Si este navegador ya tiene push y el permiso sigue dado, se vuelve a registrar:
        // así queda a nombre de esta cuenta y con el endpoint al día.
        if (subscribedHere && state.push?.publicKey) {
          try { state = await api.post('/push/subscriptions', sub.toJSON()); } catch (e) { /* se reintenta la próxima */ }
        }
      } catch (e) {
        state = null;
      } finally {
        loading = null;
      }
      render();
    })();
    return loading;
  }

  // Pide el permiso y registra este navegador. Devuelve true si quedó activado.
  async function enableHere() {
    const publicKey = state?.push?.publicKey;
    if (!publicKey || currentSupport() !== 'ok') return false;
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') {
      toast(permission === 'denied'
        ? 'Bloqueaste las notificaciones. Habilitalas en los permisos del sitio para recibirlas.'
        : 'No se activaron las notificaciones.', { variant: 'warning' });
      renderDevice();
      return false;
    }
    const reg = await serviceWorkerReady();
    let sub = await reg.pushManager.getSubscription();
    if (sub && !sameKey(sub, publicKey)) {
      await sub.unsubscribe();
      sub = null;
    }
    if (!sub) {
      // Si el servicio de push del navegador no responde, no dejar el botón colgado.
      sub = await withTimeout(
        reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(publicKey) }),
        20000, 'push_timeout');
    }
    state = await api.post('/push/subscriptions', sub.toJSON());
    subscribedHere = true;
    return true;
  }

  async function disableHere() {
    const sub = await currentSubscription();
    if (sub) {
      const endpoint = sub.endpoint;
      try { await sub.unsubscribe(); } catch (e) { /* igual se borra del servidor */ }
      state = await api.delete('/push/subscriptions', { endpoint });
    }
    subscribedHere = false;
  }

  async function setSetting(concept, channel, enabled) {
    state = await api.patch('/notifications', { concept, channel, enabled });
  }

  mailInputs.forEach((input) => {
    input.addEventListener('change', async () => {
      const enabled = input.checked;
      input.disabled = true;
      try {
        await setSetting(input.dataset.concept, 'mail', enabled);
      } catch (err) {
        toastError('No se pudo guardar la preferencia', err);
      }
      render();
    });
  });

  pushInputs.forEach((input) => {
    input.addEventListener('change', async () => {
      const enabled = input.checked;
      pushInputs.forEach((i) => { i.disabled = true; });
      try {
        if (enabled && !subscribedHere && (state?.push?.devices || 0) === 0) {
          if (!(await enableHere())) { render(); return; }
        }
        await setSetting(input.dataset.concept, 'push', enabled);
      } catch (err) {
        toastError('No se pudieron activar las notificaciones', err);
      }
      render();
    });
  });

  deviceEl?.addEventListener('click', async (ev) => {
    const btn = ev.target.closest('[data-push-action]');
    if (!btn) return;
    const action = btn.dataset.pushAction;
    setBusy(btn, true);
    try {
      if (action === 'on') {
        if (await enableHere()) {
          toast('Listo: este dispositivo va a recibir los recordatorios.', { variant: 'success' });
        }
      } else if (action === 'off') {
        await disableHere();
        toast('Este dispositivo ya no recibe notificaciones.', { variant: 'info' });
      } else if (action === 'test') {
        const res = await api.post('/push/test');
        toast(res?.sent ? 'Listo, fijate si te llegó.' : 'No llegó a ningún dispositivo. Probá desactivar y volver a activar.', { variant: res?.sent ? 'success' : 'warning' });
      }
    } catch (err) {
      toastError(action === 'test' ? 'No se pudo mandar la prueba' : 'No se pudieron cambiar las notificaciones', err);
    } finally {
      setBusy(btn, false);
      render();
    }
  });

  document.getElementById('settingsModal')?.addEventListener('show.bs.modal', () => { if (loggedIn) load(); });

  return {
    // loggedIn: hay sesión (con invitado no hay recordatorios).
    refresh(isLoggedIn) {
      const changed = loggedIn !== !!isLoggedIn;
      loggedIn = !!isLoggedIn;
      if (!loggedIn) { state = null; subscribedHere = false; render(); return; }
      if (changed || !state) load(); else render();
    },
    // Al cerrar sesión: este navegador deja de recibir los avisos de esa cuenta (si no,
    // en una compu compartida le seguirían llegando a quien entre después). El servidor
    // borra la suscripción la próxima vez que intente mandarle algo.
    async forgetDevice() {
      try {
        const sub = await currentSubscription();
        if (sub) await sub.unsubscribe();
      } catch (e) { /* nada que hacer */ }
      subscribedHere = false;
    },
  };
}
