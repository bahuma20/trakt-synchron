<?php
declare(strict_types=1);
namespace App\Twig;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class ImageExtension extends AbstractExtension
{
    public function __construct(private UrlGeneratorInterface $router, private string $projectSecret, private \App\Images\ActorPhotoUrl $actorPhotos) {}
    public function getFunctions(): array { return [new TwigFunction('image_url', $this->url(...)), new TwigFunction('actor_photo_url', $this->actorPhotos->url(...))]; }
    public function url(?string $url): string
    {
        if (!$url) { return '/images/placeholder.svg'; }
        $url = str_starts_with($url, 'https://') ? $url : 'https://'.$url;
        return $this->router->generate('app_image', ['url' => $url, 'sig' => hash_hmac('sha256', $url, $this->projectSecret)]);
    }
}
