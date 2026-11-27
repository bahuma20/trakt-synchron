<?php
declare(strict_types=1);
namespace App\Tests;

use App\Exception\RateLimitException;
use App\Mapping\{WikidataMapper, WikidataRequestGate};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\{LockFactory, Store\InMemoryStore};

final class WikidataBatchTest extends TestCase
{
    public function test1400RolesUseCombinedQueriesAndCacheAcrossSpeakersAndOrder(): void
    {
        $searches = $entityCalls = 0;
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$searches, &$entityCalls): MockResponse {
            parse_str($method === 'POST' ? $options['body'] : parse_url($url, PHP_URL_QUERY), $params);
            if ($params['action'] === 'query') {
                ++$searches;
                self::assertStringStartsWith('haswbstatement:', $params['srsearch']);
                self::assertStringNotContainsString(' OR ', $params['srsearch']);
                preg_match_all('/(?:^haswbstatement:|\|)(P3844|P4834)=(\d+)/', $params['srsearch'], $matches, PREG_SET_ORDER);
                self::assertLessThanOrEqual(100, count($matches));
                $results = [];
                foreach ($matches as $match) { $results[] = ['title' => 'Q'.($match[1] === 'P4834' ? '2' : '1').$match[2]]; }
                return new MockResponse(json_encode(['query' => ['search' => $results]]));
            }
            ++$entityCalls;
            $ids = explode('|', $params['ids']);
            self::assertLessThanOrEqual(50, count($ids));
            $entities = [];
            foreach ($ids as $id) {
                $property = $id[1] === '1' ? 'P3844' : 'P4834';
                $skId = substr($id, 2);
                $entities[$id] = ['claims' => [$property => [self::claim($skId)], 'P345' => [self::claim('tt'.$skId)]]];
            }
            return new MockResponse(json_encode(['entities' => $entities]));
        });
        $mapper = new WikidataMapper($http, new ArrayAdapter());
        $credits = [];
        for ($i = 1; $i <= 1400; ++$i) { $credits[] = ['type' => $i % 2 ? 'movie' : 'show', 'skId' => (string) $i]; }
        foreach (array_chunk($credits, 100) as $chunk) { self::assertCount(100, $mapper->externalIdsForWorks($chunk)); }
        self::assertSame(14, $searches);
        self::assertSame(28, $entityCalls);
        $cached = $mapper->externalIdsForWorks(array_merge(array_reverse($credits), [$credits[0]]));
        self::assertCount(1400, $cached);
        self::assertSame(14, $searches);
        self::assertSame(28, $entityCalls);
        self::assertSame('tt1400', $cached['show:1400']['imdb']);
    }

    public function testMissingAndConflictingMappingsAreCachedIndividually(): void
    {
        $calls = 0;
        $http = new MockHttpClient(static function () use (&$calls): MockResponse { ++$calls; return new MockResponse('{"query":{"search":[]}}'); });
        $mapper = new WikidataMapper($http, new ArrayAdapter());
        self::assertSame(['movie:1' => null, 'show:1' => null], $mapper->externalIdsForWorks([['type' => 'movie', 'skId' => '1'], ['type' => 'show', 'skId' => '1']]));
        self::assertSame([1 => null], $mapper->externalIds('movie', ['1', '1']));
        self::assertSame(1, $calls);
    }

    public function testThrottleResumesWithoutRepeatingSuccessfulSearch(): void
    {
        $searches = $claims = 0;
        $http = new MockHttpClient(static function (string $method, string $url) use (&$searches, &$claims): MockResponse {
            parse_str(parse_url($url, PHP_URL_QUERY), $params);
            if ($params['action'] === 'query') { ++$searches; return new MockResponse('{"query":{"search":[{"title":"Q1"}]}}'); }
            ++$claims;
            if ($claims === 1) { return new MockResponse('', ['http_code' => 429, 'response_headers' => ['retry-after: 12']]); }
            return new MockResponse(json_encode(['entities' => ['Q1' => ['claims' => ['P3844' => [self::claim('1')], 'P345' => [self::claim('tt1')]]]]]));
        });
        $mapper = new WikidataMapper($http, new ArrayAdapter());
        try { $mapper->externalIds('movie', ['1']); self::fail('Expected throttling.'); }
        catch (RateLimitException $e) { self::assertSame(12, $e->retryAfter); }
        self::assertSame('tt1', $mapper->externalIds('movie', ['1'])[1]['imdb']);
        self::assertSame(1, $searches);
        self::assertSame(2, $claims);
    }

    public function testCooldownIsSharedAcrossDifferentRequests(): void
    {
        $cache = new ArrayAdapter();
        $locks = new LockFactory(new InMemoryStore());
        $gate = new WikidataRequestGate($cache, $locks);
        $calls = 0;
        $http = new MockHttpClient(static function () use (&$calls): MockResponse { ++$calls; return new MockResponse('', ['http_code' => 429, 'response_headers' => ['retry-after: 60']]); });
        $mapper = new WikidataMapper($http, $cache, $gate);
        foreach (['1', '2'] as $id) {
            try { $mapper->externalIds('movie', [$id]); self::fail('Expected shared cooldown.'); }
            catch (RateLimitException $e) { self::assertGreaterThanOrEqual(59, $e->retryAfter); }
        }
        self::assertSame(1, $calls);
    }

    public function testSearchContinuationDoesNotDiscardOrGuessMappings(): void
    {
        $http = new MockHttpClient(static function (string $method, string $url): MockResponse {
            parse_str(parse_url($url, PHP_URL_QUERY), $params);
            if ($params['action'] === 'query') {
                return new MockResponse(isset($params['sroffset']) ? '{"query":{"search":[{"title":"Q2"}]}}' : '{"continue":{"sroffset":100,"continue":"-||"},"query":{"search":[{"title":"Q1"}]}}');
            }
            return new MockResponse(json_encode(['entities' => ['Q1' => ['claims' => ['P3844' => [self::claim('1')], 'P345' => [self::claim('tt1')]]], 'Q2' => ['claims' => ['P3844' => [self::claim('1')], 'P345' => [self::claim('tt2')]]]]]));
        });
        self::assertNull((new WikidataMapper($http, new ArrayAdapter()))->externalIds('movie', ['1'])[1]);
    }

    private static function claim(string $value): array { return ['rank' => 'normal', 'mainsnak' => ['datavalue' => ['value' => $value]]]; }

    public function testManualRefreshReplacesNegativeCacheAfterWikidataContribution(): void
    {
        $updated = false; $calls = 0;
        $http = new MockHttpClient(static function (string $method, string $url) use (&$updated, &$calls): MockResponse {
            ++$calls;
            parse_str(parse_url($url, PHP_URL_QUERY), $params);
            if ($params['action'] === 'query') { return new MockResponse($updated ? '{"query":{"search":[{"title":"Q1"}]}}' : '{"query":{"search":[]}}'); }
            return new MockResponse(json_encode(['entities' => ['Q1' => ['claims' => ['P3844' => [self::claim('59273')], 'P345' => [self::claim('tt20215234')]]]]]));
        });
        $mapper = new WikidataMapper($http, new ArrayAdapter());
        self::assertNull($mapper->externalIds('movie', ['59273'])[59273]);
        $updated = true;
        self::assertNull($mapper->externalIds('movie', ['59273'])[59273]);
        self::assertSame(1, $calls);
        self::assertSame('tt20215234', $mapper->refreshExternalIds('movie', '59273')['imdb']);
        self::assertSame('tt20215234', $mapper->externalIds('movie', ['59273'])[59273]['imdb']);
        self::assertSame(3, $calls);
    }
}
