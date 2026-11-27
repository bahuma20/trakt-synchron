<?php
declare(strict_types=1);
namespace App\Tests;

use App\Synchronkartei\HtmlParser;
use PHPUnit\Framework\TestCase;

final class ParserTest extends TestCase
{
    public function testCastPreservesDifferentVoicesForOneActor(): void
    {
        $html = '<table><tbody><tr><td><a href="/person/actor/darsteller">Actor</a></td><td><a href="/person/voice1/sprecher">Voice One</a></td><td>Character (Fassung 1)</td></tr><tr><td><a href="/person/actor/darsteller">Actor</a></td><td><a href="/person/voice2/sprecher">Voice Two</a></td><td>Character (Fassung 2)</td></tr></tbody></table>';
        $cast = (new HtmlParser())->cast($html);
        self::assertCount(2, $cast);
        self::assertSame('Voice Two', $cast[1]['speaker']);
        self::assertSame('Character (Fassung 1)', $cast[0]['role']);
    }

    public function testEpisodesKeepSeasonContextAndSpecials(): void
    {
        $html = '<h2>Staffel 0</h2><table><tbody><tr><td><a href="/serie/1/episode/10">1</a></td><td>Special</td><td>Special</td></tr></tbody></table><h2>Staffel 2</h2><table><tbody><tr><td><a href="/serie/1/episode/20">1</a></td><td>Deutsch</td><td>Original</td></tr></tbody></table>';
        $episodes = (new HtmlParser())->episodes($html);
        self::assertSame(['S00E01', 'S02E01'], array_keys($episodes));
        self::assertSame('/serie/1/episode/20', $episodes['S02E01']['path']);
    }

    public function testFilmographyDeduplicatesSamplesAndRetainsSeriesRoleIds(): void
    {
        $film = '<li><a href="/person/a/darsteller">Actor</a> (als <em>Character</em>) in <a href="/film/42">Film</a> (2010)<a href="/hinweis/rolle/10">Hinweis</a></li>';
        $html = '<h1>Speaker</h1><ul>'.$film.$film.'<li><a href="/person/a/darsteller">Actor</a> (als <em>Other</em>) in <a href="/serie/43">Series</a> (2011-2014)<a href="/hinweis/serienrolle/11">Hinweis</a></li></ul>';
        $speaker = (new HtmlParser())->filmography($html);
        self::assertCount(2, $speaker['credits']);
        self::assertSame('/serie/43/rolle/11', $speaker['credits'][1]['rolePath']);
        self::assertSame('2010', $speaker['credits'][0]['year']);
    }

    public function testDifferentFilmVersionsAreNotCollapsed(): void
    {
        $row = '<li><a href="/person/a/darsteller">Actor</a> (als <em>Character</em>) in <a href="/film/42">Film</a> (2010)<a href="/hinweis/rolle/%d">Hinweis</a></li>';
        $speaker = (new HtmlParser())->filmography('<h1>Speaker</h1><ul>'.sprintf($row, 10).sprintf($row, 11).'</ul>');
        self::assertCount(2, $speaker['credits']);
    }
}
