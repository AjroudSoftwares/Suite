<?php

declare(strict_types=1);

namespace App\Command;

use App\Accounting\MainCurrency;
use App\Entity\Admin;
use App\Entity\BillingSettings;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Intl\Currencies;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Turns a fresh checkout into a running Ajroud Suite (docs/10-editions-plan.md §7): database schema, first admin,
 * company profile. Safe to run again: existing tables and users are kept. Every question has an option; with
 * --admin-password (scripts, agents, SaaS provisioning) nothing is asked and missing options take their default.
 */
#[AsCommand(name: 'suite:install', description: 'Install Ajroud Suite: database, first admin, company profile')]
final class InstallCommand extends Command
{
    /** @param array<string, mixed> $company */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $hasher,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%app.company%')]
        private readonly array $company,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        private readonly MainCurrency $currency,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('admin', null, InputOption::VALUE_REQUIRED, 'Username of the first admin')
            ->addOption('admin-email', null, InputOption::VALUE_REQUIRED, 'Email of the first admin')
            ->addOption('admin-password', null, InputOption::VALUE_REQUIRED, 'Password of the first admin (without it, every missing option is asked)')
            ->addOption('company', null, InputOption::VALUE_REQUIRED, 'Company name shown on the site, documents and emails')
            ->addOption('currency', null, InputOption::VALUE_REQUIRED, 'Main currency, e.g. USD: what new documents start with (Paramètres → Billing)')
            ->addOption('website', null, InputOption::VALUE_REQUIRED, 'Public URL of the site, e.g. https://example.com')
            ->addOption('company-file', null, InputOption::VALUE_REQUIRED, 'Where to write the company profile (read after config/packages/company.yaml)', Kernel::LOCAL_COMPANY_FILE);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Ajroud Suite installation');

        $io->section('1. Database');
        $io->writeln($this->createSchema() ? 'Tables created, migrations marked as done.' : 'Tables already there: kept.');

        $io->section('2. First admin');
        $username = $this->option($input, $io, 'admin', 'Admin username', 'admin');
        if ($this->entityManager->getRepository(Admin::class)->findOneBy(['username' => $username]) !== null) {
            $io->writeln(\sprintf('Admin "%s" already exists: kept.', $username));
        } else {
            $email = $this->option($input, $io, 'admin-email', 'Admin email', '');
            $password = (string) $input->getOption('admin-password');
            if ($password === '' && $input->isInteractive()) {
                $password = (string) $io->askHidden('Admin password (12 characters or more)');
            }
            if (mb_strlen($password) < 12) {
                $io->error('The admin password needs 12 characters or more (--admin-password).');

                return Command::FAILURE;
            }
            $admin = (new Admin())->setUsername($username)->setEmail($email !== '' ? $email : null)->setRoles(['ROLE_ADMIN'])->setIsActive(true)->setIsConfirmed(true);
            $admin->setPassword($this->hasher->hashPassword($admin, $password));
            $this->entityManager->persist($admin);
            $this->entityManager->flush();
            $io->writeln(\sprintf('Admin "%s" created: log in at /admin/.', $username));
        }

        $io->section('3. Company profile');
        $name = $this->option($input, $io, 'company', 'Company name', (string) ($this->company['name'] ?? ''));
        $website = rtrim($this->option($input, $io, 'website', 'Public URL of the site', (string) ($this->company['website'] ?? '')), '/');
        $this->saveCurrency(strtoupper($this->option($input, $io, 'currency', 'Main currency (EUR, USD, TND…)', $this->currency->get())), $io);
        $file = $this->projectDir . '/' . ltrim((string) $input->getOption('company-file'), '/');
        $this->writeCompany($file, ['name' => $name, 'website' => $website] + $this->company);
        $io->writeln(\sprintf('Written to %s (logo and social links can be edited there).', $input->getOption('company-file')));

        $io->section('4. Styles and scripts');
        $assets = $this->buildAssets($output);
        if ($assets === false) {
            $io->error('Building the styles failed (sass:build downloads Dart Sass from GitHub the first time). Fix the error above, then run: php bin/console sass:build && php bin/console asset-map:compile');

            return Command::FAILURE;
        }
        $io->writeln($assets ? 'Built.' : 'Already built: kept.');

