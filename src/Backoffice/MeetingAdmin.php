<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\LeadBudget;
use App\Entity\LeadTimeline;
use App\Entity\Meeting;
use App\Service\Crm\LeadConverter;

/** Meeting requests from the public site: suggested dates, then a confirmed date. */
#[AsAdmin(Meeting::class, label: 'admin.resource.meeting', singular: 'admin.resource.meeting_one', icon: 'bi:calendar-event', group: 'admin.group.sales', order: 31)]
final class MeetingAdmin extends Admin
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
        $fields->relation('prospect');
        $fields->relation('service')->filterable();
        $fields->text('datesText')->onlyOnDetail();
        $fields->dateTime('confirmDate')->filterable();
        $fields->textarea('message');
        $fields->textarea('notes');
        $fields->dateTime('createdAt')->hideOnForm();
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('createdAt', 'DESC');
    }

    #[AsAction(label: 'admin.action.to_prospect', icon: 'bi:arrow-right-circle', confirm: true, style: 'primary')]
    public function toProspect(Meeting $meeting): ActionResult
    {
        $prospect = $this->converter->toProspect($meeting);

        return $this->actions->openConverted($prospect, (string) $prospect->getId());
    }
}
