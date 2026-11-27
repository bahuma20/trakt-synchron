<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$mapper = new App\Mapping\WikidataMapper(
    Symfony\Component\HttpClient\HttpClient::create(['headers' => ['User-Agent' => 'TraktSynchron/1.0 (private single-user application)'], 'timeout' => 20]),
    new Symfony\Component\Cache\Adapter\ArrayAdapter(),
);
$ids = $mapper->externalIds('movie', ['2129']);
if (($ids[2129]['imdb'] ?? '') !== 'tt0234215') { throw new RuntimeException('Known ID bridge not found.'); }
echo 'Synchronkartei 2129 -> IMDb tt0234215 verified.'.PHP_EOL;