        $io->success('Installed. Next: php bin/console cache:clear, then set MAILER_DSN, OWNER_EMAILS and ALERT_EMAIL_* (see .env).');

        return Command::SUCCESS;
    }

    private function saveCurrency(string $currency, SymfonyStyle $io): void
    {
        if (!Currencies::exists($currency)) {
            $io->warning(\sprintf('"%s" is not a currency code: %s kept (Paramètres → Billing).', $currency, $this->currency->get()));
        } elseif ($currency !== $this->currency->get()) {
            $settings = $this->entityManager->getRepository(BillingSettings::class)->findOneBy([]) ?? new BillingSettings();
            $this->entityManager->persist($settings->setCurrency($currency));
            $this->entityManager->flush();
        }
    }

    /** Creates every table on an empty database and records all migrations as executed. */
    private function createSchema(): bool
    {
        $connection = $this->entityManager->getConnection();
        // A fresh checkout has no var/data yet: SQLite creates the file, not its folder.
        $path = $connection->getParams()['path'] ?? null;
        if (\is_string($path) && $path !== '' && !is_dir(\dirname($path))) {
            mkdir(\dirname($path), 0775, true);
        }
        if ($connection->createSchemaManager()->tablesExist(['user'])) {
            return false;
        }
        (new SchemaTool($this->entityManager))->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
        $application = $this->getApplication();
        if ($application !== null && $application->has('doctrine:migrations:version')) {
            $sync = new ArrayInput([]);
            $sync->setInteractive(false);
            $application->find('doctrine:migrations:sync-metadata-storage')->run($sync, new NullOutput());
            $versions = new ArrayInput(['--add' => true, '--all' => true]);
            $versions->setInteractive(false); // no "are you sure" prompt
            $application->find('doctrine:migrations:version')->run($versions, new NullOutput());
        }

        return true;
    }

    /**
     * Compiles the SCSS and, in prod, the asset map, which a checkout does not contain (the Docker image and our deploy
     * build them, so they are skipped there). Null when there was nothing to do, false on failure.
     */
    private function buildAssets(OutputInterface $output): ?bool
    {
        $prod = $this->environment === 'prod';
        if ($prod ? is_file($this->projectDir . '/public/build/manifest.json') : glob($this->projectDir . '/var/sass/*.css') !== []) {
            return null;
        }
        $application = $this->getApplication();
        if ($application === null) {
            return false;
        }
        foreach ($prod ? ['sass:build', 'asset-map:compile'] : ['sass:build'] as $command) {
            $run = new ArrayInput([]);
            $run->setInteractive(false);
            if ($application->find($command)->run($run, $output) !== Command::SUCCESS) {
                return false;
            }
        }

        return true;
    }

    private function option(InputInterface $input, SymfonyStyle $io, string $name, string $question, string $default): string
    {
        $value = (string) $input->getOption($name);
        // A scripted run passes the password: never wait for an answer nobody will type.
        if ($value === '' && $input->isInteractive() && $input->getOption('admin-password') === null) {
            $value = (string) $io->ask($question, $default !== '' ? $default : null);
        }

        return $value !== '' ? $value : $default;
    }

    /** @param array<mixed> $company */
    private function writeCompany(string $file, array $company): void
    {
        $header = "# The company running this install (Ajroud Suite: docs/10-editions-plan.md, phase E2).\n"
            . "# Templates read it as the Twig global `company`; the error page too (a plain parameter: no database).\n"
            . "# Written by bin/console suite:install; edit freely, then clear the cache.\n";
        $yaml = Yaml::dump(['parameters' => ['app.company' => $company], 'twig' => ['globals' => ['company' => '%app.company%']]], 4, 4);
        if (!is_dir(\dirname($file))) {
            mkdir(\dirname($file), 0775, true);
        }
        file_put_contents($file, $header . $yaml);
    }
}
