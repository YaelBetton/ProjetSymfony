<?php

namespace App\EventSubscriber;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Journal des actions (TP7).
 *
 * Chaque action, c'est-à-dire chaque appel à une méthode de contrôleur (pages du site ET endpoints
 * de l'API), produit UNE ligne dans le journal « action » (var/log/<env>-AAAA-MM-JJ.log) :
 *
 *   [2026-11-30 17:47:34] action.INFO: API GET /api/jeu_video -> ApiController::listJeuxVideo (route api_jeu_video_index) : HTTP 200 en 35 ms
 *
 * La date/heure et le niveau sont ajoutés par Monolog (cf. app.log.formatter dans services.yaml).
 * Niveau selon le résultat : INFO (succès / redirection), WARNING (erreur client 4xx), ERROR (erreur serveur 5xx).
 */
#[WithMonologChannel('action')]
final class ActionLogSubscriber implements EventSubscriberInterface
{
    private const START_ATTRIBUTE = '_action_log_start';
    private const EXCEPTION_ATTRIBUTE = '_action_log_exception';

    public function __construct(
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 4096],      // le plus tôt possible : début du chronométrage
            KernelEvents::EXCEPTION => ['onKernelException', 4096],  // mémorise l'exception éventuelle
            KernelEvents::RESPONSE => ['onKernelResponse', -4096],   // le plus tard possible : statut HTTP final
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $event->getRequest()->attributes->set(self::START_ATTRIBUTE, microtime(true));
        }
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        if ($event->isMainRequest()) {
            $event->getRequest()->attributes->set(self::EXCEPTION_ATTRIBUTE, $event->getThrowable()::class);
        }
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return; // sous-requêtes (ex. page d'erreur) : déjà couvertes par la requête principale
        }

        $request = $event->getRequest();
        $route = (string) $request->attributes->get('_route');

        // Outils de développement (barre de debug, profiler) : pas des actions de l'application
        if (str_starts_with($route, '_') || str_starts_with($request->getPathInfo(), '/_')) {
            return;
        }

        $status = $event->getResponse()->getStatusCode();
        $start = $request->attributes->get(self::START_ATTRIBUTE, $request->server->get('REQUEST_TIME_FLOAT', microtime(true)));
        $duree = (int) round((microtime(true) - $start) * 1000);

        $message = sprintf(
            '%s %s %s -> %s (route %s) : HTTP %d en %d ms',
            str_starts_with($request->getPathInfo(), '/api') ? 'API' : 'SITE',
            $request->getMethod(),
            $request->getPathInfo(),
            $this->controllerName($request->attributes->get('_controller')),
            '' !== $route ? $route : 'aucune',
            $status,
            $duree,
        );

        if (null !== $exception = $request->attributes->get(self::EXCEPTION_ATTRIBUTE)) {
            $message .= ' - exception '.$exception;
        }

        $level = match (true) {
            $status >= 500 => LogLevel::ERROR,
            $status >= 400 => LogLevel::WARNING,
            default => LogLevel::INFO,
        };

        $this->logger->log($level, $message);
    }

    /**
     * Nom court du contrôleur appelé : « App\Controller\ApiController::ping » -> « ApiController::ping ».
     */
    private function controllerName(mixed $controller): string
    {
        if (\is_array($controller)) {
            $controller = (\is_object($controller[0]) ? $controller[0]::class : $controller[0]).'::'.$controller[1];
        }

        if (!\is_string($controller) || '' === $controller) {
            return 'aucun contrôleur';
        }

        return preg_replace('/^App\\\\Controller\\\\/', '', $controller);
    }
}
