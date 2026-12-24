<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\DeliveryNote;
use App\Service\Sales\DeliveryNotes;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Delivery notes: numbered on creation (BL-0001…), printed without prices for the client to sign, delivered (stock out). */
#[AsAdmin(DeliveryNote::class, label: 'admin.resource.delivery_note', singular: 'admin.resource.delivery_note_one', icon: 'bi:truck', group: 'admin.group.billing', order: 45)]
final class DeliveryNoteAdmin extends Admin
{
    public const array STATUSES = ['draft' => 'status.draft', 'delivered' => 'status.delivered'];

    public function __construct(private readonly DeliveryNotes $notes, private readonly UrlGeneratorInterface $urls)
    {
    }

    public function fields(Fields $fields): void
    {
        $fields->text('reference')->hideOnForm();
        $fields->relation('prospect')->filterable();
        $fields->relation('document')->hideOnForm();
        $fields->choice('status', self::STATUSES)->hideOnForm();
        $fields->date('date')->filterable();
        $fields->date('deliveredAt')->hideOnForm();
        $fields->textarea('address')->hideOnIndex()->help('admin.delivery_note.address_help');
        $fields->textarea('notes')->hideOnIndex()->help('admin.delivery_note.notes_help');
        $fields->children('lines');
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('date', 'DESC');
    }

    #[AsAction(label: 'admin.action.print', icon: 'bi:printer', readOnly: true)]
    public function print(DeliveryNote $note): ActionResult
    {
        return ActionResult::redirect($this->urls->generate('admin_delivery_note_print', ['id' => $note->getId()]));
    }

    #[AsAction(label: 'admin.delivery_note.deliver', icon: 'bi:box-arrow-right', confirm: true, style: 'primary')]
    public function deliver(DeliveryNote $note): ActionResult
    {
        if ($note->isDelivered()) {
            return ActionResult::error('admin.delivery_note.already_delivered', ['%reference%' => $note->getReference()]);
        }
        if ($note->getLines()->isEmpty()) {
            return ActionResult::error('admin.delivery_note.no_lines');
        }

        return ActionResult::success('admin.delivery_note.delivered', ['%reference%' => $note->getReference(), '%count%' => (string) $this->notes->deliver($note)]);
    }
}
