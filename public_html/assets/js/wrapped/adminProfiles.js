// Admin: cuántos usuarios caen en cada perfil del wrapped (GET /api/admin/wrapped-profiles).
// Se calcula al apretar "Calcular" porque recorre todas las inscripciones.

import { api } from '../apiClient.js';
import { escapeHtml } from './slides.js';

function pct(part, total) {
  return total ? Math.round((part / total) * 100) : 0;
}

function shareLabel(share) {
  return `Con ${Math.round(share * 100)}%`;
}

export function renderWrappedProfiles(data) {
  const total = data.withData;
  const head = data.shares.map((s) => `<th scope="col" class="text-end">${shareLabel(s)}</th>`).join('');
  const rows = data.profiles.map((p) => `<tr><td>${escapeHtml(p.title)}</td>${p.counts.map((c) => `<td class="text-end">${c} <span class="text-body-secondary small">(${pct(c, total)}%)</span></td>`).join('')}</tr>`).join('');
  return `
    <p class="small mb-2">Wrapped ${data.year}: <strong>${total}</strong> usuarios con datos del año, de ${data.withEnrollments} con materias cargadas (${data.users} cuentas en total).</p>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th scope="col">Perfil</th>${head}</tr></thead>
      <tbody>${rows}</tbody>
    </table></div>`;
}

export function initWrappedProfiles() {
  const btn = document.getElementById('adm-wrapped-load');
  const out = document.getElementById('adm-wrapped');
  if (!btn || !out) return;
  btn.addEventListener('click', async () => {
    btn.disabled = true;
    out.innerHTML = '<div class="small text-body-secondary">Calculando…</div>';
    try {
      out.innerHTML = renderWrappedProfiles(await api.get('/admin/wrapped-profiles'));
    } catch (err) {
      console.error(err);
      out.innerHTML = '<div class="small text-danger">No se pudo calcular.</div>';
    } finally {
      btn.disabled = false;
    }
  });
}
