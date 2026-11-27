<?php
declare(strict_types=1);
namespace App\Mapping;

use App\Exception\UserFacingException;
use App\Exception\RateLimitException;
use Symfony\Contracts\Cache\{CacheInterface, ItemInterface};
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Exact property searches through the Action API; independent of WDQS availability. */
final class WikidataMapper
{
    private const PROPERTIES = ['P345', 'P3844', 'P4834', 'P4947', 'P4983'];
    public function __construct(private HttpClientInterface $http, private CacheInterface $cache, private ?WikidataRequestGate $gate = null) {}

    public function toSynchronkartei(string $type, array $ids): ?string
    {
        $property = $type === 'movie' ? 'P3844' : 'P4834';
        $clauses = [];
        if (!empty($ids['imdb']) && preg_match('/^tt\d+$/D', (string) $ids['imdb'])) { $clauses[] = 'P345='.$ids['imdb']; }
        if (!empty($ids['tmdb']) && ctype_digit((string) $ids['tmdb'])) { $clauses[] = ($type === 'movie' ? 'P4947' : 'P4983').'='.$ids['tmdb']; }
        if (!$clauses) { return null; }
        $matches = [];
        foreach ($this->entities($this->anyStatement($clauses)) as $entity) {
            $verified = false;
            foreach (['imdb' => 'P345', 'tmdb' => $type === 'movie' ? 'P4947' : 'P4983'] as $key => $prop) {
                if (empty($ids[$key]) || empty($entity[$prop])) { continue; }
                if (!in_array((string) $ids[$key], $entity[$prop], true)) { continue 2; }
                $verified = true;
            }
            if (!$verified) { continue; }
            foreach ($entity[$property] ?? [] as $id) { if (ctype_digit($id)) { $matches[$id] = true; } }
        }
        return count($matches) === 1 ? (string) array_key_first($matches) : null;
    }

    /** Null means conflicting entities or conflicting external identifiers. */
    public function externalIds(string $type, array $skIds): array
    {
        $out = [];
        $works = array_map(static fn ($id) => ['type' => $type, 'skId' => (string) $id], $skIds);
        foreach ($this->externalIdsForWorks($works) as $key => $value) { $out[substr($key, strlen($type) + 1)] = $value; }
        return $out;
    }

    /** Cache by work, not by the arbitrary batch/speaker that happened to contain it. */
    public function externalIdsForWorks(array $works, bool $refresh = false): array
    {
        $out = $missing = [];
        foreach ($works as $work) {
            if (!in_array($work['type'], ['movie', 'show'], true) || !ctype_digit((string) $work['skId'])) { continue; }
            $key = $work['type'].':'.$work['skId'];
            if (array_key_exists($key, $out) || isset($missing[$key])) { continue; }
            if ($refresh) { $this->cache->delete($this->workKey($key)); }
            $miss = false;
            $value = $this->cache->get($this->workKey($key), static function (ItemInterface $item) use (&$miss): mixed {
                $miss = true;
                $item->expiresAfter(0);
                return null;
            });
            if ($miss) { $missing[$key] = $work; }
            else { $out[$key] = $value; }
        }
        ksort($missing);
        foreach (array_chunk($missing, 100, true) as $chunk) {
            $clauses = [];
            foreach ($chunk as $work) { $clauses[] = ($work['type'] === 'movie' ? 'P3844' : 'P4834').'='.$work['skId']; }
            $entities = $this->entities($this->anyStatement($clauses), $refresh);
            foreach ($chunk as $key => $work) {
                $prop = $work['type'] === 'movie' ? 'P3844' : 'P4834';
                $tmdb = $work['type'] === 'movie' ? 'P4947' : 'P4983';
                $candidates = [];
                foreach ($entities as $qid => $entity) {
                    if (!in_array((string) $work['skId'], $entity[$prop] ?? [], true)) { continue; }
                    $candidates[$qid] = count($entity['P345'] ?? []) <= 1 && count($entity[$tmdb] ?? []) <= 1
                        ? ['imdb' => $entity['P345'][0] ?? null, 'tmdb' => $entity[$tmdb][0] ?? null] : null;
                }
                $value = count($candidates) === 1 ? array_values($candidates)[0] : null;
                if ($value !== null && !array_filter($value)) { $value = null; }
                $this->cache->delete($this->workKey($key));
                $out[$key] = $this->cache->get($this->workKey($key), static function (ItemInterface $item) use ($value): ?array {
                    $item->expiresAfter($value === null ? 604800 : 2592000);
                    return $value;
                });
            }
        }
        return $out;
    }

    private function workKey(string $key): string { return 'wd.work.v3.'.str_replace(':', '.', $key); }

    /** Read existing metadata only; rendering posters never starts extra Wikidata queries. */
    public function cachedExternalIds(string $type, string $id): ?array
    {
        return $this->cache->get($this->workKey($type.':'.$id), static function (ItemInterface $item): ?array { $item->expiresAfter(0); return null; });
    }

