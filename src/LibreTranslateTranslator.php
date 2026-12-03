<?php

declare(strict_types=1);

namespace EugeneErg\LibreTranslateIcuI18nTranslator;

use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Chunks;
use EugeneErg\HttpProviderIcuI18nTranslator\Cache\CachedValue;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\ProviderExceptionInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Languages\LocaleMatcher;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\HtmlPlaceholders;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\Words;
use EugeneErg\IcuI18nTranslator\BatchTranslatorInterface;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use EugeneErg\LibreTranslateIcuI18nTranslator\Client\LibreTranslateClient;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function mb_strlen;

/**
 * LibreTranslate as a provider of eugene-erg/icu-i18n-translator: open source, on your own server or
 * libretranslate.com.
 *
 * Variables travel as HTML the server leaves untranslated. LibreTranslate takes no context. Texts without
 * words are not sent. A batch is split into requests of at most $maxTexts texts and $maxCharacters
 * characters: a server limits both (--batch-limit, --char-limit), so they are settings.
 *
 * Which directions it translates comes from the server: a language translates into its own targets.
 */
final readonly class LibreTranslateTranslator implements BatchTranslatorInterface
{
    private HtmlPlaceholders $markup;

    private Chunks $chunks;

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
        $this->markup = new HtmlPlaceholders();
        $this->chunks = new Chunks($maxTexts, $maxCharacters);
        $this->languages = new CachedValue(Languages::class, $cacheKey, $cache, $cacheTtl);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translate(array $pattern, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        return $this->translateBatch([array_values($pattern)], $fromLocale, $toLocale, $context)[0] ?? [];
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translateBatch(array $patterns, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        $languages = $this->languages();
        $source = $languages->source($fromLocale);
        $target = $source === null ? null : $languages->target($toLocale, $source);

        if ($source === null || $target === null) {
            throw new UnexpectedTranslateDirectionException("LibreTranslate does not translate {$fromLocale} into {$toLocale}.");
        }

        $result = $patterns;
        $encoded = array_map($this->markup->encode(...), array_filter($patterns, Words::in(...)));

        foreach ($this->chunks->split($encoded, mb_strlen(...)) as $chunk) {
            $translations = $this->client->translate(array_values($chunk), $target, $source->code);

            foreach (array_keys($chunk) as $position => $index) {
                $result[$index] = $this->markup->decode($translations[$position]->text, $patterns[$index]);
            }
        }

        return array_map(array_values(...), $result);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translateWithDetect(array $pattern, string $toLocale, string|null $context = null): Translated
    {
        $target = $this->languages()->target($toLocale) ?? throw new UnexpectedTranslateDirectionException("LibreTranslate does not translate into {$toLocale}.");
        $translation = $this->client->translate([$this->markup->encode($pattern)], $target)[0];

        return new Translated(
            $translation->detectedLanguage === '' ? '' : LocaleMatcher::locale($translation->detectedLanguage),
            $this->markup->decode($translation->text, $pattern),
        );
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
