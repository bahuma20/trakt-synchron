<?php
declare(strict_types=1);
namespace App\Controller;

use App\Mapping\WorkMapping;
use App\Synchronkartei\{HtmlParser, SynchronkarteiClient};
use App\Trakt\{TraktClient, WatchHistory};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

final class BrowseController extends AbstractController
{
    public function __construct(private TraktClient $trakt, private SynchronkarteiClient $sk, private WorkMapping $mapping) {}

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(Request $request): Response
    {
        $q = mb_substr(trim($request->query->getString('q')), 0, 150);
        $type = $request->query->getString('type', 'movie') === 'show' ? 'show' : 'movie';
        return $this->render('home.html.twig', ['query' => $q, 'type' => $type, 'results' => $q !== '' ? $this->trakt->search($q, $type) : []]);
    }

    #[Route('/work/{type}/{id}', name: 'app_work', requirements: ['type' => 'movie|show', 'id' => '\d+'], methods: ['GET'])]
    public function work(string $type, int $id, Request $request): Response
    {
        $work = $this->workData($type, $id);
        if (!$work) { throw $this->createNotFoundException(); }
        $seasons = $episodes = $cast = [];
        $season = $request->query->has('season') ? max(0, $request->query->getInt('season')) : null;
        $episode = $request->query->has('episode') ? max(1, $request->query->getInt('episode')) : null;
        if ($type === 'show') {
            $seasons = $this->trakt->get('/shows/'.$id.'/seasons');
            if ($season !== null) { $episodes = $this->trakt->get('/shows/'.$id.'/seasons/'.$season, ['extended' => 'full']); }
        }
        if ($type === 'movie' || ($season !== null && $episode !== null)) { $cast = $this->trakt->cast($type, $id, $season, $episode); }
        return $this->render('work.html.twig', compact('work', 'type', 'id', 'seasons', 'episodes', 'season', 'episode', 'cast'));
    }

    #[Route('/work/{type}/{id}/voice/{person}', name: 'app_voice', requirements: ['type' => 'movie|show', 'id' => '\d+', 'person' => '\d+'], methods: ['GET', 'POST'])]
    public function voice(string $type, int $id, int $person, Request $request): Response
    {
        $work = $this->workData($type, $id);
        $actor = $this->trakt->get('/people/'.$person, ['extended' => 'full']);
        if (!$work || !$actor) { throw $this->createNotFoundException(); }
        $season = $request->query->has('season') ? max(0, $request->query->getInt('season')) : null;
        $episode = $request->query->has('episode') ? max(1, $request->query->getInt('episode')) : null;
        $skId = null;
        $mappingError = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('mapping', $request->request->get('_token'))) { throw $this->createAccessDeniedException(); }
            $input = trim($request->request->getString('sk_id'));
            $pattern = $type === 'movie' ? '~^(?:https://www\.synchronkartei\.de/film/)?(\d+)$~D' : '~^(?:https://www\.synchronkartei\.de/serie/)?(\d+)$~D';
            if (preg_match($pattern, $input, $m)) {
                // Validate the target is readable before persisting a user-confirmed link.
                $this->sk->cast(($type === 'movie' ? '/film/' : '/serie/').$m[1]);
                $this->mapping->save($type, $work, $m[1]);
                $params = $request->query->all();
                unset($params['remap']);
                return $this->redirectToRoute('app_voice', array_merge($params, compact('type', 'id', 'person')));
            }
            $mappingError = 'Bitte eine passende Synchronkartei-ID oder die vollständige Detail-URL eingeben.';
        }
        try { $skId = $this->mapping->find($type, $work); }
        catch (\RuntimeException $e) { $mappingError = $e->getMessage(); }
        if (!$skId || $request->query->getBoolean('remap')) {
            $candidates = [];
            try { $candidates = $this->sk->search($work['title'], $type); }
            catch (\RuntimeException) { /* Manual URL entry remains usable when search is unavailable. */ }
            return $this->render('mapping.html.twig', compact('work', 'actor', 'type', 'candidates', 'mappingError'));
        }
        $path = ($type === 'movie' ? '/film/' : '/serie/').$skId;
        $episodeUnconfirmed = false;
        if ($type === 'show') {
            if ($season === null || $episode === null) { return $this->redirectToRoute('app_work', compact('type', 'id')); }
            $episodeList = $this->sk->episodes($path.'/episode');
            $key = sprintf('S%02dE%02d', $season, $episode);
            if (isset($episodeList[$key])) { $path = $episodeList[$key]['path']; }
            else { $episodeUnconfirmed = true; }
        }
        $cast = $this->sk->cast($path);
        $matches = array_values(array_filter($cast, static fn ($credit) => HtmlParser::normalize($credit['actor']) === HtmlParser::normalize($actor['name'])));
        $selection = $request->query->getString('actor_path');
        if (!$matches && $selection !== '') {
            $matches = array_values(array_filter($cast, static fn ($credit) => $credit['actorPath'] === $selection));
        }
        return $this->render('voice.html.twig', compact('work', 'actor', 'cast', 'matches', 'type', 'id', 'person', 'season', 'episode', 'path', 'episodeUnconfirmed'));
    }

    #[Route('/history/sync', name: 'app_sync', methods: ['POST'])]
    public function sync(Request $request, WatchHistory $history): Response
    {
        if (!$this->isCsrfTokenValid('sync', $request->request->get('_token'))) { throw $this->createAccessDeniedException(); }
        $history->snapshot(true);
        $this->addFlash('success', 'Deine Trakt-Historie wurde aktualisiert.');
        return $this->redirectToRoute('app_home');
    }

    private function workData(string $type, int $id): array { return $this->trakt->get('/'.($type === 'movie' ? 'movies' : 'shows').'/'.$id, ['extended' => 'full']); }
}
