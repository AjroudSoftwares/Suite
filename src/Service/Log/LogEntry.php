<?php

declare(strict_types=1);

namespace App\Service\Log;

use DateTimeImmutable;

/**
 * One Monolog line: "[datetime] channel.LEVEL: message {context} {extra}".
 */
final readonly class LogEntry
{
    public string $message;

    /** Pretty-printed context JSON, or null when there is none or it can't be decoded. */
    public ?string $context;

    public function __construct(
        public DateTimeImmutable $datetime,
        public string $channel,
        public string $level,
        public string $content,
    ) {
        [$this->message, $this->context] = self::splitContent($content);
    }

    public function isAtLeast(string $level): bool
    {
        $wanted = array_search(strtoupper($level), LogReader::LEVELS, true);
        $actual = array_search($this->level, LogReader::LEVELS, true);

        return $wanted === false || ($actual !== false && $actual >= $wanted);
    }

    public function contains(string $needle): bool
    {
        return stripos($this->content, $needle) !== false || stripos($this->channel, $needle) !== false;
    }

    /** Bootstrap color of the level's badge (text-bg-<color>). */
    public function levelClass(): string
    {
        return match ($this->level) {
            'DEBUG' => 'secondary',
            'INFO', 'NOTICE' => 'info',
            'WARNING' => 'warning',
            default => 'danger',
        };
    }

    /**
     * Monolog's LineFormatter appends " {context} {extra}" (each "[]" when empty) to the message.
     *
     * @return array{string, ?string}
     */
    private static function splitContent(string $content): array
    {
        if (!preg_match('/^(?<message>.*?) (?<context>\{.*\}|\[\]) (?<extra>\{.*\}|\[\])$/s', $content, $m)) {
            return [$content, null];
        }
        if ($m['context'] === '[]') {
            return [$m['message'], null];
        }
        $decoded = json_decode($m['context'], true);
        if (!is_array($decoded)) {
            return [$content, null];
        }

        return [
            $m['message'],
            json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: null,
        ];
    }
}
