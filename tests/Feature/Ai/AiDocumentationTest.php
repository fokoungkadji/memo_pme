<?php

namespace Tests\Feature\Ai;

use Illuminate\Contracts\Console\Kernel;
use Tests\TestCase;

/**
 * docs/ai.md sert à la soutenance : ses liens doivent mener quelque part, ses schémas
 * doivent être présents, et ce qu'il dit de ai:check doit exister dans la commande.
 */
class AiDocumentationTest extends TestCase
{
    private function document(): string
    {
        return (string) file_get_contents(base_path('docs/ai.md'));
    }

    public function test_relative_links_point_to_existing_files(): void
    {
        preg_match_all('/\]\((?!https?:|#)([^)#]+)(?:#[^)]*)?\)/', $this->document(), $matches);

        $this->assertNotEmpty($matches[1]);

        foreach ($matches[1] as $link) {
            $this->assertFileExists(dirname(base_path('docs/ai.md')).'/'.$link, "Lien cassé dans docs/ai.md : {$link}");
        }
    }

    public function test_the_two_diagrams_are_there(): void
    {
        $this->assertSame(1, preg_match_all('/^```mermaid\nflowchart/m', $this->document()));
        $this->assertSame(1, preg_match_all('/^```mermaid\nsequenceDiagram/m', $this->document()));
    }

    public function test_the_options_described_exist_in_the_command(): void
    {
        $command = $this->app->make(Kernel::class)->all()['ai:check'];

        foreach (['quick', 'force'] as $option) {
            $this->assertTrue($command->getDefinition()->hasOption($option));
            $this->assertStringContainsString("`--{$option}`", $this->document());
        }
    }
}
