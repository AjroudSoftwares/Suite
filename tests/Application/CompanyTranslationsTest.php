<?php

namespace App\Tests\Application;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;

/** translations/ is the product's (generic, %company%); company/translations/ is this company's and wins. */
class CompanyTranslationsTest extends KernelTestCase
{
    public function testCompanyTextsOverrideTheProductTexts(): void
    {
        $translator = static::getContainer()->get(TranslatorInterface::class);
        $overlay = \dirname(__DIR__, 2) . '/company/translations/messages.en.yml';
        if (!is_file($overlay)) {
            $this->markTestSkipped('This install has no company/translations overlay.');
        }
        $product = Yaml::parseFile(\dirname(__DIR__, 2) . '/translations/messages.en.yml');
        $company = Yaml::parseFile($overlay);

        $this->assertSame('%company%', $product['layout']['company_name']);
        $this->assertSame($company['layout']['company_name'], $translator->trans('layout.company_name', [], 'messages', 'en'));
        $this->assertSame($product['index']['welcome'], $translator->trans('index.welcome', [], 'messages', 'en'), 'keys the company does not override');
    }

    public function testCompanyNameIsAGlobalParameter(): void
    {
        $name = static::getContainer()->getParameter('app.company')['name'];
        $this->assertSame("About $name", static::getContainer()->get(TranslatorInterface::class)->trans('About %company%'));
    }

    public function testProductTextsNameNoCompany(): void
    {
        foreach (['fr', 'en', 'ar'] as $locale) {
            $this->assertDoesNotMatchRegularExpression('/ajroud|عجرود/i', (string) file_get_contents(\dirname(__DIR__, 2) . "/translations/messages.$locale.yml"), $locale);
        }
    }
}
