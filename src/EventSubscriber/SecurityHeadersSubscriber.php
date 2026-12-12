<?php

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Security headers on every page, and one address for the site.
 *
 * - The pages cannot be shown inside another site's frame (clickjacking on the login and
 *   password forms): Content-Security-Policy frame-ancestors, plus X-Frame-Options for old browsers.
 * - Browsers do not guess file types (nosniff) and send only the origin to other sites.
 * - Over HTTPS in production, browsers are told to use HTTPS from now on (HSTS). The header is
 *   sent only on HTTPS answers, so a server that sees plain HTTP behind a proxy is never locked out.
 * - In production, www.agronex.ro moves to agronex.ro, so emailed links and the Google/Facebook
 *   return address are always on the same host.
 */
final class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    public function __construct(#[Autowire('%kernel.environment%')] private string $environment)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onRequest', 256],
            KernelEvents::RESPONSE => 'onResponse',
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $this->environment !== 'prod' || !str_starts_with($request->getHost(), 'www.')) {
            return;
        }
        $target = 'https://'.substr($request->getHost(), 4).$request->getRequestUri();
        // 308 keeps the method and body of a form sent to the old host.
        $event->setResponse(new RedirectResponse($target, $request->isMethodSafe() ? 301 : 308));
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $headers = $event->getResponse()->headers;
        $defaults = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "frame-ancestors 'none'",
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
        ];
        foreach ($defaults as $name => $value) {
            if (!$headers->has($name)) {
                $headers->set($name, $value);
            }
        }
        if ($this->environment === 'prod' && $event->getRequest()->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
    }
}
