<?php
declare(strict_types=1);
namespace App\Controller;

use App\Images\WorkPosterResolver;
use App\Presentation\TraktMediaLink;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

final class TraktLinkController extends AbstractController
{
    #[Route('/open-trakt', name: 'app_open_trakt', methods: ['GET'])]
    public function open(Request $request, TraktMediaLink $links, WorkPosterResolver $works): Response
    {
        $type = $request->query->getString('type'); $source = $request->query->getString('source'); $id = $request->query->getString('id');
        if (!$links->valid($type, $source, $id, $request->query->getString('sig'))) { throw $this->createNotFoundException(); }
        if ($request->hasSession()) { $request->getSession()->save(); }
        $work = $works->work($type, $source, $id);
        $target = $links->url($type, isset($work['ids']['trakt']) ? ['trakt' => $work['ids']['trakt']] : null);
        if ($target === null) { throw new \App\Exception\UserFacingException('Der passende Trakt-Eintrag konnte nicht eindeutig ermittelt werden.'); }
        return $this->redirect($target)->setPrivate()->setMaxAge(3600);
    }
}
