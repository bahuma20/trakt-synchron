<?php
declare(strict_types=1);
namespace App\Tests;

use App\Images\ActorPhotoUrl;
use App\Infrastructure\StateStore;
use App\Security\Account;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ActorPhotoTest extends WebTestCase
{
    #[DataProvider('people')]
    public function testUncertainMatchesUsePlaceholderAndMissingSearchImagesUsePersonDetails(array $people, bool $detailsExpected): void
    {
        $browser = self::createClient();
        $browser->disableReboot();
        $calls = [];
        self::getContainer()->set('http_client', new MockHttpClient(static function (string $method, string $url) use ($people, &$calls): MockResponse {
            $path = parse_url($url, PHP_URL_PATH);
            $calls[] = $path;
            if ($path === '/search/person') { return new MockResponse(json_encode(array_map(static fn ($person) => ['person' => $person], $people))); }
            self::assertSame('/people/1', $path);
            return new MockResponse('{"images":{"headshot":["media.trakt.tv/people/1/medium/headshot.webp"]}}');
        }));
        $store = self::getContainer()->get(StateStore::class);
        $store->initialize(); $store->set('account.uuid', 'uuid-test');
        $browser->loginUser(new Account('bahuma20', 'uuid-test'));
        $url = self::getContainer()->get(ActorPhotoUrl::class)->url('Ralph Fiennes');
        $browser->request('GET', $url);
        self::assertResponseStatusCodeSame(302);
        if ($detailsExpected) {
            self::assertStringStartsWith('/image?', $browser->getResponse()->headers->get('Location'));
            self::assertSame(['/search/person', '/people/1'], $calls);
        } else {
            self::assertResponseRedirects('/images/placeholder.svg');
            self::assertSame(['/search/person'], $calls);
        }
    }

    public static function people(): iterable
    {
        yield 'ambiguous name' => [[['name' => 'Ralph Fiennes', 'ids' => ['trakt' => 1]], ['name' => 'Ralph Fiennes', 'ids' => ['trakt' => 2]]], false];
        yield 'fuzzy unrelated result' => [[['name' => 'Joseph Fiennes', 'ids' => ['trakt' => 2]]], false];
        yield 'no match' => [[], false];
        yield 'details fallback' => [[['name' => 'Ralph Fiennes', 'ids' => ['trakt' => 1]]], true];
    }
}
