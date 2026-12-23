// App instalable (PWA): registra el service worker (/sw.js) e invita a instalarla.
//
// - Android / Chrome / Edge / Samsung Internet: el navegador avisa con
//   `beforeinstallprompt` que se puede instalar. Guardamos ese evento y abrimos su
//   diálogo nativo desde el botón "Instalar" del modal (el navegador solo lo deja abrir
//   después de un toque de la persona, nunca solo).
// - iPhone / iPad: Safari no tiene ese evento ni ninguna forma de abrir el diálogo; solo
//   se instala a mano desde Compartir → "Agregar a inicio", así que el modal muestra los
//   pasos (distintos en Safari y en Chrome/Edge/Firefox de iOS).
// - Navegadores dentro de otras apps (Instagram, Facebook, TikTok...): no se puede
//   instalar; el modal pide abrir la página en Safari o Chrome.
//
// El modal (#pwaInstallModal) sale solo en celular/tablet, desde la segunda visita (la
// primera ya tiene la bienvenida y el onboarding), después de un rato de uso, nunca
// encima de otro modal, y si lo cierran no vuelve por 14 días. En iOS sale solo con
// sesión iniciada: la app instalada no comparte el almacenamiento de Safari, así que un
// invitado la abriría vacía. En el menú de usuario y en Configuración queda siempre la
// opción para instalarla.

const DISMISS_KEY = 'utn.pwa.installDismissedAt';
const VISITS_KEY = 'utn.pwa.visits';
const DISMISS_DAYS = 14;
const SHOW_DELAY_MS = 45000;

let deferredPrompt = null;
let modalScheduled = false;

export function isStandalone() {
  return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
}

export function isIOS(ua = navigator.userAgent, platform = navigator.platform, touchPoints = navigator.maxTouchPoints) {
  // iPadOS se presenta como Mac de escritorio; lo delata la pantalla táctil.
  return /iphone|ipad|ipod/i.test(ua) || (platform === 'MacIntel' && touchPoints > 1);
}

// Navegadores embebidos en otras apps, donde no hay forma de instalar.
export function isInAppBrowser(ua = navigator.userAgent) {
  return /FBAN|FBAV|FB_IAB|Instagram|Line\/|Twitter|LinkedInApp|TikTok|musical_ly|BytedanceWebview|Snapchat|GSA\//i.test(ua);
}

// Qué variante del modal corresponde a este navegador, sin contar el evento de Chrome:
// 'ios' (Safari), 'ios-chrome' (otros navegadores de iOS), 'inapp' o null.
export function manualInstallMode(ua = navigator.userAgent, platform = navigator.platform, touchPoints = navigator.maxTouchPoints) {
  const ios = isIOS(ua, platform, touchPoints);
  if (isInAppBrowser(ua)) return (ios || /android/i.test(ua)) ? 'inapp' : null;
  if (!ios) return null;
  return /CriOS|FxiOS|EdgiOS|OPiOS/i.test(ua) ? 'ios-chrome' : 'ios';
}

function isTouchDevice() {
  return window.matchMedia('(pointer: coarse)').matches;
}

function read(key) {
  try { return localStorage.getItem(key); } catch (e) { return null; }
}

function write(key, value) {
  try { localStorage.setItem(key, value); } catch (e) { /* ignore */ }
}

export function recentlyDismissed(dismissedAt, now = Date.now()) {
  const t = Number(dismissedAt);
  return Number.isFinite(t) && t > 0 && now - t < DISMISS_DAYS * 24 * 60 * 60 * 1000;
}

function registerServiceWorker() {
  if (!('serviceWorker' in navigator)) return;
  // Solo en HTTPS (o localhost): en otro origen el navegador lo rechaza igual.
  if (location.protocol !== 'https:' && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') return;
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('/sw.js').catch((e) => console.warn('No se pudo registrar el service worker', e));
  });
}

// ---- UI ----

function el(id) {
  return document.getElementById(id);
}

