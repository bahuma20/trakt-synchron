<?php
declare(strict_types=1);
namespace App\Tests;

use App\Infrastructure\{Database, StateStore};
use App\Security\TokenStore;
use App\Trakt\{TraktClient, WatchHistory};
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\{LockFactory, Store\InMemoryStore};

final class HistoryPaginationTest extends TestCase
{
    public function testAllPagesAreLoadedDespiteClampedLimitAndOldSnapshotIsReplaced(): void
    {
        $store = new StateStore(Database::connect('sqlite:///:memory:'));
        $store->initialize();
        $store->set('history', ['checked' => time(), 'fingerprint' => 'unchanged', 'movies' => [], 'shows' => []]);
        $locks = new LockFactory(new InMemoryStore());
        $tokens = new TokenStore($store, new ClientRegistry(new Container(), []), $locks, 'secret');
        $tokens->save(new AccessToken(['access_token' => 'token', 'refresh_token' => 'refresh', 'expires' => time() + 3600]));
        $pages = [];
        $http = new MockHttpClient(static function (string $method, string $url) use (&$pages): MockResponse {
            $path = parse_url($url, PHP_URL_PATH);
            parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
            if ($path === '/sync/last_activities') { return new MockResponse('{}'); }
            self::assertSame('250', $query['limit']);
            if ($path === '/sync/watched/shows') { return new MockResponse('[]'); }
            $page = (int) $query['page'];
            $pages[] = $page;
            $rows = $page === 1 ? [['movie' => ['ids' => ['trakt' => 1]]], ['movie' => ['ids' => ['trakt' => 2]]]] : [['movie' => ['ids' => ['trakt' => 3]]]];
            return new MockResponse(json_encode($rows), ['response_headers' => ['X-Pagination-Page: '.$page, 'X-Pagination-Limit: 2', 'X-Pagination-Page-Count: 2', 'X-Pagination-Item-Count: 3']]);
        });
        $history = new WatchHistory(new TraktClient($http, new ArrayAdapter(), $tokens, 'client'), $store, $locks);
        $result = $history->snapshot();
        self::assertSame([1, 2], $pages);
        self::assertCount(3, $result['movies']);
        self::assertSame(3, $result['movies'][2]['movie']['ids']['trakt']);
        self::assertSame(2, $result['version']);
        $history->snapshot();
        self::assertSame([1, 2], $pages);
    }
}
