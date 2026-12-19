<?php

declare(strict_types=1);

namespace App\Service\Contact;

use App\Entity\Contact;
use App\Entity\Meeting;
use App\Entity\Notification;
use App\Event\ContactReceivedEvent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/** Saves a contact or meeting request, notifies the owner (admin bell + email) and confirms to the visitor. */
final readonly class ContactRequestHandler
{
    /** @param string[] $ownerEmails */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private UrlGeneratorInterface $router,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
        private EventDispatcherInterface $dispatcher,
        #[Autowire(env: 'csv:OWNER_EMAILS')]
        private array $ownerEmails,
    ) {
    }

    public function handle(Contact $contact): void
    {
        $isMeeting = $contact instanceof Meeting;
        $this->entityManager->persist($contact);
        $this->entityManager->flush(); // the id is needed for the admin link

        $description = 'Nouvelle demande de ' . ($isMeeting ? 'rendez-vous' : 'contact');
        $route = $isMeeting ? 'ajroud_admin_meeting_edit' : 'ajroud_admin_contact_edit';
        $this->entityManager->persist(new Notification(
            $contact->getSubject(),
            $description,
            $this->router->generate($route, ['id' => $contact->getId()]),
        ));
        $this->entityManager->flush();
        $this->logger->info('New contact request', ['id' => $contact->getId(), 'meeting' => $isMeeting]);
        $this->dispatcher->dispatch(new ContactReceivedEvent($contact));

        $subject = $this->translator->trans('form.email.subject');
        $this->send((new TemplatedEmail())
            ->to((string) $contact->getEmail())
            ->subject($subject)
            ->htmlTemplate('main/email/email.html.twig')
            ->context([
                'subject' => $subject,
                'body' => $this->translator->trans('form.email.body'),
                'username' => $contact->getName(),
            ]));
        $this->send((new Email())->to(...$this->ownerEmails)->subject((string) $contact->getSubject())->text(
            $this->ownerSummary($contact, $description, $this->router->generate($route, ['id' => $contact->getId()], UrlGeneratorInterface::ABSOLUTE_URL)),
        ));
    }

    /** Plain text for the owners (in French): who, what, budget, timeline, where they came from, and the admin link. */
    private function ownerSummary(Contact $contact, string $description, string $adminUrl): string
    {
        $lines = [
            $description,
            '',
            'Nom : ' . $contact->getName(),
            'E-mail : ' . $contact->getEmail(),
            'Sujet : ' . $contact->getSubject(),
            'Budget : ' . ($contact->getBudget()?->trans($this->translator, 'fr') ?? '-'),
            'Démarrage : ' . ($contact->getTimeline()?->trans($this->translator, 'fr') ?? '-'),
            'Provenance : ' . ($contact->getAttributionText() ?: '-'),
            '',
            $adminUrl,
        ];

        return implode("\n", $lines);
    }

    /** The request is already saved: a mail problem is logged, not shown to the visitor as a failure. */
    private function send(Email $email): void
    {
        try {
            $this->mailer->send($email);
        } catch (Throwable $e) {
            $this->logger->error('Contact email not sent', ['exception' => $e]);
        }
    }
}