function currentMode() {
  return deferredPrompt ? 'prompt' : manualInstallMode();
}

function setMode(mode) {
  // data-pwa-mode puede tener varias variantes separadas por espacio.
  document.querySelectorAll('#pwaInstallModal [data-pwa-mode]').forEach((node) => {
    node.classList.toggle('d-none', !node.dataset.pwaMode.split(' ').includes(mode));
  });
}

function modalInstance() {
  const node = el('pwaInstallModal');
  return node && window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(node) : null;
}

function showModal(mode) {
  const modal = modalInstance();
  if (!modal || !mode) return;
  setMode(mode);
  el('pwa-ios-guest-note')?.classList.toggle('d-none', !mode.startsWith('ios') || isSignedIn());
  modal.show();
}

function hideModal() {
  modalInstance()?.hide();
}

function isSignedIn() {
  // auth.js muestra los .menu-signed-in solo con sesión iniciada.
  return !!document.querySelector('.menu-signed-in:not(.d-none)');
}

function syncSettings() {
  const hidden = isStandalone() || !currentMode();
  el('settings-install-wrap')?.classList.toggle('d-none', hidden);
  el('menu-install-item')?.classList.toggle('d-none', hidden);
}

function dismiss() {
  write(DISMISS_KEY, String(Date.now()));
  hideModal();
}

async function promptInstall() {
  if (!deferredPrompt) return;
  const evt = deferredPrompt;
  deferredPrompt = null; // el evento se puede usar una sola vez
  hideModal();
  evt.prompt();
  const { outcome } = await evt.userChoice;
  if (outcome === 'dismissed') write(DISMISS_KEY, String(Date.now()));
  syncSettings();
}

// Espera a que no haya ningún modal abierto (onboarding, importar, etc.).
function whenNoModal(fn) {
  if (!document.querySelector('.modal.show')) { fn(); return; }
  document.addEventListener('hidden.bs.modal', () => setTimeout(() => whenNoModal(fn), 1500), { once: true });
}

function scheduleModal() {
  if (modalScheduled) return;
  if (!isTouchDevice() || isStandalone()) return;
  if (recentlyDismissed(read(DISMISS_KEY))) return;
  if (Number(read(VISITS_KEY)) < 2) return;
  modalScheduled = true;
  setTimeout(() => whenNoModal(() => {
    // Tampoco encima de la bienvenida (todavía no eligió carrera): queda para la próxima.
    if (document.querySelector('.welcome')) return;
    const mode = currentMode();
    if (mode?.startsWith('ios') && !isSignedIn()) return;
    showModal(mode);
  }), SHOW_DELAY_MS);
}

export function initPwa() {
  registerServiceWorker();
  if (isStandalone()) return; // ya está instalada: nada que ofrecer

  write(VISITS_KEY, String(Number(read(VISITS_KEY) || 0) + 1));

  document.querySelectorAll('[data-pwa-install]').forEach((b) => b.addEventListener('click', promptInstall));
  document.querySelectorAll('[data-pwa-dismiss]').forEach((b) => b.addEventListener('click', dismiss));
  // Menú de usuario y Configuración: abren el diálogo del navegador o el modal de pasos.
  document.querySelectorAll('[data-pwa-open]').forEach((b) => b.addEventListener('click', () => {
    // Cierra Configuración si estaba abierta, para que no quede delante.
    const settings = el('settingsModal');
    if (settings && window.bootstrap) window.bootstrap.Modal.getInstance(settings)?.hide();
    if (deferredPrompt) promptInstall();
    else whenNoModal(() => showModal(currentMode()));
  }));

  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault(); // en vez de la mini barra de Chrome, usamos nuestro modal
    deferredPrompt = e;
    syncSettings();
    scheduleModal();
  });

  window.addEventListener('appinstalled', () => {
    deferredPrompt = null;
    hideModal();
    syncSettings();
  });

  if (manualInstallMode()) scheduleModal();
  syncSettings();
}
