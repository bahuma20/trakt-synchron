<?php
declare(strict_types=1);
namespace App\Mapping;

use App\Infrastructure\StateStore;

final class WorkMapping
{
    public function __construct(private StateStore $store, private WikidataMapper $wikidata) {}
    public function find(string $type, array $work): ?string
    {
        $saved = $this->store->get('mapping.'.$type.'.'.$work['ids']['trakt']);
        if ($saved) { return $saved['skId']; }
        $id = $this->wikidata->toSynchronkartei($type, $work['ids']);
        if ($id !== null) { $this->save($type, $work, $id, 'wikidata'); }
        return $id;
    }
    public function save(string $type, array $work, string $skId, string $method = 'manual'): void
    {
        if (!ctype_digit($skId)) { throw new \InvalidArgumentException('Ungültige ID.'); }
        $value = ['skId' => $skId, 'ids' => $work['ids'], 'method' => $method, 'time' => time()];
        $this->store->set('mapping.'.$type.'.'.$work['ids']['trakt'], $value);
        $this->store->set('reverse.'.$type.'.'.$skId, $value);
    }
    public function reverse(string $type, string $skId): ?array { return $this->store->get('reverse.'.$type.'.'.$skId)['ids'] ?? null; }
}
