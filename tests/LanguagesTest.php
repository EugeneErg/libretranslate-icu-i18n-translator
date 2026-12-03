<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\LibreTranslateIcuI18nTranslator\Client\Language;
use EugeneErg\LibreTranslateIcuI18nTranslator\Languages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class LanguagesTest extends TestCase
{
    private static function languages(): Languages
    {
        return new Languages([
            new Language('en', 'English', ['de', 'pt', 'pt-BR', 'zh-Hans', 'zh-Hant', 'sr-Latn', 'ru']),
            new Language('de', 'German', ['en']),
        ]);
    }

    #[Test]
    #[DataProvider('provideATargetIsTheClosestCodeCases')]
    public function aTargetIsTheClosestCode(string $locale, string|null $code): void
    {
        $this->assertSame($code, self::languages()->target($locale));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function provideATargetIsTheClosestCodeCases(): iterable
    {
        yield 'plain' => ['de_AT', 'de'];

        yield 'by region' => ['pt_BR', 'pt-BR'];

        yield 'by region, lacking' => ['pt_PT', 'pt'];

        yield 'traditional by script' => ['zh_Hant', 'zh-Hant'];

        yield 'traditional by region' => ['zh_TW', 'zh-Hant'];

        yield 'simplified' => ['zh', 'zh-Hans'];

        yield 'by script' => ['sr_Latn', 'sr-Latn'];

        yield 'unknown' => ['tlh', null];
    }

    #[Test]
    public function aSourceTranslatesIntoItsOwnTargets(): void
    {
        $languages = self::languages();
        $english = $languages->source('en_US');
        $german = $languages->source('de');

        $this->assertNotNull($english);
        $this->assertNotNull($german);
        $this->assertSame('ru', $languages->target('ru', $english));
        $this->assertNull($languages->target('ru', $german));
        $this->assertNull($languages->source('tlh'));
        $this->assertCount(2, $languages->all());
    }

    #[Test]
    public function codesBecomeLocales(): void
    {
        $this->assertSame('zh_Hant', Languages::locale('zh-Hant'));
        $this->assertSame('pt_BR', Languages::locale('pt-BR'));
    }
}
