<?php

namespace App\Livewire\Concerns;

/**
 * Livewire décode chaque paramètre d'URL `#[Url]` en JSON : « 10.0 » devient le nombre
 * 10.0, puis la chaîne « 10 » dans une propriété `string`. Pour un champ de texte libre
 * (recherche, début d'adresse IP), cela change le filtre quand la page est rechargée
 * ou ouverte par un lien partagé. Ce trait remet la valeur telle qu'elle est écrite
 * dans l'URL, au premier affichage seulement (les requêtes Livewire suivantes
 * transmettent déjà des chaînes).
 */
trait KeepsTextQueryParameters
{
    /**
     * @param  array<string, string>  $parametersByProperty  propriété => nom du paramètre d'URL
     */
    protected function keepTextQueryParameters(array $parametersByProperty): void
    {
        foreach ($parametersByProperty as $property => $parameter) {
            $value = request()->query($parameter);

            if (is_string($value)) {
                $this->{$property} = $value;
            }
        }
    }
}
