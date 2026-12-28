<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Action;

use Symfony\Component\HttpFoundation\Response;

/**
 * What a custom action returns: a message shown as a toast (then back to where the user was), a redirect, or any
 * response (a file download, a page of your own).
 */
final readonly class ActionResult
{
    /**
     * @param array<string, string> $parameters translation parameters of the message
     */
    private function __construct(
        public string $type,
        public ?string $message = null,
        public array $parameters = [],
        public ?string $url = null,
        public ?Response $response = null,
        public string $domain = 'messages',
    ) {
    }

    /**
     * A success toast. The message is plain text or a translation key (domain "messages").
     *
     * @param array<string, string> $parameters
     */
    public static function success(string $message, array $parameters = []): self
    {
        return new self('success', $message, $parameters);
    }

    /**
     * An error toast; nothing else happens.
     *
     * @param array<string, string> $parameters
     */
    public static function error(string $message, array $parameters = []): self
    {
        return new self('error', $message, $parameters);
    }

    /** Goes to this URL instead of back to the page the action was started from. */
    public static function redirect(string $url, ?string $message = null): self
    {
        return new self('success', $message, [], $url);
    }

    /** Translation domain of the message, instead of "messages". */
    public function withDomain(string $domain): self
    {
        return new self($this->type, $this->message, $this->parameters, $this->url, $this->response, $domain);
    }

    /** Sends this response as is (a download, your own page). */
    public static function response(Response $response): self
    {
        return new self('response', response: $response);
    }
}
