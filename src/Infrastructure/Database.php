<?php
declare(strict_types=1);
namespace App\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

final class Database
{
    public static function connect(string $url): Connection
    {
        return DriverManager::getConnection((new DsnParser(['mysql' => 'pdo_mysql', 'sqlite' => 'pdo_sqlite']))->parse($url));
    }
}
