<?php
declare(strict_types=1);
namespace App\Infrastructure;

use Doctrine\DBAL\Connection;

final class StateStore
{
    public function __construct(private Connection $db) {}

    public function initialize(): void
    {
        $this->db->executeStatement('CREATE TABLE IF NOT EXISTS app_state (name VARCHAR(190) NOT NULL PRIMARY KEY, payload LONGTEXT NOT NULL, updated_at BIGINT NOT NULL)');
    }

    public function get(string $name, mixed $default = null): mixed
    {
        $value = $this->db->fetchOne('SELECT payload FROM app_state WHERE name = ?', [$name]);
        return $value === false ? $default : json_decode($value, true, 512, JSON_THROW_ON_ERROR);
    }

    public function set(string $name, mixed $value): void
    {
        $payload = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->db->transactional(function () use ($name, $payload): void {
            if ($this->db->fetchOne('SELECT name FROM app_state WHERE name = ?', [$name]) !== false) {
                $this->db->update('app_state', ['payload' => $payload, 'updated_at' => time()], ['name' => $name]);
            } else {
                $this->db->insert('app_state', ['name' => $name, 'payload' => $payload, 'updated_at' => time()]);
            }
        });
    }

    public function delete(string $name): void
    {
        $this->db->delete('app_state', ['name' => $name]);
    }
}
