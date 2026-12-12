<?php

declare(strict_types=1);

namespace App\Service\Contact;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\HttpFoundation\Request;
use Turnstile\Client\Client;
use Turnstile\Turnstile;

/** Checks the Cloudflare Turnstile answer sent with a public form. */
class TurnstileVerifier
{
    public function __construct(
        #[Autowire(env: 'SITE_SECRET')]
        private readonly string $secretKey,
    ) {
    }

    public function verify(Request $request): bool
    {
        $token = $request->request->get('cf-turnstile-response');
        if (!is_string($token) || $token === '') {
            return false;
        }
        $turnstile = new Turnstile(client: new Client(new Psr18Client()), secretKey: $this->secretKey);

        // Real visitor IP, resolved through the trusted proxy config (framework.trusted_proxies).
        return $turnstile->verify($token, $request->getClientIp())->success;
    }
}
