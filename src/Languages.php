<?php

declare(strict_types=1);

namespace EugeneErg\LibreTranslateIcuI18nTranslator;

use EugeneErg\LibreTranslateIcuI18nTranslator\Client\Language;
use Locale;

use function array_values;
use function in_array;
use function strtolower;

/**
 * The languages of the server, each with the languages it translates into, and the ICU locales they are
 * for: a locale is the closest code the server has, by script ("zh_Hant" → "zh-Hant"), by region
 * ("pt_BR" → "pt-BR"), else the language ("de_AT" → "de"); Chinese is simplified unless written in Hant or
 * in Taiwan, Hong Kong or Macau.
 */
final readonly class Languages
{
    private const TRADITIONAL = ['TW', 'HK', 'MO'];

    /**
     * @var array<string, Language> by code in lower case
     */
    private array $languages;

    /**
     * @param list<Language> $languages
     */
    public function __construct(array $languages)
    {
        $byCode = [];

        foreach ($languages as $language) {
            $byCode[strtolower($language->code)] = $language;
        }

        $this->languages = $byCode;
    }

    /**
     * The ICU locale of a code ("zh-Hant" → "zh_Hant", "pt-BR" → "pt_BR").
     */
    public static function locale(string $code): string
    {
        return Locale::canonicalize($code) ?? $code;
    }

    /**
     * @param array<string, string> $codes by code in lower case
     */
    private static function closest(string $locale, array $codes): string|null
    {
        $language = strtolower(Locale::getPrimaryLanguage($locale) ?? $locale);
        $script = Locale::getScript($locale) ?? '';
        $region = Locale::getRegion($locale) ?? '';
        $candidates = [];

        if ($language === 'zh') {
            $candidates = $script === 'Hant' || ($script === '' && in_array($region, self::TRADITIONAL, true))
                ? ['zh-hant', 'zh-tw']
                : ['zh-hans', 'zh-cn'];
        }

        if ($script !== '') {
            $candidates[] = $language . '-' . strtolower($script);
        }

        if ($region !== '') {
            $candidates[] = $language . '-' . strtolower($region);
        }

        $candidates[] = $language;

        foreach ($candidates as $candidate) {
            if (isset($codes[$candidate])) {
                return $codes[$candidate];
            }
        }

        return null;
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
        $code = self::closest($locale, array_map(static fn (Language $language): string => $language->code, $this->languages));

        return $code === null ? null : $this->languages[strtolower($code)];
    }

    /**
     * The code of $locale among the targets of the source, or of any language when no source is given.
     */
    public function target(string $locale, Language|null $source = null): string|null
    {
        $targets = [];

        foreach ($source === null ? $this->languages : [$source] as $language) {
            foreach ($language->targets as $target) {
                $targets[strtolower($target)] = $target;
            }
        }

        return self::closest($locale, $targets);
    }
}
