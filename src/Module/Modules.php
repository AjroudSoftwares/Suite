<?php

declare(strict_types=1);

namespace App\Module;

use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The modules this install runs (bundles extending AbstractModule, listed in config/bundles.php) and the resulting
 * edition. Core code asks has('portal') to show an "Enterprise" hint instead of a feature; it never calls a module.
 */
final readonly class Modules
{
    public function __construct(private KernelInterface $kernel)
    {
    }

    /** @return array<string, AbstractModule> by module name */
    public function all(): array
    {
        $modules = [];
        foreach ($this->kernel->getBundles() as $bundle) {
            if ($bundle instanceof AbstractModule) {
                $modules[$bundle->moduleName()] = $bundle;
            }
        }
        ksort($modules);

        return $modules;
    }

    public function has(string $name): bool
    {
        return isset($this->all()[$name]);
    }

    /** Enterprise as soon as one Enterprise module is installed (the licence check comes in phase E3). */
    public function edition(): Edition
    {
        foreach ($this->all() as $module) {
            if ($module->edition() === Edition::Enterprise) {
                return Edition::Enterprise;
            }
        }

        return Edition::Community;
    }
}
