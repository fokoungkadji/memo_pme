<?php

namespace App\Support;

/**
 * Adresse postale structurée d'une facture (vendeur ou acheteur) : la facture électronique
 * demande la rue, le code postal, la ville et le code du pays séparément.
 *
 * @phpstan-type StoredAddress array{street: string, postal_code: string, city: string, country: string}
 */
final readonly class PostalAddress
{
    public function __construct(
        public string $street,
        public string $postalCode,
        public string $city,
        public string $countryCode,
    ) {}

    /**
     * @param  StoredAddress  $stored
     */
    public static function fromArray(array $stored): self
    {
        return new self($stored['street'], $stored['postal_code'], $stored['city'], $stored['country']);
    }

    /**
     * @return StoredAddress
     */
    public function toArray(): array
    {
        return [
            'street' => $this->street,
            'postal_code' => $this->postalCode,
            'city' => $this->city,
            'country' => $this->countryCode,
        ];
    }

    /**
     * Les lignes affichées, avec le nom du pays.
     *
     * @return list<string>
     */
    public function lines(): array
    {
        $country = (string) config('billing.countries.'.$this->countryCode, $this->countryCode);

        return [$this->street, $this->postalCode.' '.$this->city, $country];
    }
}
