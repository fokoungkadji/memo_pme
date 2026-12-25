<?php

namespace App\Http\Resources\Api\V1;

use App\Models\AiRequest;
use Illuminate\Http\Request;

/**
 * Requête IA de l'historique (table `ai_requests`, remplie à partir de la tâche 20.4).
 * Le coût est une chaîne décimale (6 décimales) : un nombre flottant le déformerait. Les tokens
 * sont vides si la réponse n'est pas allée au bout, et le coût l'est tant que la tâche 22 ne le
 * calcule pas : ces trois champs valent alors null.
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
            'input_tokens' => $this->input_tokens,
            'output_tokens' => $this->output_tokens,
            'estimated_cost' => $this->estimated_cost === null ? null : (string) $this->estimated_cost,
            'currency' => $this->currency,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
