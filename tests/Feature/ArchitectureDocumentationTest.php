<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * docs/architecture.md et docs/README.md servent à la soutenance : leurs liens doivent mener
 * quelque part, les schémas doivent être présents et l'index ne doit oublier aucun document.
 */
class ArchitectureDocumentationTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function documents(): array
    {
        return [
            'architecture' => ['docs/architecture.md'],
            'index' => ['docs/README.md'],
        ];
    }

    #[DataProvider('documents')]
    public function test_relative_links_point_to_existing_files(string $document): void
    {
        preg_match_all('/\]\((?!https?:|#)([^)#]+)(?:#[^)]*)?\)/', (string) file_get_contents(base_path($document)), $matches);

        $this->assertNotEmpty($matches[1]);

        foreach ($matches[1] as $link) {
            $this->assertFileExists(dirname(base_path($document)).'/'.$link, "Lien cassé dans {$document} : {$link}");
        }
    }

    public function test_the_architecture_has_its_eight_diagrams(): void
    {
        $content = (string) file_get_contents(base_path('docs/architecture.md'));

        $this->assertSame(8, preg_match_all('/^```mermaid$/m', $content));
    }

    public function test_the_index_presents_every_document(): void
    {
        $index = (string) file_get_contents(base_path('docs/README.md'));

        $documents = collect(File::files(base_path('docs')))
            ->map(fn ($file): string => $file->getFilename())
            ->reject(fn (string $name): bool => $name === 'README.md');

        foreach ([...$documents, 'comptes-rendus/', 'reste_taches/'] as $name) {
            $this->assertStringContainsString("]({$name})", $index, "Document absent de l'index : {$name}");
        }
    }
}
