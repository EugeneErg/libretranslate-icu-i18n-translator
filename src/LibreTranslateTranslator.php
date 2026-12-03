<?php

declare(strict_types=1);

namespace EugeneErg\LibreTranslateIcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\BatchTranslatorInterface;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use EugeneErg\LibreTranslateIcuI18nTranslator\Client\LibreTranslateClient;
use EugeneErg\LibreTranslateIcuI18nTranslator\Exceptions\LibreTranslateExceptionInterface;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function array_keys;
use function array_map;
use function array_values;
use function count;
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
final class LibreTranslateTranslator implements BatchTranslatorInterface
{
    private Languages|null $languages = null;

    /**
     * @param int<1, max> $maxTexts
     * @param int<1, max> $maxCharacters
     * @param int<1, max> $cacheTtl seconds the languages are kept in the cache
     */
    public function __construct(
        private readonly LibreTranslateClient $client,
        private readonly int $maxTexts = 25,
        private readonly int $maxCharacters = 5_000,
        private readonly CacheInterface|null $cache = null,
        private readonly int $cacheTtl = 86_400,
        private readonly string $cacheKey = 'libretranslate-icu-i18n-translator.languages',
    ) {
    }

    /**
     * @throws InvalidArgumentException
     * @throws LibreTranslateExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translate(array $pattern, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        return $this->translateBatch([array_values($pattern)], $fromLocale, $toLocale, $context)[0] ?? [];
    }

    /**
     * @throws InvalidArgumentException
     * @throws LibreTranslateExceptionInterface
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
        $words = [];

        foreach ($patterns as $index => $pattern) {
            if (HtmlPattern::hasWords($pattern)) {
                $words[$index] = $pattern;
            }
        }

        foreach ($this->chunks($words) as $chunk) {
            $translations = $this->client->translate(array_values(array_map(HtmlPattern::encode(...), $chunk)), $target, $source->code);

            foreach (array_keys($chunk) as $position => $index) {
                $result[$index] = HtmlPattern::decode($translations[$position]->text, $patterns[$index]);
            }
        }

        return array_map(array_values(...), $result);
    }

    /**
     * @throws InvalidArgumentException
     * @throws LibreTranslateExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translateWithDetect(array $pattern, string $toLocale, string|null $context = null): Translated
    {
        $target = $this->languages()->target($toLocale) ?? throw new UnexpectedTranslateDirectionException("LibreTranslate does not translate into {$toLocale}.");
        $translation = $this->client->translate([HtmlPattern::encode($pattern)], $target)[0];

        return new Translated(
            $translation->detectedLanguage === '' ? '' : Languages::locale($translation->detectedLanguage),
            HtmlPattern::decode($translation->text, $pattern),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws LibreTranslateExceptionInterface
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
     * @throws LibreTranslateExceptionInterface
     */
    public function languages(): Languages
    {
        if ($this->languages !== null) {
            return $this->languages;
        }

        $cached = $this->cache?->get($this->cacheKey);

        if (!$cached instanceof Languages) {
            $cached = new Languages($this->client->languages());
            $this->cache?->set($this->cacheKey, $cached, $this->cacheTtl);
        }

        return $this->languages = $cached;
    }

    /**
     * @param array<int, array<string|Variable>> $patterns
     *
     * @return list<array<int, array<string|Variable>>>
     */
    private function chunks(array $patterns): array
    {
        $chunks = [];
        $chunk = [];
        $characters = 0;

        foreach ($patterns as $index => $pattern) {
            $size = mb_strlen(HtmlPattern::encode($pattern));

            if ($chunk !== [] && (count($chunk) === $this->maxTexts || $characters + $size > $this->maxCharacters)) {
                $chunks[] = $chunk;
                $chunk = [];
                $characters = 0;
            }

            $chunk[$index] = $pattern;
            $characters += $size;
        }

        if ($chunk !== []) {
            $chunks[] = $chunk;
        }

        return $chunks;
    }
}
