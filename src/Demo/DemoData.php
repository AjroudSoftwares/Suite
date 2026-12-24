<?php

declare(strict_types=1);

namespace App\Demo;

use App\Entity\AbstractProspect;
use App\Entity\Admin;
use App\Entity\Attachment;
use App\Entity\BillingSettings;
use App\Entity\Client;
use App\Entity\Contact;
use App\Entity\ContactPerson;
use App\Entity\CreditNote;
use App\Entity\CustomField;
use App\Entity\Deal;
use App\Entity\DeliveryNote;
use App\Entity\DeliveryNoteLine;
use App\Entity\DocumentLine;
use App\Entity\Expense;
use App\Entity\Invoice;
use App\Entity\Note;
use App\Entity\Payment;
use App\Entity\Product;
use App\Entity\Prospect;
use App\Entity\PurchaseOrder;
use App\Entity\PurchaseOrderLine;
use App\Entity\Quote;
use App\Entity\Signed;
use App\Entity\StockMovement;
use App\Entity\Supplier;
use App\Entity\Task;
use App\Entity\TimeEntry;
use App\Event\DemoDataEvent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The demo company's data: clients, a price list with stock, quotes and invoices with lines, payments, a credit note,
 * suppliers and expenses, a pipeline, tasks and time, contact requests. Dates are relative to today, so overdue
 * invoices stay overdue after each nightly reset, and a few anomalies are planted for find_anomalies (a duplicate
 * invoice, an expense entered twice, an odd VAT rate, low stock, a stale deal, an overdue task). Modules add their own
 * part through DemoDataEvent (mcp: changes awaiting review).
 */
