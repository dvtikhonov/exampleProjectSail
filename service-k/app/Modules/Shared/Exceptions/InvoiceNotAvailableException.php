<?php

declare(strict_types=1);

namespace App\Modules\Shared\Exceptions;

use RuntimeException;

/**
 * Счёт для текущего демо-состояния ещё нельзя скачать.
 */
final class InvoiceNotAvailableException extends RuntimeException {}
