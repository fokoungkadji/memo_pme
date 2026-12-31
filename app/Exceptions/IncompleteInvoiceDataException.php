<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * La copie figée n'a pas toutes les données obligatoires d'EN 16931 (abonné sans adresse,
 * ou facture émise avant que ces données soient demandées) : pas de XML, la facture reste un PDF simple. Le message
 * ne cite que des codes de champs, jamais de valeur.
 */
class IncompleteInvoiceDataException extends RuntimeException
{
    /**
     * @param  list<string>  $terms
     */
    public static function missing(array $terms): self
    {
        return new self('Facture électronique impossible, champs manquants : '.implode(', ', $terms).'.');
    }
}
