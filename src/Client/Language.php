<?php

declare(strict_types=1);

namespace EugeneErg\LibreTranslateIcuI18nTranslator\Client;

/**
 * A language of the server and the languages it translates into.
 */
final readonly class Language
{
    /**
     * @param list<string> $targets
     */
    public function __construct(
        public string $code,
        public string $name = '',
        public array $targets = [],
    ) {
    }
}
