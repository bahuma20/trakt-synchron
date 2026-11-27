<?php
declare(strict_types=1);
namespace App\Tests;

use App\Infrastructure\StateStore;
use App\Security\Account;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ImageProxyTest extends WebTestCase
{
    #[DataProvider('imageUrls')]
    public function testProxyUsesPrivateBrowserCacheAndConditionalRequestAvoidsUpstream(string $url): void
    {
        $browser = self::createClient();
        $browser->disableReboot();
        $requests = 0;
        self::getContainer()->set('http_client', new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            ++$requests;
            self::assertFalse($options['buffer']);
            self::assertSame(0, $options['max_redirects']);
            return new MockResponse('image-bytes', ['response_headers' => ['content-type: image/webp']]);
        }));
        $store = self::getContainer()->get(StateStore::class);
        $store->initialize(); $store->set('account.uuid', 'uuid-test');
        $browser->loginUser(new Account('bahuma20', 'uuid-test'));
        $route = '/image?'.http_build_query(['url' => $url, 'sig' => hash_hmac('sha256', $url, 'test-secret-no-production-use')]);
        $browser->request('GET', $route);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'image/webp');
        self::assertStringContainsString('private', $browser->getResponse()->headers->get('cache-control'));
        self::assertSame('image-bytes', $browser->getResponse()->getContent());
        $etag = $browser->getResponse()->headers->get('etag');
        $browser->request('GET', $route, server: ['HTTP_IF_NONE_MATCH' => $etag]);
        self::assertResponseStatusCodeSame(304);
        self::assertSame(1, $requests);
        $bad = 'https://127.0.0.1/images/private';
        $browser->request('GET', '/image?'.http_build_query(['url' => $bad, 'sig' => hash_hmac('sha256', $bad, 'test-secret-no-production-use')]));
        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $requests);
    }

    public static function imageUrls(): iterable
    {
        yield 'legacy CDN' => ['https://walter-r2.trakt.tv/images/actors/test.webp'];
        yield 'current CDN' => ['https://media.trakt.tv/movies/1060392/medium/poster.webp'];
    }
}
