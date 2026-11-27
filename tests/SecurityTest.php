<?php
declare(strict_types=1);
namespace App\Tests;

use App\Controller\ImageController;
use App\Security\AccountPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

final class SecurityTest extends TestCase
{
    public function testOnlyAllowedAccountPasses(): void
    {
        $policy = new AccountPolicy('bahuma20', 'uuid-original');
        $account = $policy->verify(['user' => ['username' => 'bahuma20', 'ids' => ['uuid' => 'uuid-original']]], 'uuid-original');
        self::assertSame('uuid-original', $account->getUserIdentifier());
    }

    #[DataProvider('rejectedAccounts')]
    public function testWrongUserOrChangedUuidRejected(array $settings): void
    {
        $this->expectException(CustomUserMessageAuthenticationException::class);
        (new AccountPolicy('bahuma20', ''))->verify($settings, 'uuid-original');
    }
    public static function rejectedAccounts(): iterable
    {
        yield [['user' => ['username' => 'other', 'ids' => ['uuid' => 'uuid-original']]]];
        yield [['user' => ['username' => 'bahuma20', 'ids' => ['uuid' => 'uuid-replacement']]]];
        yield [['user' => ['username' => 'bahuma20', 'ids' => []]]];
    }

    #[DataProvider('imageUrls')]
    public function testImageProxyRejectsArbitraryDestinations(string $url, bool $allowed): void
    {
        self::assertSame($allowed, ImageController::allowed($url));
    }
    public static function imageUrls(): iterable
    {
        yield ['https://walter-r2.trakt.tv/images/actors/a.webp', true];
        yield ['https://media.trakt.tv/movies/1060392/medium/banner.webp', true];
        yield ['https://media.trakt.tv/people/123/medium/headshot.webp', true];
        yield ['https://media.trakt.tv.evil.test/movies/123/poster.webp', false];
        yield ['https://media.trakt.tv@127.0.0.1/movies/123/poster.webp', false];
        yield ['http://walter-r2.trakt.tv/images/a.webp', false];
        yield ['https://127.0.0.1/images/a.webp', false];
        yield ['https://walter-r2.trakt.tv.evil.test/images/a.webp', false];
        yield ['https://user@walter-r2.trakt.tv/images/a.webp', false];
        yield ['https://walter-r2.trakt.tv:8443/images/a.webp', false];
        yield ['https://walter-r2.trakt.tv/not-images/a.webp', false];
    }
}
