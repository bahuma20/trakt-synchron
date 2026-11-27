<?php
declare(strict_types=1);
namespace App\Tests;

use App\Mapping\WikidataContribution;
use PHPUnit\Framework\TestCase;

final class WikidataContributionTest extends TestCase
{
    public function testPreparedConclaveLinkContainsTheRightIdAndSourceWithoutAutoRun(): void
    {
        $draft = (new WikidataContribution())->draft('movie', '59273', 'https://www.wikidata.org/wiki/Q116701124');
        self::assertSame('Q116701124|P3844|"59273"|S854|"https://www.synchronkartei.de/film/59273"', $draft['command']);
        self::assertSame('/v1='.$draft['command'], rawurldecode(parse_url($draft['url'], PHP_URL_FRAGMENT)));
        self::assertStringNotContainsString('autoRun', $draft['url']);
        self::assertSame('P4834', (new WikidataContribution())->draft('show', '14603', 'Q1')['property']);
    }
    public function testOnlyItemIdsAreAccepted(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new WikidataContribution())->draft('movie', '59273', 'Q1|P31|Q5');
    }
}
