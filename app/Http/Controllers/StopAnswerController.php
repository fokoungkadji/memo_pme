<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ChatStopSignal;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Bouton « Arrêter » du chat (docs/ai.md § 20) : pose le drapeau d'arrêt de la réponse en cours.
 *
 * La requête Livewire qui diffuse la réponse reste ouverte jusqu'à la fin : l'arrêt passe par une
 * seconde requête, qui n'écrit qu'un drapeau de cache propre au compte connecté et au jeton de
 * l'envoi. Rien n'est lu ni arrêté ici : c'est la réponse en cours qui le constate et s'arrête
 * proprement (requête réglée, texte partiel enregistré, place de la file rendue).
 */
class StopAnswerController extends Controller
{
    public const int REQUESTS_PER_MINUTE = 30;

    public function __invoke(Request $request, ChatStopSignal $signal): Response
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'regex:/\A[A-Za-z0-9]{16,64}\z/'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $signal->request($user, $validated['token']);

        return response()->noContent();
    }
}
