<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use EugeneErg\LibreTranslateIcuI18nTranslator\Client\LibreTranslateClient;
use EugeneErg\LibreTranslateIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\LibreTranslateIcuI18nTranslator\LibreTranslateTranslator;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHttp;
use Tests\Support\LibreEcho;

use function str_replace;

/**
 * LibreTranslate behind the translator of eugene-erg/icu-i18n-translator.
 *
 * @internal
 */
final class WithTheTranslatorTest extends TestCase
{
    private static function languages(): FakeHttp
    {
        return (new FakeHttp())->json([['code' => 'en', 'targets' => ['de']]]);
    }

    private static function libre(FakeHttp $http): LibreTranslateTranslator
    {
        $factory = new Psr17Factory();

        return new LibreTranslateTranslator(new LibreTranslateClient(new HttpJsonClient($http, $factory, $factory), 'https://lt.test'));
    }

    #[Test]
    public function anArgumentKeepsItsPlace(): void
    {
        $http = self::languages()->reply(LibreEcho::of(static fn (string $text): string => str_replace('Hello, ', 'Hallo, ', $text)));

        $translator = (new InMemoryTranslator(providers: [self::libre($http)]))->translator;

        $this->assertSame('Hallo, Ann!', $translator->translateMessage('Hello, {name}!', ['name' => 'Ann'], 'de', 'en'));
        $this->assertSame(['q' => ['Hello, <span translate="no">0</span>!']], array_intersect_key($http->body(1), ['q' => true]));
    }

    #[Test]
    public function aLostPlaceholderGoesToTheNextProvider(): void
    {
        $http = self::languages()->reply(LibreEcho::of(static fn (string $text): string => 'Hallo!'));

        $translator = (new InMemoryTranslator(dictionary: ['Hello, ' => 'Servus, '], providers: [self::libre($http)]))->translator;

        $this->assertSame('Servus, Ann!', $translator->translateMessage('Hello, {name}!', ['name' => 'Ann'], 'de', 'en'));
    }
}
