<?php
declare(strict_types=1);
namespace App\Trakt;

use App\Infrastructure\StateStore;
use Symfony\Component\Lock\LockFactory;

final class WatchHistory
{
    public function __construct(private TraktClient $trakt, private StateStore $store, private LockFactory $lockFactory) {}

    public function snapshot(bool $force = false): array
    {
        $lock = $this->lockFactory->createLock('history-sync', 90);
        $lock->acquire(true);
        try {
            $old = $this->store->get('history');
            $completeFormat = ($old['version'] ?? 0) >= 2;
            if (!$force && $completeFormat && $old['checked'] > time() - 300) { return $old; }
            $activities = $this->trakt->authenticated('/sync/last_activities');
            $fingerprint = hash('sha256', json_encode([$activities['movies']['watched_at'] ?? null, $activities['shows'] ?? null, $activities['episodes']['watched_at'] ?? null], JSON_THROW_ON_ERROR));
            if (!$force && $completeFormat && $old['fingerprint'] === $fingerprint) {
                $old['checked'] = time();
                $this->store->set('history', $old);
                return $old;
            }
            $movies = $this->trakt->authenticatedAll('/sync/watched/movies');
            $shows = $this->trakt->authenticatedAll('/sync/watched/shows');
            $snapshot = ['version' => 2, 'movies' => $movies, 'shows' => $shows, 'fingerprint' => $fingerprint, 'checked' => time(), 'synced' => time()];
            $this->store->set('history', $snapshot);
            return $snapshot;
        } finally { $lock->release(); }
    }

    public function find(array $snapshot, string $type, array $ids): ?array
    {
        $field = $type === 'movie' ? 'movie' : 'show';
        foreach ($snapshot[$type === 'movie' ? 'movies' : 'shows'] as $entry) {
            $matched = false;
            $conflict = false;
            foreach (['trakt', 'imdb', 'tmdb', 'tvdb'] as $id) {
                $candidate = $entry[$field]['ids'][$id] ?? null;
                if (empty($ids[$id]) || empty($candidate)) { continue; }
                if ((string) $ids[$id] === (string) $candidate) { $matched = true; }
                else { $conflict = true; }
            }
            if ($matched && !$conflict) { return $entry; }
        }
        return null;
    }

    public static function episodes(array $show): array
    {
        $episodes = [];
        foreach ($show['seasons'] ?? [] as $season) {
            foreach ($season['episodes'] ?? [] as $episode) {
                $episodes[] = sprintf('S%02dE%02d', $season['number'], $episode['number']);
            }
        }
        return $episodes;
    }
}
