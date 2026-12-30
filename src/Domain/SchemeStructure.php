<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Estructura de un esquema de evaluación: lo único que cambia de una materia a
 * otra (las notas y la regla de promoción son fijas, ver StatusCalculator).
 *
 *   ['partials' => 0..3, 'tp' => 0..10, 'tpFor' => ..., 'labs' => 0..10, 'labsFor' => ...]
 *
 * tpFor / labsFor: 'both' (para regularizar y promocionar) o 'promotion' (solo
 * para promocionar). Una estructura que no coincide con ningún esquema precargado
 * se guarda con un código canónico que la describe ("custom-p3-tp2p-lab0").
 *
 * Espejo de assets/js/schemeStructure.js — mantener ambos sincronizados.
 */
final class SchemeStructure
{
    public const MAX_PARTIALS = 3;
    public const MAX_ITEMS = 10;

    public static function normalize(array $s): array
    {
        $partials = self::clamp($s['partials'] ?? 2, 0, self::MAX_PARTIALS, 2);
        $tp = $partials === 0 ? 0 : self::clamp($s['tp'] ?? 0, 0, self::MAX_ITEMS, 0);
        $labs = $partials === 0 ? 0 : self::clamp($s['labs'] ?? 0, 0, self::MAX_ITEMS, 0);
        return [
            'partials' => $partials,
            'tp' => $tp,
            'tpFor' => $tp > 0 && ($s['tpFor'] ?? null) === 'promotion' ? 'promotion' : 'both',
            'labs' => $labs,
            'labsFor' => $labs > 0 && ($s['labsFor'] ?? null) === 'promotion' ? 'promotion' : 'both',
        ];
    }

    public static function ofConfig(array $config): array
    {
        $forOf = static fn($list): string => is_array($list) && in_array('regularization', $list, true) ? 'both' : 'promotion';
        return self::normalize([
            'partials' => $config['partials'] ?? 2,
            'tp' => $config['tp'] ?? 0,
            'tpFor' => $forOf($config['tp_required_for'] ?? []),
            'labs' => $config['labs'] ?? 0,
            'labsFor' => $forOf($config['labs_required_for'] ?? []),
        ]);
    }

    public static function toConfig(array $structure): array
    {
        $s = self::normalize($structure);
        $requiredFor = static fn(string $for): array => $for === 'promotion' ? ['promotion'] : ['regularization', 'promotion'];
        return [
            'partials' => $s['partials'],
            'tp' => $s['tp'],
            'labs' => $s['labs'],
            'tp_required_for' => $s['tp'] > 0 ? $requiredFor($s['tpFor']) : [],
            'labs_required_for' => $s['labs'] > 0 ? $requiredFor($s['labsFor']) : [],
        ];
    }

    public static function customCode(array $structure): string
    {
        $s = self::normalize($structure);
        $letter = static fn(int $count, string $for): string => $count > 0 ? ($for === 'promotion' ? 'p' : 'r') : '';
        return sprintf(
            'custom-p%d-tp%d%s-lab%d%s',
            $s['partials'],
            $s['tp'],
            $letter($s['tp'], $s['tpFor']),
            $s['labs'],
            $letter($s['labs'], $s['labsFor'])
        );
    }

    /** Estructura de un código "custom-…", o null si no es válido y canónico. */
    public static function fromCode(string $code): ?array
    {
        if (!preg_match('/^custom-p(\d)-tp(\d{1,2})([rp]?)-lab(\d{1,2})([rp]?)$/', $code, $m)) {
            return null;
        }
        $structure = self::normalize([
            'partials' => $m[1],
            'tp' => $m[2],
            'tpFor' => $m[3] === 'p' ? 'promotion' : 'both',
            'labs' => $m[4],
            'labsFor' => $m[5] === 'p' ? 'promotion' : 'both',
        ]);
        return self::customCode($structure) === $code ? $structure : null;
    }

    /** "2 parciales + 1 TP (solo para promocionar) + 4 laboratorios". */
    public static function describe(array $structure): string
    {
        $s = self::normalize($structure);
        if ($s['partials'] === 0) {
            return 'Libre (solo final)';
        }
        $plural = static fn(int $n, string $one, string $many): string => $n . ' ' . ($n === 1 ? $one : $many);
        $parts = [$plural($s['partials'], 'parcial', 'parciales')];
        if ($s['tp'] > 0) {
            $parts[] = $plural($s['tp'], 'TP', 'TP') . ($s['tpFor'] === 'promotion' ? ' (solo para promocionar)' : '');
        }
        if ($s['labs'] > 0) {
            $parts[] = $plural($s['labs'], 'laboratorio', 'laboratorios') . ($s['labsFor'] === 'promotion' ? ' (solo para promocionar)' : '');
        }
        return implode(' + ', $parts);
    }

    private static function clamp(mixed $value, int $min, int $max, int $fallback): int
    {
        if (!is_numeric($value)) {
            return $fallback;
        }
        return max($min, min($max, (int) $value));
    }
}
