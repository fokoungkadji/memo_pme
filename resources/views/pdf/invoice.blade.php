@php
    use App\Support\Money;
    use App\Support\PdfText;

    $timezone = config('app.display_timezone');
    $issuedOn = $invoice->issuedAt->timezone($timezone)->format('d/m/Y');
    $soldOn = $invoice->soldAt->timezone($timezone)->format('d/m/Y');
    $money = fn (int $cents): string => Money::format($cents, $invoice->currency);
    // La police du PDF n'a pas d'emoji : ils deviennent « ? » (App\Support\PdfText).
    // Le rendu du PDF fournit une version qui connaît aussi les caractères absents de la police.
    $text ??= PdfText::clean(...);
    // Mention figée avec la facture ; les plus anciennes lisent la configuration.
    $notice = $invoice->note ?? config('billing.invoices.demo_notice');
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Facture {{ $invoice->number }}</title>
    {{-- Un PDF n'a ni mode sombre ni variables CSS : les couleurs du thème clair sont écrites ici. --}}
    <style>
        @page { margin: 36px 42px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1b2426; line-height: 1.5; }
        table { width: 100%; border-collapse: collapse; }
        th, td { vertical-align: top; }
        h1 { font-size: 20px; margin: 0; color: #1d5c6b; letter-spacing: 1px; }
        h2 { font-size: 9px; margin: 0 0 4px; color: #56636a; text-transform: uppercase; letter-spacing: 1px; }
        .notice { border: 2px solid #1d5c6b; background: #e3eef0; padding: 8px 12px; text-align: center; font-size: 11px; font-weight: bold; margin-bottom: 22px; }
        .brand { font-size: 22px; font-weight: bold; color: #1d5c6b; }
        .muted { color: #56636a; }
        .right { text-align: right; }
        .parties { margin: 26px 0; }
        .parties td { width: 50%; padding-right: 20px; }
        @isset($wrapLongWords)
            {{-- Un nom ou une adresse email sans espace passe à la ligne au lieu de sortir de la page. --}}
            .parties td { overflow-wrap: anywhere; }
        @endisset
        .lines th { background: #1d5c6b; color: #ffffff; padding: 7px 8px; text-align: left; font-size: 9px; }
        .lines th.right { text-align: right; }
        .lines td { padding: 9px 8px; border-bottom: 1px solid #d7dedf; }
        .totals { width: 46%; margin: 16px 0 0 54%; }
        .totals td { padding: 5px 8px; }
        .totals .grand td { border-top: 2px solid #1d5c6b; font-size: 12px; font-weight: bold; color: #1d5c6b; padding-top: 8px; }
        .payment { margin-top: 28px; padding: 10px 12px; border: 1px solid #d7dedf; }
        .footer { margin-top: 36px; padding-top: 8px; border-top: 1px solid #d7dedf; font-size: 8px; color: #56636a; text-align: center; }
    </style>
</head>
<body>
    <div class="notice">{{ $notice }}</div>

    <table>
        <tr>
            <td>
                <div class="brand">{{ $text($invoice->sellerName) }}</div>
            </td>
            <td class="right">
                <h1>FACTURE</h1>
                <div><strong>N° {{ $invoice->number }}</strong></div>
                <div class="muted">Date d’émission : {{ $issuedOn }}</div>
            </td>
        </tr>
    </table>

    <table class="parties">
        <tr>
            <td>
                <h2>Vendeur</h2>
                <strong>{{ $text($invoice->sellerName) }}</strong><br>
                @foreach ($invoice->sellerAddressLines as $line)
                    {{ $text($line) }}<br>
                @endforeach
                SIREN : {{ $invoice->sellerSiren }}<br>
                TVA : {{ $invoice->sellerVatNumber }}
            </td>
            <td>
                <h2>Client</h2>
                <strong>{{ $text($invoice->customerName) }}</strong><br>
                @if ($invoice->customerContactName !== null)
                    {{ $text($invoice->customerContactName) }}<br>
                @endif
                @foreach ($invoice->customerAddress?->lines() ?? [] as $line)
                    {{ $text($line) }}<br>
                @endforeach
                @if ($invoice->customerSiren !== null)
                    SIREN : {{ $invoice->customerSiren }}<br>
                @endif
                @if ($invoice->customerVatNumber !== null)
                    TVA : {{ $invoice->customerVatNumber }}<br>
                @endif
                {{ $text($invoice->customerEmail) }}
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th>Désignation</th>
                <th class="right">Quantité</th>
                <th class="right">Prix unitaire HT</th>
                <th class="right">TVA</th>
                <th class="right">Total TTC</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    {{ $text($invoice->designation) }}
                    @if ($invoice->periodStartsAt !== null && $invoice->periodEndsAt !== null)
                        <div class="muted">Période : du {{ $invoice->periodStartsAt->timezone($timezone)->format('d/m/Y') }} au {{ $invoice->periodEndsAt->timezone($timezone)->format('d/m/Y') }}</div>
                    @endif
                </td>
                <td class="right">{{ $invoice->quantity }}</td>
                <td class="right">{{ $money($invoice->unitPriceCents) }}</td>
                <td class="right">{{ $invoice->amounts->vatRateLabel() }}</td>
                <td class="right">{{ $money($invoice->amounts->totalCents) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td>Total HT</td>
            <td class="right">{{ $money($invoice->amounts->subtotalCents) }}</td>
        </tr>
        <tr>
            <td>TVA ({{ $invoice->amounts->vatRateLabel() }})</td>
            <td class="right">{{ $money($invoice->amounts->vatCents) }}</td>
        </tr>
        <tr class="grand">
            <td>Total TTC</td>
            <td class="right">{{ $money($invoice->amounts->totalCents) }}</td>
        </tr>
    </table>

    <div class="payment">
        <strong>Mode de paiement :</strong> {{ $invoice->paymentMethod }}<br>
        <strong>Date de la vente :</strong> {{ $soldOn }}<br>
        <strong>Statut :</strong> payée
    </div>

    <div class="footer">
        {{ $text($invoice->sellerName) }} · {{ $text($invoice->sellerEmail) }}<br>
        {{ $notice }}
    </div>
</body>
</html>
