<?php

declare(strict_types=1);

namespace App\Mail;

use App\Repositories\CareerRepository;
use App\Repositories\EnrollmentRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Variables de los mails del panel: `{nombre}`, `{materias_aprobadas}`, etc. Se
 * escriben en el asunto, el texto o el botón, y se cambian por los datos de cada
 * destinatario. `{carrera|tu carrera}` usa "tu carrera" si esa persona no tiene el dato.
 * Si una variable queda vacía, se come el espacio de antes ("Hola {nombre}," -> "Hola,").
 *
 * Los datos de carrera son de la carrera activa de cada uno y se cuentan igual que
 * el tablero (assets/js/planner.js, curriculumUniverse): materias obligatorias que no
 * son solo del título intermedio, más los lugares de electivas.
 */
final class MailVariables
{
    /** Nombre => descripción (la lista de la ayuda del panel sale de acá). */
    public const VARIABLES = [
        'nombre' => 'Nombre',
        'apellido' => 'Apellido',
        'nombre_completo' => 'Nombre y apellido',
        'email' => 'Su email',
        'dias_en_utn_tracker' => 'Días desde que se registró',
        'anio' => 'Año actual',
        'carrera' => 'Carrera activa',
        'anio_ingreso' => 'Año en que empezó la carrera',
        'materias_aprobadas' => 'Materias aprobadas (con electivas)',
        'materias_totales' => 'Materias de la carrera (con electivas)',
        'porcentaje_carrera' => 'Porcentaje de la carrera aprobado (número, sin %)',
        'materias_que_faltan' => 'Materias que le faltan aprobar',
        'materias_regularizadas' => 'Materias regularizadas (final pendiente)',
        'promedio' => 'Promedio de las aprobadas, con un decimal',
    ];

    private const CAREER_VARIABLES = [
        'carrera', 'anio_ingreso', 'materias_aprobadas', 'materias_totales',
        'porcentaje_carrera', 'materias_que_faltan', 'materias_regularizadas', 'promedio',
    ];

    // Un espacio opcional antes, para poder comerlo si la variable queda vacía.
    private const PATTERN = '/( ?)\{([a-z_]+)(?:\|([^{}\n]*))?\}/u';

    private const APPROVED = ['Aprobada', 'Promocionada'];

    /** @var array<string, ?array> curriculum por código de carrera, para no pedirlo por cada destinatario */
    private array $curricula = [];

    public function __construct(private PDO $pdo, private ?DateTimeImmutable $now = null)
    {
    }

    /** @return list<string> variables que aparecen en los textos */
    public static function used(string ...$texts): array
    {
        $names = [];
        foreach ($texts as $text) {
            if (preg_match_all(self::PATTERN, $text, $m)) {
                array_push($names, ...$m[2]);
            }
        }
        return array_values(array_unique($names));
    }

    /** @return list<string> variables escritas que no existen (para avisar antes de mandar) */
    public static function unknown(string ...$texts): array
    {
        return array_values(array_diff(self::used(...$texts), array_keys(self::VARIABLES)));
    }

    /** @param array<string, string|int|null> $values */
    public static function apply(string $text, array $values): string
    {
        return preg_replace_callback(self::PATTERN, static function (array $m) use ($values): string {
            $value = $values[$m[2]] ?? null;
            $value = ($value === null || $value === '') ? ($m[3] ?? '') : (string) $value;
            return $value === '' ? '' : $m[1] . $value;
        }, $text) ?? $text;
    }

    /**
     * Valores para una persona. Solo calcula los de carrera si el mail los usa.
     *
     * @param array{id?:int|string|null, email?:?string, display_name?:?string, given_name?:?string, family_name?:?string, created_at?:?string} $user
     * @param list<string> $needed
     * @return array<string, string|null>
     */
    public function forUser(array $user, array $needed): array
    {
        $tz = new DateTimeZone('America/Argentina/Buenos_Aires');
        $now = ($this->now ?? new DateTimeImmutable('now'))->setTimezone($tz);
        [$given, $family] = self::splitName($user['display_name'] ?? null, $user['given_name'] ?? null, $user['family_name'] ?? null);
        $full = trim((string) ($user['display_name'] ?? '')) ?: trim("{$given} {$family}");

        $values = [
            'nombre' => $given,
            'apellido' => $family,
            'nombre_completo' => $full,
            'email' => $user['email'] ?? null,
            'dias_en_utn_tracker' => null,
            'anio' => $now->format('Y'),
        ];
        if (!empty($user['created_at'])) {
            $created = new DateTimeImmutable((string) $user['created_at'], new DateTimeZone('UTC'));
            $values['dias_en_utn_tracker'] = (string) max(0, (int) $created->diff($now)->days);
        }

        $userId = isset($user['id']) ? (int) $user['id'] : 0;
        if ($userId > 0 && array_intersect($needed, self::CAREER_VARIABLES) !== []) {
            $values += $this->careerValues($userId);
        }
        return $values;
    }

