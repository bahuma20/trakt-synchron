<?php
declare(strict_types=1);
namespace App\Images;

use App\Trakt\TraktClient;
use Symfony\Contracts\Cache\{CacheInterface, ItemInterface};

final class WorkPosterResolver
{
    public function __construct(private TraktClient $trakt, private CacheInterface $cache) {}
    public function poster(string $type, string $source, string $id): ?string
    {
        return $this->cache->get('work.poster.v1.'.hash('sha256', $type.$source.$id), function (ItemInterface $item) use ($type, $source, $id): ?string {
            $work = $this->work($type, $source, $id);
            if ($work && empty($work['images']['poster'][0]) && isset($work['ids']['trakt']) && $source !== 'trakt') {
                $work = $this->trakt->get('/'.($type === 'movie' ? 'movies' : 'shows').'/'.$work['ids']['trakt'], ['extended' => 'full']);
            }
            $poster = $work['images']['poster'][0] ?? null;
            $item->expiresAfter($poster ? 2592000 : 86400);
            return is_string($poster) && $poster !== '' ? $poster : null;
        });
    }

    public function work(string $type, string $source, string $id): array
    {
        if ($source === 'trakt') { return $this->trakt->get('/'.($type === 'movie' ? 'movies' : 'shows').'/'.$id, ['extended' => 'full']); }
        $candidates = [];
        foreach ($this->trakt->get('/search/'.$source.'/'.$id, ['type' => $type, 'extended' => 'full']) as $result) {
            $candidate = $result[$type] ?? [];
            if ((string) ($candidate['ids'][$source] ?? '') === $id && isset($candidate['ids']['trakt'])) { $candidates[$candidate['ids']['trakt']] = $candidate; }
        }
        return count($candidates) === 1 ? array_values($candidates)[0] : [];
    }
}
