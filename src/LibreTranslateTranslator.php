<?php

declare(strict_types=1);

namespace EugeneErg\LibreTranslateIcuI18nTranslator;

use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Answer;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Chunks;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Requests;
use EugeneErg\HttpProviderIcuI18nTranslator\Cache\CachedValue;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\ProviderExceptionInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Languages\LocaleMatcher;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\HtmlPlaceholders;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\LibreTranslateIcuI18nTranslator\Client\LibreTranslateClient;
use EugeneErg\LibreTranslateIcuI18nTranslator\Client\TranslatedText;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function mb_strlen;

/**
 * LibreTranslate as a provider of eugene-erg/icu-i18n-translator: open source, on your own server or
 * libretranslate.com.
 *
 * Variables travel as HTML the server leaves untranslated. LibreTranslate takes no context. Texts without
 * words are not sent. A request is split into requests of at most $maxTexts texts and $maxCharacters
 * characters: a server limits both (--batch-limit, --char-limit), so they are settings.
 *
 * Which directions it translates comes from the server: a language translates into its own targets.
 */
final readonly class LibreTranslateTranslator implements TranslatorInterface
{
    private Requests $requests;

    /**
     * @var CachedValue<Languages>
     */
    private CachedValue $languages;

    /**
     * @param int<1, max> $maxTexts
     * @param int<1, max> $maxCharacters
     * @param int<1, max> $cacheTtl seconds the languages are kept in the cache
     */
    public function __construct(
        private LibreTranslateClient $client,
        int $maxTexts = 25,
        int $maxCharacters = 5_000,
        CacheInterface|null $cache = null,
        int $cacheTtl = 86_400,
        string $cacheKey = 'libretranslate-icu-i18n-translator.languages',
    ) {
        $this->requests = new Requests(new HtmlPlaceholders(), new Chunks($maxTexts, $maxCharacters), mb_strlen(...));
        $this->languages = new CachedValue(Languages::class, $cacheKey, $cache, $cacheTtl);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translate(TranslationRequest $request): TranslationResult
    {
        $languages = $this->languages();
        $source = $request->fromLocale === null ? null : $languages->source($request->fromLocale);
        $target = $languages->target($request->toLocale, $source);

        if ($target === null || ($source === null && $request->fromLocale !== null)) {
            throw new UnexpectedTranslateDirectionException('LibreTranslate does not translate ' . ($request->fromLocale === null ? '' : $request->fromLocale . ' ') . 'into ' . $request->toLocale . '.');
        }

        return $this->requests->translate($request, fn (array $texts): array => array_map(
            static fn (TranslatedText $translation): Answer => new Answer($translation->text, $translation->detectedLanguage === '' ? null : LocaleMatcher::locale($translation->detectedLanguage)),
            $this->client->translate($texts, $target, $source?->code),
        ));
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     */
    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        $languages = $this->languages();

        if ($fromLocale === null) {
            return $languages->target($toLocale) !== null;
        }

        $source = $languages->source($fromLocale);

        return $source !== null && $languages->target($toLocale, $source) !== null;
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     */
    public function languages(): Languages
    {
        return $this->languages->get(fn (): Languages => new Languages($this->client->languages()));
    }
}
