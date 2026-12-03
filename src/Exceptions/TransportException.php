<?php

declare(strict_types=1);

namespace EugeneErg\LibreTranslateIcuI18nTranslator\Exceptions;

use RuntimeException;

/**
 * LibreTranslate could not be reached or refused: a network error or an HTTP error status, its code the status.
 */
final class TransportException extends RuntimeException implements LibreTranslateExceptionInterface
{
}
