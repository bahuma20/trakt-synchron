<?php
declare(strict_types=1);
namespace App\Tests;

use App\Infrastructure\StateStore;
use App\Mapping\WorkMapping;
use App\Security\{Account, TokenStore};
use League\OAuth2\Client\Token\AccessToken;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class BrowseFlowTest extends WebTestCase
{
    public function testMovieToActorToVoiceToHistory(): void
    {
        $browser = self::createClient();
        $browser->disableReboot();
        $cache = new FilesystemAdapter('photo-flow-'.bin2hex(random_bytes(8)), 60, sys_get_temp_dir().'/stimmspur-tests');
        self::getContainer()->set('cache.app', $cache);
        $work = ['title' => 'Inception', 'year' => 2010, 'overview' => 'A film.', 'ids' => ['trakt' => 1, 'imdb' => 'tt1375666'], 'images' => ['poster' => ['media.trakt.tv/movies/1/medium/poster.webp']]];
        $actor = ['name' => 'Leonardo DiCaprio', 'ids' => ['trakt' => 2], 'images' => ['headshot' => ['media.trakt.tv/people/2/medium/headshot.webp']]];
        $photoSearches = 0;
        self::getContainer()->set('http_client', new MockHttpClient(static function (string $method, string $url) use ($work, $actor, &$photoSearches): MockResponse {
            $path = parse_url($url, PHP_URL_PATH);
            if ($path === '/search/person') { ++$photoSearches; }
            $payload = match ($path) {
                '/search/movie' => [['type' => 'movie', 'movie' => $work]],
                '/search/person' => [['type' => 'person', 'person' => $actor]],
                '/movies/1' => $work,
                '/movies/1/people' => ['cast' => [['person' => $actor, 'characters' => ['Dom Cobb']]]],
                '/people/2' => $actor,
                '/sync/last_activities' => ['movies' => ['watched_at' => '2026-01-01']],
                '/sync/watched/movies' => [['movie' => $work, 'plays' => 1]],
                '/sync/watched/shows' => [],
                '/film/17565' => '<table><tbody><tr><td><a href="/person/actor/darsteller">Leonardo DiCaprio</a></td><td><a href="/person/voice/sprecher">Gerrit Schmidt-Foß</a></td><td>Dom Cobb</td></tr></tbody></table>',
                '/person/voice/sprecher' => '<h1>Gerrit Schmidt-Foß</h1><ul><li><a href="/person/actor/darsteller">Leonardo DiCaprio</a> (als <em>Dom Cobb</em>) in <a href="/film/17565">Inception</a> (2010)<a href="/hinweis/rolle/1">Hinweis</a></li></ul>',
                default => throw new \LogicException('Unexpected request: '.$url),
            };
            return new MockResponse(is_string($payload) ? $payload : json_encode($payload));
        }));
        $store = self::getContainer()->get(StateStore::class);
        $store->initialize();
        $store->set('account.uuid', 'uuid-test');
        self::getContainer()->get(TokenStore::class)->save(new AccessToken(['access_token' => 'test', 'refresh_token' => 'refresh', 'expires' => time() + 3600]));
        self::getContainer()->get(WorkMapping::class)->save('movie', $work, '17565');
        $browser->loginUser(new Account('bahuma20', 'uuid-test'));
        $crawler = $browser->request('GET', '/?q=Inception');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.work-card h3', 'Inception');
        $browser->click($crawler->filter('.work-card')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.actor-card', 'Leonardo DiCaprio');
        $browser->request('GET', '/work/movie/1/voice/2');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.voice-choice h2', 'Gerrit Schmidt-Foß');
        $browser->clickLink('Woher kenne ich diese Stimme?');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Gerrit Schmidt-Foß');
        self::assertSelectorExists('.credit-person img.actor-portrait[loading="lazy"]');
        self::assertSelectorExists('.credit-work img.work-poster[loading="lazy"]');
        self::assertSame(0, $photoSearches);
        $browser->request('GET', '/api/speaker/voice/matches?offset=0');
        self::assertResponseIsSuccessful();
        $data = json_decode($browser->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('seen', $data['credits'][0]['status']);
        self::assertSame(1, $data['total']);
        self::assertSame('Dom Cobb', $data['credits'][0]['role']);
        self::assertStringStartsWith('/actor-photo?', $data['credits'][0]['actorPhotoUrl']);
        self::assertStringStartsWith('/work-poster?', $data['credits'][0]['posterUrl']);
        $browser->request('GET', $data['credits'][0]['posterUrl']);
        self::assertResponseStatusCodeSame(302);
        parse_str(parse_url($browser->getResponse()->headers->get('Location'), PHP_URL_QUERY), $posterParams);
        self::assertSame('https://media.trakt.tv/movies/1/medium/poster.webp', $posterParams['url']);
        self::assertSame(0, $photoSearches);
        $browser->request('GET', $data['credits'][0]['actorPhotoUrl']);
        self::assertResponseStatusCodeSame(302);
        parse_str(parse_url($browser->getResponse()->headers->get('Location'), PHP_URL_QUERY), $imageParams);
        self::assertSame('https://media.trakt.tv/people/2/medium/headshot.webp', $imageParams['url']);
        self::assertNotEmpty($imageParams['sig']);
        $browser->request('GET', $data['credits'][0]['actorPhotoUrl']);
        self::assertResponseStatusCodeSame(302);
        self::assertSame(1, $photoSearches);
        $browser->request('GET', '/actor-photo?name=Someone&sig=invalid');
        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $photoSearches);
        $cache->clear();
    }
}
