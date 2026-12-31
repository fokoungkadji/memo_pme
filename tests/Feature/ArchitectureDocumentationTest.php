<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * README.md, docs/architecture.md, docs/README.md et les deux guides servent à la soutenance : leurs liens doivent
 * mener quelque part, les schémas doivent être présents, l'index ne doit oublier aucun document et
 * l'installation décrite doit concorder avec .env.example.
 */
class ArchitectureDocumentationTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function documents(): array
    {
        return [
            'readme' => ['README.md'],
            'architecture' => ['docs/architecture.md'],
            'index' => ['docs/README.md'],
            'guide utilisateur' => ['docs/guide-utilisateur.md'],
            'guide administrateur' => ['docs/guide-administrateur.md'],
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

    public function test_every_variable_of_the_readme_exists_in_the_example_environment(): void
    {
        preg_match_all('/^\| `([A-Z_]+)` \|/m', (string) file_get_contents(base_path('README.md')), $matches);
        $example = (string) file_get_contents(base_path('.env.example'));

        $this->assertNotEmpty($matches[1]);

        foreach ($matches[1] as $variable) {
            $this->assertMatchesRegularExpression("/^{$variable}=/m", $example, "Variable absente de .env.example : {$variable}");
        }
    }

    public function test_the_example_environment_uses_mariadb_and_a_local_address(): void
    {
        $example = (string) file_get_contents(base_path('.env.example'));

        $this->assertMatchesRegularExpression('/^DB_CONNECTION=mariadb$/m', $example);
        $this->assertMatchesRegularExpression('#^APP_URL=http://localhost:8000$#m', $example);
        $this->assertStringNotContainsString('13h37', $example);
    }

    public function test_the_readme_leads_to_the_user_guide(): void
    {
        $this->assertStringContainsString('](docs/guide-utilisateur.md)', (string) file_get_contents(base_path('README.md')));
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
