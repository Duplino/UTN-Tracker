// Editor de la estructura del esquema de evaluación: cuántos parciales, TP y
// laboratorios tiene la materia, y para qué se piden los TP (los laboratorios se
// piden siempre solo para promocionar). Reemplaza a la
// lista de esquemas precargados: las notas y la regla de promoción son fijas (ver
// statusEngine.js), así que no hace falta mostrarlas ni elegirlas.
//
// Se usa en "Empezar" y en el panel "Esquema, año y cursada…" de la materia.

import { normalizeStructure, describeStructure, MAX_ITEMS, DEFAULT_STRUCTURE } from './schemeStructure.js';

const PARTIAL_OPTIONS = [
  { value: 0, label: 'Ninguno' },
  { value: 1, label: '1' },
  { value: 2, label: '2' },
  { value: 3, label: '3' },
];

const ITEMS = [
  { key: 'tp', forKey: 'tpFor', label: 'Trabajos prácticos', icon: 'bi-journal-check' },
  { key: 'labs', forKey: null, label: 'Laboratorios', icon: 'bi-eyedropper' },
];

// Monta el editor en `container` y devuelve { getStructure, setStructure }.
// `onChange(structure)` se llama con cada cambio.
export function mountSchemeEditor(container, { structure = DEFAULT_STRUCTURE, idPrefix = 'scheme', onChange } = {}) {
  let state = normalizeStructure(structure);
  // Si el alumno elige "Ninguno" y vuelve, se le devuelven los TP/labs que tenía.
  let lastItems = { tp: state.tp, tpFor: state.tpFor, labs: state.labs };

  container.innerHTML = `
    <div class="scheme-editor">
      <div class="mb-3">
        <div class="form-label small mb-1" id="${idPrefix}-partials-label">Parciales</div>
        <div class="btn-group btn-group-sm w-100" role="radiogroup" aria-labelledby="${idPrefix}-partials-label">
          ${PARTIAL_OPTIONS.map((o) => `
            <input type="radio" class="btn-check" name="${idPrefix}-partials" id="${idPrefix}-partials-${o.value}" value="${o.value}" autocomplete="off">
            <label class="btn btn-outline-primary" for="${idPrefix}-partials-${o.value}">${o.label}</label>`).join('')}
        </div>
      </div>
      <div class="scheme-editor-items d-flex flex-column gap-2">
        ${ITEMS.map((item) => `
          <div class="scheme-editor-item" data-item="${item.key}">
            <div class="d-flex align-items-center justify-content-between gap-2">
              <span class="small"><i class="bi ${item.icon} me-1 text-body-secondary" aria-hidden="true"></i>${item.label}</span>
              <div class="input-group input-group-sm flex-nowrap" style="width: 112px">
                <button type="button" class="btn btn-outline-secondary" data-step="-1" aria-label="Uno menos"><i class="bi bi-dash" aria-hidden="true"></i></button>
                <span class="form-control text-center" data-count aria-live="polite"></span>
                <button type="button" class="btn btn-outline-secondary" data-step="1" aria-label="Uno más"><i class="bi bi-plus" aria-hidden="true"></i></button>
              </div>
            </div>
            ${item.forKey ? `<div class="scheme-editor-for mt-1">
              <select class="form-select form-select-sm" aria-label="${item.label}: para qué se piden">
                <option value="both">Se piden para regularizar y promocionar</option>
                <option value="promotion">Se piden solo para promocionar</option>
              </select>
            </div>` : ''}
          </div>`).join('')}
      </div>
      <div class="small text-body-secondary mt-3 d-flex gap-1">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        <span data-summary></span>
      </div>
    </div>`;

  const itemsWrap = container.querySelector('.scheme-editor-items');
  const summaryEl = container.querySelector('[data-summary]');

  function render() {
    for (const o of PARTIAL_OPTIONS) {
      const input = container.querySelector(`#${idPrefix}-partials-${o.value}`);
      if (input) input.checked = state.partials === o.value;
    }
    itemsWrap.classList.toggle('d-none', state.partials === 0);
    for (const item of ITEMS) {
      const row = container.querySelector(`[data-item="${item.key}"]`);
      const count = state[item.key];
      row.querySelector('[data-count]').textContent = String(count);
      row.querySelector('[data-step="-1"]').disabled = count <= 0;
      row.querySelector('[data-step="1"]').disabled = count >= MAX_ITEMS;
      if (item.forKey){
        row.querySelector('.scheme-editor-for').classList.toggle('d-none', count === 0);
        row.querySelector('select').value = state[item.forKey];
      }
    }
    summaryEl.textContent = state.partials === 0
      ? 'Sin cursada: solo se carga la nota del final.'
      : describeStructure(state);
  }

  function update(patch) {
    state = normalizeStructure({ ...state, ...patch });
    if (state.partials > 0) lastItems = { tp: state.tp, tpFor: state.tpFor, labs: state.labs };
    render();
    if (typeof onChange === 'function') onChange({ ...state });
  }

  container.querySelectorAll(`input[name="${idPrefix}-partials"]`).forEach((input) => {
    input.addEventListener('change', () => {
      const partials = Number(input.value);
      update(state.partials === 0 && partials > 0 ? { partials, ...lastItems } : { partials });
    });
  });
  for (const item of ITEMS) {
    const row = container.querySelector(`[data-item="${item.key}"]`);
    row.querySelectorAll('[data-step]').forEach((btn) => {
      btn.addEventListener('click', () => update({ [item.key]: state[item.key] + Number(btn.dataset.step) }));
    });
    if (item.forKey) row.querySelector('select').addEventListener('change', (e) => update({ [item.forKey]: e.target.value }));
  }

  render();
  return {
    getStructure: () => ({ ...state }),
    setStructure(next) {
      state = normalizeStructure(next);
      lastItems = { tp: state.tp, tpFor: state.tpFor, labs: state.labs };
      render();
    },
  };
}
