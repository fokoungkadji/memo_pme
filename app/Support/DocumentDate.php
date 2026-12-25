<?php

namespace App\Support;

use App\Enums\DocumentDateSource;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Date d'un document et son origine : celle saisie par l'utilisateur, sinon celle trouvée dans
 * le texte (DocumentDateDetector), sinon le jour du dépôt (fuseau d'affichage). Sert au prompt
 * (privilégier l'information la plus récente), à la page du document et à l'API.
 */
final readonly class DocumentDate
{
    public function __construct(
        public CarbonImmutable $date,
        public DocumentDateSource $source,
    ) {}

    public static function resolve(?CarbonInterface $userDate, ?CarbonInterface $detectedDate, ?CarbonInterface $uploadedAt): ?self
    {
        return match (true) {
            $userDate !== null => new self(CarbonImmutable::instance($userDate)->startOfDay(), DocumentDateSource::User),
            $detectedDate !== null => new self(CarbonImmutable::instance($detectedDate)->startOfDay(), DocumentDateSource::Text),
            $uploadedAt !== null => new self(
                CarbonImmutable::instance($uploadedAt)->timezone((string) config('app.display_timezone'))->startOfDay(),
                DocumentDateSource::Upload,
            ),
            default => null,
        };
    }

    /**
     * « 9 mars 2026 », « 1er mars 2026 » (Carbon traduit les mois sans l'extension intl).
     */
    public function label(): string
    {
        $day = $this->date->day === 1 ? '1er' : (string) $this->date->day;

        return $day.' '.$this->date->locale('fr')->translatedFormat('F Y');
    }
}
