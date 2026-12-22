<?php

declare(strict_types=1);

namespace Tests\Api;

use PHPUnit\Framework\TestCase;

// Pruebas de punta a punta contra un servidor corriendo con una base migrada y
// MOCK_AUTH_ENABLED=true. Ejemplo local:
//   MOCK_AUTH_ENABLED=true php -S 127.0.0.1:8001 -t public_html dev-router.php
//   API_TEST_URL=http://127.0.0.1:8001 vendor/bin/phpunit --testsuite api
// Escriben datos del usuario de prueba: no correrlas contra producción.
final class ApiTest extends TestCase
{
    private static string $base = '';
    private static string $cookieJar = '';

    public static function setUpBeforeClass(): void
    {
        self::$base = rtrim((string) getenv('API_TEST_URL'), '/');
        self::$cookieJar = tempnam(sys_get_temp_dir(), 'utn-api-test');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$cookieJar !== '' && is_file(self::$cookieJar)) {
            unlink(self::$cookieJar);
        }
    }

    protected function setUp(): void
    {
        if (self::$base === '') {
            $this->markTestSkipped('API_TEST_URL no está seteado.');
        }
    }

    /** @return array{status:int, headers:array<string,string>, body:mixed} */
    private function request(string $method, string $path, ?array $json = null, bool $withSession = true): array
    {
        $ch = curl_init(self::$base . $path);
        $headers = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$headers): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
        ]);
        if ($withSession) {
            curl_setopt($ch, CURLOPT_COOKIEFILE, self::$cookieJar);
            curl_setopt($ch, CURLOPT_COOKIEJAR, self::$cookieJar);
        }
        if ($json !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        }
        $raw = curl_exec($ch);
        $this->assertNotFalse($raw, 'No se pudo conectar a ' . self::$base . ': ' . curl_error($ch));
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return ['status' => $status, 'headers' => $headers, 'body' => json_decode((string) $raw, true)];
    }

    private function login(): array
    {
        $res = $this->request('POST', '/api/auth/mock-login');
        $this->assertSame(200, $res['status'], 'mock-login falló: ¿el servidor tiene MOCK_AUTH_ENABLED=true?');
        return $res['body']['user'];
    }

    public function testGuestBootstrap(): void
    {
        $res = $this->request('GET', '/api/bootstrap', null, false);
        $this->assertSame(200, $res['status']);
        $this->assertFalse($res['body']['authenticated']);
        $this->assertNotEmpty($res['body']['schemes']);
        $this->assertArrayNotHasKey('enrollments', $res['body']);
        $this->assertSame('no-store', $res['headers']['cache-control'] ?? null);
    }

    public function testPublicCatalogIsCacheable(): void
    {
        $careers = $this->request('GET', '/api/careers', null, false);
        $this->assertSame(200, $careers['status']);
        $codes = array_column($careers['body']['careers'], 'code');
        $this->assertContains('sistemas', $codes);
        $this->assertContains('S23', $codes);
        $this->assertStringContainsString('public', $careers['headers']['cache-control'] ?? '');

        $curriculum = $this->request('GET', '/api/careers/S23/curriculum', null, false);
        $this->assertSame(200, $curriculum['status']);
        $this->assertStringContainsString('s-maxage', $curriculum['headers']['cache-control'] ?? '');

        // Cada materia trae su código del SIU (para importar la historia académica).
        $sistemas = $this->request('GET', '/api/careers/sistemas/curriculum', null, false);
        $subjects = array_merge(...array_column($sistemas['body']['modules'], 'subjects'));
        $aga = array_values(array_filter($subjects, fn ($s) => $s['code'] === 'AGA'))[0] ?? null;
        $this->assertNotNull($aga);
        $this->assertSame(950701, $aga['siuCode']);

        // Sistemas trae el orden de Franja Morada además del oficial; Mecánica no trae
        // otro, y su orden base se llama como el plan que tiene cargado.
        $this->assertSame('Plan oficial', $sistemas['body']['metadata']['baseLayoutName']);
        $layouts = array_column($sistemas['body']['layouts'], null, 'id');
        $this->assertArrayHasKey('franja-morada', $layouts);
        $this->assertSame(['module' => 'g2', 'order' => 11], $layouts['franja-morada']['placements']['IyS']);
        $this->assertCount(35, $layouts['franja-morada']['placements']);
        $this->assertSame([], $curriculum['body']['layouts']);
        $this->assertSame('Franja Morada', $curriculum['body']['metadata']['baseLayoutName']);
    }

    public function testGuaraniExamDatesArePublic(): void
    {
        // Sin sesión (sirve en modo invitado). En CI la tabla está vacía: no se le
        // pega a Guaraní desde los tests.
        $res = $this->request('GET', '/api/guarani-exam-dates', null, false);
        $this->assertSame(200, $res['status']);
        $this->assertIsArray($res['body']['examDates']);
        $this->assertArrayHasKey('fetchedAt', $res['body']);
        $this->assertStringContainsString('public', $res['headers']['cache-control'] ?? '');
    }

    public function testPrivateEndpointsRequireSession(): void
    {
        $res = $this->request('GET', '/api/enrollments', null, false);
        $this->assertSame(401, $res['status']);
        $this->assertSame('no-store', $res['headers']['cache-control'] ?? null);
    }

    public function testEnrollmentLifecycle(): void
    {
        $user = $this->login();

        // Estado limpio por si una corrida anterior quedó a medias.
        $this->request('DELETE', '/api/enrollments/AM2');

        $created = $this->request('POST', '/api/enrollments', ['subjectCode' => 'AM2', 'schemeCode' => '2-partials']);
        $this->assertSame(201, $created['status']);
        $this->assertSame('Faltan notas', $created['body']['status']);

        $saved = $this->request('PUT', '/api/enrollments/AM2/results', [
            'partials' => ['1' => ['1' => 8], '2' => ['1' => 9]],
            'finals' => [],
            'checklist' => [],
        ]);
        $this->assertSame(200, $saved['status']);
        $this->assertSame('Promocionada', $saved['body']['status']);

        $boot = $this->request('GET', '/api/bootstrap');
        $this->assertTrue($boot['body']['authenticated']);
        $this->assertSame($user['id'], $boot['body']['user']['id']);
        $byCode = array_column($boot['body']['enrollments'], null, 'subjectCode');
        $this->assertSame('Promocionada', $byCode['AM2']['status'] ?? null);
        $this->assertSame(['1' => ['1' => 8], '2' => ['1' => 9]], $byCode['AM2']['partials']);

        // Un final guardado y después borrado en el modal llega en null y se elimina.
        $this->request('PUT', '/api/enrollments/AM2/results', [
            'partials' => ['1' => ['1' => 6], '2' => ['1' => 6]],
            'finals' => ['1' => ['grade' => 4, 'examDate' => '2026-07-10']],
            'checklist' => [],
        ]);
        $cleared = $this->request('PUT', '/api/enrollments/AM2/results', [
            'partials' => ['1' => ['1' => 6], '2' => ['1' => 6]],
            'finals' => ['1' => ['grade' => null, 'examDate' => null]],
            'checklist' => [],
        ]);
        $this->assertSame([], $cleared['body']['finals']);

        $override = $this->request('PATCH', '/api/enrollments/AM2/override', ['status' => 'Regularizada']);
        $this->assertSame('Regularizada', $override['body']['status']);

        $removed = $this->request('DELETE', '/api/enrollments/AM2');
        $this->assertSame(204, $removed['status']);
        $boot = $this->request('GET', '/api/bootstrap');
        $this->assertNotContains('AM2', array_column($boot['body']['enrollments'], 'subjectCode'));
    }

    public function testRetakeCountSurvivesRecursar(): void
    {
        $this->login();
        $this->request('DELETE', '/api/enrollments/F2');
        $this->request('PATCH', '/api/subject-retakes/F2', ['recursedCount' => 0]);

        $this->request('POST', '/api/enrollments', ['subjectCode' => 'F2', 'schemeCode' => '2-partials']);
        $res = $this->request('POST', '/api/enrollments/F2/recursar');
        $this->assertSame(200, $res['status']);
        $this->assertSame(1, $res['body']['recursedCount']);
        $this->assertFalse($res['body']['enrolled']);

        $retakes = $this->request('GET', '/api/subject-retakes');
        $this->assertSame(200, $retakes['status']);
        $this->assertStringContainsString('"F2"', json_encode($retakes['body']));

        $reset = $this->request('PATCH', '/api/subject-retakes/F2', ['recursedCount' => 0]);
        $this->assertSame(0, $reset['body']['recursedCount']);
    }

    public function testExamDatesLifecycle(): void
    {
        $this->login();
        foreach ($this->request('GET', '/api/exam-dates')['body']['examDates'] as $entry) {
            if ($entry['subjectCode'] === 'AM2') {
                $this->request('DELETE', '/api/exam-dates/' . $entry['id']);
            }
        }

        $first = $this->request('POST', '/api/exam-dates', [
            'subjectCode' => 'AM2', 'kind' => 'parcial', 'partialNumber' => 1, 'attemptNumber' => 2, 'date' => '2027-05-10',
        ]);
        $this->assertSame(201, $first['status']);
        $this->assertSame('parcial', $first['body']['kind']);
        $this->assertSame('2027-05-10', $first['body']['date']);

        // La misma instancia de parcial se pisa, no se duplica.
        $moved = $this->request('POST', '/api/exam-dates', [
            'subjectCode' => 'AM2', 'kind' => 'parcial', 'partialNumber' => 1, 'attemptNumber' => 2, 'date' => '2027-05-17',
        ]);
        $this->assertSame($first['body']['id'], $moved['body']['id']);
        $this->assertSame('2027-05-17', $moved['body']['date']);

        // Las fechas de final son las mesas de la inscripción (PUT /results), no de
        // la agenda: así el modal de la materia y la agenda ven lo mismo.
        $final = $this->request('POST', '/api/exam-dates', ['subjectCode' => 'AM2', 'kind' => 'final', 'date' => '2027-07-20']);
        $this->assertSame(422, $final['status']);

        $list = $this->request('GET', '/api/exam-dates');
        $mine = array_values(array_filter($list['body']['examDates'], fn ($e) => $e['subjectCode'] === 'AM2'));
        $this->assertSame(['2027-05-17'], array_column($mine, 'date'));

        $bad = $this->request('POST', '/api/exam-dates', ['subjectCode' => 'AM2', 'kind' => 'parcial', 'partialNumber' => 1, 'attemptNumber' => 4, 'date' => '2027-05-10']);
        $this->assertSame(422, $bad['status']);
        $bad = $this->request('POST', '/api/exam-dates', ['subjectCode' => 'AM2', 'kind' => 'final', 'date' => '2027-02-30']);
        $this->assertSame(422, $bad['status']);

        $this->assertSame(204, $this->request('DELETE', '/api/exam-dates/' . $first['body']['id'])['status']);
        $this->assertSame(404, $this->request('DELETE', '/api/exam-dates/' . $first['body']['id'])['status']);
        $this->assertSame(401, $this->request('GET', '/api/exam-dates', null, false)['status']);
    }

    public function testClassScheduleLifecycle(): void
    {
        $this->login();

        $all = $this->request('PUT', '/api/class-schedule', ['subjects' => [
            ['subjectCode' => 'AM2', 'commission' => 'Z2005', 'campus' => 'Campus', 'sessions' => [
                ['weekday' => 0, 'start' => '8:30', 'end' => '12:30'],
            ]],
            ['subjectCode' => 'F2', 'sessions' => [
                ['weekday' => 0, 'start' => '14:15', 'end' => '18:15'],
                ['weekday' => 2, 'start' => '14:15', 'end' => '16:45'],
            ]],
        ]]);
        $this->assertSame(200, $all['status']);
        $this->assertCount(3, $all['body']['sessions']);
        $am2 = array_values(array_filter($all['body']['sessions'], fn ($s) => $s['subjectCode'] === 'AM2'))[0];
        $this->assertSame(['08:30', '12:30', 'Z2005', 'Campus'], [$am2['start'], $am2['end'], $am2['commission'], $am2['campus']]);

        // Editar una materia reemplaza solo sus filas.
        $one = $this->request('PUT', '/api/class-schedule/F2', ['commission' => 'Z1643', 'sessions' => [
            ['weekday' => 3, 'start' => '19:00', 'end' => '22:15'],
        ]]);
        $this->assertSame(200, $one['status']);
        $f2 = array_values(array_filter($one['body']['sessions'], fn ($s) => $s['subjectCode'] === 'F2'));
        $this->assertCount(1, $f2);
        $this->assertSame([3, 'Z1643'], [$f2[0]['weekday'], $f2[0]['commission']]);
        $this->assertCount(2, $this->request('GET', '/api/class-schedule')['body']['sessions']);

        $this->assertSame(422, $this->request('PUT', '/api/class-schedule/F2', ['sessions' => [['weekday' => 6, 'start' => '08:30', 'end' => '09:15']]])['status']);
        $this->assertSame(422, $this->request('PUT', '/api/class-schedule/F2', ['sessions' => [['weekday' => 1, 'start' => '10:00', 'end' => '09:15']]])['status']);
        $this->assertSame(422, $this->request('PUT', '/api/class-schedule/NOEXISTE', ['sessions' => []])['status']);

        // Sin filas, la materia sale del horario.
        $this->request('PUT', '/api/class-schedule/F2', ['sessions' => []]);
        $this->request('PUT', '/api/class-schedule/AM2', ['sessions' => []]);
        $this->assertSame([], $this->request('GET', '/api/class-schedule')['body']['sessions']);
        $this->assertSame(401, $this->request('GET', '/api/class-schedule', null, false)['status']);
    }

    public function testRejectsUnknownSubject(): void
    {
        $this->login();
        $res = $this->request('POST', '/api/enrollments', ['subjectCode' => 'NO-EXISTE', 'schemeCode' => '2-partials']);
        $this->assertGreaterThanOrEqual(400, $res['status']);
        $this->assertLessThan(500, $res['status']);
    }

    // Volver a privado tiene que cortar el acceso al perfil público (y a su progreso)
    // y revocar el link: antes, isPublic=false tiraba un 500 y el perfil seguía público.
    public function testMakingProfilePrivateRevokesPublicAccess(): void
    {
        $this->login();

        $public = $this->request('PATCH', '/api/preferences', ['isPublic' => true]);
        $this->assertSame(200, $public['status']);
        $token = $public['body']['shareToken'];
        $this->assertNotEmpty($token);
        $this->assertSame(200, $this->request('GET', "/api/public/{$token}", null, false)['status']);

        $private = $this->request('PATCH', '/api/preferences', ['isPublic' => false]);
        $this->assertSame(200, $private['status']);
        $this->assertFalse($private['body']['isPublic']);
        $this->assertNull($private['body']['shareToken']);

        $this->assertSame(404, $this->request('GET', "/api/public/{$token}", null, false)['status']);
        $this->assertSame(404, $this->request('GET', "/api/public/{$token}/progress/sistemas", null, false)['status']);

        // Volver a hacerlo público da un link nuevo; el viejo sigue muerto.
        $again = $this->request('PATCH', '/api/preferences', ['isPublic' => true]);
        $this->assertNotSame($token, $again['body']['shareToken']);
        $this->assertSame(404, $this->request('GET', "/api/public/{$token}", null, false)['status']);
        $this->assertSame(200, $this->request('GET', "/api/public/{$again['body']['shareToken']}", null, false)['status']);

        $this->request('PATCH', '/api/preferences', ['isPublic' => false]);
    }

    public function testBooleanPreferencesCanBeTurnedOff(): void
    {
        $this->login();
        $res = $this->request('PATCH', '/api/preferences', ['showCorrelativas' => false, 'showStatus' => false]);
        $this->assertSame(200, $res['status']);
        $this->assertFalse($res['body']['showCorrelativas']);
        $this->assertFalse($res['body']['showStatus']);

        $invalid = $this->request('PATCH', '/api/preferences', ['isPublic' => 'false']);
        $this->assertSame(422, $invalid['status']);

        $this->request('PATCH', '/api/preferences', ['showCorrelativas' => true, 'showStatus' => true]);
    }

    public function testSubjectLayoutsPreferenceRoundTrip(): void
    {
        $this->login();
        $layouts = ['sistemas' => ['selected' => 'franja-morada'], 'S23' => ['selected' => 'propio']];
        $res = $this->request('PATCH', '/api/preferences', ['subjectLayouts' => $layouts]);
        $this->assertSame(200, $res['status']);
        // assertEquals: la columna JSON de MySQL devuelve las claves ordenadas.
        $this->assertEquals($layouts, $res['body']['subjectLayouts']);

        $invalid = $this->request('PATCH', '/api/preferences', ['subjectLayouts' => 'oficial']);
        $this->assertSame(422, $invalid['status']);

        $this->request('PATCH', '/api/preferences', ['subjectLayouts' => []]);
    }
    public function testEventsAcceptOnlyKnownNames(): void
    {
        $guest = $this->request('POST', '/api/events', ['name' => 'wrapped_view'], false);
        $this->assertSame(204, $guest['status']);

        $this->login();
        $this->assertSame(204, $this->request('POST', '/api/events', ['name' => 'siu_import'])['status']);
        $invalid = $this->request('POST', '/api/events', ['name' => 'cualquier_cosa']);
        $this->assertSame(422, $invalid['status']);
    }

    public function testAdminPanelIsHiddenFromNonAdmins(): void
    {
        foreach (['/api/admin/overview', '/api/admin/users', '/api/admin/users/1', '/api/admin/wrapped-profiles'] as $path) {
            $this->assertSame(404, $this->request('GET', $path, null, false)['status'], $path);
        }
        $this->assertSame(404, $this->request('POST', '/api/admin/guarani-fetch', [], false)['status']);
        $this->assertSame(404, $this->request('GET', '/api/admin/feedback', null, false)['status']);
        $this->assertSame(404, $this->request('PATCH', '/api/admin/feedback/1', ['status' => 'done'], false)['status']);
        $this->assertSame(404, $this->request('GET', '/api/admin/mail', null, false)['status']);
        $this->assertSame(404, $this->request('POST', '/api/admin/mail/test', ['to' => 'a@b.c'], false)['status']);
        $this->assertSame(404, $this->request('POST', '/api/admin/mail/broadcast', [], false)['status']);
        $this->assertSame(404, $this->request('GET', '/api/admin/mail/audience', null, false)['status']);
        $this->assertSame(404, $this->request('GET', '/api/admin/mail/users?q=ab', null, false)['status']);
    }

    public function testAdminUserDetail(): void
    {
        $user = $this->login();
        $res = $this->request('GET', '/api/admin/users/' . $user['id']);
        if (empty($user['isSuperadmin'])) {
            $this->assertSame(404, $res['status']);
            return;
        }
        $this->assertSame(200, $res['status']);
        $body = $res['body'];
        $this->assertSame($user['id'], $body['id']);
        foreach (['email', 'careers', 'usage', 'activity', 'events', 'sessions', 'mails', 'feedback', 'emailNews'] as $key) {
            $this->assertArrayHasKey($key, $body);
        }
        $this->assertCount(12, $body['activity']['weekly']);
        $this->assertNotEmpty($body['sessions'], 'la sesión de este test tiene que aparecer');
        $this->assertArrayNotHasKey('ip', $body['sessions'][0]);
        $this->assertSame(404, $this->request('GET', '/api/admin/users/999999999')['status']);
    }

    public function testEmailNewsPreferenceAndUnsubscribeLink(): void
    {
        $this->login();
        $this->assertTrue($this->request('GET', '/api/preferences')['body']['emailNews']);
        $off = $this->request('PATCH', '/api/preferences', ['emailNews' => false]);
        $this->assertSame(200, $off['status']);
        $this->assertFalse($off['body']['emailNews']);
        $this->assertSame(422, $this->request('PATCH', '/api/preferences', ['emailNews' => 'no'])['status']);
        $this->assertTrue($this->request('PATCH', '/api/preferences', ['emailNews' => true])['body']['emailNews']);

        // Sin MAIL_SNS_TOPIC_ARN (como en CI) la ruta de avisos de SES no existe.
        $this->assertSame(404, $this->request('POST', '/api/mail/ses-events', ['Type' => 'Notification'], false)['status']);

        // Un link de baja adulterado no da de baja a nadie.
        $this->assertSame(400, $this->request('GET', '/api/mail/unsubscribe?u=1&t=nada', null, false)['status']);
        $this->assertSame(400, $this->request('POST', '/api/mail/unsubscribe?u=1&t=nada', [], false)['status']);
    }

    public function testAdminMail(): void
    {
        $user = $this->login();
        $index = $this->request('GET', '/api/admin/mail');
        if (empty($user['isSuperadmin'])) {
            $this->assertSame(404, $index['status']);
            return;
        }
        $this->assertSame(200, $index['status']);
        foreach (['enabled', 'from', 'audience', 'unsubscribed', 'campaigns'] as $key) {
            $this->assertArrayHasKey($key, $index['body']);
        }

        $content = ['subject' => 'Prueba del test', 'body' => "Hola {nombre},\n\nEsto es una **prueba**.", 'ctaLabel' => 'Abrir', 'ctaUrl' => 'https://app.utntracker.com.ar/'];
        $preview = $this->request('POST', '/api/admin/mail/preview', $content);
        $this->assertSame(200, $preview['status']);
        $this->assertStringContainsString('<strong>prueba</strong>', $preview['body']['html']);
        $this->assertSame(422, $this->request('POST', '/api/admin/mail/preview', ['subject' => '', 'body' => 'x'])['status']);
        $this->assertSame(422, $this->request('POST', '/api/admin/mail/preview', array_merge($content, ['ctaUrl' => 'javascript:1']))['status']);
        $unknown = $this->request('POST', '/api/admin/mail/preview', array_merge($content, ['subject' => 'Hola {nombres}']));
        $this->assertSame(422, $unknown['status']);
        $this->assertSame('{nombres}', $unknown['body']['detail'] ?? null);
        $this->assertNotEmpty($index['body']['variables']);

        // Variables con los datos de otro usuario ("Ver como").
        $vars = array_merge($content, ['subject' => '{nombre}: {materias_aprobadas|0} de {materias_totales|?} ({anio})', 'previewUserId' => $user['id']]);
        $withVars = $this->request('POST', '/api/admin/mail/preview', $vars);
        $this->assertSame(200, $withVars['status']);
        $this->assertMatchesRegularExpression('/^\\S+: \\d+ de (\\d+|\\?) \\(\\d{4}\\)$/u', $withVars['body']['subject']);
        $this->assertSame($user['id'], $withVars['body']['previewUser']['id']);
        $this->assertSame(422, $this->request('POST', '/api/admin/mail/preview', array_merge($content, ['previewUserId' => 999999999]))['status']);
        $this->assertSame(200, $this->request('GET', '/api/admin/mail/users?q=example')['status']);

        // Filtros de a quién le llega.
        $all = $this->request('GET', '/api/admin/mail/audience')['body']['count'];
        $none = $this->request('GET', '/api/admin/mail/audience?subjects=none')['body']['count'];
        $some = $this->request('GET', '/api/admin/mail/audience?subjects=some')['body']['count'];
        $this->assertSame($all, $none + $some);
        $this->assertSame(422, $this->request('GET', '/api/admin/mail/audience?subjects=drop')['status']);

        // Con MAIL_ENABLED apagado (CI) el mail se anota en el log y cuenta como enviado.
        $this->assertSame(422, $this->request('POST', '/api/admin/mail/test', $content + ['to' => 'no-es-mail'])['status']);
        $test = $this->request('POST', '/api/admin/mail/test', $content + ['to' => 'prueba@example.com']);
        $this->assertSame(201, $test['status']);
        $detail = $this->request('GET', '/api/admin/mail/' . $test['body']['id']);
        $this->assertSame(200, $detail['status']);
        $this->assertSame('prueba@example.com', $detail['body']['deliveries'][0]['email'] ?? null);
        $this->assertSame('sent', $detail['body']['deliveries'][0]['status'] ?? null);
        $this->assertSame(404, $this->request('GET', '/api/admin/mail/999999999')['status']);
        $stats = $this->request('GET', '/api/admin/mail')['body']['stats'];
        $this->assertGreaterThanOrEqual(1, $stats['sent']);

        $future = gmdate('Y-m-d\TH:i:s\Z', time() + 86400 * 30);
        $this->assertSame(422, $this->request('POST', '/api/admin/mail/broadcast', $content + ['scheduledAt' => '2099-01-01T00:00:00Z'])['status']);
        $this->assertSame(422, $this->request('POST', '/api/admin/mail/broadcast', $content + ['scheduledAt' => $future, 'audience' => ['subjects' => 'x']])['status']);
        $broadcast = $this->request('POST', '/api/admin/mail/broadcast', $content + ['scheduledAt' => $future, 'audience' => ['subjects' => 'none', 'activity' => 'any']]);
        $this->assertSame(201, $broadcast['status']);
        $this->assertSame($none, $broadcast['body']['audience']);
        $id = $broadcast['body']['id'];

        $list = $this->request('GET', '/api/admin/mail')['body']['campaigns'];
        $found = array_values(array_filter($list, fn ($c) => $c['id'] === $id))[0] ?? null;
        $this->assertSame('scheduled', $found['status'] ?? null);
        $this->assertSame(['subjects' => 'none'], $found['audience'] ?? null);

        $this->assertSame(204, $this->request('POST', "/api/admin/mail/{$id}/cancel")['status']);
        $this->assertSame(409, $this->request('POST', "/api/admin/mail/{$id}/cancel")['status']);
        $this->assertSame(404, $this->request('POST', '/api/admin/mail/999999999/cancel')['status']);
    }

    public function testFeedbackRequiresSessionAndValidates(): void
    {
        $guest = $this->request('POST', '/api/feedback', ['kind' => 'idea', 'message' => 'Una idea para la app'], false);
        $this->assertSame(401, $guest['status']);

        $this->login();
        $this->assertSame(422, $this->request('POST', '/api/feedback', ['kind' => 'spam', 'message' => 'Una idea para la app'])['status']);
        $this->assertSame(422, $this->request('POST', '/api/feedback', ['kind' => 'idea', 'message' => 'corto'])['status']);
        $this->assertSame(422, $this->request('POST', '/api/feedback', ['kind' => 'idea', 'message' => str_repeat('x', 2001)])['status']);

        $ok = $this->request('POST', '/api/feedback', [
            'kind' => 'bug',
            'message' => "No se actualiza el estado\nal cargar el final",
            'appVersion' => '89',
            'device' => 'mobile',
            'careerCode' => 'sistemas',
        ]);
        // 429 si este usuario de prueba ya mandó 5 en las últimas 24 h (corridas repetidas).
        $this->assertContains($ok['status'], [201, 429]);
        if ($ok['status'] === 201) {
            $this->assertIsInt($ok['body']['id']);
        }
    }

    // El usuario de prueba es admin solo si el servidor corre con
    // SUPERADMIN_GOOGLE_SUBS=mock-dev-user y SUPERADMIN_ALLOW_MOCK=true (docker-compose.dev.yml).
    public function testAdminOverviewAndUsers(): void
    {
        $user = $this->login();
        $overview = $this->request('GET', '/api/admin/overview');
        if (empty($user['isSuperadmin'])) {
            $this->assertSame(404, $overview['status']);
            return;
        }
        $this->assertSame(200, $overview['status']);
        $this->assertSame('no-store', $overview['headers']['cache-control'] ?? null);
        foreach (['totals', 'weekly', 'cohorts', 'careers', 'features', 'events', 'topSubjects', 'topRetakes', 'devices', 'guarani'] as $key) {
            $this->assertArrayHasKey($key, $overview['body']);
        }
        $this->assertCount(26, $overview['body']['weekly']);
        $this->assertGreaterThanOrEqual(1, $overview['body']['totals']['active1']);

        $users = $this->request('GET', '/api/admin/users?q=' . urlencode($user['email']) . '&sort=last_seen');
        $this->assertSame(200, $users['status']);
        $this->assertSame($user['email'], $users['body']['users'][0]['email'] ?? null);
        $this->assertArrayNotHasKey('google_sub', $users['body']['users'][0]);

        $this->request('POST', '/api/feedback', ['kind' => 'idea', 'message' => 'Idea desde el test del panel']);
        $feedback = $this->request('GET', '/api/admin/feedback?status=');
        $this->assertSame(200, $feedback['status']);
        $item = $feedback['body']['items'][0] ?? null;
        $this->assertNotNull($item);
        $this->assertSame($user['email'], $item['userEmail']);
        $this->assertArrayHasKey('new', $feedback['body']['counts']);
        $this->assertSame(1, $feedback['body']['page']);

        $path = '/api/admin/feedback/' . $item['id'];
        $this->assertSame(422, $this->request('PATCH', $path, ['status' => 'cualquiera'])['status']);
        $this->assertSame(422, $this->request('PATCH', $path, ['githubIssueUrl' => 'https://evil.com/x'])['status']);
        $url = 'https://github.com/Duplino/UTN-Tracker/issues/1';
        $this->assertSame(204, $this->request('PATCH', $path, ['status' => 'planned', 'githubIssueUrl' => $url])['status']);
        $planned = $this->request('GET', '/api/admin/feedback?status=planned');
        $found = array_values(array_filter($planned['body']['items'], fn ($f) => $f['id'] === $item['id']))[0] ?? null;
        $this->assertSame($url, $found['githubIssueUrl'] ?? null);
        $this->assertSame(404, $this->request('PATCH', '/api/admin/feedback/999999999', ['status' => 'done'])['status']);
    }

    public function testAdminWrappedProfiles(): void
    {
        $user = $this->login();
        $res = $this->request('GET', '/api/admin/wrapped-profiles');
        if (empty($user['isSuperadmin'])) {
            $this->assertSame(404, $res['status']);
            return;
        }
        $this->assertSame(200, $res['status']);
        $this->assertSame([0.5, 0.75], $res['body']['shares']);
        $this->assertCount(7, $res['body']['profiles']);
        foreach ($res['body']['profiles'] as $profile) {
            $this->assertCount(2, $profile['counts']);
        }
        // Cada umbral reparte a los mismos usuarios entre los perfiles.
        $sums = [0, 0];
        foreach ($res['body']['profiles'] as $profile) {
            $sums[0] += $profile['counts'][0];
            $sums[1] += $profile['counts'][1];
        }
        $this->assertSame($sums[0], $sums[1]);
        $this->assertSame($res['body']['withData'], $sums[1]);
    }

    // Va al final: borra al usuario de prueba (el próximo mock-login lo vuelve a crear).
    public function testAccountExportAndDelete(): void
    {
        $user = $this->login();

        $export = $this->request('GET', '/api/account/export');
        $this->assertSame(200, $export['status']);
        $this->assertStringContainsString('attachment', $export['headers']['content-disposition'] ?? '');
        $this->assertSame('utn-tracker-export', $export['body']['format']);
        $this->assertSame($user['email'], $export['body']['user']['email']);
        $this->assertIsArray($export['body']['enrollments']);
        $this->assertArrayNotHasKey('endpoint', $export['body']['notifications']['push_devices'][0] ?? []);

        $wrong = $this->request('DELETE', '/api/account', ['confirm' => 'otra@persona.com']);
        $this->assertSame(422, $wrong['status']);
        $this->assertSame(200, $this->request('GET', '/api/account/export')['status'], 'no tendría que haberla borrado');

        $ok = $this->request('DELETE', '/api/account', ['confirm' => strtoupper($user['email'])]);
        $this->assertSame(204, $ok['status']);
        $this->assertFalse($this->request('GET', '/api/auth/me')['body']['authenticated']);
        $this->assertSame(401, $this->request('GET', '/api/account/export')['status']);

        $again = $this->login();
        $this->assertNotSame($user['id'], $again['id'], 'el mock-login crea una cuenta nueva');
    }
}
