<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Auth\Superadmin;
use App\Notifications\Concepts;
use App\Mail\DeliveryOutcomes;
use PDO;

// Envíos de mails del panel de admin, quién los recibió y quién se dio de baja
// (ver database/migrations/0019_email.sql). Fechas en UTC.
final class EmailRepository implements DeliveryOutcomes
{
    public const SUBJECT_MAX = 200;
    public const BODY_MAX = 10000;
    public const CTA_LABEL_MAX = 60;
    public const CTA_URL_MAX = 500;
    public const LIST_LIMIT = 30;

    // Lo que hace falta de cada destinatario para mandarle y para las variables.
    private const USER_COLUMNS = 'u.id, u.email, u.display_name, u.given_name, u.family_name, u.created_at';

    public function __construct(private PDO $pdo)
    {
    }

    // A quién le llega un envío a todos: cuentas reales (no el usuario del login de
    // prueba) que tienen prendida la categoría del envío en su canal (ver
    // Concepts::enabledSql). Por mail, además, sin direcciones bloqueadas; por push, con
    // al menos un dispositivo.
    private const AUDIENCE_WHERE = "u.google_sub <> '" . Superadmin::MOCK_SUB . "'
        AND u.email LIKE '%_@_%'";
    private const MAIL_WHERE = 'NOT EXISTS (SELECT 1 FROM email_suppressions es WHERE es.email = u.email)';
    private const PUSH_WHERE = 'EXISTS (SELECT 1 FROM push_subscriptions ps WHERE ps.user_id = u.id)';

    public const CHANNELS = ['mail', 'push'];
    // Push: título y texto cortos, como los muestra el celular.
    public const PUSH_TITLE_MAX = 80;
    public const PUSH_BODY_MAX = 250;

    // Qué pisa a qué cuando llegan varios avisos de SES para el mismo mail (pueden llegar
    // desordenados): una queja o un rebote valen más que "entregado", y "demorado" no pisa nada.
    private const OUTCOME_RANK = "FIELD(%s, 'delayed', 'delivered', 'rejected', 'bounced', 'complained')";

    // Filtros del panel para achicar un envío a todos. Cada opción es un pedazo de SQL
    // fijo: lo que manda el navegador solo elige la clave, nunca entra al SQL.
    // "Última vez que entró" usa last_seen_at (ver 0017_admin_metrics.sql).
    public const AUDIENCE_FILTERS = [
        'subjects' => [
            'any' => null,
            'none' => 'NOT EXISTS (SELECT 1 FROM enrollments e WHERE e.user_id = u.id)',
            'some' => 'EXISTS (SELECT 1 FROM enrollments e WHERE e.user_id = u.id)',
        ],
        'activity' => [
            'any' => null,
            'active_30' => 'COALESCE(u.last_seen_at, u.created_at) >= UTC_TIMESTAMP() - INTERVAL 30 DAY',
            'inactive_30' => 'COALESCE(u.last_seen_at, u.created_at) < UTC_TIMESTAMP() - INTERVAL 30 DAY',
            'inactive_90' => 'COALESCE(u.last_seen_at, u.created_at) < UTC_TIMESTAMP() - INTERVAL 90 DAY',
        ],
    ];

    /**
     * Deja solo filtros conocidos (y sin los "any"). null si no filtra nada.
     *
     * @return array<string,string>|null
     */
    public static function normalizeAudience(mixed $audience): ?array
    {
        if (is_string($audience)) {
            $audience = json_decode($audience, true);
        }
        if (!is_array($audience)) {
            return null;
        }
        $out = [];
        foreach (self::AUDIENCE_FILTERS as $key => $options) {
            $value = $audience[$key] ?? 'any';
            if (is_string($value) && isset($options[$value]) && $options[$value] !== null) {
                $out[$key] = $value;
            }
        }
        return $out === [] ? null : $out;
    }

    public static function isValidAudience(mixed $audience): bool
    {
        if ($audience === null) {
            return true;
        }
        if (!is_array($audience)) {
            return false;
        }
        foreach ($audience as $key => $value) {
            if (!isset(self::AUDIENCE_FILTERS[$key]) || !is_string($value) || !array_key_exists($value, self::AUDIENCE_FILTERS[$key])) {
                return false;
            }
        }
        return true;
    }

