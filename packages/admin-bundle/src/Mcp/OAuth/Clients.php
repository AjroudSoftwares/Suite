<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\OAuth;

use AjroudSoftwares\AdminBundle\Mcp\Entity\AgentClient;
use AjroudSoftwares\AdminBundle\Mcp\Entity\AgentGrant;
use AjroudSoftwares\AdminBundle\Mcp\Migrated;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The AI apps this server knows: those that registered (RFC 7591) and those identified by a metadata document.
 *
 * @internal
 */
final readonly class Clients
{
    public function __construct(private EntityManagerInterface $manager, private ClientDocument $documents)
    {
    }

    /** An app already known. */
    public function find(string $clientId): ?AgentClient
    {
        return $clientId === '' ? null : Migrated::orUnavailable(fn (): ?AgentClient => $this->manager->getRepository(AgentClient::class)->findOneBy(
            ClientDocument::isAddress($clientId) ? ['metadataUrl' => $clientId] : ['clientId' => $clientId, 'metadataUrl' => null],
        ));
    }

    /**
     * The app asking to connect; its metadata document is read when it is new or older than a day.
     *
     * @throws InvalidClient
     */
    public function connecting(string $clientId): AgentClient
    {
        $client = $this->find($clientId);
        if (!ClientDocument::isAddress($clientId)) {
            return $client ?? throw new InvalidClient('Unknown app: it must register again.');
        }
        if ($client !== null && $client->getMetadataReadAt() > new \DateTimeImmutable('-1 day')) {
            return $client;
        }
        $document = $this->documents->read($clientId);
        if ($client === null) {
            $this->forgetUnused();
            $client = AgentClient::fromMetadata($clientId, $document['name'], $document['redirectUris']);
            $this->manager->persist($client);
        } else {
            $client->updateMetadata($document['name'], $document['redirectUris']);
        }
        $this->manager->flush();

        return $client;
    }

    /** @param list<string> $redirectUris */
    public function register(string $name, array $redirectUris, ?string $secret): AgentClient
    {
        $this->find('-'); // says so when the tables are not up to date
        $this->forgetUnused();
        $client = new AgentClient(bin2hex(random_bytes(16)), $secret !== null ? AgentGrant::hash($secret) : null, $name, $redirectUris);
        $this->manager->persist($client);
        $this->manager->flush();

        return $client;
    }

    /** Apps nobody approved within a day are deleted, so open registration cannot fill the table. */
    private function forgetUnused(): void
    {
        $this->manager->createQuery(\sprintf(
            'DELETE FROM %s c WHERE c.createdAt < :day AND NOT EXISTS (SELECT g.id FROM %s g WHERE g.client = c)',
            AgentClient::class,
            AgentGrant::class,
        ))->setParameter('day', new \DateTimeImmutable('-1 day'))->execute();
    }
}
