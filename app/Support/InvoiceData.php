<?php

namespace App\Support;

use App\Enums\PaymentStatus;
use App\Enums\PurchaseType;
use App\Models\Purchase;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Tout ce qu'une facture affiche, rassemblé en un seul objet : vendeur, client,
 * désignation, quantité, prix, TVA, totaux, mode de paiement et dates.
 *
 * C'est la copie figée enregistrée avec la facture (colonne `invoices.data`) : le PDF, l'email et,
 * à la tâche 23, la facture électronique XML se lisent tous ici, jamais dans l'utilisateur ou la
 * configuration du jour. Les montants sont en centimes (entiers). Un abonnement porte en plus
 * la période facturée ; les factures émises avant son ajout n'ont pas la clé `period`.
 *
 * @phpstan-type StoredInvoiceData array{
 *     number: string,
 *     issued_at: string,
 *     sold_at: string,
 *     seller: array{name: string, address_lines: list<string>, siren: string, vat_number: string, email: string},
 *     customer: array{name: string, email: string},
 *     line: array{designation: string, quantity: int, unit_price_cents: int},
 *     amounts: array{subtotal_cents: int, vat_cents: int, total_cents: int, vat_rate_bp: int},
 *     currency: string,
 *     payment_method: string,
 *     period?: array{starts_at: string, ends_at: string}|null,
 * }
 */
