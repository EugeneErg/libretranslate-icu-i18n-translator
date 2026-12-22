<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use EugeneErg\LibreTranslateIcuI18nTranslator\Client\LibreTranslateClient;
use EugeneErg\LibreTranslateIcuI18nTranslator\Languages;
use EugeneErg\LibreTranslateIcuI18nTranslator\LibreTranslateTranslator;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArrayCache;
use Tests\Support\FakeHttp;
use Tests\Support\LibreEcho;

use function array_fill;
use function count;
use function str_repeat;
use function str_replace;

/**
 * @internal
 */
final class LibreTranslateTranslatorTest extends TestCase
{
    private static function withLanguages(): FakeHttp
    {
        return (new FakeHttp())->json([
            ['code' => 'en', 'name' => 'English', 'targets' => ['de', 'ru']],
            ['code' => 'de', 'name' => 'German', 'targets' => ['en']],
        ]);
    }

    /**
     * @param int<1, max> $maxTexts
     * @param int<1, max> $maxCharacters
     */
    private static function translator(FakeHttp $http, int $maxTexts = 25, int $maxCharacters = 5_000, ArrayCache|null $cache = null): LibreTranslateTranslator
    {
        $factory = new Psr17Factory();

        return new LibreTranslateTranslator(new LibreTranslateClient(new HttpJsonClient($http, $factory, $factory), 'https://lt.test'), $maxTexts, $maxCharacters, $cache, 3600);
    }

    /**
     * @param list<list<string|Variable>> $patterns
     */
    private static function request(array $patterns, string|null $fromLocale, string $toLocale, string|null $context = null): TranslationRequest
    {
        return new TranslationRequest(array_map(static fn (array $pattern): SourceText => new SourceText($pattern, $context), $patterns), $toLocale, $fromLocale);
    }

    /**
     * @return array<int, list<string|Variable>>
     */
    private static function patterns(TranslationResult $result): array
    {
        return array_map(static fn (Translated $translated): array => $translated->pattern, $result->translated);
    }

    #[Test]
    public function variablesSurviveTheTrip(): void
    {
        $http = self::withLanguages()->reply(LibreEcho::of(static fn (string $text): string => str_replace(['Hello', 'friends'], ['Hallo', 'Freunde'], $text)));

        $translated = self::translator($http)->translate(self::request([['Hello ', new Variable(0), ' & friends']], 'en_US', 'de_AT'));

        $this->assertEquals([['Hallo ', new Variable(0), ' & Freunde']], self::patterns($translated));
        $this->assertSame(['q' => ['Hello <span translate="no">0</span> &amp; friends'], 'source' => 'en', 'target' => 'de', 'format' => 'html'], $http->body(1));
    }

    #[Test]
    public function textsWithoutWordsAreNotSent(): void
    {
        $http = self::withLanguages()->reply(LibreEcho::of(static fn (string $text): string => 'T:' . $text));

        $translated = self::translator($http)->translate(self::request([[new Variable(0), ' – 5'], ['Hi'], ['42']], 'en', 'de'));

        $this->assertEquals([[new Variable(0), ' – 5'], ['T:Hi'], ['42']], self::patterns($translated));
        $this->assertSame(['Hi'], $http->body(1)['q']);
    }

    #[Test]
    public function aBatchOfOnlyNumbersAsksNothing(): void
    {
        $http = self::withLanguages();

        $this->assertSame([['1'], []], self::patterns(self::translator($http)->translate(self::request([['1'], []], 'en', 'de'))));
        $this->assertCount(1, $http->requests);
    }

    #[Test]
    public function aBatchIsSplitByTheLimitsOfTheServer(): void
    {
        $echo = LibreEcho::of(static fn (string $text): string => $text);
        $http = self::withLanguages()->reply($echo)->reply($echo)->reply($echo);

        $translated = self::translator($http, maxTexts: 3, maxCharacters: 100)->translate(self::request([...array_fill(0, 4, ['word']), [str_repeat('a', 99)]], 'en', 'de'));

        $this->assertCount(5, $translated->translated);
        $this->assertSame([3, 1, 1], [count((array) $http->body(1)['q']), count((array) $http->body(2)['q']), count((array) $http->body(3)['q'])]);
    }

    #[Test]
    public function theSourceLanguageCanBeDetected(): void
    {
        $http = self::withLanguages()
            ->reply(LibreEcho::of(static fn (string $text): string => 'Hallo', 'en'))
            ->reply(LibreEcho::of(static fn (string $text): string => 'Hallo'));
        $translator = self::translator($http);

        $first = $translator->translate(self::request([['Hello']], null, 'de'))->translated[0];
        $second = $translator->translate(self::request([['Hello']], null, 'de'))->translated[0];

        $this->assertSame(['en', ['Hallo']], [$first->locale, $first->pattern]);
        $this->assertNull($second->locale);
        $this->assertSame('auto', $http->body(1)['source']);
    }

    #[Test]
    public function theDirectionsAreThoseOfTheServer(): void
    {
        $translator = self::translator(self::withLanguages());

        $this->assertTrue($translator->canTranslate('de', 'en'));
        $this->assertTrue($translator->canTranslate('ru'));
        $this->assertFalse($translator->canTranslate('ru', 'de'));
        $this->assertFalse($translator->canTranslate('tlh'));
        $this->assertFalse($translator->canTranslate('de', 'tlh'));
    }

    #[Test]
    public function anUnknownDirectionIsRefused(): void
    {
        $this->expectException(UnexpectedTranslateDirectionException::class);

        self::translator(self::withLanguages())->translate(self::request([['Hi']], 'de', 'ru'));
    }

    #[Test]
    public function anUnknownSourceIsRefused(): void
    {
        $this->expectException(UnexpectedTranslateDirectionException::class);

        self::translator(self::withLanguages())->translate(self::request([['Hi']], 'tlh', 'de'));
    }

    #[Test]
    public function anUnknownTargetIsRefusedWhenDetecting(): void
    {
        $this->expectException(UnexpectedTranslateDirectionException::class);

        self::translator(self::withLanguages())->translate(self::request([['Hi']], null, 'tlh'));
    }

    #[Test]
    public function theLanguagesAreAskedOnceAndCached(): void
    {
        $cache = new ArrayCache();
        $http = self::withLanguages();

        self::translator($http, cache: $cache)->canTranslate('de');
        self::translator($http, cache: $cache)->canTranslate('de');
        $translator = self::translator($http, cache: $cache);

        $this->assertSame($translator->languages(), $translator->languages());
        $this->assertCount(1, $http->requests);
        $this->assertInstanceOf(Languages::class, $cache->values['libretranslate-icu-i18n-translator.languages']);
        $this->assertSame(3600, $cache->ttls['libretranslate-icu-i18n-translator.languages']);
    }
}
