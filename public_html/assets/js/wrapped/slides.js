// Wrapped del año: arma las slides (HTML) a partir de las estadísticas de stats.js.
// Cada slide es { id, theme, html, autoAdvance }. Las slides sin datos no se arman.
// Sin DOM, para poder testearlo.

export function escapeHtml(text) {
  return String(text ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

export function plural(n, one, many) {
  return n === 1 ? one : many;
}

export function formatNumber(n, decimals = 0) {
  return Number(n).toLocaleString('es-AR', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
}

// Elemento animado: entra con un retraso (en décimas de segundo).
function line(html, delay = 0, cls = '') {
  return `<div class="w-in ${cls}" style="--d:${delay}">${html}</div>`;
}

const LOGO = 'assets/sello_arana.png';

function statusLine(statuses) {
  const parts = [];
  if (statuses.promocionadas) parts.push(`<b>${statuses.promocionadas}</b> ${plural(statuses.promocionadas, 'promocionada', 'promocionadas')}`);
  if (statuses.aprobadas) parts.push(`<b>${statuses.aprobadas}</b> ${plural(statuses.aprobadas, 'aprobada con final', 'aprobadas con final')}`);
  if (statuses.regularizadas) parts.push(`<b>${statuses.regularizadas}</b> ${plural(statuses.regularizadas, 'regularizada', 'regularizadas')}`);
  if (statuses.abiertas) parts.push(`<b>${statuses.abiertas}</b> que todavía no cerraste`);
  return parts;
}

export function buildSlides(s) {
  const slides = [];
  const add = (id, theme, html, extra = {}) => slides.push({ id, theme, html, autoAdvance: true, ...extra });
  const y = s.year;

  // 1. Intro
  add('intro', 'intro', `
    ${line(`<img class="w-logo" src="${LOGO}" alt="" width="96" height="96">`, 0)}
    ${line(`<p class="w-kicker">UTN Tracker presenta</p>`, 3)}
    ${line(`<h1 class="w-title">${s.firstName ? `${escapeHtml(s.firstName)}, tu ` : 'Tu '}<span class="w-accent">${y}</span> en la UTN ya tiene resumen.</h1>`, 6)}
    ${line(`<p class="w-sub">Cebate un mate y tocá para arrancar.</p>`, 12)}
  `);

  const hasYear = s.subjects.count > 0 || s.finals.count > 0;
  if (!hasYear) {
    add('empty', 'blue', `
      ${line(`<p class="w-kicker">Mmm…</p>`, 0)}
      ${line(`<h2 class="w-title">No encontramos materias cursadas en ${y}.</h2>`, 3)}
      ${line(`<p class="w-sub">Cargá tus materias (o importá tu historia académica del SIU) y volvé a ver tu resumen.</p>`, 8)}
      ${line(`<a class="w-btn" href="index.html">Ir al tablero</a>`, 12)}
    `, { autoAdvance: false });
    slides.push(finalSlide());
    return slides;
  }

  // 2. Materias del año
  if (s.subjects.count > 0) {
    const n = s.subjects.count;
    const chips = s.subjects.names.slice(0, 12).map((name, i) => `<span class="w-chip w-in" style="--d:${8 + i}">${escapeHtml(name)}</span>`).join('');
    add('subjects', 'blue', `
      ${line(`<p class="w-kicker">Este año encaraste</p>`, 0)}
      ${line(`<div class="w-big">${n}</div>`, 2)}
      ${line(`<p class="w-lead">${plural(n, 'materia.', 'materias.')} ${n >= 5 ? 'Nadie dijo que iba a ser fácil.' : 'Pocas pero bien elegidas.'}</p>`, 5)}
      <div class="w-chips">${chips}</div>
    `);

    // 3. Cómo terminaron
    const parts = statusLine(s.statuses);
    const failed = s.statuses.desaprobadas;
    const items = parts.map((p, i) => line(`<li>${p}</li>`, 4 + i * 3)).join('');
    add('statuses', 'coral', `
      ${line(`<p class="w-kicker">De esas ${n}…</p>`, 0)}
      <ul class="w-list">${items}</ul>
      ${failed ? line(`<p class="w-lead">…y ${failed === 1 ? 'una' : failed} que mejor no hablemos.</p>`, 6 + parts.length * 3) : ''}
    `);
  }

  // 4. Parciales
  if (s.partials.count > 0) {
    const best = s.partials.best;
    add('partials', 'lime', `
      ${line(`<p class="w-kicker">Rendiste</p>`, 0)}
      ${line(`<div class="w-big">${s.partials.count}</div>`, 2)}
      ${line(`<p class="w-lead">${plural(s.partials.count, 'parcial.', 'parciales.')}</p>`, 4)}
      ${best ? line(`<p class="w-sub">Tu mejor nota: un <b class="w-grade">${best.grade}</b> en ${escapeHtml(best.subject)}.${best.grade >= 9 ? ' Enmarcalo.' : ''}</p>`, 8) : ''}
    `);

    // 5. Recuperatorios
    const r = s.partials.recoveries;
    add('recoveries', 'violet', r > 0 ? `
      ${line(`<p class="w-kicker">Fuiste a</p>`, 0)}
      ${line(`<div class="w-big">${r}</div>`, 2)}
      ${line(`<p class="w-lead">${plural(r, 'recuperatorio.', 'recuperatorios.')}</p>`, 4)}
      ${line(`<p class="w-sub">Te caíste, te levantaste y volviste.</p>`, 8)}
    ` : `
      ${line(`<p class="w-kicker">Recuperatorios</p>`, 0)}
      ${line(`<div class="w-big">0</div>`, 2)}
      ${line(`<p class="w-lead">Ni uno.</p>`, 4)}
      ${line(`<p class="w-sub">¿Quién sos?</p>`, 8)}
    `);
  }

  // 6. Finales
  if (s.finals.count > 0) {
    const f = s.finals;
    add('finals', 'yellow', `
      ${line(`<p class="w-kicker">Te sentaste frente a la mesa</p>`, 0)}
      ${line(`<div class="w-big">${f.count}</div>`, 2)}
      ${line(`<p class="w-lead">${plural(f.count, 'vez', 'veces')} y ${f.approved === f.count ? (f.count === 1 ? 'aprobaste.' : 'aprobaste todas.') : `aprobaste ${f.approved}.`}</p>`, 4)}
      ${f.best ? line(`<p class="w-sub">El ${f.best.grade} más lindo de tu vida fue en ${escapeHtml(f.best.subject)}.</p>`, 8) : ''}
    `);
  }

  // 7. Promedio
  if (s.average.year !== null) {
    const d = s.average.diff;
    let vs = '';
    if (d !== null && d > 0) vs = `Le ganaste a tu promedio histórico (${formatNumber(s.average.overall, 1)}) por ${formatNumber(d, 1)}.`;
    else if (d !== null && d < 0) vs = `Tu histórico es ${formatNumber(s.average.overall, 1)}. Lo importante es que sumaste.`;
    else if (d === 0) vs = 'Igualito a tu histórico. Consistencia, que le dicen.';
    add('average', 'green', `
      ${line(`<p class="w-kicker">Tu promedio ${y}</p>`, 0)}
      ${line(`<div class="w-big">${formatNumber(s.average.year, 1)}</div>`, 2)}
      ${vs ? line(`<p class="w-sub">${vs}</p>`, 6) : ''}
    `);
  }

  // 8. Revancha
  if (s.comeback) {
    const c = s.comeback;
    const ordinal = { 2: 'segunda', 3: 'tercera', 4: 'cuarta', 5: 'quinta' }[c.attempt] || `${c.attempt}ª`;
    let end;
    if (c.status === 'Promocionada') end = 'Y esta vez… la promocionaste.';
    else if (c.status === 'Aprobada') end = 'Y esta vez… la aprobaste.';
    else if (c.status === 'Regularizada') end = 'Y esta vez… la sacaste.';
    else if (c.status === 'Desaprobada' || c.status === 'Libre') end = 'No salió, pero la tercera es la vencida. O la cuarta.';
    else end = 'La historia todavía se está escribiendo.';
    add('comeback', 'red', `
      ${line(`<p class="w-kicker">La revancha</p>`, 0)}
      ${line(`<h2 class="w-title">Volviste a cursar ${escapeHtml(c.subject)} por ${ordinal} vez.</h2>`, 3)}
      ${line(`<p class="w-lead">${end}</p>`, 10)}
    `);
  }

  // 9. TPs
  if (s.checklistDone > 0) {
    add('tps', 'pink', `
      ${line(`<p class="w-kicker">Tildaste</p>`, 0)}
      ${line(`<div class="w-big">${s.checklistDone}</div>`, 2)}
      ${line(`<p class="w-lead">${plural(s.checklistDone, 'TP o laboratorio.', 'TPs y laboratorios.')}</p>`, 4)}
      ${line(`<p class="w-sub">${plural(s.checklistDone, 'Una noche', 'Cada uno, una noche')} menos de sueño.</p>`, 8)}
    `);
  }

  // 10. Horas de clase
  if (s.classHours.hours > 0) {
    const days = s.classHours.days;
    add('hours', 'dark', `
      ${line(`<p class="w-kicker">Este año pasaste unas</p>`, 0)}
      ${line(`<div class="w-big">${formatNumber(s.classHours.hours)}</div>`, 2)}
      ${line(`<p class="w-lead">horas en clase.</p>`, 4)}
      ${days >= 1 ? line(`<p class="w-sub">Son ${days} ${plural(days, 'día entero', 'días enteros')} adentro de un aula.</p>`, 8) : ''}
      ${line(`<p class="w-note">Estimado con las horas semanales de cada materia del plan.</p>`, 12)}
    `);
  }

  // 11. Avance
  if (s.progress.total > 0) {
    const p = s.progress;
    const unlocked = p.unlocked.length;
    add('progress', 'blue2', `
      ${p.approvedThisYear > 0
        ? line(`<p class="w-kicker">Sumaste ${p.approvedThisYear} ${plural(p.approvedThisYear, 'materia aprobada', 'materias aprobadas')}. Ya llevás</p>`, 0)
        : line(`<p class="w-kicker">Ya llevás</p>`, 0)}
      ${line(`<div class="w-big">${p.percent}%</div>`, 2)}
      ${line(`<p class="w-lead">de la carrera.</p>`, 4)}
      ${line(`<div class="w-bar"><span style="--p:${p.percent}%"></span></div>`, 6)}
      ${unlocked > 0 ? line(`<p class="w-sub">Con lo que hiciste este año destrabaste ${unlocked} ${plural(unlocked, 'materia nueva', 'materias nuevas')} para ${s.next.year}.</p>`, 10) : ''}
    `);
  }

  // 12. Personalidad
  add('personality', 'gradient', `
    ${line(`<p class="w-kicker">Tu perfil del año</p>`, 0)}
    ${line(`<h2 class="w-title w-title-xl">${escapeHtml(s.personality.title)}</h2>`, 4)}
    ${line(`<p class="w-lead">${escapeHtml(s.personality.text)}</p>`, 9)}
  `);

  // 13. Lo que viene
  const n = s.next;
  if (n.graduated) {
    add('next', 'green', `
      ${line(`<p class="w-kicker">Lo que viene</p>`, 0)}
      ${line(`<h2 class="w-title">Aprobaste todas las materias.</h2>`, 3)}
      ${line(`<p class="w-lead">Ingeniería: check. Felicitaciones.</p>`, 8)}
    `);
  } else if (n.plannedCount > 0 || n.graduationYear) {
    add('next', 'green', `
      ${line(`<p class="w-kicker">Lo que viene</p>`, 0)}
      ${n.plannedCount > 0 ? line(`<h2 class="w-title">En ${n.year} tenés ${n.plannedCount} ${plural(n.plannedCount, 'materia', 'materias')} en el plan.</h2>`, 3) : ''}
      ${n.graduationYear ? line(`<p class="w-lead">Si seguís así, te recibís en <span class="w-accent">${n.graduationYear}</span>.</p>`, 8) : ''}
      ${line(`<p class="w-sub">Falta menos.</p>`, 12)}
    `);
  }

  // 14. Resumen para compartir
  add('summary', 'summary', `
    ${line(`<p class="w-kicker">Tu ${y} en números</p>`, 0)}
    <div class="w-grid">
      ${summaryItems(s).map(([label, value], i) => line(`<div class="w-cell"><span class="w-cell-value">${escapeHtml(value)}</span><span class="w-cell-label">${escapeHtml(label)}</span></div>`, 2 + i)).join('')}
    </div>
    ${line(`<div class="w-cell w-cell-wide"><span class="w-cell-label">Perfil</span><span class="w-cell-value">${escapeHtml(s.personality.title)}</span></div>`, 9)}
    ${line(`<button type="button" class="w-btn" data-action="share">Compartir</button>`, 12)}
  `, { autoAdvance: false });

  slides.push(finalSlide());
  return slides;
}

// Datos de la tarjeta de resumen (y de la imagen para compartir).
export function summaryItems(s) {
  const items = [['Materias', String(s.subjects.count)]];
  if (s.partials.count) items.push(['Parciales', String(s.partials.count)]);
  if (s.finals.count) items.push(['Finales aprobados', String(s.finals.approved)]);
  if (s.average.year !== null) items.push(['Promedio', formatNumber(s.average.year, 1)]);
  if (s.classHours.hours) items.push(['Horas de clase', formatNumber(s.classHours.hours)]);
  if (s.progress.total) items.push(['De la carrera', `${s.progress.percent}%`]);
  return items.slice(0, 6);
}

function finalSlide() {
  return {
    id: 'final',
    theme: 'paper',
    autoAdvance: false,
    html: `
      ${line(`<img class="w-logo w-logo-lg" src="${LOGO}" alt="Logo de la UTN" width="160" height="160">`, 0)}
      ${line(`<h2 class="w-title">Nos vemos en marzo.</h2>`, 4)}
      ${line(`<p class="w-sub">Gracias por usar UTN Tracker.</p>`, 7)}
      ${line(`<p class="w-disclaimer">UTN Tracker es un proyecto independiente hecho por estudiantes. No es una app oficial de la Universidad Tecnológica Nacional ni está avalada por ella. Los datos son los que cargaste vos.</p>`, 10)}
      ${line(`<a class="w-btn w-btn-dark" href="index.html">Volver al tablero</a>`, 13)}
    `,
  };
}
