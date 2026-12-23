<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Un test qui écrit dans la base sans transaction annulée laisse ses lignes aux tests suivants :
 * un compte créé par Faker y reste, et un autre test peut tirer le même email (unique() ne connaît
 * que les valeurs de son propre test), ou compter une ligne de trop selon l'ordre des tests.
 * Tout test qui écrit en base utilise donc RefreshDatabase ; un test qui doit valider pour de vrai
 * (DatabaseTruncation) vide les tables après chaque test (TruncatesTablesAfterEach).
 */
class DatabaseIsolationTest extends TestCase
{
    private const WRITES_TO_DATABASE = '/::factory\(|::create\(|->create\(|DB::table\(|->save\(|->forceFill\(/';

    public function test_every_test_that_writes_to_the_database_cleans_up_after_itself(): void
    {
        $checked = 0;
        $offenders = [];

        foreach (File::allFiles(base_path('tests')) as $file) {
            $source = $file->getContents();

            if (preg_match('/^class \w+Test extends TestCase$/m', $source) !== 1 || preg_match(self::WRITES_TO_DATABASE, $source) !== 1) {
                continue;
            }

            $checked++;

            if (! $this->cleansUpAfterItself($source)) {
                $offenders[] = $file->getRelativePathname();
            }
        }

        $this->assertGreaterThan(0, $checked);
        $this->assertSame([], $offenders, 'Test qui écrit en base sans RefreshDatabase ni nettoyage après chaque test.');
    }

    private function cleansUpAfterItself(string $source): bool
    {
        if (preg_match('/^\s+use RefreshDatabase;/m', $source) === 1) {
            return true;
        }

        return preg_match('/^\s+use DatabaseTruncation, TruncatesTablesAfterEach;/m', $source) === 1;
    }
}
