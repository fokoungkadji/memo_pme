<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pour les tests qui annulent puis rejouent des migrations : la structure de la base doit être la même
 * après qu'avant. Rejouer une ancienne migration peut défaire une plus récente (une liste de valeurs
 * d'enum redevient plus courte) : les tests suivants échouent alors loin de la cause, selon leur ordre.
 * Laravel appelle ces deux méthodes ; la vérification suit le tearDown() du test, qui rejoue les migrations.
 */
trait ChecksSchemaIsRestored
{
    /** @var array<string, list<string>> */
    private array $schemaBefore = [];

    protected function setUpChecksSchemaIsRestored(): void
    {
        $this->schemaBefore = $this->currentSchema();
    }

    protected function tearDownChecksSchemaIsRestored(): void
    {
        $this->assertSame($this->schemaBefore, $this->currentSchema(), 'Ce test laisse une structure différente : annuler aussi les migrations plus récentes des mêmes colonnes.');
    }

    /**
     * Lignes de définition de chaque table, triées : l'ordre des index peut changer sans conséquence.
     *
     * @return array<string, list<string>>
     */
    private function currentSchema(): array
    {
        $schema = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            $definition = (array) DB::selectOne('SHOW CREATE TABLE `'.$table.'`');
            $lines = explode("\n", (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', (string) $definition['Create Table']));
            $lines = array_map(fn (string $line): string => rtrim($line, ','), $lines);
            sort($lines);
            $schema[$table] = $lines;
        }

        return $schema;
    }
}
