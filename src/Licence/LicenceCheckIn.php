<?php

declare(strict_types=1);

namespace App\Licence;

use App\Module\Modules;
use App\Suite;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Daily check-in with the licence server (docs/10-editions-plan.md §5): asks for the latest release and, when this
 * install has a licence key, whether the licence is still valid (it may have been revoked or replaced).
 *
 * What is sent: the version; with a licence key also the key, the site address and the installed modules. Nothing
 * else. The answer is signed with our key (LicenceVerifier::signedData), and kept in var/data/licence-check.json.
 * A revoked licence only brings the admin warning back: nothing is ever disabled. SUITE_LICENCE_CHECK=0 turns it off.
 */
final readonly class LicenceCheckIn
{
    public const string FILE = 'var/data/licence-check.json';
    private const int INTERVAL = 86400;
    /** Answers older than this are refused (a replayed answer). */
    private const int MAX_AGE = 2 * 86400;

    /** @param array{website?: string} $company */
    public function __construct(
        private HttpClientInterface $http,
        private LicenceStatus $status,
        private LicenceVerifier $verifier,
        private Modules $modules,
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
        #[Autowire('%app.company%')]
        private array $company,
        #[Autowire(env: 'default:app.licence_server:SUITE_LICENCE_SERVER')]
        private string $server,
        #[Autowire(env: 'default:app.licence_check:SUITE_LICENCE_CHECK')]
        private string $enabled,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled !== '0' && $this->server !== '';
    }

    /** Enabled, and the last attempt is more than a day old. */
    public function isDue(): bool
    {
        $last = $this->status->serverAnswer()['attempted'] ?? null;

        return $this->isEnabled() && (!\is_int($last) || $last < time() - self::INTERVAL);
    }

    /**
     * Asks the server now and keeps the answer. On failure, the previous answer stays, with the error.
     *
     * @return array<string, mixed> what was saved
     */
    public function run(): array
    {
        $saved = $this->status->serverAnswer() ?? [];
        $saved['attempted'] = time();
        unset($saved['error']);
        try {
            $saved = $this->ask() + $saved;
        } catch (\Throwable $e) {
            $saved['error'] = $e->getMessage();
        }
        $file = $this->projectDir . '/' . self::FILE;
        @mkdir(\dirname($file), 0775, true);
        file_put_contents($file, json_encode($saved, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $saved;
    }

    /** @return array<string, mixed> */
    private function ask(): array
    {
        $key = $this->status->key();
        $licence = $this->status->licence();
        $body = ['version' => Suite::VERSION];
        if ($key !== null && $licence !== null) {
            $body += ['key' => $key, 'url' => (string) ($this->company['website'] ?? ''), 'modules' => array_keys($this->modules->all())];
        }
        $response = $this->http->request('POST', rtrim($this->server, '/') . '/api/licence/check', ['json' => $body, 'timeout' => 5, 'max_duration' => 10]);
        $answer = $this->verifier->signedData((string) ($response->toArray()['answer'] ?? ''));
        if ($answer === null) {
            throw new \RuntimeException('The licence server answer is not signed with an Ajroud Suite key.');
        }
        $checked = strtotime((string) ($answer['checked'] ?? ''));
        if ($checked === false || abs(time() - $checked) > self::MAX_AGE || ($answer['licence'] ?? null) !== $licence?->id) {
            throw new \RuntimeException('The licence server answer is out of date or about another licence.');
        }

        return [
            'checked' => $checked,
            'licence' => $licence?->id,
            'status' => \is_string($answer['status'] ?? null) ? $answer['status'] : 'unknown',
            'latest' => \is_string($answer['latest'] ?? null) ? $answer['latest'] : null,
            'changelog' => \is_string($answer['changelog'] ?? null) ? $answer['changelog'] : null,
        ];
    }

    /** Address of the licence server's Composer repository of Enterprise modules (login: licence id + key). */
    public function repositoryUrl(): string
    {
        return rtrim($this->server, '/') . '/composer';
    }

    /** A newer release than this code, or null. */
    public function newerRelease(): ?string
    {
        $latest = $this->status->serverAnswer()['latest'] ?? null;

        return \is_string($latest) && version_compare($latest, Suite::VERSION, '>') ? $latest : null;
    }
}
