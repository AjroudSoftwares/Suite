<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\AbstractProspect;
use App\Entity\AbstractQuote;
use App\Entity\Article;
use App\Entity\Button;
use App\Entity\Client;
use App\Entity\Contact;
use App\Entity\CreditNote;
use App\Entity\Deal;
use App\Entity\DocumentLine;
use App\Entity\Expense;
use App\Entity\FeedCategory;
use App\Entity\FeedProvider;
use App\Entity\Invoice;
use App\Entity\Meeting;
use App\Entity\Notification;
use App\Entity\Payment;
use App\Entity\Product;
use App\Entity\Project;
use App\Entity\Prospect;
use App\Entity\Quote;
use App\Entity\Service;
use App\Entity\Signed;
use App\Entity\StickyFlash;
use App\Entity\StockMovement;
use App\Entity\Supplier;
use App\Entity\Task;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\ButtonType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Gedmo\Translatable\TranslatableListener;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * What the API may read and write. Content resources are described by hand (they drive the public site);
 * the business ones are read from the Doctrine mapping, so a new column appears without changing this file.
 * Documented in docs/08-content-api.md (section 3 by hand, section 4 from `app:content-api:doc`).
 *
 * Field types: string (max length), text, html, bool, int, number, date, datetime (ISO 8601), json, url, enum,
 * ref (id of one item), refs (list of ids). "translatable" fields are {"fr": …, "en": …, "ar": …}.
 * "readonly" fields are returned, never written. A "readonly" resource cannot be created or changed.
 *
 * @phpstan-type ApiField array{type: string, translatable?: bool, readonly?: bool, choices?: list<string>, class?: class-string, length?: int}
 * @phpstan-type ApiResource array{class: class-string, label: string, readonly?: bool, required: list<string>, fields: array<string, ApiField>}
 */
final class ContentResources
{
    public const LOCALES = ['fr', 'en', 'ar'];
    public const DEFAULT_LOCALE = 'fr';

    private const ALERT_STYLES = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'];

    /** Never exposed, not even read: credentials and permissions. */
    private const HIDDEN = [User::class => ['password', 'roles'], Client::class => ['password']];

    /** Values set by the application (listeners, setters, uploads): returned, never written. */
    private const DERIVED = [Product::class => ['stock'], Deal::class => ['closedAt'], Task::class => ['doneAt'], Expense::class => ['receipt']];

    /** Allowed values of mapped fields. */
    private const CHOICES = [
        Expense::class => ['category' => Expense::CATEGORIES],
        Product::class => ['type' => Product::TYPES],
        StockMovement::class => ['reason' => StockMovement::REASONS],
        Payment::class => ['method' => Payment::METHODS],
        Deal::class => ['stage' => Deal::STAGES],
        Task::class => ['type' => Task::TYPES],
    ];

