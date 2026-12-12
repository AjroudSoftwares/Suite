<?php

declare(strict_types=1);

namespace App\Translation;

use Symfony\Component\Config\Resource\DirectoryResource;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The company's own texts over the product's (docs/10-editions-plan.md, phase E2).
 *
 * translations/ holds Ajroud Suite's generic texts, which name the company through the global parameter %company%
 * (the name in the company profile). An install overrides any key in company/translations/ (in the repository, like
 * this site's own about page, privacy text and SEO descriptions) and then var/data/translations/ (the data volume of a
 * Docker install). Their files are loaded after translations/, so their keys win; framework.translator.paths can't do
 * that, as the default path is always loaded last.
 */
final class CompanyTranslationsPass implements CompilerPassInterface
{
    public const array DIRECTORIES = ['company/translations', 'var/data/translations'];

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('translator.default')) {
            return;
        }
        $translator = $container->getDefinition('translator.default');
        /** @var array{name?: string} $company */
        $company = $container->getParameter('app.company');
        // Container arguments resolve %…% placeholders: %% is a literal percent sign.
        $translator->addMethodCall('addGlobalParameter', ['%%company%%', str_replace('%', '%%', (string) ($company['name'] ?? ''))]);

        /** @var string $projectDir */
        $projectDir = $container->getParameter('kernel.project_dir');
        /** @var array{resource_files?: array<string, list<string>>, scanned_directories?: list<string>} $options */
        $options = $translator->getArgument(4);
        foreach (self::DIRECTORIES as $relative) {
            $directory = $projectDir . '/' . $relative;
            if (!is_dir($directory)) {
                continue;
            }
            $container->addResource(new DirectoryResource($directory));
            $options['scanned_directories'][] = $directory;
            foreach (glob($directory . '/*.*.*') ?: [] as $file) {
                [, $locale] = explode('.', basename($file), 3);
                $options['resource_files'][$locale][] = $file;
            }
        }
        $translator->replaceArgument(4, $options);
    }
}
