<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Service;
use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Translatable\Entity\Repository\TranslationRepository;
use Gedmo\Translatable\Entity\Translation;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Services as CSV: id, then title and description in each locale. No header row.
 * A row with an id updates that service, a row without one creates a service.
 */
final readonly class ServiceCsv
{
    private const DEFAULT_LOCALE = 'fr';
    private const FIELDS = ['title', 'description'];

    /** @param list<string> $locales */
    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Autowire('%app.site_locales%')]
        private array $locales,
    ) {
    }

    /** @param resource $output */
    public function export($output): void
    {
        $translations = $this->translations();
        // The base columns hold the default locale, whatever the language of the admin.
        $rows = $this->entityManager->getConnection()->fetchAllAssociative('SELECT id, title, description FROM service ORDER BY id');
        foreach ($rows as $base) {
            $service = $this->entityManager->getReference(Service::class, $base['id']) ?? throw new \LogicException('No service ' . $base['id']);
            $translated = $translations->findTranslations($service);
            $row = [$base['id']];
            foreach ($this->locales as $locale) {
                foreach (self::FIELDS as $field) {
                    $row[] = $translated[$locale][$field] ?? ($locale === self::DEFAULT_LOCALE ? (string) $base[$field] : '');
                }
            }
            fputcsv($output, $row, escape: '');
        }
    }

    /** @return array{created: int, updated: int, skipped: int} */
    public function import(string $path): array
    {
        $handle = fopen($path, 'rb') ?: throw new RuntimeException('Unable to read the CSV file.');
        $translations = $this->translations();
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $row = array_map(self::clean(...), $row);
            if (implode('', $row) === '') {
                continue;
            }
            $service = $this->findOrCreate($row[0]);
            if ($service === null) {
                ++$result['skipped'];
                continue;
            }
            ++$result[$service->getId() === null ? 'created' : 'updated'];
            $this->entityManager->persist($service);
            $column = 1;
            foreach ($this->locales as $locale) {
                foreach (self::FIELDS as $field) {
                    $value = ($row[$column++] ?? '') ?: null;
                    if ($locale === self::DEFAULT_LOCALE) {
                        $field === 'title' ? $service->setTitle($value) : $service->setDescription($value);
                    }
                    $translations->translate($service, $field, $locale, $value);
                }
            }
        }
        fclose($handle);
        $this->entityManager->flush();

        return $result;
    }

    private function findOrCreate(string $id): ?Service
    {
        if ($id === '' || strtolower($id) === 'null') {
            return new Service();
        }
        // Spreadsheets may turn 5 into 5.0
        $id = preg_replace('/\.0+$/', '', $id);

        return ctype_digit($id) ? $this->entityManager->find(Service::class, (int) $id) : null;
    }

    private function translations(): TranslationRepository
    {
        return $this->entityManager->getRepository(Translation::class);
    }

    private static function clean(?string $value): string
    {
        return trim(str_replace("\0", '', (string) preg_replace('/^(\xEF\xBB\xBF|\xFF\xFE|\xFE\xFF)/', '', $value ?? '')));
    }
}
