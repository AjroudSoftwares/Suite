<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Makes the state of an admin's records a field that is shown and filtered, and that only a transition changes.
 *
 * @internal
 */
final readonly class PublishingFields
{
    public const string TEMPLATE = '@AjroudAdmin/publishing/_states.html.twig';

    public function __construct(private Workflows $workflows, private PlaceLabels $labels, private LabelTranslator $texts)
    {
    }

    /** @param ClassMetadata<object> $metadata */
    public function prepare(AdminConfig $config, Fields $fields, ClassMetadata $metadata): void
    {
        $rules = $config->getPublishing();
        if ($rules === null) {
            return;
        }
        if (!$metadata->hasField($rules->field)) {
            throw new \LogicException(\sprintf('$config->publishing(\'%s\'): %s has no such column.', $rules->field, $metadata->getName()));
        }
        $places = array_values($this->workflows->definition($rules)->getPlaces());
        $enum = $metadata->getFieldMapping($rules->field)->enumType;
        if ($enum !== null && ($missing = array_filter($places, static fn (string $place): bool => $enum::tryFrom($place) === null)) !== []) {
            throw new \LogicException(\sprintf('$config->publishing(\'%s\'): the enum %s has no case for "%s".', $rules->field, $enum, implode('", "', $missing)));
        }
        if ($rules->isPerLanguage() && !\in_array($metadata->getTypeOfField($metadata->getSingleIdentifierFieldName()), ['integer', 'bigint', 'smallint', 'string', 'guid'], true)) {
            throw new \LogicException(\sprintf('$config->publishing()->perLanguage(): the id of %s must be a number or a string.', $metadata->getName()));
        }
        $field = $fields->get($rules->field);
        if ($field?->type !== FieldType::Choice) {
            $field = self::keepLabel($field, $fields->choice($rules->field, []));
        }
        $field->choices($this->choices($places, $enum, $field->getChoices()));
        $field->hideOnForm()->editableInList(false)->filterable();
        if ($field->getTemplate() === null) {
            $field->template(self::TEMPLATE);
        }
    }

    /**
     * Labels of the places: the app's own when it has some, else the bundle's, translated.
     *
     * @param list<string>                                               $places
     * @param class-string<\BackedEnum>|null                             $enum
     * @param array<string, string>|class-string<\BackedEnum>|null $declared
     *
     * @return array<string, string>
     */
    private function choices(array $places, ?string $enum, array|string|null $declared): array
    {
        $labelled = $enum !== null && (is_subclass_of($enum, TranslatableInterface::class) || method_exists($enum, 'label'));
        $choices = [];
        foreach ($places as $place) {
            $choices[$place] = match (true) {
                \is_array($declared) && isset($declared[$place]) => $this->texts->text($declared[$place]),
                $labelled => $this->texts->enum($enum::from($place)),
                default => $this->labels->label($place),
            };
        }

        return $choices;
    }

    private static function keepLabel(?Field $before, Field $field): Field
    {
        return $before?->getLabel() !== null ? $field->label($before->getLabel()) : $field;
    }
}
