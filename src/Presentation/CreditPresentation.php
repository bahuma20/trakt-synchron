<?php
declare(strict_types=1);
namespace App\Presentation;

use App\Images\{ActorPhotoUrl, WorkPosterUrl};
use App\Mapping\{WikidataMapper, WorkMapping};
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class CreditPresentation
{
    public function __construct(private ActorPhotoUrl $actors, private WorkPosterUrl $posters, private WorkMapping $mapping, private WikidataMapper $wikidata, private UrlGeneratorInterface $router, private TraktMediaLink $traktLinks) {}
    public function decorate(array $credit, string $speaker, int $index): array
    {
        $ids = array_key_exists('workIds', $credit) ? $credit['workIds'] : ($this->mapping->reverse($credit['type'], $credit['skId']) ?? $this->wikidata->cachedExternalIds($credit['type'], $credit['skId']));
        $credit['actorPhotoUrl'] = $this->actors->url($credit['actor']);
        $credit['posterUrl'] = $this->posters->url($credit['type'], $ids);
        $credit['wikidataUrl'] = $this->router->generate('app_wikidata_contribute', ['key' => $speaker, 'index' => $index]);
        $credit['traktUrl'] = $this->traktLinks->url($credit['type'], $ids);
        return $credit;
    }
}
