<?php

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Erreurs de l'API en JSON (TP7).
 *
 * Pour toute URL commençant par /api, les erreurs que le contrôleur ne gère pas lui-même
 * (webservice inexistant, méthode HTTP non autorisée, erreur serveur…) sont renvoyées en JSON
 * avec le code HTTP approprié, au lieu d'une page HTML :
 *   {"erreur": {"code": 405, "message": "..."}}
 */
final class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        #[Autowire('%kernel.debug%')] private readonly bool $debug,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Priorité > 0 : passe avant l'ErrorListener de Symfony (qui produirait une page HTML)
        return [KernelEvents::EXCEPTION => ['onKernelException', 10]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/api')) {
            return; // erreurs du site : pages d'erreur HTML habituelles
        }

        $exception = $event->getThrowable();
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : Response::HTTP_INTERNAL_SERVER_ERROR;
        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];

        $message = match ($status) {
            Response::HTTP_NOT_FOUND => sprintf('Aucun webservice ne correspond à « %s %s ».', $request->getMethod(), $request->getPathInfo()),
            Response::HTTP_METHOD_NOT_ALLOWED => sprintf(
                'La méthode HTTP %s n\'est pas autorisée pour ce webservice. Méthode(s) autorisée(s) : %s.',
                $request->getMethod(),
                $headers['Allow'] ?? '?',
            ),
            Response::HTTP_BAD_REQUEST => 'Requête invalide.',
            default => $status >= 500 ? 'Erreur interne du serveur.' : (Response::$statusTexts[$status] ?? 'Erreur.'),
        };

        $erreur = ['code' => $status, 'message' => $message];
        // En développement uniquement : détail technique de l'exception (jamais en production)
        if ($this->debug && $status >= 500) {
            $erreur['detail'] = $exception->getMessage();
        }

        $response = new JsonResponse(['erreur' => $erreur], $status, $headers);
        $response->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $event->setResponse($response);
    }
}
