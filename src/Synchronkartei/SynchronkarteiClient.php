<?php
declare(strict_types=1);
namespace App\Synchronkartei;

use Symfony\Contracts\Cache\{CacheInterface, ItemInterface};
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class SynchronkarteiClient
{
    public function __construct(private HttpClientInterface $http, private CacheInterface $cache, private HtmlParser $parser) {}

    public function cast(string $path): array { return $this->parsed($path, 'cast'); }
    public function episodes(string $path): array { return $this->parsed($path, 'episodes'); }
    public function filmography(string $path): array { return $this->parsed($path, 'filmography'); }

    public function search(string $query, string $type): array
    {
        return $this->cache->get('sk.search.'.hash('sha256', $query.$type), function (ItemInterface $item) use ($query, $type): array {
            $item->expiresAfter(3600);
            $data = json_decode($this->fetch('/be/s/'.rawurlencode(mb_substr($query, 0, 100)).'.json'), true, 512, JSON_THROW_ON_ERROR);
            $results = [];
            foreach ($data as $entry) {
                if (!is_array($entry) || !isset($entry['title'], $entry['id'])) { continue; }
                $entryType = (string) ($entry['type'] ?? '');
                if (($type === 'movie' && in_array($entryType, ['film', 'movie'], true)) || ($type === 'show' && in_array($entryType, ['serie', 'series', 'show'], true))) {
                    $results[] = ['id' => (string) $entry['id'], 'title' => strip_tags($entry['title'])];
                }
            }
            return $results;
        });
    }

    private function parsed(string $path, string $method): array
    {
        if (!preg_match('~^/(?:film/\d+|serie/\d+(?:/(?:episode|rolle)(?:/\d+)?)?|person/[A-Za-z0-9_-]+/sprecher)$~D', $path)) {
            throw new \InvalidArgumentException('Ungültiger Synchronkartei-Pfad.');
        }
        return $this->cache->get('sk.'.$method.'.'.hash('sha256', $path), function (ItemInterface $item) use ($path, $method): array {
            $item->expiresAfter(604800);
            $html = $this->fetch($path);
            return $this->parser->$method($html);
        });
    }

    private function fetch(string $path): string
    {
        try {
            $response = $this->http->request('GET', 'https://www.synchronkartei.de'.$path, ['max_redirects' => 0]);
            $status = $response->getStatusCode();
            if ($status >= 300 && $status < 400) {
                // Legacy IDs may redirect to current person URLs. Only follow same-origin relative paths.
                $target = $response->getHeaders(false)['location'][0] ?? '';
                $target = preg_replace('~^https://www\.synchronkartei\.de~', '', $target);
                if (!preg_match('~^/(?:person/[A-Za-z0-9_-]+/(?:sprecher|darsteller)|film/\d+|serie/\d+)$~D', $target)) { throw new \App\Exception\UserFacingException('Unbekannte Weiterleitung der Synchronkartei.'); }
                $response = $this->http->request('GET', 'https://www.synchronkartei.de'.$target, ['max_redirects' => 0]);
                $status = $response->getStatusCode();
            }
            if ($status === 429) { throw new \App\Exception\UserFacingException('Die Synchronkartei begrenzt gerade Anfragen. Bitte später erneut versuchen.'); }
            if ($status !== 200) { throw new \App\Exception\UserFacingException('Der Synchronkartei-Eintrag ist momentan nicht verfügbar.'); }
            return $response->getContent();
        } catch (\Symfony\Contracts\HttpClient\Exception\ExceptionInterface) {
            throw new \App\Exception\UserFacingException('Die Synchronkartei konnte nicht erreicht werden. Bitte erneut versuchen.');
        }
    }
}
