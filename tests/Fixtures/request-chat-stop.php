<?php

/*
 * Processus PHP qui demande l'arrêt d'une réponse du chat (ChatStopSignalTest).
 *
 * Usage : php tests/Fixtures/request-chat-stop.php <identifiant du compte> <jeton>
 *
 * Il pose le drapeau par `ChatStopSignal`, avec le cache choisi par SON environnement (`CACHE_STORE`),
 * comme le ferait un autre processus PHP-FPM en production. Écrit « DONE » une fois le drapeau posé.
 */

use App\Models\User;
use App\Support\ChatStopSignal;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$user = User::query()->findOrFail((int) ($argv[1] ?? 0));

app(ChatStopSignal::class)->request($user, (string) ($argv[2] ?? ''));

fwrite(STDOUT, "DONE\n");
