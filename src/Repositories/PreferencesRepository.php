<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Http\Response;
use PDO;

final class PreferencesRepository
{
    private const FIELD_MAP = [
        'showCorrelativas' => 'show_correlativas',
        'showStatus' => 'show_status',
        'viewMode' => 'view_mode',
        'selectedStats' => 'selected_stats',
        'semesterPlans' => 'semester_plans',
        'subjectLayouts' => 'subject_layouts',
        'yearStarted' => 'year_started',
        'isPublic' => 'is_public',
    ];

    // Columnas TINYINT(1): PDO manda los bool de PHP como string ('' para false), y
    // MySQL en modo estricto rechaza '' en una columna entera. Por eso se pasan a 0/1
    // a mano. Antes de esto, apagar cualquiera de estos toggles tiraba un 500 y no se
    // guardaba: entre ellos isPublic, así que un perfil público no se podía volver
    // privado y su link seguía andando.
    private const BOOLEAN_FIELDS = ['showCorrelativas', 'showStatus', 'isPublic'];

    private const MAX_SEMESTER_PLANS_BYTES = 65535;
    private const MAX_SUBJECT_LAYOUTS_BYTES = 16384;

    public function __construct(private PDO $pdo)
    {
    }

    public function find(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM user_preferences WHERE user_id = :uid');
        $stmt->execute(['uid' => $userId]);
        $row = $stmt->fetch();

        if (!$row) {
            $this->pdo->prepare('INSERT INTO user_preferences (user_id) VALUES (:uid)')->execute(['uid' => $userId]);
            $stmt->execute(['uid' => $userId]);
            $row = $stmt->fetch();
        }

        return $this->hydrate($row);
    }

    public function update(int $userId, array $fields): array
    {
        $sets = [];
        $params = ['uid' => $userId];

        foreach (self::FIELD_MAP as $inputKey => $column) {
            if (!array_key_exists($inputKey, $fields)) {
                continue;
            }
            $value = $fields[$inputKey];
            if (in_array($inputKey, self::BOOLEAN_FIELDS, true)) {
                if (!is_bool($value)) {
                    Response::error("invalid_{$inputKey}", 422);
                }
                $value = $value ? 1 : 0;
            }
            if ($inputKey === 'selectedStats') {
                $value = json_encode($value);
            }
            if ($inputKey === 'semesterPlans') {
                $value = self::encodeJsonMap($value, self::MAX_SEMESTER_PLANS_BYTES, 'semester_plans');
            }
            if ($inputKey === 'subjectLayouts') {
                $value = self::encodeJsonMap($value, self::MAX_SUBJECT_LAYOUTS_BYTES, 'subject_layouts');
            }
            $sets[] = "{$column} = :{$column}";
            $params[$column] = $value;
        }

        // Volver a privado revoca el link: si después se vuelve a hacer público, sale
        // un token nuevo y el link viejo (que pudo haber quedado circulando) ya no anda.
        if (($fields['isPublic'] ?? null) === true) {
            $current = $this->find($userId);
            if (!$current['shareToken']) {
                $sets[] = 'share_token = :share_token';
                $params['share_token'] = bin2hex(random_bytes(16));
            }
        } elseif (($fields['isPublic'] ?? null) === false) {
            $sets[] = 'share_token = NULL';
        }

        // activeCareerCode no es una columna directa: hay que resolver el código a
        // careers.id (o NULL si no se encontró / se mandó vacío).
        if (array_key_exists('activeCareerCode', $fields)) {
            $careerId = null;
            $code = $fields['activeCareerCode'];
            if ($code) {
                $stmt = $this->pdo->prepare('SELECT id FROM careers WHERE code = :code');
                $stmt->execute(['code' => $code]);
                $row = $stmt->fetch();
                $careerId = $row ? (int) $row['id'] : null;
            }
            $sets[] = 'active_career_id = :active_career_id';
            $params['active_career_id'] = $careerId;
        }

        // emailNews no es una columna de user_preferences: la baja de los mails
        // opcionales vive en email_unsubscribes, que es la misma tabla que usa el link
        // "Darme de baja" de cada mail. Así el link y el switch de Configuración quedan
        // siempre de acuerdo.
        if (array_key_exists('emailNews', $fields)) {
            if (!is_bool($fields['emailNews'])) {
                Response::error('invalid_emailNews', 422);
            }
            $sql = $fields['emailNews']
                ? 'DELETE FROM email_unsubscribes WHERE user_id = :uid'
                : 'INSERT IGNORE INTO email_unsubscribes (user_id) VALUES (:uid)';
            $this->pdo->prepare($sql)->execute(['uid' => $userId]);
        }

        if ($sets !== []) {
            $sql = 'UPDATE user_preferences SET ' . implode(', ', $sets) . ' WHERE user_id = :uid';
            $this->pdo->prepare($sql)->execute($params);
        }

        return $this->find($userId);
    }

    private function hydrate(array $row): array
    {
        $activeCareerCode = null;
        if ($row['active_career_id'] !== null) {
            $stmt = $this->pdo->prepare('SELECT code FROM careers WHERE id = :id');
            $stmt->execute(['id' => (int) $row['active_career_id']]);
            $activeCareerCode = $stmt->fetchColumn() ?: null;
        }

        $unsubscribed = $this->pdo->prepare('SELECT 1 FROM email_unsubscribes WHERE user_id = :uid');
        $unsubscribed->execute(['uid' => (int) $row['user_id']]);

        return [
            'activeCareerCode' => $activeCareerCode,
            'showCorrelativas' => (bool) $row['show_correlativas'],
            'showStatus' => (bool) $row['show_status'],
            'viewMode' => $row['view_mode'],
            'selectedStats' => $row['selected_stats'] ? json_decode((string) $row['selected_stats'], true) : [],
            // Se decodifica a objetos (no arrays asociativos) para que un mapa vacío
            // vuelva a salir como {} y no como []. `?? null` por si la base todavía no
            // tiene la columna (ver database/migrate_semester_plans.sql).
            'semesterPlans' => ($row['semester_plans'] ?? null) ? json_decode((string) $row['semester_plans']) : new \stdClass(),
            // Orden de materias elegido por carrera (ver assets/js/subjectLayouts.js).
            'subjectLayouts' => ($row['subject_layouts'] ?? null) ? json_decode((string) $row['subject_layouts']) : new \stdClass(),
            'yearStarted' => $row['year_started'] !== null ? (int) $row['year_started'] : null,
            'isPublic' => (bool) $row['is_public'],
            'shareToken' => $row['share_token'],
            // Mails opcionales (novedades, Wrapped). Por defecto todos están suscriptos.
            'emailNews' => $unsubscribed->fetchColumn() === false,
        ];
    }

    // Mapas { codigoCarrera: ... } que arma y lee el front: el planificador de
    // cuatrimestres (semesterPlans, ver assets/js/planner.js) y el orden de materias
    // (subjectLayouts, ver assets/js/subjectLayouts.js). El backend no interpreta el
    // contenido, solo controla que sea un objeto JSON de tamaño razonable.
    private static function encodeJsonMap(mixed $value, int $maxBytes, string $errorKey): string
    {
        if (!is_array($value)) {
            Response::error("invalid_{$errorKey}", 422);
        }
        $json = json_encode($value === [] ? new \stdClass() : $value, JSON_UNESCAPED_UNICODE);
        if ($json === false || strlen($json) > $maxBytes) {
            Response::error("{$errorKey}_too_large", 422);
        }
        return $json;
    }
}
