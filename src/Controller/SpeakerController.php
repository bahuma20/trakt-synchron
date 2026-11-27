<?php
declare(strict_types=1);
namespace App\Controller;

use App\Matching\HistoryMatcher;
use App\Presentation\CreditPresentation;
use App\Synchronkartei\SynchronkarteiClient;
use App\Trakt\WatchHistory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response, JsonResponse};
use Symfony\Component\Routing\Attribute\Route;

final class SpeakerController extends AbstractController
{
    public function __construct(private SynchronkarteiClient $sk, private WatchHistory $history, private HistoryMatcher $matcher, private CreditPresentation $presentation) {}

    #[Route('/speaker/{key}', name: 'app_speaker', requirements: ['key' => '[A-Za-z0-9_-]+'], methods: ['GET'])]
    public function speaker(string $key, Request $request): Response
    {
        $speaker = $this->sk->filmography('/person/'.$key.'/sprecher');
        $page = max(1, $request->query->getInt('page', 1));
        $total = count($speaker['credits']);
        $credits = array_slice($speaker['credits'], ($page - 1) * 40, 40);
        foreach ($credits as $i => &$credit) { $credit = $this->presentation->decorate($credit, $key, ($page - 1) * 40 + $i); }
        unset($credit);
        return $this->render('speaker.html.twig', compact('speaker', 'key', 'page', 'total', 'credits'));
    }

    #[Route('/api/speaker/{key}/matches', name: 'app_matches', requirements: ['key' => '[A-Za-z0-9_-]+'], methods: ['GET'])]
    public function matches(string $key, Request $request): JsonResponse
    {
        // Small batches keep PHP requests short; the browser resumes the scan and shows progress.
        $speaker = $this->sk->filmography('/person/'.$key.'/sprecher');
        $offset = max(0, $request->query->getInt('offset'));
        $batch = array_slice($speaker['credits'], $offset, 25);
        $snapshot = $this->history->snapshot();
        // Resolve 100 works together, then keep expensive episode checks in smaller requests.
        $window = array_slice($speaker['credits'], intdiv($offset, 100) * 100, 100);
        $prepared = $this->matcher->prepare($window);
        $results = $this->matcher->batch($batch, $snapshot, $prepared);
        foreach ($results as $i => &$credit) { $credit = $this->presentation->decorate($credit, $key, $offset + $i); }
        unset($credit);
        return $this->json(['credits' => $results, 'next' => $offset + count($batch), 'total' => count($speaker['credits']), 'synced' => $snapshot['synced']])->setPrivate()->setMaxAge(0);
    }
}
