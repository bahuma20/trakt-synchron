<?php
declare(strict_types=1);
namespace App\Trakt;

use App\Security\TokenStore;
use Symfony\Contracts\Cache\{CacheInterface, ItemInterface};
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class TraktClient
{
    public function __construct(private HttpClientInterface $http, private CacheInterface $cache, private TokenStore $tokens, private string $traktClientId) {}

    public function settings(string $accessToken): array { return $this->request('/users/settings', [], $accessToken); }
    public function authenticated(string $path): array { return $this->request($path, [], $this->tokens->accessToken()); }

    public function authenticatedAll(string $path): array
    {
        $token = $this->tokens->accessToken();
        $all = [];
        for ($page = 1; $page <= 1000; ++$page) {
            $headers = [];
            $rows = $this->request($path, ['page' => $page, 'limit' => 250], $token, $headers);
            $all = array_merge($all, $rows);
            if (!$rows || !isset($headers['x-pagination-page'])) { return $all; }
            $pages = (int) ($headers['x-pagination-page-count'][0] ?? 0);
            if ($pages > 0 && $page >= $pages) { return $all; }
        }
        throw new \App\Exception\UserFacingException('Die vollständige Trakt-Historie konnte nicht geladen werden. Bitte erneut versuchen.');
    }

    public function get(string $path, array $query = [], int $ttl = 86400): array
    {
        return $this->cache->get('trakt.'.hash('sha256', $path.json_encode($query)), function (ItemInterface $item) use ($path, $query, $ttl): array {
            $item->expiresAfter($ttl);
            return $this->request($path, $query);
        });
    }

    public function search(string $query, string $type): array
    {
        if (!in_array($type, ['movie', 'show'], true)) { throw new \InvalidArgumentException('Ungültiger Medientyp.'); }
        if (mb_strlen(trim($query)) < 2) { return []; }
        return $this->get('/search/'.$type, ['query' => mb_substr(trim($query), 0, 150), 'extended' => 'full', 'limit' => 30, 'page' => 1], 3600);
    }

    public function cast(string $type, int $id, ?int $season, ?int $episode): array
    {
        $path = $type === 'movie' ? '/movies/'.$id.'/people' : '/shows/'.$id.'/seasons/'.$season.'/episodes/'.$episode.'/people';
        $data = $this->get($path, ['extended' => 'images,guest_stars']);
        $cast = [];
        foreach (array_merge($data['cast'] ?? [], $data['guest_stars'] ?? []) as $credit) {
            $person = $credit['person'] ?? [];
            $key = (string) ($person['ids']['trakt'] ?? $person['name'] ?? '');
            $characters = $credit['characters'] ?? (isset($credit['character']) ? [$credit['character']] : []);
            $images = $credit['images'] ?? $person['images'] ?? [];
            if (isset($cast[$key])) {
                $cast[$key]['characters'] = array_values(array_unique(array_merge($cast[$key]['characters'], $characters)));
            } else {
                $cast[$key] = ['person' => $person, 'characters' => $characters, 'image' => $images['headshot'][0] ?? null];
            }
        }
        return array_values($cast);
    }

    private function request(string $path, array $query = [], ?string $token = null, ?array &$responseHeaders = null): array
    {
        if ($this->traktClientId === '') { throw new \App\Exception\UserFacingException('Die Trakt-App ist noch nicht konfiguriert.'); }
        $headers = ['trakt-api-key' => $this->traktClientId, 'trakt-api-version' => '2', 'Accept' => 'application/json'];
        if ($token !== null) { $headers['Authorization'] = 'Bearer '.$token; }
        try {
            $response = $this->http->request('GET', 'https://api.trakt.tv'.$path, ['headers' => $headers, 'query' => $query]);
            $status = $response->getStatusCode();
            if ($status === 429) { throw new \App\Exception\UserFacingException('Trakt begrenzt gerade die Anfragen. Bitte in wenigen Minuten erneut versuchen.'); }
            if ($status === 401) { throw new \App\Exception\UserFacingException('Bitte erneut mit Trakt anmelden.'); }
            if ($status === 404) { return []; }
            if ($status !== 200) { throw new \App\Exception\UserFacingException('Trakt ist momentan nicht verfügbar.'); }
            $responseHeaders = $response->getHeaders();
            return $response->toArray();
        } catch (\Symfony\Contracts\HttpClient\Exception\ExceptionInterface) {
            throw new \App\Exception\UserFacingException('Trakt konnte nicht erreicht werden. Bitte erneut versuchen.');
        }
    }
}
