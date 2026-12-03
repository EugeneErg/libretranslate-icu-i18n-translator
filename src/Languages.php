<?php

declare(strict_types=1);

namespace EugeneErg\LibreTranslateIcuI18nTranslator;

use EugeneErg\HttpProviderIcuI18nTranslator\Languages\LocaleMatcher;
use EugeneErg\LibreTranslateIcuI18nTranslator\Client\Language;

use function array_keys;
use function array_map;
use function array_merge;
use function array_values;

/**
 * The languages of the server, each with the languages it translates into, and the ICU locales they are for:
 * a locale is the closest code the server has ("pt_BR" → "pt-BR", "zh_TW" → "zh-Hant", "de_AT" → "de").
 */
final readonly class Languages
{
    private LocaleMatcher $matcher;

    /**
     * @var array<string, Language> by code
     */
    private array $languages;

    /**
     * @param list<Language> $languages
     */
    public function __construct(array $languages)
    {
        $byCode = [];

        foreach ($languages as $language) {
            $byCode[$language->code] = $language;
        }

        $this->languages = $byCode;
        $this->matcher = new LocaleMatcher();
    }

    /**
     * @return list<Language>
     */
    public function all(): array
    {
        return array_values($this->languages);
    }

    public function source(string $locale): Language|null
    {
        $code = $this->matcher->match($locale, array_keys($this->languages));

        return $code === null ? null : $this->languages[$code];
    }

    /**
     * The code of $locale among the targets of the source, or of any language when no source is given.
     */
    public function target(string $locale, Language|null $source = null): string|null
    {
        $languages = $source === null ? $this->all() : [$source];

        return $this->matcher->match($locale, array_merge([], ...array_map(static fn (Language $language): array => $language->targets, $languages)));
    }
}
