<?php
declare(strict_types=1);
namespace App\Tests;

use App\Infrastructure\StateStore;
use App\Security\Account;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class WikidataContributionFlowTest extends WebTestCase
{
    public function testManualContributionPreparesLinkWithoutPublishingAnything(): void
    {
        $browser = self::createClient(); $browser->disableReboot();
        $wikidataRequests = [];
        self::getContainer()->set('http_client', new MockHttpClient(static function (string $method, string $url) use (&$wikidataRequests): MockResponse {
            self::assertSame('GET', $method);
            if (str_contains($url, 'wikidata.org')) {
                parse_str(parse_url($url, PHP_URL_QUERY), $params);
                $wikidataRequests[] = $params['action'];
                if ($params['action'] === 'query') {
                    self::assertSame('Konklave haswbstatement:P345', $params['srsearch']);
                    return new MockResponse('{"query":{"search":[{"title":"Q116701124"}]}}');
                }
                self::assertSame('wbgetentities', $params['action']);
                return new MockResponse('{"entities":{"Q116701124":{"labels":{"de":{"value":"Konklave"}},"descriptions":{"de":{"value":"Film von 2024"}}}}}');
            }
            self::assertStringContainsString('synchronkartei.de/person/', $url);
            return new MockResponse('<h1>Udo Schenk</h1><ul><li><a href="/person/a/darsteller">Ralph Fiennes</a> (als <em>Kardinal Thomas Lawrence</em>) in <a href="/film/59273">Konklave</a> (2024)<a href="/hinweis/rolle/1">Hinweis</a></li></ul>');
        }));
        $store = self::getContainer()->get(StateStore::class); $store->initialize(); $store->set('account.uuid', 'uuid-test');
        $browser->loginUser(new Account('bahuma20', 'uuid-test'));
        $crawler = $browser->request('GET', '/speaker/udo/wikidata/0');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input#sk-value[value="59273"]');
        $form = $crawler->selectButton('Eintrag vorbereiten')->form(['qid' => 'Q116701124']);
        $browser->submit($form);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href^="https://quickstatements.toolforge.org/#/v1="]');
        self::assertSelectorTextContains('#qs-command', 'Q116701124|P3844|"59273"');
        self::assertSame(['query', 'wbgetentities'], $wikidataRequests);
    }
}
