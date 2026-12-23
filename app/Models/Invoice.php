<?php

namespace App\Models;

use App\Exceptions\ImmutableInvoiceException;
use App\Support\InvoiceData;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Facture émise pour un achat payé (tâche 16). Aucun champ n'est assignable en masse : le
 * serveur l'écrit en entier à la création (`InvoiceService::issue()`, `forceFill`), puis
 * seuls `pdf_path`, `xml_path` et `emailed_at` peuvent encore changer : une facture est immuable.
 *
 * @property string $number
 * @property Carbon $issued_at
 * @property int $subtotal_cents
 * @property int $vat_cents
 * @property int $total_cents
 * @property int $vat_rate_bp
 * @property string $currency
 * @property array<string, mixed> $data
 * @property string|null $pdf_path
 * @property string|null $xml_path
 * @property Carbon|null $emailed_at
 * @property int $email_attempts
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    /**
     * Colonnes qui peuvent changer après l'émission (les fichiers produits ensuite, la date
     * d'envoi de l'email et le nombre d'essais d'envoi), avec la date de dernière mise à jour.
     *
     * @var list<string>
     */
    private const array MUTABLE_COLUMNS = ['pdf_path', 'xml_path', 'emailed_at', 'email_attempts', 'updated_at'];

    protected static function booted(): void
    {
        static::updating(function (Invoice $invoice): void {
            $refused = array_values(array_diff(array_keys($invoice->getDirty()), self::MUTABLE_COLUMNS));

            if ($refused !== []) {
                throw ImmutableInvoiceException::forColumns($refused);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'emailed_at' => 'datetime',
            'data' => 'array',
        ];
    }

    /**
     * La copie figée des informations de la facture : ce qu'affichent le PDF et l'email, et
     * ce que lira la facture électronique (tâche 23).
     */
    public function invoiceData(): InvoiceData
    {
        /** @var array{number: string, issued_at: string, sold_at: string, seller: array{name: string, address_lines: list<string>, siren: string, vat_number: string, email: string}, customer: array{name: string, email: string}, line: array{designation: string, quantity: int, unit_price_cents: int}, amounts: array{subtotal_cents: int, vat_cents: int, total_cents: int, vat_rate_bp: int}, currency: string, payment_method: string} $stored */
        $stored = $this->data;

        return InvoiceData::fromArray($stored);
    }

    /**
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }
}
