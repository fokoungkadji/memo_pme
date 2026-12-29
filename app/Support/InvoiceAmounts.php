<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Montants d'une facture, en centimes (entiers) : jamais de nombre décimal, donc aucune
 * erreur d'arrondi. Les prix du catalogue sont des prix TTC : on en déduit le HT, puis
 * la TVA par différence, si bien que HT + TVA = TTC exactement.
 *
 * Le taux est en points de base (2000 = 20 %).
 */
final readonly class InvoiceAmounts
{
    private const int BASIS_POINTS = 10000;

    private function __construct(
        public int $subtotalCents,
        public int $vatCents,
        public int $totalCents,
        public int $vatRateBasisPoints,
    ) {}

    /**
     * Retrouve le HT à partir du TTC : TTC / (1 + taux), arrondi au centime le plus proche
     * (la demie vers le haut), en entiers seulement.
     */
    public static function fromGross(int $totalCents, int $vatRateBasisPoints): self
    {
        if ($totalCents < 0 || $vatRateBasisPoints < 0) {
            throw new InvalidArgumentException('Le montant et le taux de TVA ne peuvent pas être négatifs.');
        }

        $divisor = self::BASIS_POINTS + $vatRateBasisPoints;
        $subtotal = intdiv($totalCents * self::BASIS_POINTS + intdiv($divisor, 2), $divisor);

        return new self($subtotal, $totalCents - $subtotal, $totalCents, $vatRateBasisPoints);
    }

    /**
     * Relit des montants déjà figés dans une facture : aucun recalcul, pour qu'un changement
     * futur de l'algorithme ne modifie jamais une facture émise.
     */
    public static function fromStored(int $subtotalCents, int $vatCents, int $totalCents, int $vatRateBasisPoints): self
    {
        if ($subtotalCents + $vatCents !== $totalCents) {
            throw new InvalidArgumentException('Les montants de la facture ne sont pas cohérents : HT + TVA doit valoir le TTC.');
        }

        return new self($subtotalCents, $vatCents, $totalCents, $vatRateBasisPoints);
    }

    /**
     * EN 16931 calcule la TVA sur le HT : arrondi(HT × taux) doit redonner la TVA, sinon la
     * facture électronique ne tombe pas juste (docs/facturation.md, § 6).
     */
    public function matchesEn16931Rounding(): bool
    {
        $vat = intdiv($this->subtotalCents * $this->vatRateBasisPoints + intdiv(self::BASIS_POINTS, 2), self::BASIS_POINTS);

        return $vat === $this->vatCents;
    }

    /**
     * Taux affiché en français : « 20 % », « 5,5 % ».
     */
    public function vatRateLabel(): string
    {
        $whole = intdiv($this->vatRateBasisPoints, 100);
        $hundredths = $this->vatRateBasisPoints % 100;

        if ($hundredths === 0) {
            return $whole.' %';
        }

        return $whole.','.rtrim(str_pad((string) $hundredths, 2, '0', STR_PAD_LEFT), '0').' %';
    }
}