    /**
     * Nombre y apellido. Si Google no los mandó por separado (usuarios que no
     * volvieron a entrar desde que se guardan), se corta el nombre completo en el
     * primer espacio: con nombres compuestos falla, pero se corrige en el próximo login.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function splitName(?string $displayName, ?string $given, ?string $family): array
    {
        $given = trim((string) $given);
        $family = trim((string) $family);
        if ($given !== '') {
            return [$given, $family !== '' ? $family : null];
        }
        $parts = preg_split('/\s+/u', trim((string) $displayName), 2) ?: [];
        $first = $parts[0] ?? '';
        return [$first !== '' ? $first : null, ($parts[1] ?? '') !== '' ? $parts[1] : null];
    }

    /** @return array<string, string|null> */
    private function careerValues(int $userId): array
    {
        $empty = array_fill_keys(self::CAREER_VARIABLES, null);

        $stmt = $this->pdo->prepare(
            'SELECT c.code, c.name, p.year_started FROM user_preferences p
             JOIN careers c ON c.id = p.active_career_id WHERE p.user_id = :uid'
        );
        $stmt->execute(['uid' => $userId]);
        $career = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$career) {
            // Sin carrera activa elegida: la primera en la que se anotó.
            $stmt = $this->pdo->prepare(
                'SELECT c.code, c.name, p.year_started FROM user_careers uc
                 JOIN careers c ON c.id = uc.career_id
                 LEFT JOIN user_preferences p ON p.user_id = uc.user_id
                 WHERE uc.user_id = :uid ORDER BY uc.enrolled_at, uc.id LIMIT 1'
            );
            $stmt->execute(['uid' => $userId]);
            $career = $stmt->fetch(PDO::FETCH_ASSOC);
        }
        if (!$career) {
            return $empty;
        }

        $code = (string) $career['code'];
        if (!array_key_exists($code, $this->curricula)) {
            $this->curricula[$code] = (new CareerRepository($this->pdo))->curriculum($code);
        }
        $stats = self::careerStats($this->curricula[$code] ?? [], (new EnrollmentRepository($this->pdo))->allForUser($userId));

        return [
            'carrera' => (string) $career['name'],
            'anio_ingreso' => $career['year_started'] !== null ? (string) $career['year_started'] : null,
            'materias_aprobadas' => (string) $stats['approved'],
            'materias_totales' => $stats['total'] > 0 ? (string) $stats['total'] : null,
            'porcentaje_carrera' => $stats['total'] > 0 ? (string) (int) round($stats['approved'] * 100 / $stats['total']) : null,
            'materias_que_faltan' => $stats['total'] > 0 ? (string) max(0, $stats['total'] - $stats['approved']) : null,
            'materias_regularizadas' => (string) $stats['regular'],
            'promedio' => $stats['average'] !== null ? str_replace('.', ',', sprintf('%.1f', $stats['average'])) : null,
        ];
    }

    /**
     * @param array $curriculum el de CareerRepository::curriculum
     * @param list<array> $enrollments los de EnrollmentRepository::allForUser
     * @return array{total:int, approved:int, regular:int, average:?float}
     */
    public static function careerStats(array $curriculum, array $enrollments): array
    {
        $required = [];
        $electiveCodes = [];
        $slots = 0;
        foreach ($curriculum['modules'] ?? [] as $module) {
            if (($module['render'] ?? true) === false || ($module['id'] ?? null) === 'electives') {
                foreach ($module['subjects'] ?? [] as $s) {
                    $electiveCodes[$s['code']] = true;
                }
                continue;
            }
            $slots += (int) ($module['electivas'] ?? 0);
            foreach ($module['subjects'] ?? [] as $s) {
                if (empty($s['onlyForIntermediate'])) {
                    $required[$s['code']] = true;
                }
            }
        }
        $electiveCodes = array_diff_key($electiveCodes, $required);

        $approvedRequired = 0;
        $approvedElectives = 0;
        $regular = 0;
        $grades = [];
        foreach ($enrollments as $e) {
            $code = $e['subjectCode'] ?? null;
            $inCareer = isset($required[$code]) || isset($electiveCodes[$code]);
            if (!$inCareer) {
                continue;
            }
            $status = $e['status'] ?? null;
            if (in_array($status, self::APPROVED, true)) {
                if (isset($required[$code])) {
                    $approvedRequired++;
                } else {
                    $approvedElectives++;
                }
                $grade = self::subjectGrade($e);
                if ($grade !== null) {
                    $grades[] = $grade;
                }
            } elseif ($status === 'Regularizada') {
                $regular++;
            }
        }

        return [
            'total' => count($required) + $slots,
            'approved' => $approvedRequired + min($slots, $approvedElectives),
            'regular' => $regular,
            'average' => $grades ? array_sum($grades) / count($grades) : null,
        ];
    }

    // Nota de una materia aprobada, como en el Wrapped (assets/js/wrapped/stats.js):
    // la del final con que se aprobó, o el promedio de los parciales si se promocionó.
    private static function subjectGrade(array $e): ?int
    {
        $status = $e['status'] ?? null;
        if ($status === 'Aprobada') {
            $min = (int) ($e['schemeConfig']['approve']['min_note'] ?? 6);
            $finals = $e['finals'] ?? [];
            usort($finals, static fn (array $a, array $b) => ($a['attemptNumber'] ?? 0) <=> ($b['attemptNumber'] ?? 0));
            foreach ($finals as $f) {
                if (($f['grade'] ?? null) !== null && (int) $f['grade'] >= $min) {
                    return (int) $f['grade'];
                }
            }
            return null;
        }
        if ($status === 'Promocionada') {
            $n = (int) ($e['schemeConfig']['partials'] ?? 2);
            $sum = 0;
            $count = 0;
            for ($p = 1; $p <= $n; $p++) {
                $attempts = $e['partials'][$p] ?? [];
                for ($a = 3; $a >= 1; $a--) {
                    if (isset($attempts[$a])) {
                        $sum += (int) $attempts[$a];
                        $count++;
                        break;
                    }
                }
            }
            return $count ? (int) floor($sum / $count + 0.5) : null;
        }
        return null;
    }
}
