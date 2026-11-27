<?php
declare(strict_types=1);
namespace App\Tests;

use App\Presentation\TraktMediaLink;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class TraktMediaLinkTest extends TestCase
{
    public function testKnownTraktIdsLinkDirectlyToTheRightMediaType(): void
    {
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->expects(self::never())->method('generate');
        $links = new TraktMediaLink($router, 'secret');
        self::assertSame('https://trakt.tv/shows/100', $links->url('show', ['trakt' => 100]));
        self::assertSame('https://trakt.tv/movies/200', $links->url('movie', ['trakt' => 200]));
        self::assertNull($links->url('show', null));
        self::assertNull($links->url('show', ['imdb' => 'tt123/path']));
    }
}
