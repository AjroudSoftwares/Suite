<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Default profile store (import and export) and import history: the user's session, so they last until logout. Apps that want them kept
 * and shared alias ProfileStore and ImportHistory to their own storage (which can fall back to this one).
 */
final readonly class SessionExchangeStore implements ProfileStore, ImportHistory
{
    private const string PROFILES = 'ajroud_admin_import_profiles';
    private const string RUNS = 'ajroud_admin_import_runs';
    private const int KEEP = 20;

    public function __construct(private RequestStack $requests)
    {
    }

    public function names(string $admin, string $kind): array
    {
        $names = array_map(strval(...), array_keys($this->profiles($admin . '#' . $kind)));
        sort($names);

        return $names;
    }

    public function load(string $admin, string $kind, string $name): ?array
    {
        $settings = $this->profiles($admin . '#' . $kind)[$name] ?? null;

        return \is_array($settings) ? $settings : null;
    }

    public function save(string $admin, string $kind, string $name, array $settings): void
    {
        $profiles = $this->all(self::PROFILES);
        $profiles[$admin . '#' . $kind] = [$name => $settings] + $this->profiles($admin . '#' . $kind);
        $this->session()?->set(self::PROFILES, $profiles);
    }

    public function delete(string $admin, string $kind, string $name): void
    {
        $profiles = $this->all(self::PROFILES);
        $mine = $this->profiles($admin . '#' . $kind);
        unset($mine[$name]);
        $profiles[$admin . '#' . $kind] = $mine;
        $this->session()?->set(self::PROFILES, $profiles);
    }

    public function latest(string $admin, int $limit = 10): array
    {
        $runs = array_filter($this->runs(), static fn (ImportRun $run): bool => $run->admin === $admin);

        return \array_slice(array_values($runs), 0, $limit);
    }

    public function get(string $id): ?ImportRun
    {
        return array_find($this->runs(), static fn (ImportRun $run): bool => $run->id === $id);
    }

    public function record(ImportRun $run): void
    {
        $runs = array_filter($this->runs(), static fn (ImportRun $other): bool => $other->id !== $run->id);
        $runs = \array_slice([$run, ...$runs], 0, self::KEEP);
        usort($runs, static fn (ImportRun $a, ImportRun $b): int => $b->at <=> $a->at);
        $this->session()?->set(self::RUNS, array_map(static fn (ImportRun $run): array => $run->toArray(), $runs));
    }

    /** @return list<ImportRun> newest first */
    private function runs(): array
    {
        return array_values(array_map(
            static fn (array $run): ImportRun => ImportRun::fromArray($run),
            array_filter($this->all(self::RUNS), \is_array(...)),
        ));
    }

    /** @return array<mixed> the profiles of an admin and kind ("article#import"), by name */
    private function profiles(string $key): array
    {
        $profiles = $this->all(self::PROFILES)[$key] ?? null;

        return \is_array($profiles) ? $profiles : [];
    }

    /** @return array<mixed> */
    private function all(string $key): array
    {
        $value = $this->session()?->get($key);

        return \is_array($value) ? $value : [];
    }

    private function session(): ?SessionInterface
    {
        $request = $this->requests->getCurrentRequest();

        return $request !== null && $request->hasSession() ? $request->getSession() : null;
    }
}
