<?php
declare(strict_types=1);
namespace App\Controller;

use App\Images\{WorkPosterResolver, WorkPosterUrl};
use App\Twig\ImageExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

final class WorkPosterController extends AbstractController
{
    #[Route('/work-poster', name: 'app_work_poster', methods: ['GET'])]
    public function poster(Request $request, WorkPosterUrl $urls, WorkPosterResolver $posters, ImageExtension $images): Response
    {
        $type = $request->query->getString('type'); $source = $request->query->getString('source'); $id = $request->query->getString('id');
        if (!$urls->valid($type, $source, $id, $request->query->getString('sig'))) { throw $this->createNotFoundException(); }
        if ($request->hasSession()) { $request->getSession()->save(); }
        try {
            $poster = $posters->poster($type, $source, $id);
            $response = $this->redirect($poster ? $images->url($poster) : '/images/poster-placeholder.svg');
            $response->setPrivate()->setMaxAge($poster ? 86400 : 3600);
        } catch (\App\Exception\UserFacingException) {
            $response = $this->redirect('/images/poster-placeholder.svg');
            $response->setPrivate()->setMaxAge(30);
        }
        $response->headers->set('Vary', 'Cookie');
        return $response;
    }
}
