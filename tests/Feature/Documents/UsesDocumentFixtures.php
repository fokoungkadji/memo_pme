<?php

namespace Tests\Feature\Documents;

use Illuminate\Http\UploadedFile;

/**
 * Vrais fichiers TXT, PDF et DOCX (tests/Fixtures/documents) : le type est
 * reconnu à partir du contenu, un faux fichier vide ne suffirait pas.
 */
trait UsesDocumentFixtures
{
    /**
     * Fichier d'exemple envoyé sous le nom choisi (par défaut, son vrai nom).
     */
    protected function fixtureUpload(string $fixture, ?string $uploadedName = null): UploadedFile
    {
        $contents = file_get_contents(base_path('tests/Fixtures/documents/'.$fixture));
        $this->assertIsString($contents);

        return UploadedFile::fake()->createWithContent($uploadedName ?? $fixture, $contents);
    }
}
