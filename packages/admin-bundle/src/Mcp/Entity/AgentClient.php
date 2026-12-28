<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An AI app: registered by itself (RFC 7591), or known by the address of its metadata document. Being here grants
 * nothing: a person approves each connection (AgentGrant).
 */
#[ORM\Entity]
#[ORM\Table(name: 'mcp_client')]
class AgentClient
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null; // set by Doctrine

    /** Random, or the SHA-256 of the metadata document's address. */
    #[ORM\Column(name: 'client_id', length: 64, unique: true)]
    private string $clientId;

    /** SHA-256 of the secret; null for a public client (PKCE only). */
    #[ORM\Column(name: 'secret_hash', length: 64, nullable: true)]
    private ?string $secretHash;

    #[ORM\Column(length: 200)]
    private string $name;

    /** @var list<string> */
    #[ORM\Column(name: 'redirect_uris', type: Types::JSON)]
    private array $redirectUris;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'metadata_url', length: 500, nullable: true)]
    private ?string $metadataUrl = null;

    #[ORM\Column(name: 'metadata_read_at', nullable: true)]
    private ?\DateTimeImmutable $metadataReadAt = null;

    /** @param list<string> $redirectUris */
    public function __construct(string $clientId, ?string $secretHash, string $name, array $redirectUris)
    {
        $this->clientId = $clientId;
        $this->secretHash = $secretHash;
        $this->name = $name;
        $this->redirectUris = $redirectUris;
        $this->createdAt = new \DateTimeImmutable();
    }

    /** @param list<string> $redirectUris */
    public static function fromMetadata(string $url, string $name, array $redirectUris): self
    {
        $client = new self(hash('sha256', $url), null, $name, $redirectUris);
        $client->metadataUrl = $url;
        $client->metadataReadAt = $client->createdAt;

        return $client;
    }

    /** @param list<string> $redirectUris */
    public function updateMetadata(string $name, array $redirectUris): void
    {
        $this->name = $name;
        $this->redirectUris = $redirectUris;
        $this->metadataReadAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** What the app sends as client_id. */
    public function getClientId(): string
    {
        return $this->metadataUrl ?? $this->clientId;
    }

    public function getMetadataUrl(): ?string
    {
        return $this->metadataUrl;
    }

    public function getMetadataReadAt(): ?\DateTimeImmutable
    {
        return $this->metadataReadAt;
    }

    public function isPublic(): bool
    {
        return $this->secretHash === null;
    }

    public function checkSecret(string $secret): bool
    {
        return $this->secretHash !== null && hash_equals($this->secretHash, hash('sha256', $secret));
    }

    public function getName(): string
    {
        return $this->name;
    }

    /** @return list<string> */
    public function getRedirectUris(): array
    {
        return $this->redirectUris;
    }

    /**
     * An address the app declared, exactly; except the port of a loopback address (RFC 8252 §7.3): apps on the
     * person's computer declare http://127.0.0.1/ and listen on whatever port is free at login.
     */
    public function allowsRedirect(string $uri): bool
    {
        if (\in_array($uri, $this->redirectUris, true)) {
            return true;
        }
        $loopback = self::loopbackWithoutPort($uri);

        return $loopback !== null && \in_array($loopback, array_map(self::loopbackWithoutPort(...), $this->redirectUris), true);
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** "http://127.0.0.1:33418/callback" → "http://127.0.0.1/callback"; null for any other kind of address. */
    private static function loopbackWithoutPort(string $uri): ?string
    {
        return preg_match('#^http://(localhost|127\.0\.0\.1|\[::1\])(?::\d{1,5})?((?:[/?].*)?)$#D', $uri, $parts) === 1 ? 'http://' . $parts[1] . $parts[2] : null;
    }
}
