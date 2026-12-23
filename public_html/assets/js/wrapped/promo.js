// Wrapped del año en el tablero: un botón en la barra superior y un popup que se
// muestra una sola vez por año. Solo durante la temporada del wrapped (del 22 de
// diciembre a fin de febrero). Para sacarlo: borrar este archivo y su import en
// index.js.

import { wrappedYear } from './stats.js';

const START = { month: 12, day: 22 };
const SEEN_KEY = 'utn.wrapped.seen.';

// Temporada: del 22/12 al 28-29/02. ?wrapped-preview la fuerza (para probar).
export function isWrappedSeason(now = new Date(), search = '') {
  if (/(^|[?&])wrapped-preview(=|&|$)/.test(search)) return true;
  const m = now.getMonth() + 1;
  const d = now.getDate();
  return (m === START.month && d >= START.day) || m === 1 || m === 2;
}

const STYLE = `
.wrapped-nav-btn{display:inline-flex;align-items:center;gap:.3rem;padding:.25rem .7rem;border-radius:999px;border:0;
  font-weight:800;font-size:.85rem;line-height:1.4;color:#1b1b1b;text-decoration:none;white-space:nowrap;
  background:linear-gradient(120deg,#c8f560,#ffd23f 50%,#ff6b4a);}
.wrapped-nav-btn:hover{color:#1b1b1b;filter:brightness(1.05);}
.wrapped-promo .modal-content{border:0;border-radius:24px;overflow:hidden;color:#f7f3e8;
  background:linear-gradient(160deg,#2d46b9 0%,#7b2cbf 60%,#e63946 100%);}
.wrapped-promo .modal-body{position:relative;padding:2rem 1.6rem 1.6rem;}
.wrapped-promo .wp-circle{position:absolute;border-radius:50%;pointer-events:none;}
.wrapped-promo .wp-c1{width:180px;height:180px;right:-60px;top:-60px;background:#c8f560;opacity:.9;}
.wrapped-promo .wp-c2{width:120px;height:120px;left:-40px;bottom:-50px;background:#ff6b4a;opacity:.8;}
.wrapped-promo .wp-inner{position:relative;}
.wrapped-promo .wp-kicker{font-weight:700;opacity:.9;margin-bottom:.2rem;}
.wrapped-promo .wp-title{font-size:2.2rem;font-weight:900;letter-spacing:-.04em;line-height:1;margin-bottom:.8rem;}
.wrapped-promo .wp-title span{color:#c8f560;}
.wrapped-promo .wp-text{font-weight:600;margin-bottom:1.4rem;}
.wrapped-promo .wp-go{border:0;border-radius:999px;padding:.7rem 1.4rem;font-weight:800;background:#c8f560;color:#111;text-decoration:none;display:inline-block;}
.wrapped-promo .wp-later{border:0;background:none;color:#f7f3e8;font-weight:600;opacity:.85;margin-left:.6rem;}
`;

function seenKey(year) {
  return SEEN_KEY + year;
}

function alreadySeen(year) {
  try { return localStorage.getItem(seenKey(year)) === '1'; } catch (e) { return true; }
}

function markSeen(year) {
  try { localStorage.setItem(seenKey(year), '1'); } catch (e) { /* ignore */ }
}

function addStyle() {
  const style = document.createElement('style');
  style.textContent = STYLE;
  document.head.appendChild(style);
}

function addButton(year) {
  const actions = document.querySelector('.toolbar-actions');
  if (!actions) return;
  const a = document.createElement('a');
  a.className = 'wrapped-nav-btn';
  a.href = 'wrapped.html';
  a.title = `Tu ${year} en la UTN`;
  a.innerHTML = `<i class="bi bi-stars" aria-hidden="true"></i><span>Tu ${year}</span>`;
  a.addEventListener('click', () => markSeen(year));
  const stats = document.getElementById('btn-stats');
  actions.insertBefore(a, stats || actions.firstChild);
}

function showPopup(year) {
  const Modal = window.bootstrap && window.bootstrap.Modal;
  if (!Modal) return;
  // No tapar otro modal (por ejemplo, si se entró con un link a la agenda).
  if (document.querySelector('.modal.show')) return;
  // Ni a quien recién llega y está eligiendo carrera (bienvenida, sin datos para
  // un resumen): queda sin marcar como visto, así le aparece en otra visita.
  if (document.body.classList.contains('app-welcome')) return;
  const el = document.createElement('div');
  el.className = 'modal fade wrapped-promo';
  el.tabIndex = -1;
  el.setAttribute('aria-labelledby', 'wrappedPromoTitle');
  el.setAttribute('aria-hidden', 'true');
  el.innerHTML = `
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-body">
          <div class="wp-circle wp-c1"></div><div class="wp-circle wp-c2"></div>
          <div class="wp-inner">
            <div class="wp-kicker">Ya está</div>
            <h2 class="wp-title" id="wrappedPromoTitle">Tu <span>${year}</span> en la UTN</h2>
            <p class="wp-text">Materias, parciales, finales y un par de sorpresas: el resumen de tu año, armado con lo que cargaste.</p>
            <a class="wp-go" href="wrapped.html">Ver mi año</a>
            <button type="button" class="wp-later" data-bs-dismiss="modal">Después</button>
          </div>
        </div>
      </div>
    </div>`;
  document.body.appendChild(el);
  markSeen(year);
  el.addEventListener('hidden.bs.modal', () => el.remove());
  new Modal(el).show();
}

export function initWrappedPromo({ now = new Date() } = {}) {
  if (!isWrappedSeason(now, location.search)) return;
  const year = wrappedYear(now);
  addStyle();
  addButton(year);
  if (!alreadySeen(year)) setTimeout(() => showPopup(year), 1200);
}
