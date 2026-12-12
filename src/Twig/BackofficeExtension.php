<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Notification;
use App\Licence\LicenceStatus;
use App\Repository\NotificationRepository;
use Twig\Attribute\AsTwigFunction;

/** The notification bell and the licence warning of the new admin's top bar (templates/backoffice/_topbar.html.twig). */
final readonly class BackofficeExtension
{
    public function __construct(private NotificationRepository $notifications, private LicenceStatus $licence)
    {
    }

    /** @return array{unread: int, latest: list<Notification>} */
    #[AsTwigFunction('backoffice_notifications')]
    public function notifications(): array
    {
        return ['unread' => \count($this->notifications->findUnread()), 'latest' => array_values($this->notifications->findLatest(5))];
    }

    /** Enterprise modules installed without a valid licence: the top bar links to Paramètres → Licence. */
    #[AsTwigFunction('backoffice_licence_warning')]
    public function licenceWarning(): bool
    {
        return $this->licence->needsAttention();
    }
}
