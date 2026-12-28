<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\OAuth;

use AjroudSoftwares\AdminBundle\Mcp\Entity\AgentClient;
use AjroudSoftwares\AdminBundle\Mcp\Entity\AgentGrant;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Issues codes and tokens. A code or a refresh token used twice is treated as stolen: the connection is revoked,
 * whoever came first (OAuth 2.1 §4.3.1). Each use is one conditional UPDATE, so two requests at once cannot both win.
 *
 * @internal
 */
final readonly class Grants
{
    public function __construct(private EntityManagerInterface $manager, private LoggerInterface $logger)
    {
    }

    /** @return string the authorization code */
    public function approve(AgentClient $client, string $username, string $redirectUri, string $challenge, string $resource): string
    {
        $code = self::random();
        $this->manager->persist(new AgentGrant($client, $username, $redirectUri, $code, $challenge, $resource));
        $this->manager->flush();

        return $code;
    }

    /** @return array{access: string, refresh: string}|null */
    public function exchangeCode(AgentClient $client, string $code, string $redirectUri, string $verifier): ?array
    {
        $grant = $this->findBy('codeHash', $code);
        if ($grant?->isCodeUsed() === true) {
            $this->revokeStolen($grant, 'code');
        }
        if ($grant === null || !$grant->acceptsCode($client, $redirectUri, $verifier)) {
            return null;
        }
        if (!$this->claim($grant, 'codeUsedAt', null, new \DateTimeImmutable())) {
            $this->revokeStolen($grant, 'code');

            return null;
        }

        return $this->issue($grant, self::random(16));
    }

    /** @return array{access: string, refresh: string}|null */
    public function refresh(AgentClient $client, string $token): ?array
    {
        $family = strstr($token, '.', true);
        $grant = $this->findBy('refreshHash', $token);
        if ($grant === null && \is_string($family)) {
            $old = $this->findBy('familyHash', $family);
            if ($old !== null) {
                $this->revokeStolen($old, 'refresh token');
            }
        }
        if ($grant === null || !$grant->acceptsRefreshToken($client, $token)) {
            return null;
        }
        // Connections made before token families existed get one at their first refresh.
        $family = \is_string($family) ? $family : self::random(16);
        $next = $family . '.' . self::random();
        if (!$this->claim($grant, 'refreshHash', AgentGrant::hash($token), AgentGrant::hash($next))) {
            $this->revokeStolen($grant, 'refresh token');

            return null;
        }

        return $this->issue($grant, $family, $next);
    }

    public function revoke(AgentClient $client, string $token): void
    {
        $grant = $this->findBy('accessHash', $token) ?? $this->findBy('refreshHash', $token);
        if ($grant !== null && $grant->getClient() === $client) {
            $grant->revoke();
            $this->manager->flush();
        }
    }

    /** @return array{access: string, refresh: string} */
    private function issue(AgentGrant $grant, string $family, ?string $refresh = null): array
    {
        $access = self::random();
        $refresh ??= $family . '.' . self::random();
        $grant->issueTokens($access, $refresh, $family);
        $this->manager->flush();

        return ['access' => $access, 'refresh' => $refresh];
    }

    /** @param 'codeHash'|'accessHash'|'refreshHash'|'familyHash' $field */
    private function findBy(string $field, string $secret): ?AgentGrant
    {
        return $secret === '' ? null : $this->manager->getRepository(AgentGrant::class)->findOneBy([$field => AgentGrant::hash($secret)]);
    }

    /** Changes a column only if it still holds the expected value. */
    private function claim(AgentGrant $grant, string $field, ?string $expected, string|\DateTimeImmutable $value): bool
    {
        $query = $this->manager->createQueryBuilder()->update(AgentGrant::class, 'g')
            ->set('g.' . $field, ':value')->setParameter('value', $value, $value instanceof \DateTimeImmutable ? 'datetime_immutable' : 'string')
            ->where('g.id = :id')->setParameter('id', $grant->getId())
            ->andWhere('g.revokedAt IS NULL');
        $expected === null ? $query->andWhere(\sprintf('g.%s IS NULL', $field)) : $query->andWhere(\sprintf('g.%s = :expected', $field))->setParameter('expected', $expected);

        return $query->getQuery()->execute() === 1;
    }

    private function revokeStolen(AgentGrant $grant, string $what): void
    {
        $this->manager->refresh($grant);
        $grant->revoke();
        $this->manager->flush();
        $this->logger->warning('AI apps: a {what} of "{client}" was used twice; its connection for {user} is revoked.', ['what' => $what, 'client' => $grant->getClient()->getName(), 'user' => $grant->getUsername()]);
    }

    /** @param int<1, max> $bytes */
    private static function random(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }
}