    public function searchItems(string $title, ?string $type = null, ?string $year = null): array
    {
        // Full-text aliases plus an IMDb-property filter avoid generic concepts/elections
        // outranking a film called "Konklave". These are suggestions for manual review only.
        $text = str_replace(['"', '|', ':'], ' ', mb_substr($title, 0, 150));
        $search = $this->api(['action' => 'query', 'list' => 'search', 'srsearch' => $text.' haswbstatement:P345', 'srnamespace' => 0, 'srlimit' => 20, 'srprop' => '']);
        $ids = array_values(array_filter(array_column($search['query']['search'] ?? [], 'title'), static fn ($id) => preg_match('/^Q\d+$/D', $id)));
        if (!$ids) { return []; }
        $data = $this->api(['action' => 'wbgetentities', 'ids' => implode('|', $ids), 'props' => 'labels|descriptions', 'languages' => 'de|en']);
        $items = [];
        foreach ($data['entities'] ?? [] as $qid => $entity) {
            $items[] = ['id' => $qid, 'label' => $entity['labels']['de']['value'] ?? $entity['labels']['en']['value'] ?? $qid,
                'description' => $entity['descriptions']['de']['value'] ?? $entity['descriptions']['en']['value'] ?? ''];
        }
        $score = static function (array $item) use ($type, $year): int {
            $text = ($item['label'] ?? '').' '.($item['description'] ?? '');
            $kind = $type === 'show' ? '/serie|television|fernseh/i' : '/film|movie/i';
            return ($type && preg_match($kind, $text) ? 10 : 0) + ($year && str_contains($text, $year) ? 5 : 0);
        };
        usort($items, static fn ($a, $b) => $score($b) <=> $score($a));
        return array_slice($items, 0, 10);
    }

    public function refreshExternalIds(string $type, string $id): ?array
    {
        return $this->externalIdsForWorks([['type' => $type, 'skId' => $id]], true)[$type.':'.$id] ?? null;
    }

    private function anyStatement(array $statements): string
    {
        // CirrusSearch filter keywords are ANDed even across a textual OR.
        // Alternatives must live inside one haswbstatement filter, separated by pipes.
        return 'haswbstatement:'.implode('|', $statements);
    }

    private function entities(string $search, bool $refresh = false): array
    {
        $key = 'wd.action.v3.'.hash('sha256', $search);
        if ($refresh) { $this->cache->delete($key); }
        return $this->cache->get($key, function (ItemInterface $item) use ($search, $refresh): array {
            $item->expiresAfter(604800);
            $ids = [];
            $continue = [];
            do {
                $result = $this->api(['action' => 'query', 'list' => 'search', 'srsearch' => $search, 'srnamespace' => 0, 'srlimit' => 100, 'srprop' => ''] + $continue, $refresh);
                $ids = array_merge($ids, array_column($result['query']['search'] ?? [], 'title'));
                $continue = $result['continue'] ?? [];
            } while ($continue);
            $ids = array_values(array_unique(array_filter($ids, static fn ($id) => preg_match('/^Q\d+$/D', $id))));
            if (!$ids) { return []; }
            $out = [];
            foreach (array_chunk($ids, 50) as $batch) {
                $entities = $this->api(['action' => 'wbgetentities', 'ids' => implode('|', $batch), 'props' => 'claims'], $refresh);
                foreach ($entities['entities'] ?? [] as $qid => $entity) {
                    foreach (self::PROPERTIES as $property) {
                        $values = [];
                        foreach ($entity['claims'][$property] ?? [] as $claim) {
                            if (($claim['rank'] ?? '') === 'deprecated') { continue; }
                            $value = $claim['mainsnak']['datavalue']['value'] ?? null;
                            if (is_string($value)) { $values[] = $value; }
                        }
                        $out[$qid][$property] = array_values(array_unique($values));
                    }
                }
            }
            return $out;
        });
    }

    private function api(array $params, bool $refresh = false): array
    {
        // Keep successful intermediate responses when a later request is throttled.
        ksort($params);
        $key = 'wd.response.v3.'.hash('sha256', json_encode($params));
        if ($refresh) { $this->cache->delete($key); }
        return $this->cache->get($key, function (ItemInterface $item) use ($params): array {
            $item->expiresAfter($params['action'] === 'query' ? 604800 : 2592000);
            $this->gate?->reserve();
            try {
                $params += ['format' => 'json', 'maxlag' => 5];
                $longQuery = strlen(http_build_query($params)) > 1800;
                $response = $this->http->request($longQuery ? 'POST' : 'GET', 'https://www.wikidata.org/w/api.php', [($longQuery ? 'body' : 'query') => $params, 'headers' => ['Accept' => 'application/json']]);
                $status = $response->getStatusCode();
                if (in_array($status, [429, 503], true)) { $this->throttled($response->getHeaders(false)['retry-after'][0] ?? null); }
                if ($status !== 200) { throw new UserFacingException('Wikidata ist gerade nicht verfügbar. Bitte später erneut versuchen oder das Werk manuell zuordnen.'); }
                $data = $response->toArray();
                if (in_array($data['error']['code'] ?? '', ['maxlag', 'ratelimited', 'readonly'], true)) { $this->throttled($response->getHeaders(false)['retry-after'][0] ?? null); }
                if (isset($data['error'])) { throw new UserFacingException('Wikidata konnte die ID-Zuordnung gerade nicht ausführen. Bitte erneut versuchen.'); }
                // Cache only the identifiers we use, never the complete entity payload.
                foreach ($data['entities'] ?? [] as $qid => $entity) {
                    $data['entities'][$qid] = ['claims' => array_intersect_key($entity['claims'] ?? [], array_flip(self::PROPERTIES))]
                        + array_intersect_key($entity, ['labels' => true, 'descriptions' => true]);
                }
                return $data;
            } catch (\Symfony\Contracts\HttpClient\Exception\ExceptionInterface) {
                throw new UserFacingException('Wikidata konnte nicht erreicht werden. Bitte erneut versuchen.');
            }
        });
    }

    private function throttled(?string $retryAfter): never
    {
        $seconds = $retryAfter !== null && ctype_digit($retryAfter) ? (int) $retryAfter : max(1, (strtotime($retryAfter ?? '') ?: time() + 60) - time());
        $seconds = max(1, $seconds);
        $this->gate?->defer($seconds);
        throw new RateLimitException($seconds);
    }
}
