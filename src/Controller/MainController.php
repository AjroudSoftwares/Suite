<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Contact;
use App\Entity\Meeting;
use App\Entity\Service;
use App\Form\ContactType;
use App\Form\DateFilterType;
use App\Form\MeetingType;
use App\Repository\AdminRepository;
use App\Repository\ProjectRepository;
use App\Repository\ServiceRepository;
use App\Service\Contact\Attribution;
use App\Service\Contact\ContactRequestHandler;
use App\Service\Contact\TurnstileVerifier;
use App\Service\Feed\FeedAggregator;
use App\Service\ServicePages;
use DateTime;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/{_locale}', name: 'main_', requirements: ['_locale' => '%app.locales%'])]
class MainController extends AbstractController
{
    public function __construct(
        private readonly ServiceRepository $services,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route(path: '', name: 'index')]
    public function index(ProjectRepository $projects): Response
    {
        return $this->render('main/index.html.twig', [
            'services' => $this->services->findPublished(),
            'projects' => $projects->findPublished(),
        ]);
    }

    #[Route(path: '/services', name: 'services')]
    public function services(): Response
    {
        return $this->render('main/services.html.twig', ['services' => $this->services->findPublished()]);
    }

    #[Route(path: '/services/{id}-{slug}', name: 'service', requirements: ['id' => '\d+', 'slug' => '[a-z0-9-]+'])]
    public function service(Service $service, string $slug, ServicePages $pages): Response
    {
        if ($service->isDisabled()) {
            throw $this->createNotFoundException();
        }
        if ($slug !== ServicePages::slug($service->getTitle())) {
            return $this->redirect($pages->path($service), Response::HTTP_MOVED_PERMANENTLY);
        }
        $others = array_filter(
            $this->services->findPublished(),
            static fn(Service $other) => $other !== $service,
        );

        return $this->render('main/services/show.html.twig', [
            'service' => $service,
            'others' => $others,
            'seo_alternates' => $pages->alternates($service),
            'indexable' => $pages->isIndexable($service),
        ]);
    }

    #[Route(path: '/contact', name: 'contact')]
    public function contact(
        Request $request,
        ContactRequestHandler $handler,
        TurnstileVerifier $turnstile,
        #[Autowire(env: 'SITE_KEY')]
        string $siteKey,
    ): Response
    {
        $service = $this->services->findOneBy(['id' => $request->query->getInt('service'), 'disabled' => false]);
        // ?service=<id> or ?subject=<text> (links from other pages, e.g. a module's offers) fill in the subject.
        $subject = $service ? ServicePages::plainText($service->getTitle()) : mb_substr(trim(strip_tags($request->query->getString('subject'))), 0, 120);
        $form = $this->createForm(ContactType::class, $subject !== '' ? (new Contact())->setSubject($subject) : null);
        $notice = $this->handleForm($form, $request, $handler, $turnstile);
        if ($notice && $notice[0] === 'success') {
            $form = $this->createForm(ContactType::class); // empty form
        }

        return $this->render('main/contact.html.twig', ['contact' => $form->createView(), 'key' => $siteKey, 'notice' => $notice]);
    }

    #[Route(path: '/meeting/{id}', name: 'meeting', requirements: ['id' => '\d+'])]
    public function meeting(
        Service $service,
        Request $request,
        ContactRequestHandler $handler,
        TurnstileVerifier $turnstile,
        #[Autowire(env: 'SITE_KEY')]
        string $siteKey,
    ): Response
    {
        if ($service->isDisabled()) {
            throw $this->createNotFoundException();
        }
        $form = $this->createForm(MeetingType::class, (new Meeting())->setService($service));
        $notice = $this->handleForm($form, $request, $handler, $turnstile);
        if ($notice && $notice[0] === 'success') {
            $form = $this->createForm(MeetingType::class);
        }

        return $this->render('main/services/meeting.html.twig', ['contact' => $form->createView(), 'key' => $siteKey, 'notice' => $notice]);
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return array{string, string}|null alert type and message key
     */
    private function handleForm(FormInterface $form, Request $request, ContactRequestHandler $handler, TurnstileVerifier $turnstile): ?array
    {
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return null;
        }
        if (!$turnstile->verify($request)) {
            $this->logger->warning('Turnstile check failed', ['route' => $request->attributes->get('_route')]);

            return ['danger', 'form.error.captcha'];
        }
        $contact = $form->getData();
        \assert($contact instanceof Contact);
        $contact->setAttribution(Attribution::parse($form->get('attribution')->getData()));
        $handler->handle($contact);

        return ['success', 'form.success.contact'];
    }

    /** The logged-in user's feeds, or the default user's for visitors and users without feeds. Never takes a username. */
    #[Route(path: '/myspace', name: 'feed_index')]
    public function rssFeed(Request $request, AdminRepository $admins, FeedAggregator $feeds, FormFactoryInterface $forms): Response
    {
        $admin = $admins->findFeedOwner($this->getUser()) ?? throw $this->createNotFoundException();
        $default = new DateTime('-3 days');
        // Plain GET form: the date is in the URL (?dateFilter=2026-11-20), no session needed.
        $dateForm = $forms->createNamed('', DateFilterType::class, ['dateFilter' => $default]);
        $dateForm->handleRequest($request);
        $since = ($dateForm->isSubmitted() && $dateForm->isValid() ? $dateForm->get('dateFilter')->getData() : null) ?? $default;

        return $this->render('my_space.html.twig', $feeds->load($admin->getFeedProviders(), $since) + [
            'dateForm' => $dateForm,
            'since' => $since,
        ]);
    }

    #[Route(path: '/aboutus', name: 'aboutus')]
    public function aboutUs(): Response
    {
        return $this->render('main/aboutus.html.twig');
    }

    #[Route(path: '/meteo/privacy', name: 'meteo_privacy')]
    public function meteoPrivacy(): Response
    {
        return $this->render('main/meteo.html.twig');
    }

    #[Route(path: '/terms', name: 'terms')]
    public function terms(Request $request): Response
    {
        return $this->render('main/terms.html.twig', ['_locale' => $request->getLocale()]);
    }

    #[Route(path: '/support', name: 'support')]
    public function support(Request $request): Response
    {
        return $this->redirectToRoute('main_contact', ['_locale' => $request->getLocale()]);
    }
}
