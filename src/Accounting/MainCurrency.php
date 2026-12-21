<?php

declare(strict_types=1);

namespace App\Accounting;

use App\Entity\HasCurrency;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Symfony\Component\Intl\Currencies;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The company's currency (Paramètres → Billing): what new documents start with, and what the price list is in. Never
 * chosen: the one most quotes and invoices use. Read with a plain query, so the admin still opens when the settings' migration has not run yet.
 */
final class MainCurrency implements ResetInterface
{
    public const string DEFAULT = 'TND';

    /** Listed first in the currency menus, after the main one; the other currencies in use follow by code. */
    private const array COMMON = ['EUR', 'USD', 'GBP', 'CHF', 'CAD', 'TND', 'MAD', 'DZD', 'AED', 'SAR'];

    private ?string $code = null;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function get(): string
    {
        return $this->code ??= $this->read();
    }

    /**
     * Gives a new record the main currency when it has none.
     *
     * @template T of HasCurrency
     *
     * @param T $record
     *
     * @return T
     */
    public function applyTo(HasCurrency $record): HasCurrency
    {
        $record->defaultCurrency($this->get());

        return $record;
    }

    /** @return array<string, string> code => label ("USD ($)"), the main currency first */
    public function choices(): array
    {
        $codes = array_filter(Currencies::getCurrencyCodes(), static fn (string $code): bool => Currencies::isValidInAnyCountry($code));
        $choices = [];
        foreach ([$this->get(), ...self::COMMON, ...$codes] as $code) {
            $symbol = Currencies::exists($code) ? Currencies::getSymbol($code, 'en') : $code;
            $choices[$code] = $symbol === $code ? $code : \sprintf('%s (%s)', $code, $symbol);
        }

        return $choices;
    }

    public function reset(): void
    {
        $this->code = null;
    }

    private function read(): string
    {
        try {
            $code = $this->connection->fetchOne('SELECT currency FROM billing_settings ORDER BY id LIMIT 1')
                ?: $this->connection->fetchOne("SELECT devise FROM quote WHERE devise <> '' GROUP BY devise ORDER BY COUNT(*) DESC LIMIT 1");
        } catch (Exception) { // column not created yet: Paramètres → Migrations
            $code = null;
        }

        return \is_string($code) && $code !== '' ? $code : self::DEFAULT;
    }
}
