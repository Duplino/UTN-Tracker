// Autenticación con Google Identity Services (GIS), reemplazo del SDK de Firebase Auth.
// La sesión real la maneja el backend por cookie (ver apiClient.js); acá solo obtenemos
// el id_token de Google y se lo mandamos una vez a POST /api/auth/google.

import { api, ApiError } from './apiClient.js';
import { localGuestStore } from './localGuestStore.js';
import { toast, toastError, setBusy } from './ui.js';

// TODO(usuario): completar con el Client ID real de Google Cloud Console
// (APIs & Services -> Credentials -> OAuth 2.0 Client IDs -> tipo "Web application").
// Sin esto el botón de Google no va a funcionar.
export const GOOGLE_CLIENT_ID = '791264678302-rfpc1qgq84g80eqlij67vt8ifjkdqf8u.apps.googleusercontent.com';

let wired = false;
let currentUser = null;
// GIS ya inicializado (lo resuelve initAuth) y el login de prueba si está habilitado:
// los usa mountSigninButtons para poner los botones fuera de Configuración.
let gsiReady = null;
let mockLogin = null;

function waitForGoogleIdentity(timeoutMs = 8000) {
  return new Promise((resolve, reject) => {
    const start = Date.now();
    (function poll() {
      if (window.google && window.google.accounts && window.google.accounts.id) {
        resolve(window.google.accounts.id);
        return;
      }
      if (Date.now() - start > timeoutMs) {
        reject(new Error('google_identity_services_not_loaded'));
        return;
      }
      setTimeout(poll, 100);
    })();
  });
}

// Menú de usuario de la barra superior: avatar + nombre con sesión, "Invitado" sin.
function renderUserMenu(user) {
  const avatar = document.getElementById('user-menu-avatar');
  const icon = document.getElementById('user-menu-icon');
  const label = document.getElementById('user-menu-label');
  const name = document.getElementById('user-menu-name');
  const email = document.getElementById('user-menu-email');
  const signin = document.getElementById('menu-signin');

  const hasAvatar = !!(user && user.avatar);
  if (avatar) {
    if (hasAvatar) avatar.src = user.avatar;
    avatar.classList.toggle('d-none', !hasAvatar);
  }
  if (icon) icon.classList.toggle('d-none', hasAvatar);
  if (label) label.textContent = user ? ((user.name || '').split(' ')[0] || 'Mi cuenta') : 'Invitado';
  if (name) name.textContent = user ? (user.name || 'Usuario') : 'Modo invitado';
  if (email) email.textContent = user ? (user.email || '') : 'Tu progreso se guarda solo en este navegador.';
  if (signin) signin.closest('li').classList.toggle('d-none', !!user);
  document.querySelectorAll('.menu-signed-in').forEach((el) => el.classList.toggle('d-none', !user));
  document.querySelectorAll('.menu-signed-out').forEach((el) => el.classList.toggle('d-none', !!user));
  const adminItem = document.getElementById('menu-admin-item');
  if (adminItem) adminItem.classList.toggle('d-none', !(user && user.isSuperadmin));
}

function showSigninSection() {
  renderUserMenu(null);
  const signin = document.getElementById('profile-signin');
  const user = document.getElementById('profile-user');
  if (signin) signin.classList.remove('d-none');
  if (user) user.classList.add('d-none');
  renderAccountData(null);
}

function showUserSection(user) {
  renderUserMenu(user);
  const signin = document.getElementById('profile-signin');
  const userSection = document.getElementById('profile-user');
  const nameEl = document.getElementById('profile-user-name');
  const emailEl = document.getElementById('profile-user-email');
  if (nameEl) nameEl.textContent = (user && user.name) || 'Usuario';
  if (emailEl) emailEl.textContent = (user && user.email) || '';
  if (userSection) userSection.classList.remove('d-none');
  if (signin) signin.classList.add('d-none');
  const shareToggle = document.getElementById('settings-share-toggle');
  if (shareToggle) shareToggle.disabled = false;
  renderAccountData(user);
}

// Si lo que escribió la persona coincide con el mail de la cuenta (sin importar
// mayúsculas ni espacios). El servidor vuelve a chequearlo.
export function confirmsEmail(typed, email) {
  const a = String(typed || '').trim().toLowerCase();
  return a !== '' && a === String(email || '').trim().toLowerCase();
}

