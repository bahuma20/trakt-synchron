<?php
declare(strict_types=1);
namespace App\Images;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class ActorPhotoUrl
{
    public function __construct(private UrlGeneratorInterface $router, private string $appSecret) {}
    public function url(string $name): string
    {
        if (trim($name) === '') { return '/images/placeholder.svg'; }
        return $this->router->generate('app_actor_photo', ['name' => $name, 'sig' => $this->signature($name)]);
    }
    public function valid(string $name, string $signature): bool
    {
        return mb_strlen($name) <= 150 && trim($name) !== '' && hash_equals($this->signature($name), $signature);
    }
    private function signature(string $name): string { return hash_hmac('sha256', 'actor-photo:'.$name, $this->appSecret); }
}
