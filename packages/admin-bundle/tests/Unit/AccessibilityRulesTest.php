<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use AjroudSoftwares\AdminBundle\Tests\AccessibilityRules;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;

final class AccessibilityRulesTest extends TestCase
{
    public function testFindsWhatItLooksFor(): void
    {
        $problems = implode("\n", AccessibilityRules::problems(new Crawler('<html lang="en"><head><title> </title></head><body><h1>A</h1><h3 id="x">B</h3><p id="x"></p>
            <label for="nothing">C</label><input name="a"><button><svg aria-hidden="true"></svg></button><a href="/" tabindex="2">D</a><img src="e.png"><svg></svg><table><tr><td>F</td></tr></table></body></html>')));
        foreach (['no dir', 'no title', 'no single <main>', '<h3> "B" comes after <h1>', 'id "x" is used 2 times', 'for="nothing"', 'no name for <input', 'no name for <button', 'tabindex="2"', 'e.png', 'an svg', 'no header cell'] as $expected) {
            $this->assertStringContainsString($expected, $problems);
        }
        $this->assertSame([], AccessibilityRules::problems(new Crawler('<html lang="ar" dir="rtl"><head><title>T</title></head><body><main><h1>A</h1><h2>B</h2><label>C <input name="a"></label><button aria-label="D"></button><template><input></template></main></body></html>')));
    }
}