// Configuración > Cuenta > Mis datos: solo con sesión. Al cambiar de usuario se
// cierra el formulario de borrado, para que no quede abierto con el mail anterior.
function renderAccountData(user) {
  const section = document.getElementById('account-data');
  if (section) section.classList.toggle('d-none', !user);
  const emailEl = document.getElementById('account-delete-email');
  if (emailEl) emailEl.textContent = (user && user.email) || '';
  toggleDeleteForm(false);
}

function toggleDeleteForm(open) {
  const form = document.getElementById('account-delete-form');
  const opener = document.getElementById('account-delete-open');
  const input = document.getElementById('account-delete-confirm');
  const btn = document.getElementById('account-delete-btn');
  if (!form) return;
  form.hidden = !open;
  if (opener) opener.setAttribute('aria-expanded', String(open));
  if (input) input.value = '';
  if (btn) btn.disabled = true;
  if (open && input) input.focus();
}

async function buildGuestSnapshot() {
  try {
    return await localGuestStore.getEnrollments();
  } catch (e) {
    console.error('Error leyendo datos locales de invitado para importar', e);
    return [];
  }
}

// Pone el botón de Google (y el de usuario de prueba, si está habilitado) en otro
// lugar además de Configuración > Cuenta, ej. la bienvenida (index.js, renderWelcome).
// Si initAuth todavía no corrió, los pone cuando corra.
const pendingSigninMounts = [];
export function mountSigninButtons(container) {
  if (!container) return;
  if (!wired) { pendingSigninMounts.push(container); return; }
  container.innerHTML = '';
  const googleSlot = document.createElement('div');
  googleSlot.className = 'd-flex justify-content-center';
  container.appendChild(googleSlot);
  if (gsiReady) {
    gsiReady.then((gsi) => {
      if (gsi && googleSlot.isConnected) gsi.renderButton(googleSlot, { theme: 'outline', size: 'large', text: 'continue_with', width: 280, locale: 'es-419' });
    }).catch(() => {});
  }
  if (mockLogin) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn btn-outline-secondary btn-sm mt-2';
    btn.textContent = 'Continuar como usuario de prueba';
    btn.addEventListener('click', mockLogin);
    container.appendChild(btn);
  }
}

