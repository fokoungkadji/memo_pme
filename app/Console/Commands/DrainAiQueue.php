<?php

namespace App\Console\Commands;

use App\Ai\Queue\GenerationQueue;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;

/**
 * Vide la file des questions avant le rechargement de PHP-FPM (memo-deploy) : le rechargement
 * coupe net les requêtes en cours, donc les réponses du chat. La file refuse les nouvelles
 * questions (« réessayez dans une minute »), la commande attend que les questions en cours et
 * en attente finissent (`--wait` secondes au plus), puis rend la main. Elle réussit toujours :
 * un déploiement ne doit pas échouer parce qu'une réponse dure. `--release` rouvre la file ;
 * sinon, elle rouvre seule après l'attente + GenerationQueue::DRAIN_FLAG_MARGIN_SECONDS.
 */
#[Signature('ai:drain {--wait=180 : Attente maximale, en secondes} {--release : Rouvrir la file}')]
#[Description('Ferme la file des questions et attend la fin de celles en cours (avant un rechargement de PHP-FPM)')]
class DrainAiQueue extends Command
{
    private const int MAX_WAIT_SECONDS = 600;

    public function handle(): int
    {
        $queue = GenerationQueue::fromConfig();

        if ($this->option('release')) {
            $queue->stopDraining();
            $this->info('File rouverte.');

            return self::SUCCESS;
        }

        $wait = min(self::MAX_WAIT_SECONDS, max(0, (int) $this->option('wait')));
        $queue->startDraining($wait);
        $startedAt = now();

        while (true) {
            $snapshot = $queue->snapshot();
            $remaining = $snapshot['running'] + $snapshot['waiting'];
            $elapsed = (int) $startedAt->diffInSeconds(now());

            if ($remaining === 0) {
                $this->info("File vide après {$elapsed} s : nouvelles questions refusées jusqu’à la réouverture.");

                return self::SUCCESS;
            }

            if ($elapsed >= $wait) {
                $this->warn(trans_choice(
                    ':count question encore en cours après :seconds s : elle sera coupée.|:count questions encore en cours après :seconds s : elles seront coupées.',
                    $remaining,
                    ['seconds' => $wait],
                ));

                return self::SUCCESS;
            }

            Sleep::for(1)->second();
        }
    }
}
