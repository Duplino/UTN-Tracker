// Wrapped del año (/wrapped.html): carga los datos del usuario (con sesión o modo
// invitado), calcula las estadísticas y las muestra como historias. Todo lo del
// wrapped vive en wrapped.html, assets/js/wrapped/ y assets/css/wrapped.css, para
// poder sacarlo borrando esos archivos.

import { api } from '../apiClient.js';
import { localGuestStore } from '../localGuestStore.js';
import { getCareerCurriculum } from '../careers.js';
import { computeWrapped, wrappedYear } from './stats.js';
import { buildSlides, summaryItems } from './slides.js';
import { demoCurriculum, demoData } from './demo.js';
import { track } from '../track.js';

const SLIDE_MS = 6500;

async function loadUserData() {
  const params = new URLSearchParams(location.search);
  if (params.has('demo')) {
    const demo = demoData(wrappedYear());
    return { ...demo, curriculum: demoCurriculum };
  }

  let boot = null;
  try { boot = await api.get('/bootstrap'); } catch (e) { boot = null; }

  let enrollments;
  let prefs;
  let careers;
  let userName = null;
  if (boot && boot.authenticated) {
    enrollments = Array.isArray(boot.enrollments) ? boot.enrollments : [];
    prefs = boot.preferences || {};
    careers = Array.isArray(boot.userCareers) ? boot.userCareers : [];
    userName = boot.user && boot.user.name;
  } else {
    enrollments = await localGuestStore.getEnrollments();
    prefs = await localGuestStore.getPreferences();
    careers = await localGuestStore.getUserCareers();
  }

  const codes = careers.map(c => c.code);
  let careerCode = null;
  try { careerCode = localStorage.getItem('career'); } catch (e) { /* ignore */ }
  if (prefs.activeCareerCode && codes.includes(prefs.activeCareerCode)) careerCode = prefs.activeCareerCode;
  if (!careerCode || !codes.includes(careerCode)) careerCode = codes[0] || null;

  const curriculum = careerCode ? await getCareerCurriculum(careerCode) : null;
  const plans = prefs.semesterPlans && typeof prefs.semesterPlans === 'object' ? prefs.semesterPlans : {};
  let yearStarted = Number.isInteger(prefs.yearStarted) ? prefs.yearStarted : null;
  if (yearStarted === null) {
    try { const v = parseInt(localStorage.getItem('yearStarted'), 10); if (Number.isInteger(v)) yearStarted = v; } catch (e) { /* ignore */ }
  }
  return { enrollments, curriculum, plan: (careerCode && plans[careerCode]) || null, yearStarted, userName };
}

// --- Historias ---

function initStories(root, slides) {
  const track = root.querySelector('[data-role="slides"]');
  const bars = root.querySelector('[data-role="bars"]');
  track.innerHTML = slides.map((s, i) => `<section class="w-slide w-theme-${s.theme}" data-index="${i}" aria-hidden="true"><div class="w-shape w-shape-a"></div><div class="w-shape w-shape-b"></div><div class="w-content">${s.html}</div></section>`).join('');
  bars.innerHTML = slides.map(() => '<span class="w-bar-seg"><span></span></span>').join('');

  const sections = [...track.children];
  const segs = [...bars.children];
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  let index = 0;
  let timer = null;
  let startedAt = 0;
  let elapsed = 0;
  let paused = false;

  function setSegments() {
    segs.forEach((seg, i) => {
      seg.classList.toggle('done', i < index);
      seg.classList.toggle('full', i === index && (!slides[i].autoAdvance || reduced));
      const fill = seg.firstElementChild;
      fill.style.animation = 'none';
      if (i === index && slides[i].autoAdvance && !reduced) {
        void fill.offsetWidth;
        fill.style.animation = `w-fill ${SLIDE_MS}ms linear forwards`;
        fill.style.animationPlayState = paused ? 'paused' : 'running';
      }
    });
  }

  function schedule(ms) {
    clearTimeout(timer);
    if (!slides[index].autoAdvance || reduced) return;
    startedAt = Date.now();
    timer = setTimeout(() => go(index + 1), ms);
  }

  function go(i) {
    if (i < 0 || i >= slides.length) return;
    sections[index].classList.remove('active');
    sections[index].setAttribute('aria-hidden', 'true');
    index = i;
    sections[index].classList.add('active');
    sections[index].setAttribute('aria-hidden', 'false');
    root.dataset.theme = slides[index].theme;
    elapsed = 0;
    paused = false;
    setSegments();
    schedule(SLIDE_MS);
  }

  function pause() {
    if (paused) return;
    paused = true;
    clearTimeout(timer);
    elapsed += Date.now() - startedAt;
    const fill = segs[index].firstElementChild;
    fill.style.animationPlayState = 'paused';
  }

  function resume() {
    if (!paused) return;
    paused = false;
    const fill = segs[index].firstElementChild;
    fill.style.animationPlayState = 'running';
    schedule(Math.max(0, SLIDE_MS - elapsed));
  }

  // Tocar a la izquierda vuelve, en el resto avanza. Mantener apretado pausa.
  let downAt = 0;
  track.addEventListener('pointerdown', (ev) => {
    if (ev.target.closest('a, button')) return;
    downAt = Date.now();
    pause();
  });
  track.addEventListener('pointerup', (ev) => {
    if (ev.target.closest('a, button')) return;
    const held = Date.now() - downAt > 300;
    if (held) { resume(); return; }
    const rect = track.getBoundingClientRect();
    if (ev.clientX - rect.left < rect.width / 3) go(index - 1);
    else if (index < slides.length - 1) go(index + 1);
    else resume();
  });
  track.addEventListener('pointercancel', resume);
  document.addEventListener('keydown', (ev) => {
    if (ev.key === 'ArrowRight' || ev.key === ' ') { ev.preventDefault(); go(index + 1); }
    else if (ev.key === 'ArrowLeft') go(index - 1);
    else if (ev.key === 'Escape') location.href = 'index.html';
  });
  document.addEventListener('visibilitychange', () => { if (document.hidden) pause(); else resume(); });

  go(0);
  return { go };
}

