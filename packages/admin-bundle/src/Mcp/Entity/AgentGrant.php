<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * One connection a person approved: an authorization code (5 minutes, once, PKCE), then an access token (1 hour) and
 * a refresh token (30 days, replaced at each use), both for this server only. Only SHA-256 hashes are stored.
 */
#[ORM\Entity]
#[ORM\Table(name: 'mcp_grant')]
#[ORM\Index(name: 'mcp_grant_access', columns: ['access_hash'])]
#[ORM\Index(name: 'mcp_grant_refresh', columns: ['refresh_hash'])]
#[ORM\Index(name: 'mcp_grant_code', columns: ['code_hash'])]
#[ORM\Index(name: 'mcp_grant_family', columns: ['family_hash'])]
class AgentGrant
{
    public const int CODE_LIFETIME = 300;
    public const int ACCESS_LIFETIME = 3600;
    public const int REFRESH_LIFETIME = 30 * 86400;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null; // set by Doctrine

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'client_id', nullable: false, onDelete: 'CASCADE')]
    private AgentClient $client;

    /** The user the app acts as. */
    #[ORM\Column(length: 180)]
    private string $username;

    #[ORM\Column(name: 'code_hash', length: 64, nullable: true)]
    protected ?string $codeHash; // read by queries only

    #[ORM\Column(name: 'code_challenge', length: 128, nullable: true)]
    private ?string $codeChallenge;

    #[ORM\Column(name: 'code_used_at', nullable: true)]
    private ?\DateTimeImmutable $codeUsedAt = null;

    #[ORM\Column(name: 'redirect_uri', length: 2000)]
    private string $redirectUri;

    /** The MCP server the tokens are for (RFC 8707); null for connections older than this column. */
    #[ORM\Column(length: 500, nullable: true)]
    private ?string $resource;

    #[ORM\Column(name: 'access_hash', length: 64, nullable: true)]
    private ?string $accessHash = null;

    #[ORM\Column(name: 'access_expires', nullable: true)]
    private ?\DateTimeImmutable $accessExpires = null;

    #[ORM\Column(name: 'refresh_hash', length: 64, nullable: true)]
    private ?string $refreshHash = null;

    /** Hash of the part every refresh token of this connection starts with: it recognises an old one used again. */
    #[ORM\Column(name: 'family_hash', length: 64, nullable: true)]
    private ?string $familyHash = null;

    #[ORM\Column]
    private \DateTimeImmutable $expires;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'last_used_at', nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    #[ORM\Column(name: 'revoked_at', nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    public function __construct(AgentClient $client, string $username, string $redirectUri, string $code, string $codeChallenge, ?string $resource = null)
    {
        $this->client = $client;
        $this->username = $username;
        $this->redirectUri = $redirectUri;
        $this->codeHash = self::hash($code);
        $this->codeChallenge = $codeChallenge;
        $this->resource = $resource;
        $this->createdAt = new \DateTimeImmutable();
        $this->expires = $this->createdAt->modify('+' . self::CODE_LIFETIME . ' seconds');
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /** The code is unused and valid, for this app and redirect address, and the PKCE verifier matches. */
    public function acceptsCode(AgentClient $client, string $redirectUri, string $verifier): bool
    {
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return $this->codeUsedAt === null && $this->revokedAt === null && $this->expires > new \DateTimeImmutable()
            && $this->client === $client && $this->redirectUri === $redirectUri
            && $this->codeChallenge !== null && hash_equals($this->codeChallenge, $challenge);
    }

    public function isCodeUsed(): bool
    {
        return $this->codeUsedAt !== null;
    }

    /** New tokens; the code and the previous tokens stop working. */
    public function issueTokens(string $access, string $refresh, ?string $family = null): void
    {
        $now = new \DateTimeImmutable();
        $this->codeUsedAt ??= $now;
        $this->codeChallenge = null;
        $this->accessHash = self::hash($access);
        $this->accessExpires = $now->modify('+' . self::ACCESS_LIFETIME . ' seconds');
        $this->refreshHash = self::hash($refresh);
        $this->familyHash = $family !== null ? self::hash($family) : $this->familyHash;
        $this->expires = $now->modify('+' . self::REFRESH_LIFETIME . ' seconds');
        $this->lastUsedAt = $now;
    }

    public function acceptsAccessToken(): bool
    {
        return $this->revokedAt === null && $this->accessExpires !== null && $this->accessExpires > new \DateTimeImmutable();
    }

    public function acceptsRefreshToken(AgentClient $client, string $token): bool
    {
        return $this->revokedAt === null && $this->refreshHash !== null && hash_equals($this->refreshHash, self::hash($token))
            && $this->client === $client && $this->expires > new \DateTimeImmutable();
    }

    public function revoke(): void
    {
        $this->revokedAt ??= new \DateTimeImmutable();
        $this->accessHash = $this->refreshHash = null;
    }

    public function touch(): void
    {
        $this->lastUsedAt = new \DateTimeImmutable();
    }

    /** "pending" (code not exchanged), "active", "expired" or "revoked". */
    public function getStatus(): string
    {
        return match (true) {
            $this->revokedAt !== null => 'revoked',
            $this->expires <= new \DateTimeImmutable() => 'expired',
            $this->accessHash === null => 'pending',
            default => 'active',
        };
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getClient(): AgentClient
    {
        return $this->client;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function getRedirectUri(): string
    {
        return $this->redirectUri;
    }

    public function getResource(): ?string
    {
        return $this->resource;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }
}
