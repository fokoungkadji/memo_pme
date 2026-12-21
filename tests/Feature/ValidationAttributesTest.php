<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ValidationAttributesTest extends TestCase
{
    /**
     * Tout champ validé par un composant Livewire doit avoir son nom français,
     * sinon le message d'erreur affiche le nom technique (« current password »).
     */
    public function test_every_validated_livewire_field_has_a_french_attribute_name(): void
    {
        $fields = [];

        foreach (File::allFiles(app_path('Livewire')) as $file) {
            preg_match_all("/'([a-z_]+)' => \\[\\s*'(?:required|nullable|sometimes)'/", $file->getContents(), $matches);
            $fields = [...$fields, ...$matches[1]];
        }

        $fields = array_values(array_unique($fields));
        $this->assertNotEmpty($fields);

        foreach ($fields as $field) {
            $this->assertArrayHasKey($field, trans('validation.attributes'), "Attribut « {$field} » non traduit dans lang/fr/validation.php");
        }
    }

    public function test_confirmation_fields_are_translated(): void
    {
        $this->assertSame('mot de passe actuel', trans('validation.attributes.current_password'));
        $this->assertSame('confirmation du mot de passe', trans('validation.attributes.password_confirmation'));
    }
}
