<?php
declare(strict_types=1);

namespace DairyBooks;

use PDO;

final class Database
{
    public readonly PDO $pdo;
    private int $depth = 0;

    public function __construct(string $path = ':memory:')
    {
        $this->pdo = new PDO("sqlite:$path", options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000;');
        if ($path !== ':memory:') {
            $this->pdo->exec('PRAGMA journal_mode = WAL');
        }
        if (!$this->one("SELECT 1 FROM sqlite_master WHERE name = 'journal'")) {
            $this->pdo->exec((string) file_get_contents(__DIR__ . '/schema.sql'));
            foreach (Ledger::CHART as [$code, $name, $type]) {
                $this->insert('accounts', compact('code', 'name', 'type'));
            }
        }
    }

    /** @param array<mixed> $args @return list<array<string,mixed>> */
    public function all(string $sql, array $args = []): array
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return $st->fetchAll();
    }

    /** @param array<mixed> $args @return array<string,mixed>|null */
    public function one(string $sql, array $args = []): ?array
    {
        return $this->all($sql, $args)[0] ?? null;
    }

    /** @param array<mixed> $args */
    public function value(string $sql, array $args = []): mixed
    {
        $row = $this->one($sql, $args);
        return $row === null ? null : reset($row);
    }

    /** @param array<mixed> $args */
    public function run(string $sql, array $args = []): int
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return $st->rowCount();
    }

    /** @param array<string,mixed> $row */
    public function insert(string $table, array $row): int
    {
        $cols = array_keys($row);
        $this->run(
            sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(',', $cols), implode(',', array_fill(0, count($cols), '?'))),
            array_values($row),
        );
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Runs $work in one transaction, so a sale, its stock and its journal entry are saved together or not at all.
     * Nested calls join the outer transaction.
     *
     * @template T
     * @param callable():T $work
     * @return T
     */
    public function atomic(callable $work): mixed
    {
        if ($this->depth === 0) {
            $this->pdo->exec('BEGIN IMMEDIATE');
        }
        $this->depth++;
        try {
            $result = $work();
        } catch (\Throwable $e) {
            if (--$this->depth === 0) {
                $this->pdo->exec('ROLLBACK');
            }
            throw $e;
        }
        if (--$this->depth === 0) {
            $this->pdo->exec('COMMIT');
        }
        return $result;
    }
}
