<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Http;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Responses of pages that may be shown in the admin's dialog (request header X-Admin-Modal, sent by admin.js).
 */
final class AdminResponse
{
    public const string MODAL_HEADER = 'X-Admin-Modal';
    public const string MODAL_DONE_HEADER = 'X-Admin-Modal-Done';

    /**
     * After a successful POST: a redirect to $url, or, in a dialog, 204 with $url in X-Admin-Modal-Done, so admin.js
     * closes the dialog and opens $url (flash messages show there as toasts).
     */
    public static function done(Request $request, string $url): Response
    {
        return self::isModal($request)
            ? new Response('', Response::HTTP_NO_CONTENT, [self::MODAL_DONE_HEADER => $url])
            : new RedirectResponse($url);
    }

    /** Whether the page is requested by the admin's dialog. */
    public static function isModal(Request $request): bool
    {
        return $request->headers->has(self::MODAL_HEADER);
    }
}
