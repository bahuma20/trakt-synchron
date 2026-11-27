<?php
declare(strict_types=1);
namespace App\Tests;

use App\Infrastructure\StateStore;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OAuthFlowTest extends WebTestCase
{
    public function testBundleHandlesPkceTokenExchangeAndSymfonySession(): void
    {
        $browser = self::createClient();
        $browser->disableReboot();
        $store = self::getContainer()->get(StateStore::class);
        $store->initialize();
        self::getContainer()->set('http_client', new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            self::assertSame('https://api.trakt.tv/users/settings', $url);
            self::assertContains('Authorization: Bearer token-for-test', $options['headers']);
            return new MockResponse(json_encode(['user' => ['username' => 'bahuma20', 'ids' => ['uuid' => 'uuid-test']]]));
        }));
        $provider = self::getContainer()->get(ClientRegistry::class)->getClient('trakt')->getOAuth2Provider();
        $mock = new MockHandler([new Response(200, ['Content-Type' => 'application/json'], json_encode(['access_token' => 'token-for-test', 'refresh_token' => 'refresh-for-test', 'expires_in' => 604800, 'token_type' => 'Bearer']))]);
        $provider->setHttpClient(new Client(['handler' => HandlerStack::create($mock)]));
        $crawler = $browser->request('GET', '/login');
        $browser->submit($crawler->selectButton('Mit Trakt anmelden')->form());
        self::assertResponseStatusCodeSame(302);
        $url = $browser->getResponse()->headers->get('Location');
        self::assertStringStartsWith('https://auth.trakt.tv/oauth/authorize?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $params);
        self::assertSame('S256', $params['code_challenge_method']);
        self::assertSame('https://localhost/auth/trakt/check', $params['redirect_uri']);
        self::assertNotEmpty($params['state']);
        self::assertNotEmpty($params['code_challenge']);
        $browser->request('GET', '/auth/trakt/check?code=auth-code&state='.urlencode($params['state']));
        self::assertResponseRedirects('/');
        self::assertSame('uuid-test', $store->get('account.uuid'));
        self::assertStringNotContainsString('token-for-test', $store->get('oauth.tokens'));
        $request = $mock->getLastRequest();
        parse_str((string) $request->getBody(), $body);
        self::assertArrayNotHasKey('client_secret', $body);
        self::assertSame('auth-code', $body['code']);
        self::assertSame($params['code_challenge'], rtrim(strtr(base64_encode(hash('sha256', $body['code_verifier'], true)), '+/', '-_'), '='));
        $browser->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.account-name', 'bahuma20');
    }
}
