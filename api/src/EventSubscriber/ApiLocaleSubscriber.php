<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class ApiLocaleSubscriber implements EventSubscriberInterface
{
    private const API_PREFIX = '/api/v1/';
    private const SUPPORTED_LOCALES = ['en', 'fr'];

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['resolveLocale', 20],
            KernelEvents::RESPONSE => ['addLocaleHeaders', -10],
        ];
    }

    public function resolveLocale(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), self::API_PREFIX)) {
            return;
        }

        $explicitLocale = $request->query->get('lang');
        $locale = is_string($explicitLocale) && in_array($explicitLocale, self::SUPPORTED_LOCALES, true)
            ? $explicitLocale
            : ($request->getPreferredLanguage(self::SUPPORTED_LOCALES) ?? 'en');
        $request->setLocale($locale);
        $request->attributes->set('_api_locale', $locale);
        $request->attributes->set('_api_locale_explicit', is_string($explicitLocale) && in_array($explicitLocale, self::SUPPORTED_LOCALES, true));
    }

    public function addLocaleHeaders(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), self::API_PREFIX)) {
            return;
        }

        $locale = $request->attributes->get('_api_locale');
        if (!is_string($locale)) {
            return;
        }

        $response = $event->getResponse();
        $response->headers->set('Content-Language', $locale);
        if (!$request->attributes->getBoolean('_api_locale_explicit')) {
            $response->setVary('Accept-Language', false);
        }
    }
}
