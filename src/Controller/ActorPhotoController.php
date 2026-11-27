<?php
declare(strict_types=1);
namespace App\Controller;

use App\Images\{ActorPhotoResolver, ActorPhotoUrl};
use App\Twig\ImageExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

final class ActorPhotoController extends AbstractController
{
    #[Route('/actor-photo', name: 'app_actor_photo', methods: ['GET'])]
    public function photo(Request $request, ActorPhotoResolver $photos, ActorPhotoUrl $urls, ImageExtension $images): Response
    {
        $name = $request->query->getString('name');
        if (!$urls->valid($name, $request->query->getString('sig'))) { throw $this->createNotFoundException(); }
        if ($request->hasSession()) { $request->getSession()->save(); }
        try {
            $photo = $photos->photo($name);
            $response = $this->redirect($images->url($photo));
            $response->setPrivate()->setMaxAge($photo ? 86400 : 3600);
        } catch (\App\Exception\UserFacingException) {
            $response = $this->redirect('/images/placeholder.svg');
            $response->setPrivate()->setMaxAge(30);
        }
        $response->headers->set('Vary', 'Cookie');
        return $response;
    }
}