final readonly class DemoData
{
    /** Business tables emptied by reset(), children first. */
    private const array PURGE = [CustomField::class, Note::class, Attachment::class, Payment::class, StockMovement::class, TimeEntry::class, Task::class, Deal::class, DeliveryNoteLine::class, DeliveryNote::class, DocumentLine::class, Signed::class, CreditNote::class, Invoice::class, Quote::class, PurchaseOrderLine::class, PurchaseOrder::class, Expense::class, Supplier::class, Product::class, Contact::class, ContactPerson::class, AbstractProspect::class];

    public const string LOGIN = 'demo';

    public function __construct(
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hasher,
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    /** Deletes every business record (quotes, invoices, CRM, purchases, stock); website content and users stay. */
    public function reset(): void
    {
        $connection = $this->em->getConnection();
        $connection->executeStatement('DELETE FROM quote_service');
        $connection->executeStatement('DELETE FROM prospect_service');
        foreach (self::PURGE as $class) {
            $this->em->createQuery('DELETE FROM ' . $class . ' e')->execute();
        }
        $this->em->clear();
    }

    /** @return array<string, int> records created per kind */
    public function load(): array
    {
        $this->demoAdmin();
        $day = static fn (int $days): \DateTimeImmutable => new \DateTimeImmutable(($days >= 0 ? '+' : '') . $days . ' days midnight');
        $mutable = static fn (int $days): \DateTime => new \DateTime(($days >= 0 ? '+' : '') . $days . ' days midnight');

        // Clients and prospects
        $clients = [];
        foreach ([['Clinique Les Jasmins', 'direction@jasmins.example', 'Sfax', '1023456/B/M/000'], ['Atlas Logistique', 'contact@atlas-logistique.example', 'Tunis, Lac 2', '1187654/K/M/000'], ['Hôtel Carthage Bay', 'gm@carthagebay.example', 'Gammarth', '0956321/T/M/000'], ['Medina Crafts', 'hello@medinacrafts.example', 'Nabeul', '1340987/P/M/000']] as [$name, $email, $city, $taxId]) {
            $this->em->persist($clients[] = (new Client())->setUsername($name)->setEmail($email)->setAddress($city)->setTaxId($taxId));
        }
        // People to talk to at two clients.
        $clients[0]->addPerson((new ContactPerson())->setName('Dr Leila Mansour')->setRole('Directrice')->setEmail('l.mansour@jasmins.example')->setMain(true));
        $clients[0]->addPerson((new ContactPerson())->setName('Karim Trabelsi')->setRole('Responsable informatique')->setPhone('+216 74 000 000'));
        $clients[2]->addPerson((new ContactPerson())->setName('Nadia Gharbi')->setRole('Comptable')->setEmail('compta@carthagebay.example')->setMain(true));
        // Custom fields (Paramètres → Custom fields): a sector shown in the client list, a warranty on products.
        // A reload without reset keeps the definitions already there.
        $field = fn (string $resource, string $name): CustomField => $this->em->getRepository(CustomField::class)->findOneBy(['resource' => $resource, 'name' => $name]) ?? (new CustomField())->setResource($resource)->setName($name);
        $this->em->persist($field('prospect', 'secteur')->setLabel('Secteur')->setType('choice')->setChoices("Santé\nLogistique\nHôtellerie\nArtisanat\nÉducation\nServices")->setInList(true));
        $this->em->persist($field('product', 'garantie_mois')->setLabel('Garantie (mois)')->setType('number'));
        foreach (['Santé', 'Logistique', 'Hôtellerie', 'Artisanat'] as $i => $sector) {
            $clients[$i]->setCustomFields(['secteur' => $sector]);
        }
        // Tunisian invoices carry a stamp duty: each new one gets it from Paramètres → Billing.
        $this->em->persist(($this->em->getRepository(BillingSettings::class)->findOneBy([]) ?? new BillingSettings())->setStamp(1, 'TND'));
        $this->em->flush();
        $this->em->persist((new Note())->setRecordType('client')->setRecordId((string) $clients[0]->getId())->setText("Appel avec Dr Mansour : elle veut étendre le portail patients à la clinique de Gabès au printemps.\nRelancer en mars avec un devis."));
        $prospects = [];
        foreach ([['École Horizon', 'info@horizon.example'], ['Startup Olive AI', 'founders@oliveai.example'], ['Pharmacie Centrale Sousse', 'pharma@centrale.example'], ['Cabinet Ben Salah Avocats', 'office@bensalah.example']] as [$name, $email]) {
            $this->em->persist($prospects[] = (new Prospect())->setUsername($name)->setEmail($email));
        }
        $prospects[1]->setLanguage('en'); // a client abroad, quoted in dollars

        // Price list and stock
        $products = [];
        foreach ([
            ['Développement web (jour)', 'service', 'jour', 450, null, false],
            ['Maintenance mensuelle', 'service', 'mois', 300, null, false],
            ['Hébergement cloud (an)', 'service', 'an', 900, 420, false],
            ['Formation utilisateurs (jour)', 'service', 'jour', 600, null, false],
            ['Routeur Wi-Fi pro', 'product', 'pièce', 320, 210, true],
            ['Licence antivirus (an)', 'product', 'licence', 85, 52, true],
        ] as [$name, $type, $unit, $price, $cost, $tracked]) {
            $this->em->persist($products[] = (new Product())->setCustomFields($type === 'product' ? ['garantie_mois' => 12] : null)->setName($name)->setType($type)->setUnit($unit)->setUnitPrice($price)->setPurchasePrice($cost)->setTva(0.19)->setStockTracked($tracked)->setStockAlert($tracked ? 5 : null));
        }
        foreach ([[4, 12, 'purchase', -60], [4, -7, 'sale', -20], [5, 40, 'purchase', -45], [5, -12, 'sale', -10]] as [$p, $quantity, $reason, $when]) {
            $this->em->persist((new StockMovement())->setProduct($products[$p])->setQuantity($quantity)->setReason($reason)->setDate($day($when)));
        }

        // Quotes and invoices with lines
        $line = static fn (Product $product, float $quantity): DocumentLine => (new DocumentLine())->setProduct($product)->setDescription((string) $product->getName())->setUnit($product->getUnit())->setQuantity($quantity)->setUnitPrice($product->getUnitPrice());
        $quotes = [];
        foreach ([[$prospects[0], [[0, 12], [3, 2]], null], [$prospects[1], [[0, 25], [2, 1]], null], [$clients[2], [[1, 12], [2, 1]], $day(-5)], [$prospects[2], [[4, 6], [5, 30]], null]] as [$who, $items, $accepted]) {
            $quote = (new Quote())->setProspect($who)->setTva(0.19)->setDevise($who === $prospects[1] ? 'USD' : 'TND')->setSentAt($day(-12))->setAcceptedAt($accepted);
            foreach ($items as [$p, $q]) {
                $quote->addLine($line($products[$p], $q));
            }
            $this->em->persist($quotes[] = $quote);
        }
        $invoices = [];
        $created_at = [];
        foreach ([
            [$clients[0], [[0, 8]], -75, -45],
            [$clients[1], [[1, 3], [2, 1]], -60, -30],   // overdue
            [$clients[2], [[3, 2]], -40, -10],           // overdue, partly paid
            [$clients[3], [[0, 4], [4, 2]], -20, 10],
            [$clients[1], [[1, 3], [2, 1]], -50, -20],   // same client and amount 10 days after #2: a duplicate?
            [$clients[0], [[1, 1]], -5, 25],
        ] as [$who, $items, $created, $due]) {
            $invoice = (new Invoice())->setProspect($who)->setTva(0.19)->setDevise('TND')->setSentAt($day($created + 1))->setDueDate($mutable($due));
            $invoice->setStartDate($mutable($created));
            foreach ($items as [$p, $q]) {
                $invoice->addLine($line($products[$p], $q));
            }
            $this->em->persist($invoices[] = $invoice);
            $created_at[] = $created;
        }
        $this->em->flush();
        // Timestampable dates them today: back-date them so the month review and the duplicate check have a history.
        foreach ($invoices as $i => $invoice) {
            $this->em->createQuery('UPDATE ' . Invoice::class . ' i SET i.createdAt = :date WHERE i.id = :id')
                ->setParameter('date', $mutable($created_at[$i]))->setParameter('id', $invoice->getId(), 'ulid')->execute();
        }
        $this->em->persist((new Payment())->setInvoice($invoices[0])->setAmount($invoices[0]->getTotal())->setDate($day(-44))->setMethod('transfer')->setReference('VIR JASMINS 0412'));
        $this->em->persist((new Payment())->setInvoice($invoices[2])->setAmount(500)->setDate($day(-8))->setMethod('cheque')->setReference('CHQ 778120'));
        $this->em->persist((new CreditNote())->setInvoice($invoices[3])->setReason('Remise commerciale sur le matériel')->addLine((new DocumentLine())->setDescription('Remise 10 % routeurs')->setUnitPrice(64)));

        // Suppliers and expenses
        $suppliers = [];
        foreach ([['Topnet', '1234567A'], ['Ooredoo Business', '7654321B'], ['Azure (Microsoft)', null], ['Librairie Al Kitab', null], ['Tunisair', null]] as [$name, $tax]) {
            $this->em->persist($suppliers[] = (new Supplier())->setName($name)->setTaxId($tax));
        }
        foreach ([
            [0, 'FT-2026-1101', 'hosting', -40, 120, 0.19, true, null],
            [0, 'FT-2026-1201', 'hosting', -10, 120, 0.19, false, null],
            [1, 'OB-55821', 'services', -25, 89, 0.19, true, null],
            [2, 'E0412-2026', 'hosting', -15, 410, 0.0, true, null],
            [3, 'T-9921', 'office', -6, 64.5, 0.07, true, null],
            [3, 'T-9921', 'office', -6, 64.5, 0.07, true, null],     // entered twice
            [4, 'TU-778-001', 'travel', -30, 680, 0.15, true, null], // odd VAT rate
        ] as [$s, $reference, $category, $when, $amount, $tva, $paid, $receipt]) {
            $this->em->persist((new Expense())->setSupplier($suppliers[$s])->setReference($reference)->setCategory($category)->setDate($day($when))->setDueDate($day($when + 30))->setAmount($amount)->setTva($tva)->setCurrency('TND')->setPaidAt($paid ? $day($when + 2) : null)->setReceipt($receipt));
        }

        // Purchase orders: one expected, one late
        $this->em->persist($suppliers[] = (new Supplier())->setName('Mega Distribution IT')->setEmail('commandes@megadist.example')->setTaxId('0987654C'));
        foreach ([[4, 10, -4, 6], [5, 25, -20, -2]] as [$p, $quantity, $when, $expected]) {
            $this->em->persist((new PurchaseOrder())->setSupplier($suppliers[5])->setStatus('ordered')->setDate($day($when))->setExpectedDate($day($expected))->setTva(0.19)->addLine((new PurchaseOrderLine())->setProduct($products[$p])->setQuantity($quantity)));
        }

        // Delivery notes: the routers of an invoice, delivered (stock out); the accepted quote, still to deliver
        $noteLine = static fn (Product $product, float $quantity): DeliveryNoteLine => (new DeliveryNoteLine())->setProduct($product)->setDescription((string) $product->getName())->setUnit($product->getUnit())->setQuantity($quantity);
        $this->em->persist($delivered = (new DeliveryNote())->setProspect($clients[3])->setDocument($invoices[3])->setDate($day(-19))->setDeliveredAt($day(-19))->setNotes('2 colis')->addLine($noteLine($products[4], 2)));
        $this->em->persist((new DeliveryNote())->setProspect($clients[2])->setDocument($quotes[2])->setAddress("Hôtel Carthage Bay, réception des livraisons\nZone touristique, Gammarth")->addLine($noteLine($products[1], 12))->addLine($noteLine($products[2], 1)));
        $this->em->flush();
        $this->em->persist((new StockMovement())->setProduct($products[4])->setQuantity(-2)->setReason('sale')->setReference($delivered->getReference())->setDate($day(-19)));

        // Pipeline, tasks, time
        $deals = [];
        foreach ([
            ['Site e-commerce Medina Crafts', $clients[3], 'negotiation', 14000, 20],
            ['ERP pour École Horizon', $prospects[0], 'proposal', 9500, 30],
            ['Application mobile Olive AI', $prospects[1], 'qualified', 22000, -3], // past its closing date
            ['Portail patients Jasmins', $clients[0], 'won', 7800, -20],
            ['Audit sécurité Pharmacie Centrale', $prospects[2], 'lead', 3200, 45],
        ] as [$title, $who, $stage, $amount, $close]) {
            $this->em->persist($deals[] = (new Deal())->setTitle($title)->setProspect($who)->setStage($stage)->setAmount($amount)->setCurrency($who === $prospects[1] ? 'USD' : 'TND')->setExpectedClose($day($close)));
        }
        $deals[1]->setQuote($quotes[0]);
        foreach ([
            ['Rappeler la directrice de l\'école Horizon', 'call', -2, $prospects[0], $deals[1]], // overdue
            ['Envoyer la maquette e-commerce', 'email', 2, $clients[3], $deals[0]],
            ['Démo application mobile', 'meeting', 5, $prospects[1], $deals[2]],
            ['Relancer la facture Atlas', 'follow_up', 0, $clients[1], null],
        ] as [$title, $type, $due, $who, $deal]) {
            $this->em->persist((new Task())->setTitle($title)->setType($type)->setDueAt($day($due)->setTime(10, 0))->setProspect($who)->setDeal($deal));
        }
        foreach ([[-41, 5, 'Maintenance évolutive du portail', $clients[0]], [-9, 6, 'Intégration paiement en ligne', $clients[3]], [-8, 7.5, 'Catalogue produits et filtres', $clients[3]], [-3, 3, 'Ateliers de cadrage ERP', $prospects[0]], [-1, 2, 'Correctifs portail patients', $clients[0]]] as [$when, $hours, $what, $who]) {
            $this->em->persist((new TimeEntry())->setDate($day($when))->setHours($hours)->setDescription($what)->setProspect($who)->setRate(56.25));
        }

        // Contact requests from the site
        foreach ([['Sonia M.', 'sonia@example.com', 'Devis site vitrine', 'Bonjour, nous voulons un site en trois langues pour notre agence de voyage.'], ['Karim B.', 'karim@example.com', 'Maintenance', 'Notre site WordPress est lent, pouvez-vous nous aider ?'], ['Win big', 'promo@spam.example', 'SEO cheap!!!', 'Buy 10000 backlinks now.']] as [$name, $email, $subject, $message]) {
            $this->em->persist((new Contact())->setName($name)->setEmail($email)->setSubject($subject)->setMessage($message));
        }
        $this->em->flush();

        $records = ['clients' => \count($clients) + \count($prospects), 'products' => \count($products), 'quotes' => \count($quotes), 'invoices' => \count($invoices), 'suppliers' => \count($suppliers), 'expenses' => 7, 'purchase orders' => 2, 'delivery notes' => 2, 'custom fields' => 2, 'deals' => \count($deals), 'tasks' => 4, 'time entries' => 5];
        $this->dispatcher->dispatch(new DemoDataEvent(['quote' => $quotes, 'invoice' => $invoices, 'expense' => $this->em->getRepository(Expense::class)->findBy([], ['id' => 'DESC'], 2), 'deal' => $deals]));

        return $records;
    }

    /** The public demo login (demo / demo), an admin; set back every time, in case a visitor changed it. */
    private function demoAdmin(): void
    {
        $admin = $this->em->getRepository(Admin::class)->findOneBy(['username' => self::LOGIN]) ?? (new Admin())->setUsername(self::LOGIN);
        $admin->setEmail('demo@example.com')->setRoles(['ROLE_ADMIN'])->setIsActive(true)->setIsConfirmed(true);
        $admin->setPassword($this->hasher->hashPassword($admin, self::LOGIN));
        $this->em->persist($admin);
    }
}
