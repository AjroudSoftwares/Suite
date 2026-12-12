<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\LeadBudget;
use App\Entity\LeadTimeline;
use App\Entity\Contact;
use App\Entity\Meeting;
use App\Service\Crm\LeadConverter;
use Doctrine\ORM\QueryBuilder;

/** Requests sent from the public contact form. Meetings (a kind of request) have their own admin. */
#[AsAdmin(Contact::class, label: 'admin.resource.contact', singular: 'admin.resource.contact_one', icon: 'bi:envelope', group: 'admin.group.sales', order: 30)]
final class ContactAdmin extends Admin
{
    public function __construct(
        private readonly LeadConverter $converter,
        private readonly SalesActions $actions,
    ) {
    }

    public function fields(Fields $fields): void
    {
        $fields->id();
        $fields->text('name')->filterable();
        $fields->email('email')->filterable();
        $fields->text('subject');
        $fields->choice('budget', LeadBudget::class)->filterable();
        $fields->choice('timeline', LeadTimeline::class)->filterable();
        $fields->text('attributionText')->onlyOnDetail();
        $fields->richText('message');
        $fields->dateTime('createdAt')->hideOnForm();
    }

    public function query(QueryBuilder $query, string $alias): void
    {
        $query->andWhere(\sprintf('%s NOT INSTANCE OF %s', $alias, Meeting::class));
    }

    #[AsAction(label: 'admin.action.to_prospect', icon: 'bi:arrow-right-circle', confirm: true, style: 'primary')]
    public function toProspect(Contact $contact): ActionResult
    {
        $prospect = $this->converter->toProspect($contact);

        return $this->actions->openConverted($prospect, (string) $prospect->getId());
    }
}