// Inicializa el flujo de auth. Debe llamarse una sola vez al cargar la página.
// `initialUser`: usuario ya detectado por index.js vía GET /auth/me (o null).
// `onLoginSuccess(user)`: index.js debe cambiar el store activo a apiStore y re-renderizar.
// `onLogout()`: index.js debe cambiar el store activo a localGuestStore y re-renderizar.
export function initAuth({ initialUser = null, mockAuthEnabled = false, onLoginSuccess, onLogout } = {}) {
  currentUser = initialUser || null;

  if (currentUser) {
    showUserSection(currentUser);
  } else {
    showSigninSection();
    const shareToggle = document.getElementById('settings-share-toggle');
    if (shareToggle) shareToggle.disabled = true;
  }

  // Cola común a cualquier flujo de login exitoso (Google o mock): importa
  // progreso de invitado si había, y avisa a index.js para que recargue con apiStore.
  async function finishLogin(user) {
    currentUser = user || null;

    const snapshot = await buildGuestSnapshot();
    const examDates = await localGuestStore.getExamDates().catch(() => []);
    const classSchedule = await localGuestStore.getClassSchedule().catch(() => []);
    if (snapshot.length > 0 || examDates.length > 0 || classSchedule.length > 0) {
      try {
        await api.post('/auth/import-local', { enrollments: snapshot, examDates, classSchedule });
      } catch (e) {
        console.error('Error importando datos locales al backend', e);
      }
    }

    showUserSection(currentUser);
    if (typeof onLoginSuccess === 'function') await onLoginSuccess(currentUser, { justSignedIn: true });
    toast(`Sesión iniciada${currentUser && currentUser.name ? ` como ${currentUser.name}` : ''}.`, { variant: 'success' });
  }

  async function handleCredentialResponse(response) {
    try {
      const idToken = response && response.credential;
      if (!idToken) throw new Error('missing_credential');
      const result = await api.post('/auth/google', { id_token: idToken });
      await finishLogin(result && result.user ? result.user : null);
    } catch (err) {
      console.error('Google sign-in error', err);
      toastError('No se pudo iniciar sesión con Google', err);
    }
  }

  async function handleMockLogin() {
    try {
      const result = await api.post('/auth/mock-login');
      await finishLogin(result && result.user ? result.user : null);
    } catch (err) {
      console.error('Mock sign-in error', err);
      toastError('No se pudo iniciar sesión con el usuario de prueba', err);
    }
  }

  if (!wired) {
    wired = true;

    // Render del botón oficial de Google dentro del contenedor (reemplaza el botón custom).
    gsiReady = waitForGoogleIdentity()
      .then((gsi) => {
        if (!GOOGLE_CLIENT_ID || GOOGLE_CLIENT_ID === 'PENDIENTE_CONFIGURAR') {
          console.warn('GOOGLE_CLIENT_ID no configurado todavía (ver assets/js/auth.js). El login con Google no va a funcionar hasta completarlo.');
        }
        gsi.initialize({
          client_id: GOOGLE_CLIENT_ID,
          callback: handleCredentialResponse,
        });
        const container = document.getElementById('google-signin-btn');
        if (container) {
          gsi.renderButton(container, { theme: 'outline', size: 'large', text: 'continue_with', width: 280, locale: 'es-419' });
        }
        return gsi;
      })
      .catch((err) => {
        console.error('No se pudo inicializar Google Identity Services', err);
      });

    const mockSigninBtn = document.getElementById('mock-signin-btn');
    if (mockSigninBtn) {
      if (mockAuthEnabled) {
        mockSigninBtn.classList.remove('d-none');
        mockSigninBtn.addEventListener('click', handleMockLogin);
        mockLogin = handleMockLogin;
      } else {
        mockSigninBtn.classList.add('d-none');
      }
    }
    pendingSigninMounts.splice(0).forEach((el) => { if (el.isConnected) mountSigninButtons(el); });

    async function signOut() {
      try {
        await api.post('/auth/logout');
      } catch (e) {
        if (!(e instanceof ApiError)) console.error('Error cerrando sesión', e);
      }
      currentUser = null;
      showSigninSection();
      const shareToggle = document.getElementById('settings-share-toggle');
      if (shareToggle) { shareToggle.checked = false; shareToggle.disabled = true; }
      if (typeof onLogout === 'function') await onLogout();
      toast('Cerraste sesión. Ahora estás en modo invitado.', { variant: 'info' });
    }
    // Borrar la cuenta: queda como al cerrar sesión, en modo invitado. Lo que había
    // en este navegador como invitado antes de entrar no se toca.
    const deleteForm = document.getElementById('account-delete-form');
    const deleteInput = document.getElementById('account-delete-confirm');
    const deleteBtn = document.getElementById('account-delete-btn');
    document.getElementById('account-delete-open')?.addEventListener('click', () => toggleDeleteForm(!!deleteForm?.hidden));
    document.getElementById('account-delete-cancel')?.addEventListener('click', () => toggleDeleteForm(false));
    deleteInput?.addEventListener('input', () => {
      if (deleteBtn) deleteBtn.disabled = !confirmsEmail(deleteInput.value, currentUser?.email);
    });
    deleteForm?.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      if (!currentUser || !confirmsEmail(deleteInput?.value, currentUser.email)) return;
      setBusy(deleteBtn, true);
      try {
        await api.delete('/account', { confirm: deleteInput.value });
      } catch (e) {
        setBusy(deleteBtn, false);
        if (e instanceof ApiError && e.status === 422) {
          toast('El mail no coincide con el de tu cuenta.', { variant: 'danger' });
        } else {
          toastError('No se pudo borrar la cuenta', e);
        }
        return;
      }
      setBusy(deleteBtn, false);
      currentUser = null;
      showSigninSection();
      const shareToggle = document.getElementById('settings-share-toggle');
      if (shareToggle) { shareToggle.checked = false; shareToggle.disabled = true; }
      if (typeof onLogout === 'function') await onLogout();
      toast('Borramos tu cuenta y todos tus datos. Ahora estás en modo invitado.', { variant: 'info' });
    });

    ['profile-signout-btn', 'menu-signout'].forEach((id) => {
      const btn = document.getElementById(id);
      if (btn) btn.addEventListener('click', signOut);
    });

    const syncBtn = document.getElementById('profile-sync-btn');
    if (syncBtn) {
      syncBtn.addEventListener('click', async () => {
        if (!currentUser) return;
        setBusy(syncBtn, true);
        try {
          if (typeof onLoginSuccess === 'function') await onLoginSuccess(currentUser);
          toast('Tablero sincronizado.', { variant: 'success' });
        } catch (e) {
          console.error('Error sincronizando', e);
          toastError('No se pudo sincronizar', e);
        } finally {
          setBusy(syncBtn, false);
        }
      });
    }
  }

  return {
    getCurrentUser: () => currentUser,
  };
}
