<?php
declare(strict_types=1);
namespace App\Tests;

use App\Infrastructure\StateStore;
use App\Security\Account;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class RateLimitResponseTest extends WebTestCase
{
    public function testBrowserReceivesRetryDelayAndDifferentTabsShareCooldown(): void
    {
        $browser = self::createClient();
        $browser->disableReboot();
        // ArrayAdapter resets between HTTP requests; production uses persistent filesystem state.
        $cache = new FilesystemAdapter('rate-limit-test-'.bin2hex(random_bytes(8)), 60, sys_get_temp_dir().'/stimmspur-tests');
        self::getContainer()->set('cache.app', $cache);
        $wikidataCalls = 0;
        self::getContainer()->set('http_client', new MockHttpClient(static function (string $method, string $url) use (&$wikidataCalls): MockResponse {
            if (str_contains($url, 'wikidata.org')) {
                ++$wikidataCalls;
                return new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 60']]);
            }
            return new MockResponse('<h1>Speaker</h1><ul><li><a href="/person/a/darsteller">Actor</a> (als <em>Role</em>) in <a href="/film/99">Film</a> (2010)<a href="/hinweis/rolle/99">Hinweis</a></li></ul>');
        }));
        $store = self::getContainer()->get(StateStore::class);
        $store->initialize();
        $store->set('account.uuid', 'uuid-test');
        $store->set('history', ['version' => 2, 'checked' => time(), 'synced' => time(), 'movies' => [], 'shows' => []]);
        $browser->loginUser(new Account('bahuma20', 'uuid-test'));
        foreach (['speaker1', 'speaker2'] as $speaker) {
            $browser->request('GET', '/api/speaker/'.$speaker.'/matches?offset=0');
            self::assertResponseStatusCodeSame(429);
            $data = json_decode($browser->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            self::assertGreaterThanOrEqual(59, $data['retryAfter']);
            self::assertResponseHeaderSame('Retry-After', (string) $data['retryAfter']);
            self::assertStringContainsString('no-store', $browser->getResponse()->headers->get('Cache-Control'));
        }
        self::assertSame(1, $wikidataCalls);
        $cache->clear();
    }
}
