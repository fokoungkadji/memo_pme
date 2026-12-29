<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Services\AdminStatistics;
use App\Services\AiCostFilterReader;
use App\Services\AiCostReport;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Tableau de bord de l'administration : statistiques globales. Le coût IA des 30 derniers jours est
 * celui de la page « Coûts IA » ouverte sans filtre. Les achats viennent de la tâche 15.
 */
#[Layout('components.layouts.app')]
#[Title('Administration')]
class Dashboard extends Component
{
    use AuthorizesAdmin;

    public function render(): View
    {
        $statistics = app(AdminStatistics::class);

        return view('livewire.admin.dashboard', [
            'users' => $statistics->users(),
            'documents' => $statistics->documents(),
            'activity' => $statistics->recentActivity(),
            'security' => $statistics->security(),
            'purchases' => $statistics->purchases(),
            'aiCosts' => app(AiCostReport::class)->totals(app(AiCostFilterReader::class)->readQuery([])['filters']),
        ]);
    }
}
