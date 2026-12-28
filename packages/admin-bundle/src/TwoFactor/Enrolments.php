<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\TwoFactor;

use AjroudSoftwares\AdminBundle\TwoFactor\Entity\Enrolment;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Who has a second step, and whether a code is right.
 *
 * @internal
 */
final readonly class Enrolments
{
    private const int MAX_FAILURES = 5;
    private const string LOCK = '+15 minutes';
    private const int RECOVERY_CODES = 8;

    private string $key;

    public function __construct(private EntityManagerInterface $manager, private LoggerInterface $logger, #[\SensitiveParameter] string $secret)
    {
        if ($secret === '') {
            throw new \LogicException('The two-factor login needs APP_SECRET: it encrypts the keys of the authenticator apps.');
        }
        $this->key = hash_hkdf('sha256', $secret, 32, 'ajroud_admin.two_factor');
    }

    public function find(string $firewall, string $username): ?Enrolment
    {
        try {
            return $this->manager->getRepository(Enrolment::class)->findOneBy(['firewall' => $firewall, 'username' => $username]);
        } catch (TableNotFoundException $e) {
            // Turned on before the migration has run: nobody has a second step yet, and people must be able to log in to run it.
            $this->logger->warning('Two-factor login: the table admin_two_factor is missing, run the migrations.', ['exception' => $e]);

            return null;
        }
    }

    /**
     * @param int $step of the code that confirmed it, which does not work again
     *
     * @return list<string> recovery codes, to show once
     */
    public function enable(string $firewall, string $username, #[\SensitiveParameter] string $secret, int $step): array
    {
        $codes = $this->newRecoveryCodes();
        $this->manager->persist(new Enrolment($firewall, $username, $this->encrypt($secret), $this->hashes($codes), $step));
        $this->manager->flush();
        $this->logger->notice('Two-factor login: turned on by {user}.', ['user' => $username]);

        return $codes;
    }

    public function disable(Enrolment $enrolment): void
    {
        $this->manager->remove($enrolment);
        $this->manager->flush();
        $this->logger->notice('Two-factor login: turned off for {user}.', ['user' => $enrolment->username]);
    }

    /** @return int how many logins it was turned off for (one for each firewall) */
    public function reset(string $username): int
    {
        $enrolments = $this->manager->getRepository(Enrolment::class)->findBy(['username' => $username]);
        array_walk($enrolments, $this->disable(...));

        return \count($enrolments);
    }

    /** @return list<string> new recovery codes; the old ones no longer work */
    public function renew(Enrolment $enrolment): array
    {
        $codes = $this->newRecoveryCodes();
        $this->update($enrolment, 'e.recovery = :value', $this->hashes($codes));

        return $codes;
    }

    public function isLocked(Enrolment $enrolment): bool
    {
        return $enrolment->lockedUntil !== null && $enrolment->lockedUntil > new \DateTimeImmutable();
    }

    /** Whether this is the code of the moment, or a recovery code, never used before. After five wrong ones, none is right for 15 minutes. */
    public function accepts(Enrolment $enrolment, #[\SensitiveParameter] string $input): bool
    {
        if ($this->isLocked($enrolment)) {
            return false;
        }
        $input = strtoupper((string) preg_replace('/[\s-]+/', '', $input));
        if (preg_match('/^\d{6}$/D', $input) === 1 ? $this->useCode($enrolment, $input) : $this->useRecovery($enrolment, $input)) {
            $this->update($enrolment, 'e.failures = 0, e.lockedUntil = :value', null);

            return true;
        }
        $this->manager->createQuery(\sprintf('UPDATE %s e SET e.failures = e.failures + 1 WHERE e.id = :id', Enrolment::class))->execute(['id' => $enrolment->getId()]);
        $this->manager->refresh($enrolment);
        if ($enrolment->failures >= self::MAX_FAILURES) {
            $this->update($enrolment, 'e.failures = 0, e.lockedUntil = :value', new \DateTimeImmutable(self::LOCK));
        }
        $this->logger->warning('Two-factor login: wrong code for {user}.', ['user' => $enrolment->username, 'locked' => $this->isLocked($enrolment)]);

        return false;
    }

    /** The condition is in the query: of two requests with the same code, one wins. */
    private function useCode(Enrolment $enrolment, string $code): bool
    {
        $secret = $this->decrypt($enrolment->secret);
        $step = $secret === null ? null : Totp::match($secret, $code, time());

        return $step !== null && $this->manager->createQuery(\sprintf('UPDATE %s e SET e.lastStep = :step WHERE e.id = :id AND e.lastStep < :step', Enrolment::class))
            ->execute(['step' => $step, 'id' => $enrolment->getId()]) === 1;
    }

    private function useRecovery(Enrolment $enrolment, string $code): bool
    {
        $hashes = explode(' ', $enrolment->recovery);
        $index = array_search($this->hash($code), $hashes, true);
        if ($code === '' || $index === false) {
            return false;
        }
        unset($hashes[$index]);

        return $this->manager->createQuery(\sprintf('UPDATE %s e SET e.recovery = :new WHERE e.id = :id AND e.recovery = :old', Enrolment::class))
            ->execute(['new' => implode(' ', $hashes), 'old' => $enrolment->recovery, 'id' => $enrolment->getId()]) === 1;
    }

    private function update(Enrolment $enrolment, string $set, mixed $value): void
    {
        $this->manager->createQuery(\sprintf('UPDATE %s e SET %s WHERE e.id = :id', Enrolment::class, $set))->execute(['value' => $value, 'id' => $enrolment->getId()]);
        $this->manager->refresh($enrolment);
    }

    /** @return list<string> 50 random bits each */
    private function newRecoveryCodes(): array
    {
        return array_map(static fn (): string => substr(chunk_split(substr(Totp::secret(), 0, 10), 5, '-'), 0, 11), range(1, self::RECOVERY_CODES));
    }

    /** @param list<string> $codes */
    private function hashes(array $codes): string
    {
        return implode(' ', array_map(fn (string $code): string => $this->hash(str_replace('-', '', $code)), $codes));
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, $this->key);
    }

    private function encrypt(string $text): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce . sodium_crypto_secretbox($text, $nonce, $this->key));
    }

    /** Null after APP_SECRET changed: a recovery code does not help either, admin:two-factor:reset does. */
    private function decrypt(string $text): ?string
    {
        $bytes = base64_decode($text, true);
        if ($bytes === false || \strlen($bytes) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(substr($bytes, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($bytes, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key);

        return $plain === false ? null : $plain;
    }
}
