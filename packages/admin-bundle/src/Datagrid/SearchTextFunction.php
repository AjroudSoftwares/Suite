<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Datagrid;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * DQL function giving a column as TextSearch::normalize() would, in the database: no extra column to keep in step.
 *
 * @internal registered by TextSearch
 */
final class SearchTextFunction extends FunctionNode
{
    public const string NAME = 'AJROUD_ADMIN_TEXT';

    private Node|string $text = '';

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->text = $parser->StringPrimary();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    public function getSql(SqlWalker $sqlWalker): string
    {
        return self::sql($sqlWalker->getConnection()->getDatabasePlatform(), $sqlWalker->walkStringPrimary($this->text));
    }

    public static function sql(AbstractPlatform $platform, string $column): string
    {
        $letters = TextSearch::LETTERS;
        $ignored = TextSearch::ignored();
        $quote = $platform->quoteStringLiteral(...);
        if ($platform instanceof SQLitePlatform) {
            return \sprintf('%s(%s)', self::NAME, $column); // a PHP function, see TextSearch
        }
        if ($platform instanceof PostgreSQLPlatform) {
            // Characters of the first list without a counterpart in the second are removed.
            return \sprintf('TRANSLATE(LOWER(%s), %s, %s)', $column, $quote(implode('', array_keys($letters)) . implode('', $ignored)), $quote(implode('', $letters)));
        }
        $sql = \sprintf('LOWER(%s)', $column);
        if ($platform instanceof AbstractMySQLPlatform) {
            $sql = \sprintf('REGEXP_REPLACE(%s, %s, %s)', $sql, $quote('[' . implode('', $ignored) . ']'), $quote(''));
            $ignored = [];
        }
        foreach ($letters + array_fill_keys($ignored, '') as $from => $to) {
            $sql = \sprintf('REPLACE(%s, %s, %s)', $sql, $quote($from), $quote($to));
        }

        return $sql;
    }
}
