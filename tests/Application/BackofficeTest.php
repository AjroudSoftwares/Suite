<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\FeedCategory;
use App\Entity\Project;
use App\Entity\Service;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** The admin (packages/admin-bundle) at /admin. */
class BackofficeTest extends WebTestCase
{
    public function testAnonymousVisitorsAreSentToTheLogin(): void
    {
        $browser = static::createClient();
        $browser->request('GET', '/admin/');

        $this->assertResponseRedirects();
        $this->assertStringEndsWith('/login', (string) $browser->getResponse()->headers->get('Location'));
    }

    public function testAdminSeesTheDashboard(): void
    {
        $browser = static::createClient();
        $browser->loginUser(static::getContainer()->get(EntityManagerInterface::class)->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $browser->request('GET', '/admin/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Tableau de bord');
        $this->assertSelectorExists('html[lang="fr"][dir="ltr"]');
        $this->assertSelectorExists('.admin-nav-link[href="/admin/"]');
        $this->assertSelectorExists('.admin-nav-link[href="/fr/my-space"], .admin-nav-link[href*="space"]');
        $this->assertSelectorTextContains('.admin-sidebar', 'Veille RSS');
        $this->assertSelectorExists('[data-admin-widget="/admin/widget/invoiced"]');

        foreach (['requests', 'to_confirm', 'prospects', 'unpaid', 'invoiced', 'latest_requests'] as $widget) {
            $browser->request('GET', '/admin/widget/' . $widget);
            $this->assertResponseIsSuccessful($widget);
        }
        $this->assertSelectorTextContains('.admin-widget-title', 'Dernières demandes');
    }

    public function testServiceTranslationsAndRichText(): void
    {
        $browser = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $browser->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $service = $em->getRepository(Service::class)->findOneBy([]);
        $id = $service->getId();

        $crawler = $browser->request('GET', "/admin/service/$id/edit");
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('#entity_title-tab-fr[aria-selected="true"]', 'French (Gedmo default locale) first');
        $this->assertSelectorExists('input[name="entity[title__ar]"][dir="rtl"]');
        $this->assertSelectorExists('[data-admin-richtext] textarea[name="entity[description]"]');
        $this->assertSelectorExists('textarea[name="entity[images]"]');

        $browser->submit($crawler->selectButton('Enregistrer')->form([
            'entity[title]' => 'Titre FR',
            'entity[title__en]' => 'English title',
            'entity[description]' => '<p>Texte <em>riche</em></p><script>x()</script>',
        ]));
        $this->assertResponseRedirects('/admin/service');

        $browser->request('GET', "/admin/service/$id");
        $this->assertSelectorTextContains('.admin-translations dd[lang="en"]', 'English title');
        $browser->request('GET', '/en/services');
        $this->assertSelectorTextContains('body', 'English title', 'the public site shows the translation');
        $em->clear();
        $this->assertStringNotContainsString('<script', (string) $em->find(Service::class, $id)->getDescription());
    }

    public function testProjectPagesShowTheImageField(): void
    {
        $browser = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $browser->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $em->persist($project = (new Project())->setTitle('Projet test')->setImage('assets/media/projects/demo.webp'));
        $em->flush();

        $browser->request('GET', '/admin/project');
        $this->assertSelectorExists('img.admin-thumb[src$="assets/media/projects/demo.webp"]');
        $browser->request('GET', '/admin/project/' . $project->getId() . '/edit');
        $this->assertSelectorExists('.admin-image-row input[type="file"][name="entity[image]"]');
        $this->assertSelectorExists('input[name="entity[image__remove]"]');
    }

    public function testFeedCategoriesAreScopedToTheUserAndEditable(): void
    {
        $browser = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $owner = $em->getRepository(Admin::class)->findOneBy(['username' => 'admin']);
        $em->persist((new FeedCategory())->setTitle('Mine')->setCreatedBy($owner));
        $em->persist((new FeedCategory())->setTitle('Someone else'));
        $em->flush();
        $browser->loginUser($owner);

        $crawler = $browser->request('GET', '/admin/feed-category');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Catégories de flux');
        $this->assertSelectorTextContains('tbody', 'Mine');
        $this->assertStringNotContainsString('Someone else', $crawler->filter('tbody')->text());

        $browser->click($crawler->selectLink('Ajouter : catégorie')->link());
        $browser->submit($browser->getCrawler()->selectButton('Enregistrer')->form(['entity[title]' => 'Créée ici']));
        $this->assertResponseRedirects('/admin/feed-category');
        $browser->followRedirect();
        $this->assertSelectorTextContains('.admin-toast', 'Créée ici a été ajouté.');
        $this->assertSelectorTextContains('tbody', 'Créée ici');
        $this->assertSelectorTextContains('tbody', 'admin', 'createdBy filled by BlameListener');
    }

    public function testSettingsMenuBellAndUsers(): void
    {
        $browser = static::createClient();
        $browser->loginUser(static::getContainer()->get(EntityManagerInterface::class)->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $browser->request('GET', '/admin/user/new');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('input[name="entity[plainPassword][first]"][type="password"]');
        $this->assertSelectorExists('input[name="entity[roles][]"][value="ROLE_ADMIN"]');
        $this->assertSelectorTextContains('.admin-sidebar', 'Paramètres');
        $this->assertSelectorExists('.admin-nav-link[href="/admin/settings/migrations"]');
        $this->assertSelectorExists('summary[aria-label^="Notifications"]');

        $browser->request('GET', '/admin/user');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('tbody', 'admin');
    }
}
