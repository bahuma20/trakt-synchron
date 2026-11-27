<?php
declare(strict_types=1);
namespace App\Controller;

use App\Exception\{RateLimitException, UserFacingException};
use App\Mapping\{WikidataContribution, WikidataMapper};
use App\Synchronkartei\SynchronkarteiClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

final class WikidataController extends AbstractController
{
    #[Route('/speaker/{key}/wikidata/{index}', name: 'app_wikidata_contribute', requirements: ['key' => '[A-Za-z0-9_-]+', 'index' => '\d+'], methods: ['GET', 'POST'])]
    public function contribute(string $key, int $index, Request $request, SynchronkarteiClient $sk, WikidataMapper $wikidata, WikidataContribution $contribution): Response
    {
        $speaker = $sk->filmography('/person/'.$key.'/sprecher');
        $credit = $speaker['credits'][$index] ?? null;
        if (!$credit) { throw $this->createNotFoundException(); }
        $property = $credit['type'] === 'movie' ? 'P3844' : 'P4834';
        $draft = null; $error = null; $item = '';
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('wikidata.contribute', $request->request->get('_token'))) { throw $this->createAccessDeniedException(); }
            if ($request->request->getString('action') === 'refresh') {
                $ids = $wikidata->refreshExternalIds($credit['type'], $credit['skId']);
                $this->addFlash($ids ? 'success' : 'info', $ids ? 'Die Wikidata-Zuordnung wurde aktualisiert.' : 'Noch keine eindeutige Zuordnung gefunden. Nach einer Änderung kann der Wikidata-Suchindex etwas Zeit benötigen.');
                return $this->redirectToRoute('app_speaker', ['key' => $key, 'page' => intdiv($index, 40) + 1]);
            }
            $item = trim($request->request->getString('qid')) ?: $request->request->getString('candidate');
            try { $draft = $contribution->draft($credit['type'], $credit['skId'], $item); }
            catch (\InvalidArgumentException $e) { $error = $e->getMessage(); }
        }
        $candidates = [];
        if (!$draft) {
            try { $candidates = $wikidata->searchItems($credit['title'], $credit['type'], $credit['year']); }
            catch (RateLimitException | UserFacingException) { /* Manual Wikidata search remains available. */ }
        }
        $searchUrl = 'https://www.wikidata.org/w/index.php?'.http_build_query(['title' => 'Special:Search', 'search' => $credit['title'], 'ns0' => 1, 'uselang' => 'de'], '', '&', PHP_QUERY_RFC3986);
        return $this->render('wikidata.html.twig', compact('credit', 'key', 'index', 'property', 'draft', 'error', 'item', 'candidates', 'searchUrl'));
    }
}
