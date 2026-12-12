<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Dashboard;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Twig\Environment;

/**
 * Builds the dashboard (the app's DashboardInterface service) and renders one widget at a time, as an HTML fragment
 * loaded by the dashboard page (templates dashboard/_<type>.html.twig). Widgets the user may not see are left out.
 *
 * @internal
 */
final class WidgetRenderer
{
    /** @var array<string, Widget>|null */
    private ?array $widgets = null;

    /**
     * @param iterable<DashboardInterface> $dashboards the app's dashboard (the first one wins)
     */
    public function __construct(
        private readonly iterable $dashboards,
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly ResourceRegistry $registry,
        private readonly ListQuery $lists,
        private readonly TemplateResolver $templates,
        private readonly Environment $twig,
        private readonly CacheInterface $cache,
        private readonly TokenStorageInterface $tokens,
        private readonly RequestStack $requests,
    ) {
    }

    /** @return array<string, Widget> the widgets the current user may see, in order */
    public function visible(): array
    {
        if ($this->widgets !== null) {
            return $this->widgets;
        }
        $builder = new DashboardBuilder();
        foreach ($this->dashboards as $dashboard) {
            $dashboard->build($builder);
            break;
        }

        return $this->widgets = array_filter($builder->all(), fn (Widget $widget): bool => $this->allowed($widget));
    }

    /** The widget's HTML, or null when it does not exist for this user. */
    public function render(string $name): ?string
    {
        $widget = $this->visible()[$name] ?? null;
        if ($widget === null) {
            return null;
        }
        if ($widget->getCacheSeconds() === 0) {
            return $this->html($widget);
        }
        $user = $this->tokens->getToken()?->getUserIdentifier() ?? '';
        $locale = $this->requests->getCurrentRequest()?->getLocale() ?? '';
        $key = 'ajroud_admin_widget_' . hash('xxh128', $name . '|' . $user . '|' . $locale);

        return $this->cache->get($key, function (ItemInterface $item) use ($widget): string {
            $item->expiresAfter($widget->getCacheSeconds());

            return $this->html($widget);
        });
    }

    private function html(Widget $widget): string
    {
        return $this->twig->render($this->templates->resolve('dashboard/_' . $widget->type . '.html.twig'), ['widget' => $widget] + $this->data($widget));
    }

    /** @return array<string, mixed> variables of the widget template */
    private function data(Widget $widget): array
    {
        $options = $widget->options;

        return match ($widget->type) {
            'stat' => $this->stat($options),
            'chart' => ['chart' => $options['chart'] ?? 'bar', 'data' => $options['data'] instanceof \Closure ? ($options['data'])() : null],
            'table' => $this->table($options),
            default => [],
        };
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function stat(array $options): array
    {
        $value = $options['value'] instanceof \Closure ? ($options['value'])() : null;
        $previous = ($options['previous'] ?? null) instanceof \Closure ? ($options['previous'])() : null;
        $change = is_numeric($value) && is_numeric($previous) && (float) $previous !== 0.0
            ? round(((float) $value - (float) $previous) / abs((float) $previous) * 100)
            : null;

        return ['value' => $value, 'previous' => $previous, 'change' => $change, 'format' => $options['format'] ?? 'number', 'currency' => $options['currency'] ?? null];
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function table(array $options): array
    {
        $name = \is_string($options['admin'] ?? null) ? $options['admin'] : '';
        $limit = \is_int($options['limit'] ?? null) ? max(1, $options['limit']) : 5;
        $resource = $this->registry->get($name);

        return ['resource' => $resource, 'records' => $this->lists->search($resource, '', $limit), 'columns' => \array_slice($resource->indexFields(), 0, 3)];
    }

    private function allowed(Widget $widget): bool
    {
        if ($widget->getRole() !== null && !$this->authorization->isGranted($widget->getRole())) {
            return false;
        }
        if ($widget->type === 'table') {
            $admin = $widget->options['admin'] ?? null;

            return \is_string($admin) && $this->registry->has($admin) && $this->authorization->isGranted($this->registry->all()[$admin]->attribute(Action::Index));
        }

        return true;
    }
}
