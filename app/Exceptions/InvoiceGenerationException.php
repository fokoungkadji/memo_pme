<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Remplace toute erreur de la génération d'une facture : le message d'origine peut citer l'acheteur
 * (adresse refusée par le serveur d'email, valeur d'une requête SQL), et le worker l'écrirait dans le
 * journal et dans `failed_jobs`. Seuls restent la classe et le code, sans erreur précédente.
 */
class InvoiceGenerationException extends RuntimeException
{
    private function __construct(public readonly string $errorClass, public readonly string $errorCode)
    {
        parent::__construct("Facture non générée ({$errorClass}, code {$errorCode}).");
    }

    public static function from(Throwable $exception): self
    {
        return $exception instanceof self ? $exception : new self($exception::class, (string) $exception->getCode());
    }
}
