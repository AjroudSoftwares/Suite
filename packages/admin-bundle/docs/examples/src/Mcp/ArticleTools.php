<?php

declare(strict_types=1);

namespace App\Mcp;

use AjroudSoftwares\AdminBundle\Mcp\Tool;
use AjroudSoftwares\AdminBundle\Mcp\ToolError;
use AjroudSoftwares\AdminBundle\Mcp\ToolProvider;
use App\Entity\Article;
use App\Entity\ArticleStatus;
use Doctrine\ORM\EntityManagerInterface;

// A service implementing ToolProvider is found by autoconfiguration: nothing to register.
final readonly class ArticleTools implements ToolProvider
{
    public function __construct(private EntityManagerInterface $manager)
    {
    }

    public function tools(): iterable
    {
        yield new Tool(
            name: 'count_words',
            description: 'Counts the words of an article. Use it before proposing a shorter version.',
            handler: $this->countWords(...),
            properties: ['id' => ['type' => 'string', 'description' => 'Id of the article']],
            required: ['id'],
            readOnly: true,
            role: 'ADMIN_ARTICLE_DETAIL', // the user must be allowed to read articles…
            subject: 'article',           // …and a person must have opened them to AI apps ("Read" at least)
        );
    }

    /**
     * @param array<string, mixed> $arguments already checked against the properties
     *
     * @return array<string, mixed>
     */
    private function countWords(array $arguments): array
    {
        $id = \is_string($arguments['id']) ? $arguments['id'] : '';
        $article = $this->manager->find(Article::class, $id);
        // The limits of ArticleAdmin::query() do not apply to your own queries: repeat them.
        if ($article === null || $article->getStatus() === ArticleStatus::Archived) {
            throw new ToolError('No article has this id: find it with article_list.'); // sent to the AI, which can correct its call
        }

        return ['id' => $id, 'words' => \count(preg_split('/\s+/u', strip_tags((string) $article->getContent()), -1, \PREG_SPLIT_NO_EMPTY) ?: [])];
    }
}
