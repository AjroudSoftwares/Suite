<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Contact;
use App\Form\ContactType;
use App\Repository\ServiceRepository;
use App\Service\Contact\Attribution;
use App\Service\Contact\ContactRequestHandler;
use App\Service\Contact\TurnstileVerifier;
use App\Twig\PlainText;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The public site: home, about, contact, legal (docs/14-simple-site-plan.md). A module can replace a page with a
 * route of the same name, or its template (the internal module `website` does both on ajroudsoftwares.tn).
 */
#[Route(path: '/{_locale}', name: 'main_', requirements: ['_locale' => '%app.locales%'])]
class MainController extends AbstractController
{
    #[Route(path: '', name: 'index')]
    public function index(): Response
    {
        return $this->render('main/index.html.twig');
    }

    #[Route(path: '/contact', name: 'contact')]
    public function contact(
        Request $request,
        ServiceRepository $services,
        ContactRequestHandler $handler,
        TurnstileVerifier $turnstile,
        LoggerInterface $logger,
        #[Autowire(env: 'SITE_KEY')]
        string $siteKey,
    ): Response
    {
        $service = $services->findOneBy(['id' => $request->query->getInt('service'), 'disabled' => false]);
        // ?service=<id> or ?subject=<text> (links from other pages, e.g. a module's offers) fill in the subject.
        $subject = $service ? PlainText::of($service->getTitle()) : mb_substr(trim(strip_tags($request->query->getString('subject'))), 0, 120);
        $form = $this->createForm(ContactType::class, $subject !== '' ? (new Contact())->setSubject($subject) : null);
        $form->handleRequest($request);
        $notice = null;
        if ($form->isSubmitted() && $form->isValid()) {
            if (!$turnstile->verify($request)) {
                $logger->warning('Turnstile check failed', ['route' => 'main_contact']);
                $notice = ['danger', 'form.error.captcha'];
            } else {
                $contact = $form->getData();
                \assert($contact instanceof Contact);
                $contact->setAttribution(Attribution::parse($form->get('attribution')->getData()));
                $handler->handle($contact);
                $notice = ['success', 'form.success.contact'];
                $form = $this->createForm(ContactType::class); // empty form
            }
        }

        return $this->render('main/contact.html.twig', ['contact' => $form->createView(), 'key' => $siteKey, 'notice' => $notice]);
    }

    #[Route(path: '/aboutus', name: 'aboutus')]
    public function aboutUs(): Response
    {
        return $this->render('main/aboutus.html.twig');
    }

    #[Route(path: '/terms', name: 'terms')]
    public function terms(Request $request): Response
    {
        return $this->render('main/terms.html.twig', ['_locale' => $request->getLocale()]);
    }
}
