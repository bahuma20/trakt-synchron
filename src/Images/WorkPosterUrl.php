<?php
declare(strict_types=1);
namespace App\Images;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class WorkPosterUrl
{
    public function __construct(private UrlGeneratorInterface $router, private string $appSecret) {}
    public function url(string $type, ?array $ids): string
    {
        foreach (['trakt', 'imdb', 'tmdb'] as $source) {
            $id = (string) ($ids[$source] ?? '');
            if ($this->validId($type, $source, $id)) {
                return $this->router->generate('app_work_poster', ['type' => $type, 'source' => $source, 'id' => $id, 'sig' => $this->signature($type, $source, $id)]);
            }
        }
        return '/images/poster-placeholder.svg';
    }
    public function valid(string $type, string $source, string $id, string $sig): bool
    {
        return $this->validId($type, $source, $id) && hash_equals($this->signature($type, $source, $id), $sig);
    }
    private function validId(string $type, string $source, string $id): bool
    {
        return in_array($type, ['movie', 'show'], true) && in_array($source, ['trakt', 'imdb', 'tmdb'], true)
            && ($source === 'imdb' ? (bool) preg_match('/^tt\d{1,12}$/D', $id) : (bool) preg_match('/^[1-9]\d{0,11}$/D', $id));
    }
    private function signature(string $type, string $source, string $id): string { return hash_hmac('sha256', 'poster:'.$type.':'.$source.':'.$id, $this->appSecret); }
}
