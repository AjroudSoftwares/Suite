<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\AbstractProspect;
use App\Entity\AbstractQuote;
use App\Entity\Attachment;
use App\Entity\Client;
use App\Entity\Contact;
use App\Entity\ContactPerson;
use App\Entity\CreditNote;
use App\Entity\CustomField;
use App\Entity\Deal;
use App\Entity\DocumentLine;
use App\Entity\Expense;
use App\Entity\Invoice;
use App\Entity\Meeting;
use App\Entity\Note;
use App\Entity\Notification;
use App\Entity\Payment;
use App\Entity\Product;
use App\Entity\Prospect;
use App\Entity\DeliveryNote;
use App\Entity\DeliveryNoteLine;
use App\Entity\PurchaseOrder;
use App\Entity\PurchaseOrderLine;
use App\Entity\Quote;
use App\Entity\Service;
use App\Entity\Signed;
use App\Entity\StockMovement;
use App\Entity\Supplier;
use App\Entity\Task;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Service\Crm\DealStages;
use App\Service\CustomFields;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Gedmo\Translatable\TranslatableListener;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * What the API may read and write. Content resources are described by hand (they drive the public site);
 * the business ones are read from the Doctrine mapping, so a new column appears without changing this file.
 * Modules add theirs through ApiResourceProvider (the full site's content: SiteResources).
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
    /** Of the content's own columns; its translations are in the site's languages (%app.site_locales%). */
    public const DEFAULT_LOCALE = 'fr';


    /** Never exposed, not even read: credentials, permissions, places in the storage. */
    private const HIDDEN = [User::class => ['password', 'roles'], Client::class => ['password'], Attachment::class => ['path']];

    /** Values set by the application (listeners, setters, uploads): returned, never written. */
    private const DERIVED = [Product::class => ['stock'], Deal::class => ['closedAt', 'stageChangedAt'], Task::class => ['doneAt'], Expense::class => ['receipt'], PurchaseOrder::class => ['receivedAt', 'sentAt'], PurchaseOrderLine::class => ['received'], DeliveryNote::class => ['deliveredAt']];

    /** Allowed values of mapped fields. */
    private const CHOICES = [
        Expense::class => ['category' => Expense::CATEGORIES],
        Product::class => ['type' => Product::TYPES],
        StockMovement::class => ['reason' => StockMovement::REASONS],
        PurchaseOrder::class => ['status' => PurchaseOrder::STATUSES],
        Payment::class => ['method' => Payment::METHODS],
        Deal::class => ['stage' => Deal::STAGES, 'lostReason' => Deal::LOST_REASONS],
        Task::class => ['type' => Task::TYPES],
    ];

    /** Business resources, described from their mapping: name => [class, label, required fields, read-only resource]. */
    private const MAPPED = [
        'contact' => [Contact::class, 'Visitor requests from the contact form (admin: Contacts). Personal data', ['email'], false],
        'meeting' => [Meeting::class, 'Meeting requests from a service page (admin: Meetings). Personal data', ['email'], false],
        'prospect' => [Prospect::class, 'Prospects (admin: Prospects): source is where they come from, owner the user who follows them. Personal data', ['username'], false],
        'client' => [Client::class, 'Clients (admin: Clients): source is where they come from, owner the user who follows them. Personal data', ['username'], false],
        'contact_person' => [ContactPerson::class, 'People to talk to at a client or prospect (shown on its page): prospect (the client or prospect id), name, role, email, phone, main (who documents go to when the client has no email of its own). Personal data', ['prospect', 'name'], false],
        'quote' => [Quote::class, 'Quotes (admin: Quotes). Ids are ULIDs', [], false],
        'invoice' => [Invoice::class, 'Invoices (admin: Invoices). Ids are ULIDs. Leave stampDuty out: it is filled from the billing settings (0 = none). Seller details are printed from translations, not stored here', [], false],
        'document_line' => [DocumentLine::class, 'Lines of quotes and invoices: document (the quote or invoice id), description, quantity, unit, unitPrice before tax, position. Once a document has lines, its amount is their sum (set automatically)', ['document', 'description'], false],
        'expense' => [Expense::class, 'Expenses: supplier invoices and receipts (admin: Expenses). supplier is a supplier id (find or create it first), amount before tax, tva as a rate (0.19), stampDuty the fixed stamp duty (timbre fiscal) if any, date and dueDate as YYYY-MM-DD, paidAt null while unpaid, category one of software, hardware, hosting, services, rent, travel, office, taxes, other. The receipt photo is attached in the admin', ['supplier', 'date', 'amount'], false],
        'credit_note' => [CreditNote::class, 'Credit notes (admin: Credit notes): cancel all or part of an invoice. Ids are ULIDs; invoice = the invoice id; lines through document_line. Their total settles the invoice', [], false],
        'payment' => [Payment::class, 'Payments received for invoices (admin: Payments): invoice (id), date, amount with tax, method. The invoice is marked paid once payments and credit notes cover it', ['invoice', 'date', 'amount'], false],
        'supplier' => [Supplier::class, 'Suppliers (admin: Suppliers): who the company buys from; expenses point to them', ['name'], false],
        'product' => [Product::class, 'Products and services sold, the price list (admin: Products): unitPrice before tax, tva as a rate. stock is computed from stock movements', ['name'], false],
        'stock_movement' => [StockMovement::class, 'Stock movements (admin: Stock movements): product (id), date, quantity positive in / negative out, reason', ['product', 'date', 'quantity'], false],
        'purchase_order' => [PurchaseOrder::class, 'Purchase orders (admin: Purchase orders): supplier (id), date and expectedDate as YYYY-MM-DD, tva as a rate, notes printed on the order; lines through purchase_order_line. Leave status to draft, ordered or cancelled: sending, receiving (which adds the products to the stock) and recording the supplier invoice are buttons in the admin', ['supplier'], false],
        'purchase_order_line' => [PurchaseOrderLine::class, 'Lines of purchase orders: purchaseOrder (id), product (id) or description, quantity, unit, unitPrice before tax. With a product, an empty description, unit and price are filled from it', ['purchaseOrder', 'quantity'], false],
        'delivery_note' => [DeliveryNote::class, 'Delivery notes (admin: Delivery notes): prospect (the client or prospect id), document (the quote or invoice id it comes from, optional), date as YYYY-MM-DD, address and notes printed on the note; lines through delivery_note_line. Delivering, which takes the products out of the stock, is a button in the admin', ['prospect'], false],
        'delivery_note_line' => [DeliveryNoteLine::class, 'Lines of delivery notes: deliveryNote (id), product (id) or description, quantity, unit, position. No prices', ['deliveryNote', 'quantity'], false],
        'deal' => [Deal::class, 'Deals, the sales pipeline (admin: Deals): prospect, stage, amount before tax, probability in percent, expectedClose, lostReason when lost', ['title'], false],
        'task' => [Task::class, 'Tasks and follow-ups (admin: Tasks): call, email, meeting, to-do for a prospect or deal, dueAt, done', ['title'], false],
        'time_entry' => [TimeEntry::class, 'Time spent (admin: Time entries): date, hours, description, prospect, billable, hourly rate, invoice once billed', ['date', 'hours', 'description'], false],
        'attachment' => [Attachment::class, 'Files kept with a record (contracts, delivery notes, PDFs): recordType is a resource name of this API and recordId its id. Read-only: files are added and opened from the record\'s page in the admin', [], true],
        'note' => [Note::class, 'Dated notes on a record (call summaries, what the client asked, reminders for the team), shown on its page in the admin: recordType is a resource name of this API (client, prospect, deal, invoice…), recordId its id, text plain text', ['recordType', 'recordId', 'text'], false],
        'signature' => [Signed::class, 'Signed invoice links (admin: invoice signature). Ids are ULIDs', [], true],
        'notification' => [Notification::class, 'Admin notifications (bell icon in the admin)', ['title'], false],
        'user' => [User::class, 'Admin accounts. Read-only; password and roles are never exposed', [], true],
        'custom_field' => [CustomField::class, 'Custom fields defined in the admin (Paramètres → Custom fields): resource (prospect for clients and prospects, product, deal, supplier), name (the key in the records\' customFields), label, type (text, number, date, boolean, choice), choices one per line. Read-only', [], true],
    ];

    /** @var array<string, ApiResource>|null */
    private ?array $all = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'stof_doctrine_extensions.listener.translatable')]
        private readonly TranslatableListener $translatable,
        /** @var iterable<ApiResourceProvider> */
        #[AutowireIterator(ApiResourceProvider::TAG)]
        private readonly iterable $providers = [],
        private readonly ?CustomFields $customFields = null,
        private readonly ?DealStages $stages = null,
    ) {
    }

    /** @return array<string, ApiResource> */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }
        $all = self::content();
        foreach ($this->providers as $provider) {
            foreach ($provider->resources() as $name => $resource) {
                $all[$name] = isset($resource['fields']) ? $resource : $this->describe($resource['class'], $resource['label'], $resource['required'], $resource['readonly'] ?? false);
            }
        }

        return $this->all = [...$all, ...array_map(fn(array $mapped) => $this->describe(...$mapped), self::MAPPED)];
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
            if ($class === Deal::class && $field === 'stage' && $this->stages !== null) {
                $spec['choices'] = $this->stages->codes(); // Paramètres → Deal stages
            } elseif (isset(self::CHOICES[$class][$field])) {
                $spec['choices'] = self::CHOICES[$class][$field];
            }
            if ($field === 'customFields' && ($resource = CustomFields::resourceOf($class)) !== null) {
                // Defined in Paramètres → Custom fields: send the whole object, a key left out or null is cleared.
                $spec['keys'] = $this->customFields?->describe($resource) ?? [];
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
        ];
    }
}
