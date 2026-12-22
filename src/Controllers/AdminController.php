<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Superadmin;
use App\Guarani\ExamDateFetcher;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\AdminMetricsRepository;
use App\Repositories\AdminUserRepository;
use App\Wrapped\WrappedProfile;
use App\Wrapped\WrappedProfileReport;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

// Panel de superadmin (/admin.html): solo lectura, salvo el botón que trae las mesas
// de Guaraní. Todas las rutas responden 404 a quien no está en SUPERADMIN_GOOGLE_SUBS
// (ver App\Auth\Superadmin) y cada consulta queda en admin_audit_log.
final class AdminController
{
    // Mínimo entre dos corridas del scraper, para no castigar al servidor de la UTN.
    public const FETCH_COOLDOWN_SECONDS = 300;

    public function __construct(private PDO $pdo)
    {
    }

    public function overview(Request $request): void
    {
        $admin = Superadmin::require($this->pdo);
        $repo = new AdminMetricsRepository($this->pdo);
        $repo->audit((int) $admin['id'], 'overview');

        $today = new DateTimeImmutable('today', new DateTimeZone('America/Argentina/Buenos_Aires'));
        Response::json([
            'generatedAt' => date('c'),
            'totals' => $repo->totals(),
            // Las semanas se cortan con la fecha de la base (en UTC, como todas sus fechas).
            'weekly' => $repo->weekly(new DateTimeImmutable((string) $this->pdo->query('SELECT CURDATE()')->fetchColumn())),
            'cohorts' => $repo->cohorts(),
            'careers' => $repo->careers(),
            'features' => $repo->features(),
            'events' => $repo->events(),
            'topSubjects' => $repo->topSubjectsThisYear((int) $today->format('Y')),
            'topRetakes' => $repo->topRetakes(),
            'devices' => $repo->devices(),
            'guarani' => $repo->guaraniHealth() + ['cooldownSeconds' => self::FETCH_COOLDOWN_SECONDS],
            'version' => self::appVersion(),
        ]);
    }

    // Wrapped: cuántos usuarios caen en cada perfil del año, con el umbral de
    // "Promoción serial" actual (50%) y uno más exigente (75%), para comparar. Se calcula al pedirlo.
    public function wrappedProfiles(Request $request): void
    {
        $admin = Superadmin::require($this->pdo);
        (new AdminMetricsRepository($this->pdo))->audit((int) $admin['id'], 'wrapped_profiles');
        $now = new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires'));
        Response::json((new WrappedProfileReport($this->pdo))->build(WrappedProfile::year($now), [WrappedProfile::PROMO_SHARE, 0.75]));
    }

    public function users(Request $request): void
    {
        $admin = Superadmin::require($this->pdo);
        $query = trim(mb_substr((string) $request->query('q', ''), 0, 100));
        $sort = (string) $request->query('sort', 'created');
        if (!in_array($sort, ['created', 'last_seen', 'enrollments', 'name'], true)) {
            $sort = 'created';
        }
        $page = max(1, (int) $request->query('page', 1));

        $repo = new AdminMetricsRepository($this->pdo);
        $repo->audit((int) $admin['id'], 'users', "q={$query} sort={$sort} page={$page}");
        Response::json($repo->users($query, $sort, $page));
    }

    // Ficha de un usuario: cuenta, carreras, uso, actividad, sesiones, mails y pedidos.
    public function user(Request $request, array $params): void
    {
        $admin = Superadmin::require($this->pdo);
        $id = (int) ($params['id'] ?? 0);
        (new AdminMetricsRepository($this->pdo))->audit((int) $admin['id'], 'user', "id={$id}");

        $today = new DateTimeImmutable((string) $this->pdo->query('SELECT CURDATE()')->fetchColumn());
        $user = $id > 0 ? (new AdminUserRepository($this->pdo))->find($id, $today) : null;
        if ($user === null) {
            Response::json(['error' => 'not_found'], 404);
        }
        Response::json($user);
    }

    public function fetchGuarani(Request $request): void
    {
        $admin = Superadmin::require($this->pdo);
        $repo = new AdminMetricsRepository($this->pdo);

        $since = $repo->secondsSinceLastFetchRun();
        if ($since !== null && $since < self::FETCH_COOLDOWN_SECONDS) {
            Response::json(['error' => 'cooldown', 'retryAfter' => self::FETCH_COOLDOWN_SECONDS - $since], 429);
        }

        $repo->audit((int) $admin['id'], 'guarani_fetch');
        // Cada carrera puede tardar hasta 60 s si Guaraní anda lento (ver ExamDateScraper::fetch).
        set_time_limit(300);
        $result = (new ExamDateFetcher($this->pdo))->run('admin', (int) $admin['id']);
        if (!empty($result['busy'])) {
            Response::json(['error' => 'busy'], 409);
        }
        Response::json($result + ['guarani' => $repo->guaraniHealth() + ['cooldownSeconds' => self::FETCH_COOLDOWN_SECONDS]]);
    }

    /** Versión desplegada (public_html/version.json, lo genera el build). */
    private static function appVersion(): ?array
    {
        $path = dirname(__DIR__, 2) . '/public_html/version.json';
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        return is_array($data) ? $data : null;
    }
}
