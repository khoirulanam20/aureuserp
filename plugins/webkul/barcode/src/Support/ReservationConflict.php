<?php

namespace Webkul\Barcode\Support;

use Exception;

/**
 * Rolls the order back so the user can confirm using stock that is reserved for other documents.
 */
class ReservationConflict extends Exception
{
    /**
     * @param  array<int, array{key: string, component: string, uom: string, quantity: float, document: string}>  $conflicts
     */
    public function __construct(string $message, public array $conflicts)
    {
        parent::__construct($message);
    }
}
