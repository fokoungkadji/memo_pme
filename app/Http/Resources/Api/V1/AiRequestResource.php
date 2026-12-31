<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\MessageStatus;
use App\Models\AiRequest;
use Illuminate\Http\Request;

/**
 * Requête IA de l'historique (table `ai_requests`, remplie par `AnswerRecorder`).
 * Le coût est une chaîne décimale en euros (6 décimales), construite depuis l'entier en micro-euros sans
 * passer par un nombre flottant. Les tokens sont vides si la réponse n'est pas allée au bout, et le coût
 * l'est quand il n'est pas calculable : ces trois champs valent alors null.
 *
 * `cost_status` : computed (tokens lus dans la réponse), estimated (tokens estimés à partir du texte),
 * no_price (aucun prix pour ce modèle), no_tokens (aucun token connu) ; null tant que le coût n'est pas calculé.
 *
 * `status` : completed, interrupted, failed, stopped ou not_found (« je ne trouve pas », docs/ai.md § 18), le même
 * vocabulaire que le statut d'une réponse du chat ; null pour une ligne antérieure aux statuts.
 *
 * @mixin AiRequest
 */
class AiRequestResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'model' => $this->model,
            'status' => $this->status === null ? null : MessageStatus::fromOutcome($this->status)->value,
            'input_tokens' => $this->input_tokens,
            'output_tokens' => $this->output_tokens,
            'estimated_cost' => $this->estimated_cost_micros === null ? null : $this->eurosFrom($this->estimated_cost_micros),
            'cost_status' => $this->cost_status?->value,
            'currency' => $this->currency,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * 14 micro-euros donnent « 0.000014 » : division entière et reste, aucun calcul flottant.
     */
    private function eurosFrom(int $micros): string
    {
        return sprintf('%d.%06d', intdiv($micros, 1_000_000), $micros % 1_000_000);
    }
}
