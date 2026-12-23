<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Copie figée de la facture (tâche 16) : totaux en colonnes (centimes) et toutes les
        // informations affichées en JSON. Seuls pdf_path, xml_path et emailed_at changent ensuite.
        // Les colonnes sont d'abord ajoutées vides : une facture déjà présente (l'ancienne table
        // n'en recevait aucune, mais un jeu de données de démonstration a pu en créer) est remplie
        // depuis son achat, puis les colonnes deviennent obligatoires.
        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedInteger('subtotal_cents')->nullable()->after('issued_at');
            $table->unsignedInteger('vat_cents')->nullable()->after('subtotal_cents');
            $table->unsignedInteger('total_cents')->nullable()->after('vat_cents');
            $table->unsignedSmallInteger('vat_rate_bp')->nullable()->after('total_cents');
            $table->char('currency', 3)->default('EUR')->after('vat_rate_bp');
            $table->json('data')->nullable()->after('currency');
            $table->timestamp('emailed_at')->nullable()->after('xml_path');
            $table->unsignedTinyInteger('email_attempts')->default(0)->after('emailed_at');
        });

        $this->backfillExistingInvoices();

        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedInteger('subtotal_cents')->nullable(false)->after('issued_at')->change();
            $table->unsignedInteger('vat_cents')->nullable(false)->after('subtotal_cents')->change();
            $table->unsignedInteger('total_cents')->nullable(false)->after('vat_cents')->change();
            $table->unsignedSmallInteger('vat_rate_bp')->nullable(false)->after('total_cents')->change();
            $table->json('data')->nullable(false)->after('currency')->change();
        });

        // Compteur de numéros de facture : une ligne par année, verrouillée à chaque émission.
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
    }

    /**
     * Remplit la copie figée d'une facture existante depuis son achat et le compte de l'acheteur
     * (calcul écrit ici, sans classe de l'application : une migration ne doit pas changer avec le code).
     */
    private function backfillExistingInvoices(): void
    {
        $rateBasisPoints = (int) config('billing.vat_rate_bp');

        DB::table('invoices')
            ->join('purchases', 'purchases.id', '=', 'invoices.purchase_id')
            ->leftJoin('users', 'users.id', '=', 'purchases.user_id')
            ->select([
                'invoices.id', 'invoices.number', 'invoices.issued_at',
                'purchases.amount_cents', 'purchases.label', 'purchases.currency', 'purchases.paid_at',
                'users.name as user_name', 'users.email as user_email',
            ])
            ->orderBy('invoices.id')
            ->each(function (object $row) use ($rateBasisPoints): void {
                $total = (int) $row->amount_cents;
                $subtotal = intdiv($total * 10000 + intdiv(10000 + $rateBasisPoints, 2), 10000 + $rateBasisPoints);
                $issuedAt = CarbonImmutable::parse($row->issued_at, 'UTC');

                DB::table('invoices')->where('id', $row->id)->update([
                    'subtotal_cents' => $subtotal,
                    'vat_cents' => $total - $subtotal,
                    'total_cents' => $total,
                    'vat_rate_bp' => $rateBasisPoints,
                    'currency' => $row->currency,
                    'data' => json_encode([
                        'number' => $row->number,
                        'issued_at' => $issuedAt->toIso8601String(),
                        'sold_at' => CarbonImmutable::parse($row->paid_at ?? $row->issued_at, 'UTC')->toIso8601String(),
                        'seller' => [
                            'name' => (string) config('billing.seller.name'),
                            'address_lines' => array_values((array) config('billing.seller.address_lines')),
                            'siren' => (string) config('billing.seller.siren'),
                            'vat_number' => (string) config('billing.seller.vat_number'),
                            'email' => (string) config('billing.seller.email'),
                        ],
                        'customer' => ['name' => $row->user_name ?? 'Compte supprimé', 'email' => $row->user_email ?? ''],
                        'line' => ['designation' => $row->label, 'quantity' => 1, 'unit_price_cents' => $subtotal],
                        'amounts' => [
                            'subtotal_cents' => $subtotal,
                            'vat_cents' => $total - $subtotal,
                            'total_cents' => $total,
                            'vat_rate_bp' => $rateBasisPoints,
                        ],
                        'currency' => $row->currency,
                        'payment_method' => (string) config('billing.invoices.payment_method'),
                    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_sequences');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['subtotal_cents', 'vat_cents', 'total_cents', 'vat_rate_bp', 'currency', 'data', 'emailed_at', 'email_attempts']);
        });
    }
};
