<?php
declare(strict_types=1);
namespace App\Mapping;

final class WikidataContribution
{
    public function draft(string $type, string $skId, string $item): array
    {
        if (!in_array($type, ['movie', 'show'], true) || !ctype_digit($skId)
            || !preg_match('~^(?:https://www\.wikidata\.org/wiki/)?(Q[1-9]\d*)$~D', trim($item), $match)) {
            throw new \InvalidArgumentException('Bitte eine Wikidata-Q-ID oder die vollständige Eintrags-URL eingeben.');
        }
        $qid = $match[1];
        $property = $type === 'movie' ? 'P3844' : 'P4834';
        $source = 'https://www.synchronkartei.de/'.($type === 'movie' ? 'film' : 'serie').'/'.$skId;
        $command = $qid.'|'.$property.'|"'.$skId.'"|S854|"'.$source.'"';
        return ['qid' => $qid, 'property' => $property, 'value' => $skId, 'source' => $source,
            'itemUrl' => 'https://www.wikidata.org/wiki/'.$qid,
            'command' => $command, 'url' => 'https://quickstatements.toolforge.org/#/v1='.rawurlencode($command)];
    }
}
