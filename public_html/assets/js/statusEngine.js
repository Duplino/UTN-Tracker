// Calcula el estado de una inscripción a partir de la estructura del esquema
// (cuántos parciales, TP y laboratorios, y para qué se piden) y de las notas
// cargadas. Las notas y la regla de promoción son fijas en la UTN, iguales para
// todas las materias; lo único que cambia de una materia a otra es la estructura
// (ver schemeStructure.js). Si una cátedra hace algo distinto, está el override.
//
// Reglas:
// - Cada parcial tiene hasta 3 instancias: el original y 2 recuperatorios.
// - Regulariza: 6 o más en todos los parciales (en cualquier instancia) y los
//   TP/labs que se piden para regularizar.
// - Promociona: 8 o más en todos los parciales y los TP/labs que se piden para
//   promocionar. Como mucho uno de esos 8 puede venir del primer recuperatorio;
//   un 8 en el segundo recuperatorio no cuenta.
// - Desaprueba la cursada: algún parcial con las 3 instancias desaprobadas.
// - Aprueba: final con 6 o más.
//
// Espejo de src/Domain/StatusCalculator.php — mantener ambos sincronizados.

export const PASS_NOTE = 6;
export const PROMOTION_NOTE = 8;
export const MAX_PROMOTION_RECOVERIES = 1;

export function computeStatus(config, partials, finals, checklist, override) {
  if (override) {
    return override;
  }

  // PPS: no tiene parciales ni notas. Queda "en curso" hasta que el usuario la
  // marca como Aprobada (override): acreditarla depende del informe, no de las horas.
  if (config.kind === 'pps') {
    return 'Faltan notas';
  }

  const partialCount = config.partials ?? 2;

  const states = [];
  let allPartialSlotsEntered = true;
  let hardFail = false;

  for (let p = 1; p <= partialCount; p++) {
    const attempts = partials[p] ?? {};
    const a1 = attempts[1] ?? null;
    const a2 = attempts[2] ?? null;
    const a3 = attempts[3] ?? null;

    if (a1 === null && a2 === null && a3 === null) {
      allPartialSlotsEntered = false;
    }

    const effective = a3 ?? a2 ?? a1 ?? null;
    if (a1 !== null && a2 !== null && a3 !== null && effective < PASS_NOTE) {
      hardFail = true;
    }

    states.push({ first: a1, second: a2, effective });
  }

  // Si hay parciales, todos tienen que tener al menos una nota cargada antes
  // de seguir con el resto de los chequeos. Sin parciales (libre), hace falta
  // al menos un final.
  if (partialCount > 0 && !allPartialSlotsEntered) {
    return 'Faltan notas';
  }
  if (partialCount === 0 && !finals.some((f) => f.grade !== null && f.grade !== undefined)) {
    return 'Faltan notas';
  }

  const checklistOk = makeChecklistGate(config, checklist);

  // Promocionar es "eximirse del final por buenos parciales": sin parciales
  // (esquema libre) no hay de qué eximirse.
  let promotionByGrades = partialCount > 0;
  let recoveriesUsed = 0;
  for (const state of states) {
    if (state.first !== null && state.first >= PROMOTION_NOTE) continue;
    if (state.second !== null && state.second >= PROMOTION_NOTE) {
      recoveriesUsed++;
      continue;
    }
    promotionByGrades = false;
  }
  if (recoveriesUsed > MAX_PROMOTION_RECOVERIES) promotionByGrades = false;

  if (promotionByGrades && !hardFail && checklistOk('promotion')) {
    return 'Promocionada';
  }

  for (const final of finals) {
    if (final.grade !== null && final.grade !== undefined && final.grade >= PASS_NOTE) {
      return 'Aprobada';
    }
  }

  if (hardFail) {
    return 'Desaprobada';
  }

  // Sin parciales no hay nada que regularizar: solo el final define el resultado.
  const regularizedByGrades =
    partialCount > 0 && states.every((s) => s.effective !== null && s.effective >= PASS_NOTE);
  if (regularizedByGrades && checklistOk('regularization')) {
    return 'Regularizada';
  }

  return 'No regularizada';
}

function makeChecklistGate(config, checklist) {
  return function checklistOk(requiredFor) {
    for (const [type, countKey, requiredForKey] of [
      ['tp', 'tp', 'tp_required_for'],
      ['lab', 'labs', 'labs_required_for'],
    ]) {
      const count = config[countKey] ?? 0;
      const requiredForList = config[requiredForKey] ?? [];
      if (count === 0 || !requiredForList.includes(requiredFor)) {
        continue;
      }
      for (let i = 1; i <= count; i++) {
        if (!checklist?.[type]?.[i]) {
          return false;
        }
      }
    }
    return true;
  };
}

// Parciales cuyo primer recuperatorio todavía puede llevar a la promoción, dadas
// las notas cargadas hasta ahora. Es lo que la UI usa para ofrecer el recuperatorio
// opcional ("Puede promocionar") y para la etiqueta de las tarjetas: en vez de una
// heurística propia, simula sacarse un 10 en ese recuperatorio y le pregunta a
// computeStatus() si con eso promociona. Los TP/labs se dan por cumplidos (todavía se pueden entregar).
// Solo del lado JS: el backend no calcula sugerencias.
export function promotionRecoveryCandidates(config, partials) {
  const partialCount = config.partials ?? 2;
  const out = [];
  if (partialCount === 0) return out;

  const current = computeStatus(config, partials, [], fullChecklist(config), null);
  if (current === 'Promocionada' || current === 'Faltan notas') return out;

  for (let p = 1; p <= partialCount; p++) {
    const attempts = partials[p] ?? {};
    const a1 = attempts[1] ?? null;
    const a2 = attempts[2] ?? null;
    if (a1 === null || a1 >= PROMOTION_NOTE || a2 !== null) continue;
    const hypothetical = { ...partials, [p]: { 1: a1, 2: 10 } };
    if (computeStatus(config, hypothetical, [], fullChecklist(config), null) === 'Promocionada') {
      out.push(p);
    }
  }
  return out;
}

function fullChecklist(config) {
  const checklist = {};
  for (const [type, countKey] of [['tp', 'tp'], ['lab', 'labs']]) {
    const count = config[countKey] ?? 0;
    if (count === 0) continue;
    checklist[type] = {};
    for (let i = 1; i <= count; i++) checklist[type][i] = true;
  }
  return checklist;
}
