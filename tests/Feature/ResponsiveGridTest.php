<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Une grille qui ne déclare ses colonnes qu'à partir d'une taille d'écran (sm:grid-cols-3…)
 * n'a, en dessous, qu'une colonne implicite « auto » : elle s'élargit jusqu'au mot le plus long
 * (nom de fichier sans espace, email) et toute la page déborde sur un téléphone. Une colonne
 * explicite grid-cols-1 (minmax(0, 1fr)) l'en empêche.
 */
class ResponsiveGridTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_responsive_grid_declares_a_single_column_below_its_breakpoint(): void
    {
        $grids = 0;
        $offenders = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            preg_match_all('/class="([^"]*)"/', $file->getContents(), $matches);

            foreach ($matches[1] as $classes) {
                $list = preg_split('/\s+/', trim($classes)) ?: [];

                if (! in_array('grid', $list, true) || preg_grep('/^[a-z0-9]+:grid-cols-\d+$/', $list) === []) {
                    continue;
                }

                $grids++;

                if (preg_grep('/^grid-cols-\d+$/', $list) === []) {
                    $offenders[] = $file->getRelativePathname().' : '.$classes;
                }
            }
        }

        $this->assertGreaterThan(0, $grids);
        $this->assertSame([], $offenders, 'Grille sans colonne explicite sous son point de rupture.');
    }

    public function test_the_document_page_uses_a_bounded_column_for_a_very_long_file_name(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['original_name' => str_repeat('nom_de_fichier_tres_long_', 9).'.pdf']);

        $html = (string) $this->actingAs($user)->get(route('documents.show', $document))->getContent();

        $this->assertStringContainsString('class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-3"', $html);
    }
}
