<?php

declare(strict_types=1);

namespace App;

use App\Deploy\RemovedFiles;
use App\Translation\CompanyTranslationsPass;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait {
        registerContainerConfiguration as private loadDefaultConfiguration;
    }

    /** Where suite:install writes the company profile (Docker: a volume that outlives the image; untracked, so updates never conflict). */
    public const string LOCAL_COMPANY_FILE = 'var/data/company.yaml';

    /** config/, then the install's own company profile when there is one (overrides config/packages/company.yaml). */
    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $this->loadDefaultConfiguration($loader);
        $local = $this->getProjectDir() . '/' . self::LOCAL_COMPANY_FILE;
        if (is_file($local)) {
            $loader->load($local);
        }
    }

    /**
     * Production: the container's local disk instead of /home/site/wwwroot/var/cache. That folder survives deploys,
     * so a request arriving while files were being copied could leave a half-old cache (routes!) for the new release.
     * The local disk starts empty at every container start, after the copy, and is faster than network storage.
     * One directory per SAPI and user: console commands (email WebJob, SSH) may not run as the PHP-FPM user.
     * And one per install and per set of packages: two installs on one machine must not share a container, and
     * installing or removing a module (composer.lock, config/bundles.php) starts from a fresh one, since prod never
     * checks whether its cache is stale. Same for the install's company profile: the demo writes it in the background
     * after its first requests, and an edited profile must show without a restart.
     */
    public function getCacheDir(): string
    {
        if ($this->environment === 'prod') {
            $project = $this->getProjectDir();
            $stamp = $project . @filemtime($project . '/composer.lock') . @filemtime($project . '/config/bundles.php')
                . @filemtime($project . '/' . self::LOCAL_COMPANY_FILE);

            return sys_get_temp_dir() . '/symfony-cache/' . substr(md5($stamp), 0, 8) . '-' . \PHP_SAPI . '-' . (function_exists('posix_geteuid') ? posix_geteuid() : 0) . '/prod';
        }

        // The core without modules (config/bundles.php) is another container: never share its cache.
        return parent::getCacheDir() . (($_SERVER['SUITE_CORE_ONLY'] ?? '') === '1' ? '_core' : '');
    }

    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new CompanyTranslationsPass());
    }

    protected function buildContainer(): ContainerBuilder
    {
        if ($this->environment === 'prod') {
            foreach (RemovedFiles::delete($this->getProjectDir()) as $path) {
                error_log('Left over from an older release, could not be deleted: ' . $path);
            }
        }

        return parent::buildContainer();
    }
}
