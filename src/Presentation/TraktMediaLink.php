<?php
declare(strict_types=1);
namespace App\Presentation;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class TraktMediaLink
{
    public function __construct(private UrlGeneratorInterface $router, private string $appSecret) {}
    public function url(string $type, ?array $ids): ?string
    {
        if (!in_array($type, ['movie', 'show'], true)) { return null; }
        if (preg_match('/^[1-9]\d{0,11}$/D', (string) ($ids['trakt'] ?? ''))) {
            return 'https://trakt.tv/'.($type === 'movie' ? 'movies' : 'shows').'/'.$ids['trakt'];
        }
        foreach (['imdb', 'tmdb'] as $source) {
            $id = (string) ($ids[$source] ?? '');
            if (!$this->validId($type, $source, $id)) { continue; }
            return $this->router->generate('app_open_trakt', ['type' => $type, 'source' => $source, 'id' => $id, 'sig' => $this->signature($type, $source, $id)]);
        }
        return null;
    }
    public function valid(string $type, string $source, string $id, string $signature): bool
    {
        return $this->validId($type, $source, $id) && hash_equals($this->signature($type, $source, $id), $signature);
    }
    private function validId(string $type, string $source, string $id): bool
    {
        return in_array($type, ['movie', 'show'], true) && in_array($source, ['imdb', 'tmdb'], true)
            && (bool) preg_match($source === 'imdb' ? '/^tt\d{1,12}$/D' : '/^[1-9]\d{0,11}$/D', $id);
    }
    private function signature(string $type, string $source, string $id): string { return hash_hmac('sha256', 'trakt-link:'.$type.':'.$source.':'.$id, $this->appSecret); }
}
