<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\FeedProvider;
use App\Repository\AdminRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class MainControllerTest extends WebTestCase
{
    public function testIndex(): void
    {
        $client = static::createClient();
        $client->request('GET', '/en');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $title = $client->getCrawler()->filter('title')->text();
        $this->assertNotSame('', trim($title));
        $this->assertStringNotContainsString('%company%', $title);
    }

    public function testMySpaceUrlsWithAUsernameDoNotRevealWhoExists(): void
    {
        $client = static::createClient();
        foreach (['admin', 'nobody-like-this'] as $username) {
            $client->request('GET', "/myspace/$username/en");
            $this->assertResponseRedirects('/en/myspace', Response::HTTP_MOVED_PERMANENTLY);

            $client->request('GET', "/en/myspace/$username");
            $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        }
    }

    public function testMySpaceShowsTheUsersFeedsOrTheDefaultOnes(): void
    {
        static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $admins = static::getContainer()->get(AdminRepository::class);
        $user = new Admin();
        $user->setUsername('other');
        $user->setEmail('other@example.com');
        $user->setPassword('x');
        $user->setRoles(['ROLE_ADMIN']);
        $em->persist($user);
        $em->flush();
        $em->clear();
        $user = $admins->findOneBy(['username' => 'other']);

        $this->assertSame('admin', $admins->findFeedOwner(null)?->getUsername(), 'visitor');
        $this->assertSame('admin', $admins->findFeedOwner($user)?->getUsername(), 'user without feeds');

        $feed = new FeedProvider();
        $feed->setLink('https://example.com/rss')->setCreatedBy($user);
        $em->persist($feed);
        $em->flush();
        $em->refresh($user);
        $this->assertSame('other', $admins->findFeedOwner($user)?->getUsername(), 'user with feeds');
    }

    public function testServices(): void
    {
        $client = static::createClient();
        $client->request('GET', '/en/services');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertAnySelectorTextContains('h1', 'Our Services');
    }

    public function testContactCloudflareFail(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/en/contact');

        $form = $crawler->selectButton('Send')->form([
            'contact[name]' => 'John Doe',
            'contact[email]' => 'john@example.com',
            'contact[subject]' => 'Test Subject',
            'contact[message]' => 'Test Message',
        ]);
        $client->submit($form);

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertSelectorTextContains('.alert-danger', 'Please verify that you are not a robot');
    }

    public function testMeeting(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/en/meeting/1');

        $form = $crawler->selectButton('Send')->form([
            'meeting[name]' => 'John Doe',
            'meeting[email]' => 'john@example.com',
            'meeting[subject]' => 'Test Subject',
            'meeting[message]' => 'Test Message',
        ]);

        $client->submit($form);

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertSelectorTextContains('.alert-danger', 'Please verify that you are not a robot');
    }

    public function testRssFeed(): void
    {
        $client = static::createClient();
        $client->request('GET', '/en/myspace');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertAnySelectorTextContains('h1', 'My Space');
    }

    public function testAboutUs(): void
    {
        $client = static::createClient();
        $client->request('GET', '/en/aboutus');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertAnySelectorTextContains('h1', 'Who Are We?');
    }


    public function testTerms(): void
    {
        $client = static::createClient();
        $client->request('GET', '/en/terms');
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        // The first heading of this install's terms text (product or company overlay).
        preg_match('#<h[1-3][^>]*>(.*?)</h[1-3]>#s', static::getContainer()->get('translator')->trans('aboutus.terms', [], 'messages', 'en'), $heading);
        $this->assertAnySelectorTextContains('h1, h2, h3', html_entity_decode(strip_tags($heading[1])));
    }

    public function testSupport(): void
    {
        $client = static::createClient();
        $client->request('GET', '/en/support');

        $this->assertResponseRedirects('/en/contact');
    }
}