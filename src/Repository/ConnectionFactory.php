<?php
namespace App\Repository;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
class ConnectionFactory { public static function create(string $url): \Doctrine\DBAL\Connection { return DriverManager::getConnection((new DsnParser(['mysql'=>'pdo_mysql']))->parse($url)); } }
