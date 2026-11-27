<?php
declare(strict_types=1);
namespace App\Tests;

use App\Infrastructure\{Database, StateStore};
use App\Mapping\{WikidataMapper, WorkMapping};
use App\Matching\HistoryMatcher;
use App\Security\TokenStore;
use App\Synchronkartei\{HtmlParser, SynchronkarteiClient};
use App\Trakt\{TraktClient, WatchHistory};
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\{LockFactory, Store\InMemoryStore};

final class MatchingTest extends TestCase
{
    public function testSeriesOverlapRequiresTheActualEpisodeAndUnknownMappingsStayUnknown(): void
    {
        $store = new StateStore(Database::connect('sqlite:///:memory:'));
        $store->initialize();
        $cache = new ArrayAdapter();
        $http = new MockHttpClient(static function (string $method, string $url): MockResponse {
            if (str_contains($url, 'wikidata.org')) { return new MockResponse('{"query":{"search":[]}}'); }
            return new MockResponse('<h2>Staffel 1</h2><table><tbody><tr><td><a href="/serie/1/episode/3">3</a></td><td>Episode</td><td>Episode</td></tr></tbody></table>');
        });
        $wd = new WikidataMapper($http, $cache);
        $mapping = new WorkMapping($store, $wd);
        $mapping->save('show', ['ids' => ['trakt' => 100, 'imdb' => 'tt100']], '1');
        $locks = new LockFactory(new InMemoryStore());
        $tokens = new TokenStore($store, new ClientRegistry(new \Symfony\Component\DependencyInjection\Container(), []), $locks, 'test');
        $history = new WatchHistory(new TraktClient($http, $cache, $tokens, 'client'), $store, $locks);
        $matcher = new HistoryMatcher($wd, $mapping, $history, new SynchronkarteiClient($http, $cache, new HtmlParser()));
        $credit = ['type' => 'show', 'skId' => '1', 'rolePath' => '/serie/1/rolle/10'];
        $snapshot = ['movies' => [], 'shows' => [['show' => ['ids' => ['trakt' => 100]], 'seasons' => [['number' => 1, 'episodes' => [['number' => 2]]]]]]];
        self::assertSame('series', $matcher->batch([$credit], $snapshot)[0]['status']);
        $snapshot['shows'][0]['seasons'][0]['episodes'][] = ['number' => 3];
        self::assertSame('seen', $matcher->batch([$credit], $snapshot)[0]['status']);
        $credit['skId'] = '99';
        self::assertSame('unmapped', $matcher->batch([$credit], $snapshot)[0]['status']);
    }
}
