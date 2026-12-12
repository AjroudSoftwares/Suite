<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Admin;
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
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Turns a fresh checkout into a running Ajroud Suite (docs/10-editions-plan.md §7): database schema, first admin,
 * company profile. Safe to run again: existing tables and users are kept. Every question has an option, so
 * provisioning scripts (SaaS) run it with --no-interaction.
 */
#[AsCommand(name: 'suite:install', description: 'Install Ajroud Suite: database, first admin, company profile')]
final class InstallCommand extends Command
{
    public const string COMPANY_FILE = 'config/packages/company.yaml';

    /** @param array<string, mixed> $company */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $hasher,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%app.company%')]
        private readonly array $company,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('admin', null, InputOption::VALUE_REQUIRED, 'Username of the first admin')
            ->addOption('admin-email', null, InputOption::VALUE_REQUIRED, 'Email of the first admin')
            ->addOption('admin-password', null, InputOption::VALUE_REQUIRED, 'Password of the first admin (asked when interactive)')
            ->addOption('company', null, InputOption::VALUE_REQUIRED, 'Company name shown on the site, documents and emails')
            ->addOption('website', null, InputOption::VALUE_REQUIRED, 'Public URL of the site, e.g. https://example.com')
            ->addOption('company-file', null, InputOption::VALUE_REQUIRED, 'Where to write the company profile', self::COMPANY_FILE);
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
        $file = $this->projectDir . '/' . ltrim((string) $input->getOption('company-file'), '/');
        $this->writeCompany($file, ['name' => $name, 'website' => $website] + $this->company);
        $io->writeln(\sprintf('Written to %s (logo and social links can be edited there).', $input->getOption('company-file')));

        $io->success('Installed. Next: php bin/console cache:clear, then set MAILER_DSN, OWNER_EMAILS and ALERT_EMAIL_* (see .env).');

        return Command::SUCCESS;
    }

    /** Creates every table on an empty database and records all migrations as executed. */
    private function createSchema(): bool
    {
        if ($this->entityManager->getConnection()->createSchemaManager()->tablesExist(['user'])) {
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

    private function option(InputInterface $input, SymfonyStyle $io, string $name, string $question, string $default): string
    {
        $value = (string) $input->getOption($name);
        if ($value === '' && $input->isInteractive()) {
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
