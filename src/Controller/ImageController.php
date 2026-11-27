<?php
declare(strict_types=1);
namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class ImageController extends AbstractController
{
    public function __construct(private HttpClientInterface $http, private string $appSecret) {}

    #[Route('/image', name: 'app_image', methods: ['GET'])]
    public function image(Request $request): Response
    {
        $url = $request->query->getString('url');
        $sig = $request->query->getString('sig');
        if (!hash_equals(hash_hmac('sha256', $url, $this->appSecret), $sig) || !self::allowed($url)) {
            throw $this->createNotFoundException();
        }
        // Release the PHP session lock so independent images can load concurrently.
        if ($request->hasSession()) { $request->getSession()->save(); }
        $response = new Response();
        $response->setPrivate()->setMaxAge(86400)->setEtag(hash('sha256', $url));
        $response->headers->set('Vary', 'Cookie');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if ($response->isNotModified($request)) { return $response; }
        // buffer=false prevents HttpClient from spilling the upstream body to a temporary file.
        try {
            $upstream = $this->http->request('GET', $url, ['buffer' => false, 'max_redirects' => 0, 'timeout' => 10, 'max_duration' => 15]);
            $headers = $upstream->getHeaders(false);
            $mime = strtolower(explode(';', $headers['content-type'][0] ?? '')[0]);
            if ($upstream->getStatusCode() !== 200 || !in_array($mime, ['image/webp', 'image/jpeg', 'image/png', 'image/avif'], true)) { throw new \RuntimeException(); }
            $body = '';
            foreach ($this->http->stream($upstream) as $chunk) {
                if ($chunk->isTimeout()) { throw new \RuntimeException(); }
                $body .= $chunk->getContent();
                if (strlen($body) > 5 * 1024 * 1024) { $upstream->cancel(); throw new \RuntimeException(); }
            }
            $response->headers->set('Content-Type', $mime);
            $response->setContent($body);
            return $response;
        } catch (\Throwable) {
            return $this->redirect('/images/placeholder.svg');
        }
    }

    public static function allowed(string $url): bool
    {
        $parts = parse_url($url);
        $hosts = [
            'media.trakt.tv' => '/',
            'walter-r2.trakt.tv' => '/images/',
            'walter.trakt.tv' => '/images/',
        ];
        return is_array($parts) && ($parts['scheme'] ?? '') === 'https'
            && isset($hosts[$parts['host'] ?? ''])
            && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['port'])
            && str_starts_with($parts['path'] ?? '', $hosts[$parts['host']]);
    }
}
