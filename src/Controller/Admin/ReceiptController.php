<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Backoffice\MediaStorage;
use App\Service\UploadService;
use App\Storage\PrivateFileResponse;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\MimeTypes;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The photo of an expense's receipt: private, unlike the images of the public site. Its address has no .png or .jpg at
 * the end: nginx serves those from the disk and would answer 404 without asking the app.
 */
#[IsGranted('ADMIN_EXPENSE_DETAIL')]
final class ReceiptController extends AbstractController
{
    #[Route(path: '/admin/receipts/{name}/{extension}', name: 'admin_receipt', requirements: ['name' => '[0-9a-f]{32}', 'extension' => '[a-z0-9]{2,5}'], methods: ['GET'])]
    public function open(string $name, string $extension, UploadService $uploads): Response
    {
        $file = $name . '.' . $extension;
        $stream = $uploads->readPrivate(MediaStorage::RECEIPTS . '/' . $file) ?? throw $this->createNotFoundException('File not found.');

        return new PrivateFileResponse($stream, $file, MimeTypes::getDefault()->getMimeTypes($extension)[0] ?? 'application/octet-stream');
    }
}
