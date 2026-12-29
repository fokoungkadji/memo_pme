<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Les montants de la facture ne respectent pas les règles de calcul d'EN 16931 : produire le
 * XML donnerait un document faux. L'achat et son PDF ne sont pas concernés.
 */
class InconsistentInvoiceAmountsException extends RuntimeException
{
    public static function rule(string $rule): self
    {
        return new self("Facture électronique impossible, règle non respectée : {$rule}.");
    }
}
