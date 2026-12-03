<?php

declare(strict_types=1);

namespace EugeneErg\LibreTranslateIcuI18nTranslator\Exceptions;

use RuntimeException;

/**
 * LibreTranslate answered something this package does not understand.
 */
final class InvalidResponseException extends RuntimeException implements LibreTranslateExceptionInterface
{
}
