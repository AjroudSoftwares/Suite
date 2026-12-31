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
    // SUITE_CORE_ONLY=1 runs the core alone (composer check does); SUITE_MODULES_OFF=website,licensing leaves those out
    // (the public demo does, config/demo_env.php).
    ...(($_SERVER['SUITE_CORE_ONLY'] ?? $_ENV['SUITE_CORE_ONLY'] ?? '') === '1' ? [] : array_filter([
        AjroudSuite\Automations\AutomationsBundle::class => ['all' => true],
        AjroudSuite\BillingPro\BillingProBundle::class => ['all' => true],
        AjroudSuite\Cloud\CloudBundle::class => ['all' => true],
        AjroudSuite\Connectors\ConnectorsBundle::class => ['all' => true],
        AjroudSuite\Exchange\ExchangeBundle::class => ['all' => true],
        AjroudSuite\Mcp\McpBundle::class => ['all' => true],
        AjroudSuite\Portal\PortalBundle::class => ['all' => true],
        AjroudSuite\Shop\ShopBundle::class => ['all' => true],
    ], static fn (string $bundle): bool => class_exists($bundle) && !in_array(
        strtolower(explode('\\', $bundle)[1]),
        explode(',', strtolower(str_replace(['-', ' '], '', (string) ($_SERVER['SUITE_MODULES_OFF'] ?? $_ENV['SUITE_MODULES_OFF'] ?? '')))),
        true,
    ), ARRAY_FILTER_USE_KEY)),
];
