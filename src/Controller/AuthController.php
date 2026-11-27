<?php
declare(strict_types=1);
namespace App\Controller;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

final class AuthController extends AbstractController
{
    #[Route('/login', name: 'app_login', methods: ['GET'])]
    public function login(): Response { return $this->render('login.html.twig'); }

    #[Route('/auth/trakt', name: 'auth_trakt_start', methods: ['POST'])]
    public function start(Request $request, ClientRegistry $clients, string $traktClientId): Response
    {
        if (!$this->isCsrfTokenValid('login', $request->request->get('_token'))) { throw $this->createAccessDeniedException(); }
        if ($traktClientId === '') {
            $this->addFlash('error', 'Bitte zuerst die Trakt-App in der .env konfigurieren.');
            return $this->redirectToRoute('app_login');
        }
        $client = $clients->getClient('trakt');
        $response = $client->redirect();
        $request->getSession()->set('trakt.pkce', $client->getOAuth2Provider()->getPkceCode());
        return $response;
    }

    #[Route('/auth/trakt/check', name: 'auth_trakt_check', methods: ['GET'])]
    public function check(): never { throw new \LogicException('Handled by Symfony Security.'); }

    #[Route('/logout', name: 'app_logout', methods: ['POST'])]
    public function logout(): never { throw new \LogicException('Handled by Symfony Security.'); }

    #[Route('/health', name: 'app_health', methods: ['GET'])]
    public function health(): Response { return new Response('ok', 200, ['Content-Type' => 'text/plain']); }
}
