<?php

return [
    Symfony\Bundle\FrameworkBundle\FrameworkBundle::class => ['all' => true],
    Doctrine\Bundle\DoctrineBundle\DoctrineBundle::class => ['all' => true],
    Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle::class => ['all' => true],
    Symfony\Bundle\DebugBundle\DebugBundle::class => ['dev' => true],
    Symfony\Bundle\TwigBundle\TwigBundle::class => ['all' => true],
    Symfony\Bundle\WebProfilerBundle\WebProfilerBundle::class => ['dev' => true, 'test' => true],
    Twig\Extra\TwigExtraBundle\TwigExtraBundle::class => ['all' => true],
    Symfony\Bundle\SecurityBundle\SecurityBundle::class => ['all' => true],
    Symfony\Bundle\MonologBundle\MonologBundle::class => ['all' => true],
    Symfony\Bundle\MakerBundle\MakerBundle::class => ['dev' => true],
    Stof\DoctrineExtensionsBundle\StofDoctrineExtensionsBundle::class => ['all' => true],
    DAMA\DoctrineTestBundle\DAMADoctrineTestBundle::class => ['test' => true],
    Doctrine\Bundle\FixturesBundle\DoctrineFixturesBundle::class => ['dev' => true, 'test' => true],
    AjroudSoftwares\RSSBundle\AjroudSoftwaresRSSBundle::class => ['all' => true],
    AjroudSoftwares\AdminBundle\AjroudAdminBundle::class => ['all' => true],
    Symfonycasts\SassBundle\SymfonycastsSassBundle::class => ['all' => true],
    Symfony\UX\Icons\UXIconsBundle::class => ['all' => true],
    // Ajroud Suite modules (docs/10-editions-plan.md), when installed (the Community edition has none).
    // SUITE_CORE_ONLY=1 runs the core alone (composer check does).
    ...(($_SERVER['SUITE_CORE_ONLY'] ?? $_ENV['SUITE_CORE_ONLY'] ?? '') === '1' ? [] : array_filter([
        AjroudSuite\BillingPro\BillingProBundle::class => ['all' => true],
        AjroudSuite\Cloud\CloudBundle::class => ['all' => true],
        AjroudSuite\Licensing\LicensingBundle::class => ['all' => true],
        AjroudSuite\Mcp\McpBundle::class => ['all' => true],
        AjroudSuite\Portal\PortalBundle::class => ['all' => true],
    ], class_exists(...), ARRAY_FILTER_USE_KEY)),
];
