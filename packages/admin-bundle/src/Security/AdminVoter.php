<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Security;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Decides "ADMIN_<NAME>_<ACTION>" attributes (for example ADMIN_FEED_CATEGORY_EDIT): granted when the action is
 * enabled for that admin and the user has the admin's role (#[AsAdmin(role: …)], or ajroud_admin.role), or a role
 * that ajroud_admin.access lets in. "ADMIN_<NAME>_RUN" is for the custom actions that change something,
 * "ADMIN_<NAME>_PUBLISH" for what puts records online or takes them off (the publishing module).
 * Usable anywhere: is_granted('ADMIN_FEED_CATEGORY_NEW') in Twig, #[IsGranted] on your own controllers.
 *
 * @extends Voter<string, mixed>
 *
 * @internal
 */
final class AdminVoter extends Voter
{
    /** @var array<string, array{string, ?Action, bool}>|null attribute => [admin name, action (null for RUN and PUBLISH), whether it is PUBLISH] */
    private ?array $attributes = null;

    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly AdminSettings $settings,
        private readonly AccessDecisionManagerInterface $decisions,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return str_starts_with($attribute, 'ADMIN_') && isset($this->map()[$attribute]);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        [$name, $action, $publish] = $this->map()[$attribute];
        $metadata = $this->registry->all()[$name];
        if ($action !== null && $action !== Action::Index && !$this->registry->get($name)->isEnabled($action)) {
            $vote?->addReason(\sprintf('The "%s" page is disabled for admin "%s".', $action->value, $name));

            return false;
        }

        return array_any(
            [$metadata->role ?? $this->settings->role, ...($publish ? $this->settings->publishersOf($name) : $this->settings->rolesFor($name, $action))],
            fn (string $role): bool => $this->decisions->decide($token, [$role]),
        );
    }

    /** @return array<string, array{string, ?Action, bool}> */
    private function map(): array
    {
        if ($this->attributes === null) {
            $this->attributes = [];
            foreach ($this->registry->all() as $name => $metadata) {
                foreach (Action::cases() as $action) {
                    $this->attributes[$metadata->attribute($action)] = [$name, $action, false];
                }
                $this->attributes[$metadata->runAttribute()] = [$name, null, false];
                $this->attributes[$metadata->publishAttribute()] = [$name, null, true];
            }
        }

        return $this->attributes;
    }
}
