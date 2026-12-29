@props(['purchase', 'admin' => false])

{{--
    Facture d'un achat : rien tant que l'achat n'est pas payé ; « Facture en cours de préparation »
    tant que le PDF n'est pas prêt (job en file, ou génération en échec : la commande
    `billing:generate-missing-invoices` la reprend) ; sinon le numéro et le bouton de téléchargement.
    L'achat doit arriver avec sa relation `invoice` chargée (pas de requête par ligne).
    Un second bouton donne le XML de la facture électronique, si elle en a un.
    Avec `admin`, le lien passe par la route de l'espace d'administration (téléchargement journalisé).
--}}
@php
    $invoice = $purchase->invoice;
    $isReady = $invoice !== null && $invoice->pdf_path !== null;
    $url = $admin ? route('admin.purchases.invoice', $purchase) : route('credits.invoice', $purchase);
    $xmlUrl = $admin ? route('admin.purchases.invoice.xml', $purchase) : route('credits.invoice.xml', $purchase);
@endphp

@if ($purchase->status === \App\Enums\PaymentStatus::Paid)
    @if ($isReady)
        <div {{ $attributes->class(['flex flex-wrap items-center gap-x-3 gap-y-2']) }}>
            <p class="text-xs text-muted">Facture <span class="font-medium tabular-nums text-ink">{{ $invoice->number }}</span></p>
            <x-button size="sm" variant="secondary" :href="$url">
                <x-icon name="arrow-down-tray" size="size-4" />
                Télécharger la facture<span class="sr-only"> {{ $invoice->number }}</span>
            </x-button>
            @if ($invoice->xml_path !== null)
                <x-button size="sm" variant="secondary" :href="$xmlUrl">
                    <x-icon name="arrow-down-tray" size="size-4" />
                    <span class="sr-only">Télécharger la facture électronique {{ $invoice->number }} au format </span>XML
                </x-button>
            @endif
        </div>
    @else
        <div {{ $attributes->class(['flex items-center']) }}>
            <x-badge tone="neutral" :dot="false">
                <x-icon name="clock" size="size-3.5" />
                Facture en cours de préparation
            </x-badge>
        </div>
    @endif
@endif