// --- Imagen para compartir (1080x1920, para historias) ---

function loadImage(src) {
  return new Promise((resolve) => {
    const img = new Image();
    img.onload = () => resolve(img);
    img.onerror = () => resolve(null);
    img.src = src;
  });
}

async function shareImage(stats) {
  const W = 1080;
  const H = 1920;
  const canvas = document.createElement('canvas');
  canvas.width = W;
  canvas.height = H;
  const ctx = canvas.getContext('2d');
  const font = (weight, size) => `${weight} ${size}px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif`;

  const g = ctx.createLinearGradient(0, 0, W, H);
  g.addColorStop(0, '#2d46b9');
  g.addColorStop(1, '#7b2cbf');
  ctx.fillStyle = g;
  ctx.fillRect(0, 0, W, H);
  ctx.fillStyle = 'rgba(200,245,96,0.9)';
  ctx.beginPath(); ctx.arc(W - 60, 260, 260, 0, Math.PI * 2); ctx.fill();
  ctx.fillStyle = 'rgba(255,107,74,0.85)';
  ctx.beginPath(); ctx.arc(80, H - 180, 220, 0, Math.PI * 2); ctx.fill();

  const logo = await loadImage('assets/sello_arana.png');
  ctx.fillStyle = '#fff';
  ctx.beginPath(); ctx.arc(160, 180, 80, 0, Math.PI * 2); ctx.fill();
  if (logo) ctx.drawImage(logo, 85, 105, 150, 150);

  ctx.fillStyle = '#f7f3e8';
  ctx.font = font(700, 44);
  ctx.fillText('UTN Tracker', 270, 170);
  ctx.font = font(500, 34);
  ctx.fillText('Wrapped', 270, 220);

  ctx.font = font(900, 120);
  ctx.fillText(`Mi ${stats.year}`, 80, 470);
  ctx.fillText('en la UTN', 80, 600);

  const items = summaryItems(stats);
  const colW = (W - 160 - 40) / 2;
  items.forEach(([label, value], i) => {
    const x = 80 + (i % 2) * (colW + 40);
    const y = 720 + Math.floor(i / 2) * 250;
    ctx.fillStyle = 'rgba(0,0,0,0.22)';
    roundRect(ctx, x, y, colW, 210, 36);
    ctx.fill();
    ctx.fillStyle = '#c8f560';
    ctx.font = font(900, 100);
    ctx.fillText(value, x + 40, y + 120);
    ctx.fillStyle = '#f7f3e8';
    ctx.font = font(600, 36);
    ctx.fillText(label, x + 40, y + 175);
  });

  const py = 720 + Math.ceil(items.length / 2) * 250;
  ctx.fillStyle = '#f7f3e8';
  roundRect(ctx, 80, py, W - 160, 200, 36);
  ctx.fill();
  ctx.fillStyle = '#1b1b1b';
  ctx.font = font(600, 34);
  ctx.fillText('Perfil del año', 120, py + 70);
  ctx.font = font(900, 64);
  ctx.fillText(stats.personality.title, 120, py + 150, W - 240);

  ctx.fillStyle = 'rgba(247,243,232,0.85)';
  ctx.font = font(500, 30);
  ctx.fillText('utntracker.com.ar · No es una app oficial de la UTN', 80, H - 80);

  const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
  if (!blob) return;
  const file = new File([blob], `utn-wrapped-${stats.year}.png`, { type: 'image/png' });
  if (navigator.canShare && navigator.canShare({ files: [file] })) {
    try {
      await navigator.share({ files: [file], title: `Mi ${stats.year} en la UTN` });
      return;
    } catch (e) {
      if (e && e.name === 'AbortError') return;
    }
  }
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = file.name;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 5000);
}

function roundRect(ctx, x, y, w, h, r) {
  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.arcTo(x + w, y, x + w, y + h, r);
  ctx.arcTo(x + w, y + h, x, y + h, r);
  ctx.arcTo(x, y + h, x, y, r);
  ctx.arcTo(x, y, x + w, y, r);
  ctx.closePath();
}

async function main() {
  const root = document.getElementById('wrapped');
  try {
    const data = await loadUserData();
    const stats = computeWrapped({ ...data, now: new Date() });
    const slides = buildSlides(stats);
    root.classList.remove('loading');
    initStories(root, slides);
    if (!new URLSearchParams(location.search).has('demo')) track('wrapped_view');
    root.addEventListener('click', (ev) => {
      const btn = ev.target.closest('[data-action="share"]');
      if (!btn) return;
      btn.disabled = true;
      if (!new URLSearchParams(location.search).has('demo')) track('wrapped_share');
      shareImage(stats).finally(() => { btn.disabled = false; });
    });
  } catch (err) {
    console.error('No se pudo armar el wrapped', err);
    root.classList.remove('loading');
    root.querySelector('[data-role="slides"]').innerHTML = '<section class="w-slide w-theme-dark active"><div class="w-content"><h2 class="w-title">No pudimos armar tu resumen.</h2><p class="w-sub">Probá de nuevo en un rato.</p><a class="w-btn" href="index.html">Volver al tablero</a></div></section>';
  }
}

main();
