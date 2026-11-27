<?php
declare(strict_types=1);
namespace App\Tests;

use App\Images\WorkPosterUrl;
use App\Presentation\TraktMediaLink;
use App\Infrastructure\StateStore;
use App\Security\Account;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class WorkPosterTest extends WebTestCase
{
    #[DataProvider('types')]
    public function testExternalIdLookupLoadsPosterWithoutTitleSearch(string $type, string $detailPath): void
    {
        $browser = self::createClient(); $browser->disableReboot();
        $calls = [];
        self::getContainer()->set('http_client', new MockHttpClient(static function (string $method, string $url) use ($type, $detailPath, &$calls): MockResponse {
            $path = parse_url($url, PHP_URL_PATH); $calls[] = $path;
            if ($path === '/search/imdb/tt20215234') {
                parse_str(parse_url($url, PHP_URL_QUERY), $query);
                self::assertSame($type, $query['type']);
                return new MockResponse(json_encode([[$type => ['ids' => ['trakt' => 12, 'imdb' => 'tt20215234']]]]));
            }
            self::assertSame($detailPath, $path);
            return new MockResponse('{"images":{"poster":["media.trakt.tv/movies/12/medium/poster.webp"]}}');
        }));
        $store = self::getContainer()->get(StateStore::class); $store->initialize(); $store->set('account.uuid', 'uuid-test');
        $browser->loginUser(new Account('bahuma20', 'uuid-test'));
        $urls = self::getContainer()->get(WorkPosterUrl::class);
        self::assertSame('/images/poster-placeholder.svg', $urls->url($type, null));
        $url = $urls->url($type, ['imdb' => 'tt20215234']);
        $browser->request('GET', $url);
        self::assertResponseStatusCodeSame(302);
        parse_str(parse_url($browser->getResponse()->headers->get('Location'), PHP_URL_QUERY), $params);
        self::assertSame('https://media.trakt.tv/movies/12/medium/poster.webp', $params['url']);
        self::assertSame(['/search/imdb/tt20215234', $detailPath], $calls);
        $browser->request('GET', '/work-poster?type=movie&source=imdb&id=tt20215234&sig=invalid');
        self::assertResponseStatusCodeSame(404);
        self::assertCount(2, $calls);
        $traktUrl = self::getContainer()->get(TraktMediaLink::class)->url($type, ['imdb' => 'tt20215234']);
        $browser->request('GET', $traktUrl);
        self::assertResponseRedirects('https://trakt.tv/'.($type === 'movie' ? 'movies' : 'shows').'/12');
        $browser->request('GET', '/open-trakt?type=show&source=imdb&id=tt20215234&sig=invalid');
        self::assertResponseStatusCodeSame(404);
    }
    public static function types(): iterable
    {
        yield 'film' => ['movie', '/movies/12'];
        yield 'series' => ['show', '/shows/12'];
    }
}
