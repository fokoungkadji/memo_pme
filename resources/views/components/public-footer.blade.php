@props(['theme'])

{{--
    Pied de page public : vendeur fictif (config/billing.php) et mention de démonstration.
    Les liens légaux n'apparaissent que si leur route existe (pages de la tâche 14.2) :
    aucun lien mort entre-temps.
--}}
@php
    $legalLinks = array_filter([
        'legal.notice' => 'Mentions légales',
        'legal.terms' => 'Conditions générales de vente',
        'legal.privacy' => 'Politique de confidentialité',
        'legal.cookies' => 'Cookies',
    ], fn (string $routeName): bool => \Illuminate\Support\Facades\Route::has($routeName), ARRAY_FILTER_USE_KEY);
@endphp

<footer class="border-t border-line bg-surface">
    <div class="mx-auto flex w-full max-w-5xl flex-col gap-4 px-4 py-8 text-sm text-muted sm:flex-row sm:items-center sm:justify-between sm:px-6">
        <div class="min-w-0">
            <p class="font-medium text-ink-soft">{{ config('billing.seller.name') }}</p>
            <p class="mt-1">Projet de démonstration&nbsp;: aucune vente réelle, aucun paiement prélevé.</p>
        </div>

        @if ($legalLinks !== [])
            <nav aria-label="Informations légales">
                <ul class="flex flex-wrap gap-x-4">
                    @foreach ($legalLinks as $routeName => $label)
                        <li><a href="{{ route($routeName) }}" class="link inline-flex min-h-11 items-center">{{ $label }}</a></li>
                    @endforeach
                </ul>
            </nav>
        @endif

        <x-theme-picker :theme="$theme" variant="compact" standalone class="shrink-0" />
    </div>
</footer>
