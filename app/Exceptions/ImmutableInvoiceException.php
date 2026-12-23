<?php

namespace App\Exceptions;

use LogicException;

/**
 * Une facture émise ne se modifie plus : seuls ses fichiers (PDF, XML) et la date d'envoi
 * de l'email peuvent changer. Erreur de programmation, jamais d'utilisateur : le message
 * n'est donc pas traduit.
 */
class ImmutableInvoiceException extends LogicException
{
    /**
     * @param  list<string>  $columns
     */
    public static function forColumns(array $columns): self
    {
        return new self('Une facture émise est immuable, colonnes refusées : '.implode(', ', $columns).'.');
    }
}
