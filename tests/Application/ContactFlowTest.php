<?php

namespace App\Tests\Application;

use App\Entity\Contact;
use App\Entity\LeadBudget;
use App\Entity\LeadTimeline;
use App\Entity\Meeting;
use App\Entity\Notification;
use App\Service\Contact\TurnstileVerifier;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** A visitor's request is saved, shown in the admin bell, and emailed to both sides. */
class ContactFlowTest extends WebTestCase
{
    #[DataProvider('forms')]
    public function testRequestIsSavedAndEveryoneIsNotified(string $url, string $form, string $entity, string $description): void
    {
        $client = static::createClient();
        $turnstile = $this->createStub(TurnstileVerifier::class);
        $turnstile->method('verify')->willReturn(true);
        $client->disableReboot();
        static::getContainer()->set(TurnstileVerifier::class, $turnstile);
        $crawler = $client->request('GET', $url);

        $client->submit($crawler->selectButton('Send')->form([
            "{$form}[name]" => 'John Doe',
            "{$form}[email]" => 'john@example.com',
            "{$form}[subject]" => 'My project',
            "{$form}[message]" => '<p>Hello</p>',
            "{$form}[budget]" => '2k_10k',
            "{$form}[timeline]" => 'asap',
            // as app.js fills it; unknown keys and markup are dropped
            "{$form}[attribution]" => '{"source":"linkedin","medium":"social","landing":"/fr/services","evil":"x","referrer":"<b>lnkd.in</b>"}',
        ]));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('.alert-success');
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $saved = $em->getRepository($entity)->findOneBy(['email' => 'john@example.com']);
        $this->assertInstanceOf($entity, $saved);
        $this->assertSame(LeadBudget::From2kTo10k, $saved->getBudget());
        $this->assertSame(LeadTimeline::Asap, $saved->getTimeline());
        $this->assertSame(['source' => 'linkedin', 'medium' => 'social', 'referrer' => 'lnkd.in', 'landing' => '/fr/services'], $saved->getAttribution());
        $notification = $em->getRepository(Notification::class)->findOneBy(['title' => 'My project']);
        $this->assertSame($description, $notification?->getDescription());
        $this->assertStringContainsString('/' . $saved->getId() . '/edit', (string) $notification->getLink());

        $recipients = [];
        $ownerText = '';
        foreach ($this->getMailerMessages() as $message) {
            if ($message instanceof \Symfony\Component\Mime\Email && !$message instanceof \Symfony\Bridge\Twig\Mime\TemplatedEmail) {
                $ownerText = (string) $message->getTextBody();
            }
            foreach ($message->getTo() as $address) {
                $recipients[] = $address->getAddress();
            }
        }
        $this->assertContains('john@example.com', $recipients, 'confirmation to the visitor');
        $this->assertGreaterThanOrEqual(2, count(array_unique($recipients)), 'and an email to the owner');
        $this->assertStringContainsString('Budget : 2 000 – 10 000 €', $ownerText);
        $this->assertStringContainsString('Provenance : linkedin / social · from lnkd.in · on /fr/services', $ownerText);
        $this->assertStringContainsString('/' . $saved->getId() . '/edit', $ownerText, 'with the admin link');
        if ($saved instanceof Meeting) {
            $this->assertSame(1, $saved->getService()?->getId());
        }
    }

    public static function forms(): iterable
    {
        yield 'contact' => ['/en/contact', 'contact', Contact::class, 'Nouvelle demande de contact'];
        yield 'meeting' => ['/en/meeting/1', 'meeting', Meeting::class, 'Nouvelle demande de rendez-vous'];
    }
}
