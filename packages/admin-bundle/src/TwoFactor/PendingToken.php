<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\TwoFactor;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Stands for a login whose password was right and whose code is still missing. It has no role, so everything that
 * needs one is closed. Not an AbstractToken: Symfony would log out a user whose roles differ from the token's.
 *
 * @internal
 */
final class PendingToken implements TokenInterface
{
    private string $password;

    public function __construct(private TokenInterface $original)
    {
        $this->password = self::fingerprint($original->getUser());
    }

    /** The token of the whole login, for when the code is right. */
    public function original(): TokenInterface
    {
        return $this->original;
    }

    /** False when the password changed since it was given: Symfony checks that only for its own tokens. */
    public function isCurrent(): bool
    {
        return hash_equals($this->password, self::fingerprint($this->getUser()));
    }

    public function __toString(): string
    {
        return \sprintf('PendingToken(user="%s")', $this->getUserIdentifier());
    }

    public function getUserIdentifier(): string
    {
        return $this->original->getUserIdentifier();
    }

    public function getRoleNames(): array
    {
        return [];
    }

    public function getUser(): ?UserInterface
    {
        return $this->original->getUser();
    }

    public function setUser(UserInterface $user): void
    {
        $this->original->setUser($user);
    }

    /** @return array<mixed> */
    public function getAttributes(): array
    {
        return $this->original->getAttributes();
    }

    /** @param array<mixed> $attributes */
    public function setAttributes(array $attributes): void
    {
        $this->original->setAttributes($attributes);
    }

    public function hasAttribute(string $name): bool
    {
        return $this->original->hasAttribute($name);
    }

    public function getAttribute(string $name): mixed
    {
        return $this->original->getAttribute($name);
    }

    public function setAttribute(string $name, mixed $value): void
    {
        $this->original->setAttribute($name, $value);
    }

    public function __serialize(): array
    {
        return [$this->original, $this->password];
    }

    /** @param array{TokenInterface, string} $data */
    public function __unserialize(array $data): void
    {
        [$this->original, $this->password] = $data;
    }

    private static function fingerprint(?UserInterface $user): string
    {
        return hash('sha256', $user instanceof PasswordAuthenticatedUserInterface ? (string) $user->getPassword() : '');
    }
}
