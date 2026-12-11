<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Time\RenderTeamRosterSheetPdfAction;
use App\Models\Tenant;
use App\Support\Checkmate\CheckmateMode;
use App\Support\Portal\WorkerDeviceSession;
use App\Support\Time\TimeModuleAccess;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PDF van het teamrooster-maandblad voor de aangemelde uitvoerder. De link
 * is ondertekend door het portaal (locatie was toegelaten voor die
 * uitvoerder); hier enkel nog de toestelsessie en de tenantinstelling.
 */
class TeamRosterSheetPdfController
{
    public function __invoke(
        RenderTeamRosterSheetPdfAction $render,
        int $tenant,
        int $location,
        string $month,
        string $locale,
    ): StreamedResponse {
        abort_unless(in_array($locale, (array) config('locales.portal', []), true), 404);

        $worker = WorkerDeviceSession::rememberedWorkerForTenant($tenant);
        abort_unless($worker !== null, 403);

        $tenantModel = Tenant::query()->find($tenant);
        abort_unless(
            $tenantModel !== null
                && $tenantModel->time_team_roster
                && TimeModuleAccess::rosterEnabled($tenantModel)
                && ! CheckmateMode::isActive($tenantModel),
            404,
        );

        try {
            $pdf = $render->handle($tenant, $location, $month.'-01', $locale);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        return Storage::disk($pdf->disk)->response(
            $pdf->path,
            $pdf->filename,
            ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store'],
            'inline',
        );
    }
}
