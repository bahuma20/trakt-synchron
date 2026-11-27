<?php
declare(strict_types=1);
namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WebTest extends WebTestCase
{
    public function testLoginPageAndHealthArePublicButApplicationIsPrivate(): void
    {
        $browser = self::createClient();
        $browser->request('GET', '/');
        self::assertResponseRedirects('/login');
        $browser->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('button', 'Mit Trakt anmelden');
        self::assertSelectorNotExists('h1');
        self::assertSelectorNotExists('header');
        self::assertSelectorNotExists('footer');
        $browser->request('GET', '/health');
        self::assertResponseIsSuccessful();
        self::assertSame('ok', $browser->getResponse()->getContent());
        $browser->request('GET', '/api/speaker/test/matches');
        self::assertResponseRedirects('/login');
    }

    public function testCallbackWithoutPkceDoesNotAuthenticate(): void
    {
        $browser = self::createClient();
        $browser->request('GET', '/auth/trakt/check?code=fake&state=fake');
        self::assertResponseRedirects('/login');
        $browser->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testLoginRequiresCsrfToken(): void
    {
        $browser = self::createClient();
        $browser->request('POST', '/auth/trakt');
        self::assertResponseRedirects('/login');
    }
}
