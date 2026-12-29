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
 * Les données de la facture électronique (adresses structurées, identifiants de l'acheteur, note,
 * code de paiement) sont facultatives : une facture qui ne les a pas est relue et réécrite telle
 * quelle. Pour un client professionnel, la raison sociale est le nom de l'acheteur et la personne
 * devient le contact.
 *
 * @phpstan-import-type StoredAddress from PostalAddress
 *
 * @phpstan-type StoredInvoiceData array{
 *     number: string,
 *     issued_at: string,
 *     sold_at: string,
 *     seller: array{name: string, address_lines: list<string>, siren: string, vat_number: string, email: string, address?: StoredAddress},
 *     customer: array{name: string, email: string, contact_name?: string, address?: StoredAddress, siren?: string, vat_number?: string},
 *     line: array{designation: string, quantity: int, unit_price_cents: int},
 *     amounts: array{subtotal_cents: int, vat_cents: int, total_cents: int, vat_rate_bp: int},
 *     currency: string,
 *     payment_method: string,
 *     period?: array{starts_at: string, ends_at: string}|null,
 *     note?: string,
 *     payment_means_code?: string,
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
        public ?PostalAddress $sellerAddress = null,
        public ?string $note = null,
        public ?string $paymentMeansCode = null,
        public ?string $customerContactName = null,
        public ?PostalAddress $customerAddress = null,
        public ?string $customerSiren = null,
        public ?string $customerVatNumber = null,
    ) {}

    /**
     * Copie, à l'instant de la facture, de la configuration (vendeur, TVA) et de l'achat
     * payé. L'acheteur vient de la copie figée à l'achat ; un achat plus ancien n'en a pas
     * et ne prend que le nom et l'email du compte, jamais son adresse d'aujourd'hui.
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

        $buyer = $purchase->billing_snapshot !== null
            ? BuyerSnapshot::fromArray($purchase->billing_snapshot)
            : BuyerSnapshot::nameOnly($user);

        return new self(
            number: $number,
            issuedAt: CarbonImmutable::instance($issuedAt),
            soldAt: CarbonImmutable::instance($purchase->paid_at),
            sellerName: (string) config('billing.seller.name'),
            sellerAddressLines: $addressLines,
            sellerSiren: (string) config('billing.seller.siren'),
            sellerVatNumber: (string) config('billing.seller.vat_number'),
            sellerEmail: (string) config('billing.seller.email'),
            customerName: $buyer->companyName ?? $buyer->name,
            customerEmail: $buyer->email,
            designation: $purchase->label,
            quantity: 1,
            unitPriceCents: $amounts->subtotalCents,
            amounts: $amounts,
            currency: $purchase->currency,
            paymentMethod: (string) config('billing.invoices.payment_method'),
            periodStartsAt: $period[0] ?? null,
            periodEndsAt: $period[1] ?? null,
            sellerAddress: new PostalAddress(
                (string) config('billing.seller.street'),
                (string) config('billing.seller.postal_code'),
                (string) config('billing.seller.city'),
                (string) config('billing.seller.country_code'),
            ),
            note: (string) config('billing.invoices.demo_notice'),
            paymentMeansCode: (string) config('billing.invoices.payment_means_code'),
            customerContactName: $buyer->companyName === null ? null : $buyer->name,
            customerAddress: $buyer->address,
            customerSiren: $buyer->siren,
            customerVatNumber: $buyer->vatNumber,
        );
    }

    /**
     * Période facturée d'un abonnement, dernier jour inclus (EN 16931, BT-74) : elle finit la
     * veille du jour où `expires_at` tombe à Paris, car la période suivante commence ce jour-là.
     * La durée réelle de l'abonnement reste `expires_at`.
     *
     * Un renouvellement commence là où finissait la période précédente du compte, et non à
     * l'heure où la tâche planifiée l'a payé (souvent après cette fin) : il se reconnaît à sa
     * fin, une période exactement après la précédente. Un premier abonnement ou un
     * réabonnement commence au paiement.
     *
     * @return array{CarbonImmutable, CarbonImmutable}|null
     */
    private static function billedPeriod(Purchase $purchase): ?array
    {
        if ($purchase->type !== PurchaseType::Subscription || $purchase->expires_at === null || $purchase->paid_at === null) {
            return null;
        }

        $paidAt = CarbonImmutable::instance($purchase->paid_at);
        $endsAt = CarbonImmutable::instance($purchase->expires_at);
        $months = (int) config('billing.subscription.period_months');
        $previousEnd = $purchase->user_id === null ? null : Purchase::query()
            ->where('user_id', $purchase->user_id)
            ->where('type', PurchaseType::Subscription)
            ->where('status', PaymentStatus::Paid)
            ->whereKeyNot($purchase->getKey())
            ->where('expires_at', '<=', $paidAt)
            ->where('expires_at', '>', $paidAt->subMonthsNoOverflow($months))
            ->max('expires_at');

        $previousEnd = is_string($previousEnd) ? CarbonImmutable::parse($previousEnd, 'UTC') : null;
        $isRenewal = $previousEnd !== null && $previousEnd->addMonthsNoOverflow($months)->getTimestamp() === $endsAt->getTimestamp();
        $lastDay = $endsAt->setTimezone((string) config('app.display_timezone'))->subDay()->utc();

        return [$isRenewal ? $previousEnd : $paidAt, $lastDay];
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
            sellerAddress: isset($stored['seller']['address']) ? PostalAddress::fromArray($stored['seller']['address']) : null,
            note: $stored['note'] ?? null,
            paymentMeansCode: $stored['payment_means_code'] ?? null,
            customerContactName: $stored['customer']['contact_name'] ?? null,
            customerAddress: isset($stored['customer']['address']) ? PostalAddress::fromArray($stored['customer']['address']) : null,
            customerSiren: $stored['customer']['siren'] ?? null,
            customerVatNumber: $stored['customer']['vat_number'] ?? null,
        );
    }

    /**
     * @return StoredInvoiceData
     */
    public function toArray(): array
    {
        $sellerExtras = array_filter(['address' => $this->sellerAddress?->toArray()], fn (mixed $value): bool => $value !== null);
        $customerExtras = array_filter([
            'contact_name' => $this->customerContactName,
            'address' => $this->customerAddress?->toArray(),
            'siren' => $this->customerSiren,
            'vat_number' => $this->customerVatNumber,
        ], fn (mixed $value): bool => $value !== null);
        $extras = array_filter(
            ['note' => $this->note, 'payment_means_code' => $this->paymentMeansCode],
            fn (mixed $value): bool => $value !== null,
        );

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
                ...$sellerExtras,
            ],
            'customer' => ['name' => $this->customerName, 'email' => $this->customerEmail, ...$customerExtras],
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
            ...$extras,
        ];
    }
}
