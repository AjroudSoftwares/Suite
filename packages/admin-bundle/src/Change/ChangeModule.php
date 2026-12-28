<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Change;

use Doctrine\Bundle\DoctrineBundle\DependencyInjection\Compiler\DoctrineOrmMappingsPass;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;

/**
 * The table of held changes, shared by the MCP and publishing modules: mapped when one of them is on.
 *
 * @internal
 */
final class ChangeModule
{
    /** Container parameter that exists only when a module that holds changes is enabled. */
    public const string ENABLED = 'ajroud_admin.changes.enabled';

    public static function mapping(): CompilerPassInterface
    {
        return DoctrineOrmMappingsPass::createAttributeMappingDriver([__NAMESPACE__ . '\Entity'], [__DIR__ . '/Entity'], enabledParameter: self::ENABLED);
    }
}
