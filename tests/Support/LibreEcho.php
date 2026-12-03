<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;

use function array_map;
use function is_array;
use function is_string;

/**
 * Answers of a LibreTranslate server: each text sent, through a function.
 */
final class LibreEcho
{
    /**
     * @param Closure(string): string $translate
     *
     * @return callable(array<string, mixed>): array<mixed>
     */
    public static function of(Closure $translate, string $detected = ''): callable
    {
        return static function (array $body) use ($translate, $detected): array {
            $texts = is_array($body['q'] ?? null) ? $body['q'] : [];
            $answer = ['translatedText' => array_map(static fn (mixed $text): string => $translate(is_string($text) ? $text : ''), $texts)];

            if ($detected !== '') {
                $answer['detectedLanguage'] = array_map(static fn (): array => ['confidence' => 90, 'language' => $detected], $texts);
            }

            return $answer;
        };
    }
}
