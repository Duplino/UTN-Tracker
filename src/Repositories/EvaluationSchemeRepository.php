<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Domain\SchemeStructure;
use PDO;

final class EvaluationSchemeRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(): array
    {
        $stmt = $this->pdo->query('SELECT id, code, name, config FROM evaluation_schemes ORDER BY id');
        return array_map([$this, 'hydrate'], $stmt->fetchAll());
    }

    public function findByCode(string $code): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, code, name, config FROM evaluation_schemes WHERE code = :code');
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();
        return $row ? $this->hydrate($row) : null;
    }

    /**
     * Como findByCode, pero un código canónico "custom-…" (una estructura armada por
     * el alumno que no coincide con ningún esquema precargado) se crea la primera vez
     * que alguien lo usa. null si el código no existe ni es un "custom-…" válido.
     */
    public function resolve(string $code): ?array
    {
        $scheme = $this->findByCode($code);
        if ($scheme !== null) {
            return $scheme;
        }
        $structure = SchemeStructure::fromCode($code);
        if ($structure === null) {
            return null;
        }
        $this->pdo->prepare('INSERT IGNORE INTO evaluation_schemes (code, name, config) VALUES (:code, :name, :config)')
            ->execute([
                'code' => $code,
                'name' => SchemeStructure::describe($structure),
                'config' => json_encode(SchemeStructure::toConfig($structure), JSON_THROW_ON_ERROR),
            ]);
        return $this->findByCode($code);
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, code, name, config FROM evaluation_schemes WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? $this->hydrate($row) : null;
    }

    private function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'code' => $row['code'],
            'name' => $row['name'],
            'config' => json_decode((string) $row['config'], true),
        ];
    }
}
