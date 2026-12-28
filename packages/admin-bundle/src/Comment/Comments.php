<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Comment;

use AjroudSoftwares\AdminBundle\Comment\Entity\Comment;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Mcp\CurrentAgent;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The remarks of the team on a record: reads, adds, resolves and deletes them.
 *
 * @internal
 */
final readonly class Comments
{
    public const int MAX_TEXT = 5000;
    public const int MAX_PASSAGE = 1000;

    public function __construct(
        private EntityManagerInterface $manager,
        private ListQuery $lists,
        private TranslationFields $translations,
        private LabelTranslator $labels,
        private TokenStorageInterface $tokens,
        private ?CurrentAgent $agent = null,
    ) {
    }

    /** @return list<Thread> open ones first, then by date */
    public function threads(AdminResource $resource, object $record): array
    {
        $comments = $this->manager->getRepository(Comment::class)->findBy(['admin' => $resource->name(), 'record' => $this->lists->identifierValue($resource, $record)], ['id' => 'ASC']);
        $answers = [];
        foreach ($comments as $comment) {
            if ($comment->thread !== null) {
                $answers[$comment->thread][] = $comment;
            }
        }
        $threads = [];
        foreach ($comments as $comment) {
            if ($comment->thread === null) {
                $threads[] = new Thread($comment, $comment->field !== null ? $this->labels->input($resource, $comment->field) : null, $answers[(int) $comment->getId()] ?? []);
            }
        }
        usort($threads, static fn (Thread $a, Thread $b): int => ($a->comment->resolvedAt !== null) <=> ($b->comment->resolvedAt !== null) ?: $a->comment->getId() <=> $b->comment->getId());

        return $threads;
    }

    /** @return array<string, string> label by input: the fields of the page a remark can be about, in each language */
    public function fields(AdminResource $resource): array
    {
        $fields = [];
        foreach ($resource->detailFields() as $field) {
            foreach ($field->isTranslatable() ? ['', ...array_map(static fn (string $locale): string => TranslationFields::SEPARATOR . $locale, $this->translations->otherLocales())] : [''] as $suffix) {
                $fields[$field->name . $suffix] = $this->labels->input($resource, $field->name . $suffix);
            }
        }

        return $fields;
    }

    /** @throws \InvalidArgumentException when it cannot be kept */
    public function add(AdminResource $resource, object $record, string $text, ?string $field = null, ?string $passage = null, ?Comment $answerTo = null): Comment
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > self::MAX_TEXT) {
            throw new \InvalidArgumentException(\sprintf('A comment has between 1 and %d characters.', self::MAX_TEXT));
        }
        if ($answerTo === null && $field !== null && !isset($this->fields($resource)[$field])) {
            throw new \InvalidArgumentException(\sprintf('Unknown field "%s"; there are: %s.', $field, implode(', ', array_keys($this->fields($resource)))));
        }
        $passage = trim($passage ?? '');
        $comment = new Comment(
            $resource->name(),
            $this->lists->identifierValue($resource, $record),
            $text,
            $this->user(),
            $this->agent?->grantId() !== null ? $this->agent->app() : null,
            $answerTo !== null ? $answerTo->thread ?? $answerTo->getId() : null,
            $answerTo === null ? $field : null,
            $answerTo === null && $field !== null && $passage !== '' ? mb_substr($passage, 0, self::MAX_PASSAGE) : null,
        );
        $this->manager->persist($comment);
        $this->manager->flush();

        return $comment;
    }

    public function find(AdminResource $resource, object $record, int $id): ?Comment
    {
        return $this->manager->getRepository(Comment::class)->findOneBy(['id' => $id, 'admin' => $resource->name(), 'record' => $this->lists->identifierValue($resource, $record)]);
    }

    public function resolve(Comment $comment, bool $resolved): void
    {
        $comment->resolve($resolved ? $this->user() : null);
        $this->manager->flush();
    }

    /** One's own, and those an AI app wrote; a remark with answers takes them with it. */
    public function mayDelete(Comment $comment): bool
    {
        return $comment->app !== null || $comment->username === $this->user();
    }

    public function delete(Comment $comment): void
    {
        foreach ($this->manager->getRepository(Comment::class)->findBy(['thread' => $comment->getId()]) as $answer) {
            $this->manager->remove($answer);
        }
        $this->manager->remove($comment);
        $this->manager->flush();
    }

    private function user(): string
    {
        return $this->tokens->getToken()?->getUserIdentifier() ?? '';
    }
}