    /** Business resources, described from their mapping: name => [class, label, required fields, read-only resource]. */
    private const MAPPED = [
        'contact' => [Contact::class, 'Visitor requests from the contact form (admin: Contacts). Personal data', ['email'], false],
        'meeting' => [Meeting::class, 'Meeting requests from a service page (admin: Meetings). Personal data', ['email'], false],
        'prospect' => [Prospect::class, 'Prospects (admin: Prospects). Personal data', ['username'], false],
        'client' => [Client::class, 'Clients (admin: Clients). Personal data', ['username'], false],
        'quote' => [Quote::class, 'Quotes (admin: Quotes). Ids are ULIDs', [], false],
        'invoice' => [Invoice::class, 'Invoices (admin: Invoices). Ids are ULIDs. Seller details are printed from translations, not stored here', [], false],
        'document_line' => [DocumentLine::class, 'Lines of quotes and invoices: document (the quote or invoice id), description, quantity, unit, unitPrice before tax, position. Once a document has lines, its amount is their sum (set automatically)', ['document', 'description'], false],
        'expense' => [Expense::class, 'Expenses: supplier invoices and receipts (admin: Expenses). supplier is a supplier id (find or create it first), amount before tax, tva as a rate (0.19), date and dueDate as YYYY-MM-DD, paidAt null while unpaid, category one of software, hardware, hosting, services, rent, travel, office, taxes, other. The receipt photo is attached in the admin', ['supplier', 'date', 'amount'], false],
        'credit_note' => [CreditNote::class, 'Credit notes (admin: Credit notes): cancel all or part of an invoice. Ids are ULIDs; invoice = the invoice id; lines through document_line. Their total settles the invoice', [], false],
        'payment' => [Payment::class, 'Payments received for invoices (admin: Payments): invoice (id), date, amount with tax, method. The invoice is marked paid once payments and credit notes cover it', ['invoice', 'date', 'amount'], false],
        'supplier' => [Supplier::class, 'Suppliers (admin: Suppliers): who the company buys from; expenses point to them', ['name'], false],
        'product' => [Product::class, 'Products and services sold, the price list (admin: Products): unitPrice before tax, tva as a rate. stock is computed from stock movements', ['name'], false],
        'stock_movement' => [StockMovement::class, 'Stock movements (admin: Stock movements): product (id), date, quantity positive in / negative out, reason', ['product', 'date', 'quantity'], false],
        'deal' => [Deal::class, 'Deals, the sales pipeline (admin: Deals): prospect, stage, amount before tax, probability in percent, expectedClose', ['title'], false],
        'task' => [Task::class, 'Tasks and follow-ups (admin: Tasks): call, email, meeting, to-do for a prospect or deal, dueAt, done', ['title'], false],
        'time_entry' => [TimeEntry::class, 'Time spent (admin: Time entries): date, hours, description, prospect, billable, hourly rate, invoice once billed', ['date', 'hours', 'description'], false],
        'signature' => [Signed::class, 'Signed invoice links (admin: invoice signature). Ids are ULIDs', [], true],
        'notification' => [Notification::class, 'Admin notifications (bell icon in the admin)', ['title'], false],
        'feed_category' => [FeedCategory::class, 'News categories of "Mon espace"', ['title'], false],
        'feed_provider' => [FeedProvider::class, 'RSS sources of "Mon espace"', ['link'], false],
        'user' => [User::class, 'Admin accounts. Read-only; password and roles are never exposed', [], true],
    ];

