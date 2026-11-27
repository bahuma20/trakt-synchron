<?php
declare(strict_types=1);
namespace App\Synchronkartei;

use Symfony\Component\DomCrawler\Crawler;

final class HtmlParser
{
    public function cast(string $html): array
    {
        $crawler = new Crawler($html);
        $rows = [];
        foreach ($crawler->filter('table tbody tr') as $node) {
            $row = new Crawler($node);
            $actor = $row->filter('a[href$="/darsteller"]');
            $speaker = $row->filter('a[href$="/sprecher"]');
            if (!$actor->count() || !$speaker->count()) { continue; }
            $cells = $row->filter('td');
            $role = $cells->count() > 2 ? $cells->eq(2)->text() : '';
            $rows[] = ['actor' => $actor->first()->text(), 'actorPath' => $actor->first()->attr('href'),
                'speaker' => $speaker->first()->text(), 'speakerPath' => $speaker->first()->attr('href'), 'role' => $role];
        }
        return $rows;
    }

    public function episodes(string $html): array
    {
        $crawler = new Crawler($html);
        $out = [];
        foreach ($crawler->filter('table tbody tr') as $node) {
            $row = new Crawler($node);
            $link = $row->filter('a[href*="/episode/"]');
            if (!$link->count()) { continue; }
            $heading = (new \DOMXPath($node->ownerDocument))->query('preceding::h2[1]', $node);
            $seasonText = $heading->length ? $heading->item(0)->textContent : '';
            if (!preg_match('/Staffel\s+(\d+)/u', $seasonText, $match)) { continue; }
            $number = trim($link->first()->text());
            if (!ctype_digit($number)) { continue; }
            $cells = $row->filter('td');
            $out[sprintf('S%02dE%02d', (int) $match[1], (int) $number)] = [
                'path' => $link->first()->attr('href'),
                'title' => $cells->count() > 1 ? $cells->eq(1)->text() : '',
                'originalTitle' => $cells->count() > 2 ? $cells->eq(2)->text() : '',
            ];
        }
        return $out;
    }

    public function filmography(string $html): array
    {
        $crawler = new Crawler($html);
        $credits = [];
        foreach ($crawler->filter('li') as $node) {
            $row = new Crawler($node);
            $actor = $row->children('a[href$="/darsteller"]');
            $media = $row->children('a[href^="/film/"], a[href^="/serie/"]');
            if (!$actor->count() || !$media->count()) { continue; }
            $path = $media->first()->attr('href');
            if (!preg_match('~^/(film|serie)/(\d+)$~', $path, $m)) { continue; }
            $em = $row->children('em');
            $role = $em->count() ? $em->first()->text() : '';
            $hint = $row->children('a[href^="/hinweis/"]');
            $hintPath = $hint->count() ? $hint->last()->attr('href') : '';
            $roleId = preg_match('~/serienrolle/(\d+)~', $hintPath, $rm) ? $rm[1] : null;
            $text = preg_replace('/\s+/u', ' ', $row->text());
            // Ignore audio-player URL/metadata; retain version and episode notes from the credit itself.
            $text = preg_replace('/Hörprobe abspielen/u', '', $text);
            preg_match('/\((\d{4})(?:[-–]\d{4})?\)/u', $text, $year);
            $credit = ['type' => $m[1] === 'film' ? 'movie' : 'show', 'skId' => $m[2], 'path' => $path,
                'title' => $media->first()->text(), 'year' => $year[1] ?? null,
                'actor' => $actor->first()->text(), 'actorPath' => $actor->first()->attr('href'),
                'role' => $role, 'rolePath' => $roleId ? '/serie/'.$m[2].'/rolle/'.$roleId : null,
                'note' => trim($text)];
            $key = hash('sha256', $path.$credit['actorPath'].$role.$hintPath);
            $credits[$key] = $credit;
        }
        return ['name' => $crawler->filter('h1')->first()->text(), 'credits' => array_values($credits)];
    }

    public static function normalize(string $name): string
    {
        $name = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $name);
        return preg_replace('/[^a-z0-9]/', '', $name);
    }
}
