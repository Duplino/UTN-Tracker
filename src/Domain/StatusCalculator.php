<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Calcula el estado de una inscripción a partir de la estructura del esquema
 * (cuántos parciales, TP y laboratorios, y para qué se piden) y de las notas
 * cargadas. Las notas y la regla de promoción son fijas en la UTN, iguales para
 * todas las materias; lo único que cambia de una materia a otra es la estructura
 * (ver SchemeStructure). Si una cátedra hace algo distinto, está el override.
 *
 * Reglas:
 * - Cada parcial tiene hasta 3 instancias: el original y 2 recuperatorios.
 * - Regulariza: 6 o más en todos los parciales (en cualquier instancia) y los
 *   TP/labs que se piden para regularizar.
 * - Promociona: 8 o más en todos los parciales y los TP/labs que se piden para
 *   promocionar. Como mucho uno de esos 8 puede venir del primer recuperatorio;
 *   un 8 en el segundo recuperatorio no cuenta.
 * - Desaprueba la cursada: algún parcial con las 3 instancias desaprobadas.
 * - Aprueba: final con 6 o más.
 *
 * Espejo de assets/js/statusEngine.js — mantener ambos sincronizados.
 */
final class StatusCalculator
{
    public const PASS_NOTE = 6;
    public const PROMOTION_NOTE = 8;
    public const MAX_PROMOTION_RECOVERIES = 1;

    public static function compute(array $config, array $partials, array $finals, array $checklist, ?string $override): string
    {
        if ($override) {
            return $override;
        }

        // PPS: no tiene parciales ni notas. Queda "en curso" hasta que el usuario la
        // marca como Aprobada (override): acreditarla depende del informe, no de las horas.
        if (($config['kind'] ?? null) === 'pps') {
            return 'Faltan notas';
        }

        $partialCount = (int) ($config['partials'] ?? 2);

        $states = [];
        $allPartialSlotsEntered = true;
        $hardFail = false;

        for ($p = 1; $p <= $partialCount; $p++) {
            $attempts = $partials[$p] ?? [];
            $a1 = $attempts[1] ?? null;
            $a2 = $attempts[2] ?? null;
            $a3 = $attempts[3] ?? null;

            if ($a1 === null && $a2 === null && $a3 === null) {
                $allPartialSlotsEntered = false;
            }

            $effective = $a3 ?? $a2 ?? $a1;
            if ($a1 !== null && $a2 !== null && $a3 !== null && $effective < self::PASS_NOTE) {
                $hardFail = true;
            }

            $states[] = ['first' => $a1, 'second' => $a2, 'effective' => $effective];
        }

        // Si hay parciales, todos tienen que tener al menos una nota cargada antes
        // de seguir con el resto de los chequeos. Sin parciales (libre), hace falta
        // al menos un final.
        if ($partialCount > 0 && !$allPartialSlotsEntered) {
            return 'Faltan notas';
        }
        if ($partialCount === 0) {
            $anyFinal = false;
            foreach ($finals as $final) {
                if (($final['grade'] ?? null) !== null) {
                    $anyFinal = true;
                    break;
                }
            }
            if (!$anyFinal) {
                return 'Faltan notas';
            }
        }

        $checklistOk = self::checklistGate($config, $checklist);

        // Promocionar es "eximirse del final por buenos parciales": sin parciales
        // (esquema libre) no hay de qué eximirse.
        $promotionByGrades = $partialCount > 0;
        $recoveriesUsed = 0;
        foreach ($states as $state) {
            if ($state['first'] !== null && $state['first'] >= self::PROMOTION_NOTE) {
                continue;
            }
            if ($state['second'] !== null && $state['second'] >= self::PROMOTION_NOTE) {
                $recoveriesUsed++;
                continue;
            }
            $promotionByGrades = false;
        }
        if ($recoveriesUsed > self::MAX_PROMOTION_RECOVERIES) {
            $promotionByGrades = false;
        }

        if ($promotionByGrades && !$hardFail && $checklistOk('promotion')) {
            return 'Promocionada';
        }

        foreach ($finals as $final) {
            $grade = $final['grade'] ?? null;
            if ($grade !== null && $grade >= self::PASS_NOTE) {
                return 'Aprobada';
            }
        }

        if ($hardFail) {
            return 'Desaprobada';
        }

        // Sin parciales no hay nada que regularizar: solo el final define el resultado.
        $regularizedByGrades = $partialCount > 0;
        foreach ($states as $state) {
            if ($state['effective'] === null || $state['effective'] < self::PASS_NOTE) {
                $regularizedByGrades = false;
                break;
            }
        }
        if ($regularizedByGrades && $checklistOk('regularization')) {
            return 'Regularizada';
        }

        return 'No regularizada';
    }

    private static function checklistGate(array $config, array $checklist): \Closure
    {
        return static function (string $requiredFor) use ($config, $checklist): bool {
            foreach ([['tp', 'tp_required_for'], ['lab', 'labs_required_for']] as [$type, $requiredForKey]) {
                $count = (int) ($config[$type === 'tp' ? 'tp' : 'labs'] ?? 0);
                $requiredForList = $config[$requiredForKey] ?? [];
                if ($count === 0 || !in_array($requiredFor, $requiredForList, true)) {
                    continue;
                }
                for ($i = 1; $i <= $count; $i++) {
                    if (empty($checklist[$type][$i])) {
                        return false;
                    }
                }
            }
            return true;
        };
    }
}