    /** @var array<string, ApiResource>|null */
    private ?array $all = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'stof_doctrine_extensions.listener.translatable')]
        private readonly TranslatableListener $translatable,
    ) {
    }

    /** @return array<string, ApiResource> */
    public function all(): array
    {
        return $this->all ??= [...self::content(), ...array_map(
            fn(array $mapped) => $this->describe(...$mapped),
            self::MAPPED,
        )];
    }

    /** The resource name an entity class is exposed as (for refs), or null. */
    public function nameOf(string $class): ?string
    {
        foreach ($this->all() as $name => $resource) {
            if ($resource['class'] === $class) {
                return $name;
            }
        }

        return match ($class) {
            AbstractProspect::class => 'prospect|client',
            AbstractQuote::class => 'quote|invoice|credit_note',
            default => null,
        };
    }

    /**
     * @param class-string $class
     * @param list<string> $required
     * @return ApiResource
     */
    private function describe(string $class, string $label, array $required, bool $readonly): array
    {
        $metadata = $this->entityManager->getClassMetadata($class);
        $translatable = $this->translatable->getConfiguration($this->entityManager, $class)['fields'] ?? [];
        $hidden = self::HIDDEN[$class] ?? [];
        $fields = [];

        foreach ($metadata->getFieldNames() as $field) {
            if (in_array($field, $hidden, true) || $metadata->isIdentifier($field)) {
                continue;
            }
            $mapping = $metadata->getFieldMapping($field);
            $type = match ($mapping->type) {
                'string', 'ascii_string' => 'string',
                'text' => 'text',
                'boolean' => 'bool',
                'integer', 'smallint', 'bigint' => 'int',
                'float', 'decimal', 'smallfloat' => 'number',
                'date', 'date_immutable' => 'date',
                'datetime', 'datetime_immutable', 'datetimetz', 'datetimetz_immutable' => 'datetime',
                'json', 'simple_array' => 'json',
                default => 'string',
            };
            $spec = ['type' => $type];
            if ($type === 'string' && $mapping->length) {
                $spec['length'] = $mapping->length;
            }
            if (in_array($field, $translatable, true)) {
                $spec['translatable'] = true;
            }
            // Generated values: timestamps, ULID codes
            if (in_array($field, ['createdAt', 'updatedAt'], true) || in_array($mapping->type, ['ulid', 'uuid'], true) || in_array($field, self::DERIVED[$class] ?? [], true)) {
                $spec['readonly'] = true;
            }
            if (isset(self::CHOICES[$class][$field])) {
                $spec['choices'] = self::CHOICES[$class][$field];
            }
            $fields[$field] = $spec;
        }

        foreach ($metadata->getAssociationNames() as $field) {
            if (in_array($field, $hidden, true)) {
                continue;
            }
            $target = $metadata->getAssociationTargetClass($field);
            $single = $metadata->isSingleValuedAssociation($field);
            $spec = ['type' => $single ? 'ref' : 'refs', 'class' => $target];
            // Writable: many-to-one, and the owning side of many-to-many. Inverse sides are for reading.
            $owning = $single || ($metadata->getAssociationMapping($field)->isManyToMany() && $metadata->isAssociationInverseSide($field) === false);
            if (!$owning || in_array($field, ['createdBy', 'modifiedBy'], true)) {
                $spec['readonly'] = true;
            }
            $fields[$field] = $spec;
        }

        if ($readonly) {
            $fields = array_map(static fn(array $spec) => ['readonly' => true] + $spec, $fields);
        }

        return array_filter(['class' => $class, 'label' => $label, 'readonly' => $readonly ?: null, 'required' => $required, 'fields' => $fields], static fn($v) => $v !== null);
    }

    /** @return array<string, ApiResource> */
    private static function content(): array
    {
        return [
            'service' => [
                'class' => Service::class,
                'label' => 'Services (home page cards, /{locale}/services and one page each)',
                'required' => ['title'],
                'fields' => [
                    'title' => ['type' => 'string', 'translatable' => true],
                    'description' => ['type' => 'html', 'translatable' => true],
                    'disabled' => ['type' => 'bool'],
                    'images' => ['type' => 'text', 'readonly' => true],
                ],
            ],
            'article' => [
                'class' => Article::class,
                'label' => 'Insights articles (/{locale}/insights)',
                'required' => ['title'],
                'fields' => [
                    'title' => ['type' => 'string', 'translatable' => true],
                    'summary' => ['type' => 'string', 'translatable' => true],
                    'content' => ['type' => 'html', 'translatable' => true],
                    'publishedAt' => ['type' => 'datetime'],
                ],
            ],
            'project' => [
                'class' => Project::class,
                'label' => 'Projects (home page "Our projects")',
                'required' => ['title'],
                'fields' => [
                    'title' => ['type' => 'string', 'translatable' => true],
                    'description' => ['type' => 'string', 'translatable' => true],
                    'link' => ['type' => 'url'],
                    'disabled' => ['type' => 'bool'],
                    'image' => ['type' => 'string', 'readonly' => true],
                ],
            ],
            'sticky_flash' => [
                'class' => StickyFlash::class,
                'label' => 'Announcements (pop-up cards, e.g. the cookie notice)',
                'required' => ['header'],
                'fields' => [
                    'label' => ['type' => 'enum', 'choices' => self::ALERT_STYLES],
                    'header' => ['type' => 'string', 'translatable' => true],
                    'content' => ['type' => 'html', 'translatable' => true],
                    'disabled' => ['type' => 'bool'],
                ],
            ],
            'button' => [
                'class' => Button::class,
                'label' => 'Buttons inside an announcement',
                'required' => ['stickyFlash', 'url', 'label'],
                'fields' => [
                    'stickyFlash' => ['type' => 'ref', 'class' => StickyFlash::class],
                    'label' => ['type' => 'string', 'translatable' => true],
                    'url' => ['type' => 'url'],
                    'type' => ['type' => 'enum', 'choices' => array_column(ButtonType::cases(), 'value')],
                ],
            ],
        ];
    }
}
