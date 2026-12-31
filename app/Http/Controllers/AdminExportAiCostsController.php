<?php

namespace App\Http\Controllers;

use App\Enums\ActivityAction;
use App\Services\ActivityLogger;
use App\Services\AiCostExporter;
use App\Services\AiCostFilterReader;
use App\Services\AiCostReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export CSV de la page « Coûts IA » (docs/ai.md § 28). Les critères viennent de l'adresse et sont lus par la
 * même classe que la page (`AiCostFilterReader`) : le fichier contient exactement ce que la page compte.
 *
 * Le Gate est redemandé ici en plus du middleware de la route. Le fichier contient des données personnelles
 * (identifiant et email) : chaque export est journalisé (administrateur et IP, ni filtres ni nombre de
 * lignes), avant l'envoi des données. Au-delà de la limite de lignes, l'export est refusé avec un message
 * sur la page, et rien n'est journalisé.
 */
class AdminExportAiCostsController extends Controller
{
    public const int REQUESTS_PER_MINUTE = 6;

    public function __invoke(
        Request $request,
        AiCostFilterReader $reader,
        AiCostReport $report,
        AiCostExporter $exporter,
        ActivityLogger $activityLogger,
    ): StreamedResponse|RedirectResponse {
        Gate::authorize('access-admin');

        $filters = $reader->readQuery($request->query())['filters'];
        $rowCount = $report->totals($filters)->requests;

        if ($exporter->isTooLarge($rowCount)) {
            return redirect()
                ->route('admin.ai-costs.index', $request->query())
                ->with(AiCostExporter::REFUSAL_FLASH_KEY, $exporter->refusalMessage($rowCount));
        }

        $activityLogger->record(ActivityAction::AdminAiCostsExported, $request->user());

        return response()->streamDownload(function () use ($exporter, $filters): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                return;
            }

            $exporter->write($output, $filters);
            fclose($output);
        }, $exporter->filename($filters), [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
