<?php

declare(strict_types=1);

namespace EugeneErg\LibreTranslateIcuI18nTranslator\Client;

final readonly class TranslatedText
{
    /**
     * @param string $detectedLanguage the code the server detected; empty when the source was given
     */
    public function __construct(
        public string $text,
        public string $detectedLanguage = '',
    ) {
    }
}
