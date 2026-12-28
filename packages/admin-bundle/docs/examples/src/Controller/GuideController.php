<?php

declare(strict_types=1);

namespace App\Controller;

use AjroudSoftwares\AdminBundle\Moderation\ModerationStatus;
use AjroudSoftwares\AdminBundle\Publishing\PreviewLinks;
use AjroudSoftwares\AdminBundle\Publishing\Publications;
use AjroudSoftwares\AdminBundle\Search\SearchUnavailable;
use AjroudSoftwares\AdminBundle\Search\SiteSearch;
use App\Entity\Guide;
use App\Entity\GuideComment;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// The public pages: only what is published, in the visitor's language.
final class GuideController extends AbstractController
{
    #[Route('/{_locale}/guides', name: 'app_guides', methods: ['GET'])]
    public function index(string $_locale, EntityManagerInterface $em, Publications $publications): Response
    {
        $query = $em->createQueryBuilder()->select('g')->from(Guide::class, 'g')->orderBy('g.id');
        $publications->onlyLive($query, 'g', $_locale);

        return $this->render('guide/index.html.twig', ['guides' => $query->getQuery()->getResult()]);
    }

    #[Route('/{_locale}/search', name: 'app_search', methods: ['GET'])]
    public function search(string $_locale, Request $request, SiteSearch $search): Response
    {
        $text = $request->query->getString('q');
        try {
            $result = $search->search('guide', $text, $_locale);
        } catch (SearchUnavailable) {
            $result = null; // the engine is down, the site is not
        }

        return $this->render('guide/search.html.twig', ['text' => $text, 'result' => $result]);
    }

    #[Route('/{_locale}/guides/{id}', name: 'app_guide', methods: ['GET'])]
    public function show(Guide $guide, string $_locale, Request $request, Publications $publications, PreviewLinks $previews, EntityManagerInterface $em): Response
    {
        if (!$publications->isLive($guide, $_locale) && !$previews->isValid($request)) {
            throw $this->createNotFoundException();
        }

        return $this->render('guide/show.html.twig', [
            'guide' => $guide,
            'languages' => $publications->liveLanguages($guide),
            'comments' => $em->getRepository(GuideComment::class)->findBy(['guide' => $guide, 'status' => ModerationStatus::Approved], ['id' => 'ASC']),
        ]);
    }

    // A visitor's comment waits for approval. Programs fill the hidden "website" input; people do not see it.
    // Add a limit by address with symfony/rate-limiter.
    #[Route('/{_locale}/guides/{id}/comment', name: 'app_guide_comment', methods: ['POST'])]
    public function comment(Guide $guide, string $_locale, Request $request, Publications $publications, EntityManagerInterface $em): Response
    {
        $author = trim($request->request->getString('author'));
        $text = trim($request->request->getString('text'));
        if (!$publications->isLive($guide, $_locale) || $author === '' || mb_strlen($author) > 100 || $text === '' || mb_strlen($text) > 5000) {
            throw $this->createNotFoundException();
        }
        $comment = new GuideComment($guide, $author, $text);
        if ($request->request->getString('website') !== '') {
            $comment->moderate(ModerationStatus::Spam);
        }
        $em->persist($comment);
        $em->flush();

        return $this->redirectToRoute('app_guide', ['id' => $guide->getId(), '_locale' => $_locale, 'thanks' => 1]);
    }
}
