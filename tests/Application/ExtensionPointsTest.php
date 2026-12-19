<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Contact;
use App\Entity\Prospect;
use App\Entity\Quote;
use App\Entity\Service;
use App\Event\ContactReceivedEvent;
use App\Event\DocumentSendingEvent;
use App\Event\SitemapEvent;
use App\Event\SlotEvent;
use App\EventSubscriber\PublicCacheSubscriber;
use App\Service\Billing\DocumentSender;
use App\Service\Contact\ContactRequestHandler;
use App\Service\ServicePages;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/** What modules plug into without touching the core (docs/11-ai-and-launch-plan.md §3 A, modules/README.md). */
final class ExtensionPointsTest extends WebTestCase
{
    public function testModulesAddMarkupToPublicSlotsAndPagesStayCacheable(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        static::getContainer()->get('event_dispatcher')->addListener(SlotEvent::class, static function (SlotEvent $event): void {
            match ($event->name) {
                'nav.links' => $event->addHtml('<a href="/fr/suite" data-slot="nav">Suite</a>'),
                'footer.company' => $event->addHtml('<li data-slot="footer">Suite</li>'),
                'service.after_content' => $event->addHtml('<p data-slot="service">' . htmlspecialchars((string) $event->context['service']->getId()) . '</p>'),
                default => null,
            };
        });

        $client->request('GET', '/fr');
        $this->assertSelectorExists('.site-menu a[data-slot="nav"]');
        $this->assertSelectorExists('.site-footer li[data-slot="footer"]');
        $this->assertTrue($client->getResponse()->headers->hasCacheControlDirective('public'));
        $this->assertEmpty($client->getResponse()->headers->getCookies());

        $service = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Service::class)->findOneBy([]);
        $client->request('GET', static::getContainer()->get(ServicePages::class)->path($service));
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('[data-slot="service"]', (string) $service->getId());
    }

    public function testAModulePageOptsIntoThePublicCache(): void
    {
        $subscriber = new PublicCacheSubscriber();
        $page = fn (array $attributes): Response => $this->respond($subscriber, new Request(attributes: $attributes));

        $this->assertTrue($page(['_route' => 'products_suite', '_public_cache' => true])->headers->hasCacheControlDirective('public'));
        $this->assertFalse($page(['_route' => 'products_suite'])->headers->hasCacheControlDirective('public'));
    }

    public function testModulesListTheirPagesInTheSitemap(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        static::getContainer()->get('event_dispatcher')->addListener(SitemapEvent::class, static function (SitemapEvent $event): void {
            $event->addPage(['fr' => 'http://localhost/fr/suite', 'en' => 'http://localhost/en/suite']);
        });

        $client->request('GET', '/sitemap.xml');
        $this->assertStringContainsString('<loc>http://localhost/en/suite</loc>', (string) $client->getResponse()->getContent());
    }

    public function testModulesHearAboutNewLeads(): void
    {
        static::bootKernel();
        $received = [];
        static::getContainer()->get('event_dispatcher')->addListener(ContactReceivedEvent::class, static function (ContactReceivedEvent $event) use (&$received): void {
            $received[] = [$event->contact->getEmail(), $event->isMeeting(), $event->contact->getId() !== null];
        });

        static::getContainer()->get(ContactRequestHandler::class)->handle(
            (new Contact())->setName('Ada')->setEmail('ada@example.com')->setSubject('Website')->setMessage('Hello'),
        );

        $this->assertSame([['ada@example.com', false, true]], $received, 'once, saved');
    }

    public function testAModuleCanStopADocumentFromBeingSent(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        static::getContainer()->get('event_dispatcher')->addListener(DocumentSendingEvent::class, static function (DocumentSendingEvent $event): void {
            $event->refuse('admin.action.not_sent');
        });
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($prospect = (new Prospect())->setUsername('ACME')->setEmail('acme@example.com'));
        $em->persist($quote = (new Quote())->setAmount(900)->setDevise('TND')->setProspect($prospect));
        $em->flush();

        $this->assertSame(['admin.action.not_sent', []], static::getContainer()->get(DocumentSender::class)->refusal($quote));
        $this->assertFalse(static::getContainer()->get(DocumentSender::class)->send($quote, 'en'));

        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $crawler = $client->request('GET', '/admin/quote/action/send?id=' . $quote->getId()->toBase32() . '&back=/admin/quote');
        $client->submit($crawler->selectButton('Envoyer au client')->form(['locale' => 'en']));
        $this->assertEmailCount(0);
        $this->assertSame('draft', $quote->getStatus());
    }

    private function respond(PublicCacheSubscriber $subscriber, Request $request): Response
    {
        $event = new ResponseEvent(static::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, new Response('page'));
        $subscriber->makePublic($event);

        return $event->getResponse();
    }
}