    private static function audienceWhere(?array $audience, string $channel = 'mail', string $category = Concepts::NEWS): string
    {
        $where = self::AUDIENCE_WHERE
            . ' AND ' . ($channel === 'push' ? self::PUSH_WHERE : self::MAIL_WHERE)
            . ' AND ' . Concepts::enabledSql($category, $channel === 'push' ? 'push' : 'mail');
        foreach (self::normalizeAudience($audience) ?? [] as $key => $value) {
            $where .= ' AND ' . self::AUDIENCE_FILTERS[$key][$value];
        }
        return $where;
    }

    public function audienceCount(?array $audience = null, string $channel = 'mail', string $category = Concepts::NEWS): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM users u WHERE ' . self::audienceWhere($audience, $channel, $category))->fetchColumn();
    }

    public function suppressedCount(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM email_suppressions')->fetchColumn();
    }

    public function isSuppressed(string $email): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM email_suppressions WHERE email = :email');
        $stmt->execute(['email' => $email]);
        return $stmt->fetchColumn() !== false;
    }

    public function suppress(string $email, string $reason, ?string $detail): void
    {
        // Una queja pisa a un rebote (es más grave); al revés, no.
        $this->pdo->prepare(
            "INSERT INTO email_suppressions (email, reason, detail) VALUES (:email, :reason, :detail)
             ON DUPLICATE KEY UPDATE detail = IF(VALUES(reason) = 'complaint' OR reason = 'bounce', VALUES(detail), detail),
                                     reason = IF(VALUES(reason) = 'complaint', 'complaint', reason)"
        )->execute(['email' => mb_substr($email, 0, 255), 'reason' => $reason, 'detail' => $detail]);
    }

    /** Quien marca un mail como spam queda dado de baja, como si hubiera tocado el link. */
    public function unsubscribeEmail(string $email): void
    {
        $this->pdo->prepare('INSERT IGNORE INTO email_unsubscribes (user_id) SELECT id FROM users WHERE email = :email')
            ->execute(['email' => $email]);
    }

    /** Lo que avisó SES de un mail. Si ya había un aviso "más fuerte", no lo pisa. */
    public function recordOutcome(int $campaignId, string $email, string $outcome, ?string $detail, string $atUtc): void
    {
        $this->pdo->prepare(
            'UPDATE email_deliveries SET outcome = :outcome, outcome_detail = :detail, outcome_at = :at
             WHERE campaign_id = :campaign AND email = :email
               AND (outcome IS NULL OR ' . sprintf(self::OUTCOME_RANK, 'outcome') . ' <= ' . sprintf(self::OUTCOME_RANK, ':outcome2') . ')'
        )->execute([
            'outcome' => $outcome,
            'outcome2' => $outcome,
            'detail' => $detail,
            'at' => $atUtc,
            'campaign' => $campaignId,
            'email' => $email,
        ]);
    }

    /**
     * Totales de los últimos $days días, para el resumen de arriba de la sección.
     *
     * @return array{sent:int, failed:int, delivered:int, bounced:int, complained:int, rejected:int, delayed:int, pending:int}
     */
    public function stats(int $days = 30): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
               SUM(status = 'sent') AS sent, SUM(status = 'failed') AS failed,
               SUM(outcome = 'delivered') AS delivered, SUM(outcome = 'bounced') AS bounced,
               SUM(outcome = 'complained') AS complained, SUM(outcome = 'rejected') AS rejected,
               SUM(outcome = 'delayed') AS `delayed`, SUM(status = 'sent' AND outcome IS NULL) AS pending
             FROM email_deliveries WHERE created_at >= UTC_TIMESTAMP() - INTERVAL :days DAY"
        );
        $stmt->execute(['days' => $days]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $out = [];
        foreach (['sent', 'failed', 'delivered', 'bounced', 'complained', 'rejected', 'delayed', 'pending'] as $key) {
            $out[$key] = (int) ($row[$key] ?? 0);
        }
        return $out;
    }

    /** Destinatarios de un envío con lo que pasó con cada uno (detalle del panel). */
    public function deliveries(int $campaignId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT d.email, d.user_id, d.status, d.error, d.outcome, d.outcome_detail, d.outcome_at, d.created_at,
                    u.display_name
             FROM email_deliveries d LEFT JOIN users u ON u.id = d.user_id
             WHERE d.campaign_id = :id
             ORDER BY ' . sprintf(self::OUTCOME_RANK, 'd.outcome') . ' DESC, d.status, d.email'
        );
        $stmt->execute(['id' => $campaignId]);
        return array_map(static fn (array $r): array => [
            'email' => $r['email'],
            'userId' => $r['user_id'] !== null ? (int) $r['user_id'] : null,
            'name' => $r['display_name'],
            'status' => $r['status'],
            'error' => $r['error'],
            'outcome' => $r['outcome'],
            'outcomeDetail' => $r['outcome_detail'],
            'outcomeAt' => $r['outcome_at'],
            'sentAt' => $r['created_at'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function unsubscribedCount(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM email_unsubscribes')->fetchColumn();
    }

    /**
     * Próximos destinatarios de un envío a todos: los que todavía no tienen renglón en
     * email_deliveries para ese envío (así, si el worker se corta, retoma donde quedó).
     *
     * @return list<array<string, mixed>> filas de users (USER_COLUMNS)
     */
    public function pendingRecipients(int $campaignId, int $limit, ?array $audience = null, string $channel = 'mail', string $category = Concepts::NEWS): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::USER_COLUMNS . ' FROM users u
             WHERE ' . self::audienceWhere($audience, $channel, $category) . '
               AND NOT EXISTS (SELECT 1 FROM email_deliveries d WHERE d.campaign_id = :campaign AND d.email = u.email)
             ORDER BY u.id
             LIMIT ' . max(1, $limit)
        );
        $stmt->execute(['campaign' => $campaignId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Usuarios para elegir en "Ver como" de la vista previa. */
    public function searchUsers(string $q, int $limit = 8): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, email, display_name FROM users
             WHERE google_sub <> '" . Superadmin::MOCK_SUB . "' AND (email LIKE :q1 OR display_name LIKE :q2)
             ORDER BY COALESCE(last_seen_at, created_at) DESC LIMIT " . max(1, $limit)
        );
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $stmt->execute(['q1' => $like, 'q2' => $like]);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'email' => (string) $r['email'],
            'name' => $r['display_name'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function findUserByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::USER_COLUMNS . ' FROM users u WHERE u.email = :email ORDER BY u.id LIMIT 1');
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findUser(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::USER_COLUMNS . ' FROM users u WHERE u.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    // Canal y categoría de una fila de email_campaigns (las de antes de 0028: mail de novedades).
    public static function channelOf(array $campaign): string
    {
        return ($campaign['channel'] ?? 'mail') === 'push' ? 'push' : 'mail';
    }

    public static function categoryOf(array $campaign): string
    {
        $category = (string) ($campaign['category'] ?? Concepts::NEWS);
        return in_array($category, Concepts::MANUAL, true) ? $category : Concepts::NEWS;
    }

    public function create(string $kind, array $data, string $status, string $scheduledAtUtc, int $adminId): int
    {
        $this->pdo->prepare(
            'INSERT INTO email_campaigns (kind, channel, category, subject, body, cta_label, cta_url, audience, status, scheduled_at, created_by)
             VALUES (:kind, :channel, :category, :subject, :body, :cta_label, :cta_url, :audience, :status, :scheduled_at, :created_by)'
        )->execute([
            'kind' => $kind,
            'channel' => $data['channel'] ?? 'mail',
            'category' => $data['category'] ?? Concepts::NEWS,
            'audience' => ($a = self::normalizeAudience($data['audience'] ?? null)) === null ? null : json_encode($a),
            'subject' => $data['subject'],
            'body' => $data['body'],
            'cta_label' => $data['ctaLabel'],
            'cta_url' => $data['ctaUrl'],
            'status' => $status,
            'scheduled_at' => $scheduledAtUtc,
            'created_by' => $adminId,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM email_campaigns WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function list(): array
    {
        $rows = $this->pdo->query(
            'SELECT c.*,
                    (SELECT MIN(t.email) FROM email_deliveries t WHERE c.kind = \'test\' AND t.campaign_id = c.id) AS test_email,
                    o.delivered, o.bounced, o.complained, o.rejected
             FROM email_campaigns c
             LEFT JOIN (
               SELECT campaign_id, SUM(outcome = \'delivered\') AS delivered, SUM(outcome = \'bounced\') AS bounced,
                      SUM(outcome = \'complained\') AS complained, SUM(outcome = \'rejected\') AS rejected
               FROM email_deliveries GROUP BY campaign_id
             ) o ON o.campaign_id = c.id
             ORDER BY c.id DESC LIMIT ' . self::LIST_LIMIT
        )->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'kind' => $r['kind'],
            'channel' => self::channelOf($r),
            'category' => self::categoryOf($r),
            'subject' => $r['subject'],
            'body' => $r['body'],
            'ctaLabel' => $r['cta_label'],
            'ctaUrl' => $r['cta_url'],
            'audience' => self::normalizeAudience($r['audience'] ?? null),
            'status' => $r['status'],
            'scheduledAt' => $r['scheduled_at'],
            'startedAt' => $r['started_at'],
            'finishedAt' => $r['finished_at'],
            'recipientsTotal' => (int) $r['recipients_total'],
            'sentCount' => (int) $r['sent_count'],
            'failedCount' => (int) $r['failed_count'],
            'testEmail' => $r['test_email'],
            'deliveredCount' => (int) ($r['delivered'] ?? 0),
            'bouncedCount' => (int) ($r['bounced'] ?? 0),
            'complainedCount' => (int) ($r['complained'] ?? 0),
            'rejectedCount' => (int) ($r['rejected'] ?? 0),
            'createdAt' => $r['created_at'],
        ], $rows);
    }

    /** Cancela un envío que todavía no terminó. Devuelve false si ya no se podía. */
    public function cancel(int $id): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE email_campaigns SET status = 'cancelled', finished_at = UTC_TIMESTAMP()
             WHERE id = :id AND kind = 'broadcast' AND status IN ('scheduled', 'sending')"
        );
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }

    public function status(int $id): ?string
    {
        $stmt = $this->pdo->prepare('SELECT status FROM email_campaigns WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : (string) $value;
    }

    /**
     * Toma el próximo envío a todos que ya tiene que salir (o uno que quedó a medias) y
     * lo marca "sending". Devuelve null si no hay ninguno.
     */
    public function claimDue(): ?array
    {
        $id = $this->pdo->query(
            "SELECT id FROM email_campaigns
             WHERE kind = 'broadcast'
               AND (status = 'sending' OR (status = 'scheduled' AND scheduled_at <= UTC_TIMESTAMP()))
             ORDER BY scheduled_at, id LIMIT 1"
        )->fetchColumn();
        if ($id === false) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            "UPDATE email_campaigns
             SET status = 'sending', started_at = COALESCE(started_at, UTC_TIMESTAMP()),
                 recipients_total = sent_count + failed_count + :pending
             WHERE id = :id AND status IN ('scheduled', 'sending')"
        );
        $campaign = $this->find((int) $id);
        $audience = self::normalizeAudience($campaign['audience'] ?? null);
        $stmt->execute(['id' => $id, 'pending' => $this->pendingCount((int) $id, $audience, self::channelOf($campaign), self::categoryOf($campaign))]);
        if ($stmt->rowCount() === 0 && $this->status((int) $id) !== 'sending') {
            return null; // lo cancelaron justo
        }
        return $this->find((int) $id);
    }

    private function pendingCount(int $campaignId, ?array $audience, string $channel, string $category): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM users u WHERE ' . self::audienceWhere($audience, $channel, $category) . '
               AND NOT EXISTS (SELECT 1 FROM email_deliveries d WHERE d.campaign_id = :campaign AND d.email = u.email)'
        );
        $stmt->execute(['campaign' => $campaignId]);
        return (int) $stmt->fetchColumn();
    }

    public function recordDelivery(int $campaignId, ?int $userId, string $email, ?string $error): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO email_deliveries (campaign_id, user_id, email, status, error)
             VALUES (:campaign, :user, :email, :status, :error)'
        );
        $stmt->execute([
            'campaign' => $campaignId,
            'user' => $userId,
            'email' => $email,
            'status' => $error === null ? 'sent' : 'failed',
            'error' => $error === null ? null : mb_substr($error, 0, 255),
        ]);
        if ($stmt->rowCount() === 0) {
            return;
        }
        $column = $error === null ? 'sent_count' : 'failed_count';
        $this->pdo->prepare("UPDATE email_campaigns SET {$column} = {$column} + 1 WHERE id = :id")->execute(['id' => $campaignId]);
    }

    public function finish(int $id, string $status): void
    {
        $this->pdo->prepare(
            "UPDATE email_campaigns SET status = :status, finished_at = UTC_TIMESTAMP()
             WHERE id = :id AND status IN ('scheduled', 'sending')"
        )->execute(['id' => $id, 'status' => $status]);
    }

    public function isUnsubscribed(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM email_unsubscribes WHERE user_id = :id');
        $stmt->execute(['id' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    public function unsubscribe(int $userId): void
    {
        $this->pdo->prepare('INSERT IGNORE INTO email_unsubscribes (user_id) SELECT id FROM users WHERE id = :id')
            ->execute(['id' => $userId]);
    }
}
