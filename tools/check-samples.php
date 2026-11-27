<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';

$parser = new App\Synchronkartei\HtmlParser();
$dir = dirname(__DIR__).'/var/samples/';
foreach (['film' => 'cast', 'episode' => 'cast', 'episodes' => 'episodes', 'role' => 'episodes', 'speaker' => 'filmography'] as $name => $method) {
    $result = $parser->$method(file_get_contents($dir.$name.'.html'));
    $count = count($name === 'speaker' ? $result['credits'] : $result);
    if ($count === 0) { throw new RuntimeException($name.' could not be parsed.'); }
    echo $name.': '.$count.PHP_EOL;
}
$film = $parser->cast(file_get_contents($dir.'film.html'));
if ($film[0]['actor'] !== 'Leonardo DiCaprio' || $film[0]['speaker'] !== 'Gerrit Schmidt-Foß') { throw new RuntimeException('Unexpected Inception cast.'); }
$episodes = $parser->episodes(file_get_contents($dir.'episodes.html'));
if (($episodes['S01E01']['path'] ?? '') !== '/serie/14603/episode/20666') { throw new RuntimeException('Episode mapping failed.'); }
echo 'Known cast and episode mapping verified.'.PHP_EOL;
