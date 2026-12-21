{{-- Accueil provisoire, en attendant la page d'accueil de la tâche 14. --}}
<x-layouts.guest :title="'Accueil'">
    @if (session('status'))
        <div role="status" class="mb-4 rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif

    <h1 class="text-xl font-semibold">Posez vos questions à vos propres documents</h1>
    <p class="mt-2 text-sm text-slate-600">
        {{ config('app.name') }} est l’assistant documentaire des PME : déposez vos procédures, contrats et devis, puis interrogez-les en langage naturel. Les réponses viennent uniquement de vos documents.
    </p>

    <div class="mt-6 flex flex-col gap-3 sm:flex-row">
        @auth
            <a href="{{ route('documents.index') }}"
               class="inline-flex items-center justify-center rounded-md bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                Accéder à mes documents
            </a>
        @else
            <a href="{{ route('login') }}"
               class="inline-flex items-center justify-center rounded-md bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                Se connecter
            </a>
            <a href="{{ route('register') }}"
               class="inline-flex items-center justify-center rounded-md border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                Créer un compte
            </a>
        @endauth
    </div>
</x-layouts.guest>
