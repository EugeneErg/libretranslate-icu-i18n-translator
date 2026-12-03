<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\LibreTranslateIcuI18nTranslator\Client\LibreTranslateClient;
use EugeneErg\LibreTranslateIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\LibreTranslateIcuI18nTranslator\Http\HttpJsonClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHttp;

/**
 * @internal
 */
final class ClientTest extends TestCase
{
    private static function client(FakeHttp $http, string|null $key = null): LibreTranslateClient
    {
        $factory = new Psr17Factory();

        return new LibreTranslateClient(new HttpJsonClient($http, $factory, $factory), 'https://lt.test/', $key);
    }

    #[Test]
    public function translatesWithTheKeyInTheBody(): void
    {
        $http = (new FakeHttp())->json(['translatedText' => ['Hallo', 'Welt']]);

        $result = self::client($http, 'secret')->translate(['Hello', 'World'], 'de', 'en');

        $this->assertSame('https://lt.test/translate', (string) $http->requests[0]->getUri());
        $this->assertSame(['q' => ['Hello', 'World'], 'source' => 'en', 'target' => 'de', 'format' => 'html', 'api_key' => 'secret'], $http->body(0));
        $this->assertSame([['Hallo', ''], ['Welt', '']], [[$result[0]->text, $result[0]->detectedLanguage], [$result[1]->text, $result[1]->detectedLanguage]]);
    }

    #[Test]
    public function withoutASourceTheLanguageIsDetected(): void
    {
        $http = (new FakeHttp())
            ->json(['translatedText' => ['Hallo', 'Welt'], 'detectedLanguage' => [['confidence' => 90, 'language' => 'en'], ['language' => 'fr']]])
            ->json(['translatedText' => ['Hallo'], 'detectedLanguage' => ['confidence' => 90, 'language' => 'en']]);

        $many = self::client($http)->translate(['Hello', 'Monde'], 'de');
        $one = self::client($http)->translate(['Hello'], 'de');

        $this->assertSame(['q' => ['Hello', 'Monde'], 'source' => 'auto', 'target' => 'de', 'format' => 'html'], $http->body(0));
        $this->assertSame(['en', 'fr', 'en'], [$many[0]->detectedLanguage, $many[1]->detectedLanguage, $one[0]->detectedLanguage]);
    }

    #[Test]
    public function languagesComeWithTheirTargets(): void
    {
        $http = (new FakeHttp())->json([['code' => 'en', 'name' => 'English', 'targets' => ['de', 'ru', 5]], ['code' => 'de']]);

        $languages = self::client($http)->languages();

        $this->assertSame('https://lt.test/languages', (string) $http->requests[0]->getUri());
        $this->assertSame([['en', 'English', ['de', 'ru']], ['de', '', []]], [
            [$languages[0]->code, $languages[0]->name, $languages[0]->targets],
            [$languages[1]->code, $languages[1]->name, $languages[1]->targets],
        ]);
    }

    #[Test]
    public function aLanguageWithoutACodeIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('LibreTranslate answered a language without a code.'));

        self::client((new FakeHttp())->json([['name' => 'English']]))->languages();
    }

    #[Test]
    public function asManyTranslationsAsTextsAreAnswered(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('LibreTranslate answered no translations for 2 texts.'));

        self::client((new FakeHttp())->json(['translatedText' => 'one']))->translate(['x', 'y'], 'de');
    }

    #[Test]
    public function aTranslationMustBeAText(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('LibreTranslate answered a translation that is not a text.'));

        self::client((new FakeHttp())->json(['translatedText' => [5]]))->translate(['x'], 'de');
    }
}
