<?php
declare(strict_types=1);
namespace App\Tests;

use App\Mapping\WikidataMapper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class MappingTest extends TestCase
{
    public function testExactBridgeWorksInBothDirectionsAndIgnoresDeprecatedClaims(): void
    {
        $claim = static fn ($value, $rank = 'normal') => ['rank' => $rank, 'mainsnak' => ['datavalue' => ['value' => $value]]];
        $http = new MockHttpClient(static function (string $method, string $url) use ($claim): MockResponse {
            parse_str(parse_url($url, PHP_URL_QUERY), $params);
            if ($params['action'] === 'query') {
                self::assertStringStartsWith('haswbstatement:', $params['srsearch']);
                self::assertStringNotContainsString(' OR ', $params['srsearch']);
                self::assertSame(1, substr_count($params['srsearch'], 'haswbstatement:'));
                return new MockResponse('{"query":{"search":[{"title":"Q189600"}]}}');
            }
            return new MockResponse(json_encode(['entities' => ['Q189600' => ['claims' => ['P3844' => [$claim('2129')], 'P345' => [$claim('tt0234215'), $claim('tt999999', 'deprecated')], 'P4947' => [$claim('604')]]]]]));
        });
        $mapper = new WikidataMapper($http, new ArrayAdapter());
        self::assertSame('2129', $mapper->toSynchronkartei('movie', ['imdb' => 'tt0234215', 'tmdb' => 604]));
        self::assertSame(['imdb' => 'tt0234215', 'tmdb' => '604'], $mapper->externalIds('movie', ['2129'])[2129]);
        self::assertNull($mapper->toSynchronkartei('movie', ['imdb' => 'tt0234215', 'tmdb' => 999]));
    }
}
