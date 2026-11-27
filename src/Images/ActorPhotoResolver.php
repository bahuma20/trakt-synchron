<?php
declare(strict_types=1);
namespace App\Images;

use App\Synchronkartei\HtmlParser;
use App\Trakt\TraktClient;
use Symfony\Contracts\Cache\{CacheInterface, ItemInterface};

final class ActorPhotoResolver
{
    public function __construct(private TraktClient $trakt, private CacheInterface $cache) {}
    public function photo(string $name): ?string
    {
        $normalized = HtmlParser::normalize($name);
        if ($normalized === '') { return null; }
        return $this->cache->get('actor.photo.v1.'.hash('sha256', $normalized), function (ItemInterface $item) use ($name, $normalized): ?string {
            $people = [];
            foreach ($this->trakt->get('/search/person', ['query' => $name, 'extended' => 'full', 'limit' => 30, 'page' => 1], 86400) as $result) {
                $person = $result['person'] ?? [];
                $id = $person['ids']['trakt'] ?? null;
                if ($id && HtmlParser::normalize($person['name'] ?? '') === $normalized) { $people[$id] = $person; }
            }
            // Do not show an unrelated actor when search is fuzzy or names are ambiguous.
            if (count($people) !== 1) { $item->expiresAfter(86400); return null; }
            $person = array_values($people)[0];
            $photo = $person['images']['headshot'][0] ?? null;
            if (!$photo) {
                $person = $this->trakt->get('/people/'.$person['ids']['trakt'], ['extended' => 'full']);
                $photo = $person['images']['headshot'][0] ?? null;
            }
            $item->expiresAfter($photo ? 2592000 : 86400);
            return is_string($photo) && $photo !== '' ? $photo : null;
        });
    }
}
