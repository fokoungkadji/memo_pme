<?php

namespace App\Support;

use App\Models\User;

/**
 * L'acheteur tel qu'il était au moment de l'achat (colonne `purchases.billing_snapshot`).
 * La facture, émise ensuite par un job, se lit ici et non dans le compte du jour.
 *
 * @phpstan-import-type StoredAddress from PostalAddress
 *
 * @phpstan-type StoredBuyer array{
 *     name: string,
 *     email: string,
 *     company_name: string|null,
 *     siren: string|null,
 *     vat_number: string|null,
 *     address: StoredAddress|null,
 * }
 */
final readonly class BuyerSnapshot
{
    public function __construct(
        public string $name,
        public string $email,
        public ?string $companyName = null,
        public ?string $siren = null,
        public ?string $vatNumber = null,
        public ?PostalAddress $address = null,
    ) {}

    /**
     * Sans adresse complète (abonné qui n'en a jamais saisi), seuls le nom et l'email sont
     * figés : la facture reste un PDF simple.
     */
    public static function fromUser(User $user): self
    {
        if (! $user->hasBillingAddress()) {
            return new self($user->name, $user->email);
        }

        return new self(
            name: $user->name,
            email: $user->email,
            companyName: $user->billing_company_name,
            siren: $user->billing_siren,
            vatNumber: $user->billing_vat_number,
            address: new PostalAddress(
                (string) $user->billing_street,
                (string) $user->billing_postal_code,
                (string) $user->billing_city,
                (string) $user->billing_country,
            ),
        );
    }

    /**
     * @param  StoredBuyer  $stored
     */
    public static function fromArray(array $stored): self
    {
        return new self(
            name: $stored['name'],
            email: $stored['email'],
            companyName: $stored['company_name'],
            siren: $stored['siren'],
            vatNumber: $stored['vat_number'],
            address: $stored['address'] === null ? null : PostalAddress::fromArray($stored['address']),
        );
    }

    /**
     * @return StoredBuyer
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'email' => $this->email,
            'company_name' => $this->companyName,
            'siren' => $this->siren,
            'vat_number' => $this->vatNumber,
            'address' => $this->address?->toArray(),
        ];
    }
}
