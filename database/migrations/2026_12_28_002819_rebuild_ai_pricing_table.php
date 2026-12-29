<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Date d'effet de la grille initiale : le début de l'année, pour que les requêtes déjà
     * enregistrées (tâche 22.5) trouvent un prix en vigueur à leur date.
     */
    private const string INITIAL_EFFECTIVE_FROM = '2026-01-01 00:00:00';

    /**
     * Grille initiale, en micro-euros pour un million de tokens (valeurs entières, jamais de
     * décimales). Estimation, pas une facture : le coût de calcul d'une VM louée de taille comparable
     * (hypothèse de 20 € par mois, soit environ 7,7 µ€ par seconde, machine occupée à 100 %) divisé
     * par les débits mesurés sur la VM de production (tâches 18.1 et 20.8) :
     *   - lecture du prompt, environ 18 tokens par seconde : 7,7 / 18 = 0,43 € le million ;
     *   - écriture de la réponse, environ 5 tokens par seconde : 7,7 / 5 = 1,54 € le million ;
     *   - qwen2.5:1.5b, mesuré deux fois plus rapide (tâche 18.1) : la moitié.
     * Le détail est dans docs/ai.md ; la grille se modifie ensuite sans toucher au code.
     *
     * @var array<string, array{int, int}>
     */
    private const array INITIAL_PRICES = [
        'llama3.2' => [430_000, 1_540_000],
        'qwen2.5:1.5b' => [215_000, 770_000],
    ];

    /**
     * Run the migrations.
     *
     * L'ancienne table `ai_pricing` (un seul prix par modèle, en décimaux, jamais utilisée) est
     * remplacée : la grille garde l'historique (modifier un prix ajoute une ligne, l'ancienne reste),
     * chaque ligne a une date d'effet et les montants sont des entiers.
     */
    public function up(): void
    {
        Schema::dropIfExists('ai_pricing');

        Schema::create('ai_pricing', function (Blueprint $table) {
            $table->id();
            $table->string('model');
            $table->unsignedInteger('input_price_micros');
            $table->unsignedInteger('output_price_micros');
            $table->char('currency', 3)->default('EUR');
            $table->timestamp('effective_from');
            $table->timestamps();

            $table->index(['model', 'effective_from']);
        });

        $now = now();

        foreach (self::INITIAL_PRICES as $model => [$input, $output]) {
            DB::table('ai_pricing')->insert([
                'model' => $model,
                'input_price_micros' => $input,
                'output_price_micros' => $output,
                'currency' => 'EUR',
                'effective_from' => self::INITIAL_EFFECTIVE_FROM,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     *
     * Rétablit l'ancienne table : un seul prix par modèle (le plus récent), en euros pour un million de tokens.
     */
    public function down(): void
    {
        $latest = DB::table('ai_pricing')->orderBy('effective_from')->orderBy('id')->get()->keyBy('model');

        Schema::dropIfExists('ai_pricing');

        Schema::create('ai_pricing', function (Blueprint $table) {
            $table->id();
            $table->string('model')->unique();
            $table->decimal('input_price_per_million', 12, 6);
            $table->decimal('output_price_per_million', 12, 6);
            $table->char('currency', 3)->default('EUR');
            $table->timestamps();
        });

        foreach ($latest as $row) {
            DB::table('ai_pricing')->insert([
                'model' => $row->model,
                'input_price_per_million' => $row->input_price_micros / 1_000_000,
                'output_price_per_million' => $row->output_price_micros / 1_000_000,
                'currency' => $row->currency,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
        }
    }
};
