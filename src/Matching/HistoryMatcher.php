<?php
declare(strict_types=1);
namespace App\Matching;

use App\Mapping\{WikidataMapper, WorkMapping};
use App\Synchronkartei\SynchronkarteiClient;
use App\Trakt\WatchHistory;

final class HistoryMatcher
{
    public function __construct(private WikidataMapper $wikidata, private WorkMapping $mapping, private WatchHistory $history, private SynchronkarteiClient $sk) {}

    public function prepare(array $credits): array
    {
        $mapped = [];
        $missing = [];
        foreach ($credits as $credit) {
            $local = $this->mapping->reverse($credit['type'], $credit['skId']);
            if ($local) { $mapped[$credit['type'].':'.$credit['skId']] = $local; }
            else { $missing[] = $credit; }
        }
        $mapped += $this->wikidata->externalIdsForWorks($missing);
        return $mapped;
    }

    public function batch(array $credits, array $snapshot, ?array $prepared = null): array
    {
        $mapped = $prepared ?? $this->prepare($credits);
        $out = [];
        foreach ($credits as $credit) {
            $ids = $mapped[$credit['type'].':'.$credit['skId']] ?? null;
            $credit['workIds'] = $ids;
            $credit['status'] = $ids ? 'unseen' : 'unmapped';
            $credit['episodes'] = [];
            if ($ids && ($seen = $this->history->find($snapshot, $credit['type'], $ids))) {
                if ($credit['type'] === 'movie') { $credit['status'] = 'seen'; }
                else {
                    $credit['status'] = 'series';
                    if ($credit['rolePath']) {
                        $roleEpisodes = $this->sk->episodes($credit['rolePath']);
                        $credit['episodes'] = array_values(array_intersect(WatchHistory::episodes($seen), array_keys($roleEpisodes)));
                        if ($credit['episodes']) { $credit['status'] = 'seen'; }
                    }
                }
                $credit['traktId'] = $seen[$credit['type']]['ids']['trakt'];
                $credit['workIds'] = $seen[$credit['type']]['ids'];
            }
            $out[] = $credit;
        }
        return $out;
    }
}
