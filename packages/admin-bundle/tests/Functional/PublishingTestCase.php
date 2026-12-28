<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Change\Entity\HeldChange;
use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use App\Entity\Guide;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** The publishing module on the guides: "writer" edits them, "reviewer" and "admin" may also publish. */
abstract class PublishingTestCase extends WebTestCase
{
    protected KernelBrowser $browser;

    protected function setUp(): void
    {
        $this->browser = static::createClient(['environment' => 'test_publishing']);
        DemoData::load($this->em());
        $this->as('writer');
    }

    protected function as(string $user): void
    {
        $this->browser->setServerParameters(['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => $user]);
    }

    protected function em(): EntityManagerInterface
    {
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        \assert($manager instanceof EntityManagerInterface);

        return $manager;
    }

    protected function id(string $title): int
    {
        return (int) $this->em()->getRepository(Guide::class)->findOneBy(['title' => $title])?->getId();
    }

    protected function guide(int $id): Guide
    {
        $this->em()->clear();
        $guide = $this->em()->find(Guide::class, $id);
        $this->assertNotNull($guide);

        return $guide;
    }

    /** @return list<HeldChange> */
    protected function changes(): array
    {
        $this->em()->clear();

        return $this->em()->getRepository(HeldChange::class)->findAll();
    }

    /** @return list<string> */
    protected function buttons(int $id, string $locale = 'en'): array
    {
        $crawler = $this->browser->request('GET', "/admin/guide/$id");
        $this->assertResponseIsSuccessful();
        $form = $crawler->filter('input[name="locale"][value="' . $locale . '"]')->closest('form');

        return $form?->filter('button[name="transition"]')->extract(['value']) ?? [];
    }

    protected function press(int $id, string $transition, string $locale = 'en'): void
    {
        $crawler = $this->browser->request('GET', "/admin/guide/$id");
        $form = $crawler->filter('input[name="locale"][value="' . $locale . '"]')->closest('form');
        $this->assertNotNull($form);
        $this->browser->submit($form->filter('button[value="' . $transition . '"]')->form());
        $this->assertResponseRedirects("/admin/guide/$id");
    }

    /** @param array<string, string> $values */
    protected function save(int $id, array $values): void
    {
        $crawler = $this->browser->request('GET', "/admin/guide/$id/edit");
        $prefix = $this->prefix($crawler);
        $fields = [];
        foreach ($values as $input => $value) {
            $fields[$prefix . '[' . $input . ']'] = $value;
        }
        $this->browser->submitForm('Save', $fields);
        $this->assertResponseRedirects();
    }

    protected function inline(int $id, string $minutes): void
    {
        $token = $this->browser->request('GET', "/admin/guide/$id/field/minutes")->filter('[name="entity[_token]"]')->attr('value');
        $this->browser->request('POST', "/admin/guide/$id/field/minutes", ['entity' => ['minutes' => $minutes, '_token' => $token]]);
    }

    protected function prefix(\Symfony\Component\DomCrawler\Crawler $crawler): string
    {
        return explode('[', (string) $crawler->filter('[name$="[_token]"]')->attr('name'))[0];
    }

    protected function follow(): string
    {
        return $this->browser->followRedirect()->text();
    }

    protected function site(string $url, int $status): void
    {
        $this->browser->request('GET', $url);
        $this->assertResponseStatusCodeSame($status, $url);
    }
}
