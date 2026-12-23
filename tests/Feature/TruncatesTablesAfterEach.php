<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * À utiliser avec DatabaseTruncation : ces tests valident leurs données pour de vrai (une seconde
 * connexion doit les voir). DatabaseTruncation vide la base AVANT chaque test, pas après : sans ce
 * nettoyage, les tests suivants (transaction annulée de RefreshDatabase) trouveraient leurs lignes.
 * Laravel appelle tearDownTruncatesTablesAfterEach() avant de détruire l'application, après le
 * tearDown() propre à la classe de test.
 */
trait TruncatesTablesAfterEach
{
    protected function tearDownTruncatesTablesAfterEach(): void
    {
        Schema::disableForeignKeyConstraints();

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if ($table !== 'migrations') {
                DB::table($table)->truncate();
            }
        }

        Schema::enableForeignKeyConstraints();
    }
}
