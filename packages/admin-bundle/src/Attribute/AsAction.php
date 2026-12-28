<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Attribute;

use AjroudSoftwares\AdminBundle\Config\ActionScope;

/**
 * Turns a public method of an admin into a button: on each row (and the detail page), on the selected rows, or on
 * the list page. Read when the container is compiled. See docs/how-to/add-actions.md.
 *
 *     #[AsAction(icon: 'bi:send', confirm: true)]
 *     public function send(Invoice $invoice): ActionResult
 *
 * The method receives the record (Row), the list of selected records (Batch) or nothing (Page), and returns an
 * ActionResult. Services come from the admin's constructor.
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final readonly class AsAction
{
    /**
     * @param string|null $label   button text, plain text or a translation key (default: the humanized method name)
     * @param string|null $icon    "prefix:name"
     * @param bool        $confirm ask for confirmation on a page (or a dialog) before running; batch actions always ask
     * @param string|null $role    role or security attribute needed on top of the admin's role
     * @param string      $style   Bootstrap color of the button: primary, secondary, danger…
     * @param bool        $readOnly it changes nothing (print, download): people who may only see the record can run it
     * @param string      $domain  translation domain of the label
     */
    public function __construct(
        public ActionScope $scope = ActionScope::Row,
        public ?string $label = null,
        public ?string $icon = null,
        public bool $confirm = false,
        public ?string $role = null,
        public string $style = 'secondary',
        public bool $readOnly = false,
        public string $domain = 'messages',
    ) {
    }
}
