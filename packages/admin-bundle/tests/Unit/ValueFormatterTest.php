<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use AjroudSoftwares\AdminBundle\Twig\ValueFormatter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;

final class ValueFormatterTest extends TestCase
{
    public function testEnumLabels(): void
    {
        $translator = new class implements TranslatorInterface {
            use TranslatorTrait;
        };
        $translator->setLocale('fr');
        $requests = new RequestStack();
        $request = new Request();
        $request->setLocale('fr');
        $requests->push($request);
        $formatter = new ValueFormatter($requests, new LabelTranslator($translator));
        $field = new Field('level', FieldType::Choice);

        $this->assertSame('level.high (fr)', $formatter->choice($field, TestTranslatableLevel::High), 'translated in the admin locale');
        $this->assertSame('Very low', $formatter->choice($field, TestPlainLevel::VeryLow), 'humanized case name');
        $this->assertSame('level.high (fr), Very low', $formatter->choice($field, [TestTranslatableLevel::High, TestPlainLevel::VeryLow]));
    }
}

enum TestTranslatableLevel: string implements TranslatableInterface
{
    case High = 'high';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('level.' . $this->value, locale: $locale) . ' (' . $locale . ')';
    }
}

enum TestPlainLevel: string
{
    case VeryLow = 'very_low';
}
