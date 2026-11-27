<?php
declare(strict_types=1);
namespace App\EventSubscriber;

use App\Exception\UserFacingException;
use App\Exception\RateLimitException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\{JsonResponse, Response};
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;

final class ErrorSubscriber implements EventSubscriberInterface
{
    public function __construct(private Environment $twig) {}
    public static function getSubscribedEvents(): array { return [KernelEvents::EXCEPTION => ['onException', -10]]; }
    public function onException(ExceptionEvent $event): void
    {
        $error = $event->getThrowable();
        if ($error instanceof RateLimitException) {
            $response = str_starts_with($event->getRequest()->getPathInfo(), '/api/')
                ? new JsonResponse(['error' => $error->getMessage(), 'retryAfter' => $error->retryAfter], 429)
                : new Response($this->twig->render('error.html.twig', ['message' => $error->getMessage()]), 429);
            $response->headers->set('Retry-After', (string) $error->retryAfter);
            $response->headers->set('Cache-Control', 'no-store');
            $event->setResponse($response);
            return;
        }
        // Let Symfony handle programming errors in development, never expose upstream responses.
        if (!$error instanceof UserFacingException && !$error instanceof HttpExceptionInterface) { return; }
        $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 502;
        $message = $error instanceof UserFacingException ? $error->getMessage() : match ($status) {
            404 => 'Dieser Eintrag wurde nicht gefunden.', 403 => 'Dieser Zugriff ist nicht erlaubt.', default => 'Die Anfrage konnte nicht verarbeitet werden.',
        };
        if (str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            $event->setResponse(new JsonResponse(['error' => $message], $status));
        } else {
            $event->setResponse(new Response($this->twig->render('error.html.twig', ['message' => $message]), $status));
        }
    }
}