final readonly class InvoiceData
{
    /**
     * @param  list<string>  $sellerAddressLines
     */
    public function __construct(
        public string $number,
        public CarbonImmutable $issuedAt,
        public CarbonImmutable $soldAt,
        public string $sellerName,
        public array $sellerAddressLines,
        public string $sellerSiren,
        public string $sellerVatNumber,
        public string $sellerEmail,
        public string $customerName,
        public string $customerEmail,
        public string $designation,
        public int $quantity,
        public int $unitPriceCents,
        public InvoiceAmounts $amounts,
        public string $currency,
        public string $paymentMethod,
        public ?CarbonImmutable $periodStartsAt = null,
        public ?CarbonImmutable $periodEndsAt = null,
    ) {}

    /**
     * Copie, à l'instant de la facture, des informations du moment : la configuration
     * (vendeur, TVA), le compte du client et l'achat payé.
     */
    public static function fromPurchase(Purchase $purchase, string $number, CarbonInterface $issuedAt): self
    {
        $user = $purchase->user;

        if ($user === null || $purchase->paid_at === null) {
            throw new InvalidArgumentException('Une facture demande un achat payé dont le compte existe encore.');
        }

        $amounts = InvoiceAmounts::fromGross($purchase->amount_cents, (int) config('billing.vat_rate_bp'));
        $period = self::billedPeriod($purchase);

        /** @var list<string> $addressLines */
        $addressLines = array_values(array_map(strval(...), (array) config('billing.seller.address_lines')));

        return new self(
            number: $number,
            issuedAt: CarbonImmutable::instance($issuedAt),
            soldAt: CarbonImmutable::instance($purchase->paid_at),
            sellerName: (string) config('billing.seller.name'),
            sellerAddressLines: $addressLines,
            sellerSiren: (string) config('billing.seller.siren'),
            sellerVatNumber: (string) config('billing.seller.vat_number'),
            sellerEmail: (string) config('billing.seller.email'),
            customerName: $user->name,
            customerEmail: $user->email,
            designation: $purchase->label,
            quantity: 1,
            unitPriceCents: $amounts->subtotalCents,
            amounts: $amounts,
            currency: $purchase->currency,
            paymentMethod: (string) config('billing.invoices.payment_method'),
            periodStartsAt: $period[0] ?? null,
            periodEndsAt: $period[1] ?? null,
        );
    }

    /**
     * Période facturée d'un abonnement : elle finit à `expires_at` (fin de la période
     * payée). Un renouvellement commence là où finissait la période précédente du compte,
     * et non à l'heure où la tâche planifiée l'a payé (souvent après cette fin). Sans
     * période précédente dans le mois qui précède le paiement (premier abonnement, ou
     * reprise après une interruption), la période commence au paiement.
     *
     * @return array{CarbonImmutable, CarbonImmutable}|null
     */
    private static function billedPeriod(Purchase $purchase): ?array
    {
        if ($purchase->type !== PurchaseType::Subscription || $purchase->expires_at === null || $purchase->paid_at === null) {
            return null;
        }

        $paidAt = CarbonImmutable::instance($purchase->paid_at);
        $previousEnd = $purchase->user_id === null ? null : Purchase::query()
            ->where('user_id', $purchase->user_id)
            ->where('type', PurchaseType::Subscription)
            ->where('status', PaymentStatus::Paid)
            ->whereKeyNot($purchase->getKey())
            ->where('expires_at', '<=', $paidAt)
            ->where('expires_at', '>', $paidAt->subMonthsNoOverflow((int) config('billing.subscription.period_months')))
            ->max('expires_at');

        $start = is_string($previousEnd) ? CarbonImmutable::parse($previousEnd, 'UTC') : $paidAt;

        return [$start, CarbonImmutable::instance($purchase->expires_at)];
    }

    /**
     * @param  StoredInvoiceData  $stored
     */
    public static function fromArray(array $stored): self
    {
        return new self(
            number: $stored['number'],
            issuedAt: CarbonImmutable::parse($stored['issued_at']),
            soldAt: CarbonImmutable::parse($stored['sold_at']),
            sellerName: $stored['seller']['name'],
            sellerAddressLines: $stored['seller']['address_lines'],
            sellerSiren: $stored['seller']['siren'],
            sellerVatNumber: $stored['seller']['vat_number'],
            sellerEmail: $stored['seller']['email'],
            customerName: $stored['customer']['name'],
            customerEmail: $stored['customer']['email'],
            designation: $stored['line']['designation'],
            quantity: $stored['line']['quantity'],
            unitPriceCents: $stored['line']['unit_price_cents'],
            amounts: InvoiceAmounts::fromStored(
                $stored['amounts']['subtotal_cents'],
                $stored['amounts']['vat_cents'],
                $stored['amounts']['total_cents'],
                $stored['amounts']['vat_rate_bp'],
            ),
            currency: $stored['currency'],
            paymentMethod: $stored['payment_method'],
            periodStartsAt: isset($stored['period']) ? CarbonImmutable::parse($stored['period']['starts_at']) : null,
            periodEndsAt: isset($stored['period']) ? CarbonImmutable::parse($stored['period']['ends_at']) : null,
        );
    }

    /**
     * @return StoredInvoiceData
     */
    public function toArray(): array
    {
        return [
            'number' => $this->number,
            'issued_at' => $this->issuedAt->toIso8601String(),
            'sold_at' => $this->soldAt->toIso8601String(),
            'seller' => [
                'name' => $this->sellerName,
                'address_lines' => $this->sellerAddressLines,
                'siren' => $this->sellerSiren,
                'vat_number' => $this->sellerVatNumber,
                'email' => $this->sellerEmail,
            ],
            'customer' => ['name' => $this->customerName, 'email' => $this->customerEmail],
            'line' => [
                'designation' => $this->designation,
                'quantity' => $this->quantity,
                'unit_price_cents' => $this->unitPriceCents,
            ],
            'amounts' => [
                'subtotal_cents' => $this->amounts->subtotalCents,
                'vat_cents' => $this->amounts->vatCents,
                'total_cents' => $this->amounts->totalCents,
                'vat_rate_bp' => $this->amounts->vatRateBasisPoints,
            ],
            'currency' => $this->currency,
            'payment_method' => $this->paymentMethod,
            'period' => $this->periodStartsAt === null || $this->periodEndsAt === null ? null : [
                'starts_at' => $this->periodStartsAt->toIso8601String(),
                'ends_at' => $this->periodEndsAt->toIso8601String(),
            ],
        ];
    }
}
