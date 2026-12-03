<?php

declare(strict_types=1);

namespace EugeneErg\LibreTranslateIcuI18nTranslator\Client;

use EugeneErg\LibreTranslateIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\LibreTranslateIcuI18nTranslator\Exceptions\TransportException;
use EugeneErg\LibreTranslateIcuI18nTranslator\Http\HttpJsonClient;
use SensitiveParameter;

use function array_is_list;
use function count;
use function is_array;
use function is_string;
use function rtrim;

/**
 * The API of a LibreTranslate server: your own, or libretranslate.com with a key.
 */
final readonly class LibreTranslateClient
{
    private string $baseUrl;

    public function __construct(
        private HttpJsonClient $http,
        string $baseUrl,
        #[SensitiveParameter]
        private string|null $apiKey = null,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /**
     * @param list<string> $texts HTML
     * @param string|null $source a code of the server; null to detect
     *
     * @return list<TranslatedText> in the order of the texts
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function translate(array $texts, string $target, string|null $source = null): array
    {
        $body = ['q' => $texts, 'source' => $source ?? 'auto', 'target' => $target, 'format' => 'html'];

        if ($this->apiKey !== null && $this->apiKey !== '') {
            $body['api_key'] = $this->apiKey;
        }

        $answer = $this->http->post($this->baseUrl . '/translate', $body);
        $translated = $answer['translatedText'] ?? null;

        if (!is_array($translated) || count($translated) !== count($texts)) {
            throw new InvalidResponseException('LibreTranslate answered ' . (is_array($translated) ? count($translated) : 'no') . ' translations for ' . count($texts) . ' texts.');
        }

        $detected = $answer['detectedLanguage'] ?? [];
        $result = [];

        foreach (array_values($translated) as $index => $text) {
            if (!is_string($text)) {
                throw new InvalidResponseException('LibreTranslate answered a translation that is not a text.');
            }

            // one detection for one text, a list of them for several
            $detection = is_array($detected) && array_is_list($detected) ? $detected[$index] ?? null : $detected;
            $language = is_array($detection) ? $detection['language'] ?? '' : '';
            $result[] = new TranslatedText($text, is_string($language) ? $language : '');
        }

        return $result;
    }

    /**
     * @return list<Language>
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function languages(): array
    {
        $result = [];

        foreach ($this->http->get($this->baseUrl . '/languages') as $language) {
            $code = is_array($language) ? $language['code'] ?? null : null;

            if (!is_array($language) || !is_string($code)) {
                throw new InvalidResponseException('LibreTranslate answered a language without a code.');
            }

            $name = $language['name'] ?? '';
            $targets = [];

            foreach (is_array($language['targets'] ?? null) ? $language['targets'] : [] as $target) {
                if (is_string($target)) {
                    $targets[] = $target;
                }
            }

            $result[] = new Language($code, is_string($name) ? $name : '', $targets);
        }

        return $result;
    }
}
