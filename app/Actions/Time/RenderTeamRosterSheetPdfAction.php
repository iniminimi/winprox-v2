<?php

namespace App\Actions\Time;

use App\Data\Time\TeamRosterSheetPdf;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * PDF van het teamrooster-maandblad voor één locatie, maand en taal.
 * Eén bestand voor iedereen van die locatie. De bestandsnaam bevat een
 * vingerafdruk van de inhoud: zolang het rooster niet verandert, wordt er
 * niets opnieuw gerenderd; na een wijziging komt er een nieuw bestand en
 * verdwijnt het oude. Wordt klaargezet na publiceren en wijzigen, en
 * aangemaakt bij openen als het er nog niet is.
 */
class RenderTeamRosterSheetPdfAction
{
    public const DISK = 'local';

    public const DIRECTORY = 'team-sheets';

    public function __construct(private ListPublishedLocationRosterSheetAction $listSheet) {}

    public function handle(int $tenantId, int $locationId, string $month, string $locale): TeamRosterSheetPdf
    {
        $previousLocale = app()->getLocale();
        app()->setLocale($locale);

        try {
            $sheet = $this->listSheet->handle(null, $tenantId, [$locationId], $locationId, $month, $locale);
            $locationName = (string) (collect($sheet->locations)->firstWhere('id', $sheet->locationId)['name'] ?? '');

            $fingerprint = substr(sha1((string) json_encode([
                $locationName,
                $sheet->monthLabel,
                $sheet->dayLabels,
                $sheet->rows,
                $sheet->cells,
                $sheet->legend,
            ])), 0, 16);

            $directory = self::DIRECTORY.'/'.$tenantId.'/'.$sheet->locationId;
            $prefix = substr($sheet->monthStart, 0, 7).'-'.$locale.'-';
            $path = $directory.'/'.$prefix.$fingerprint.'.pdf';
            $filename = Str::slug(__('time.portal.team_schedule.title').' '.$locationName.' '.substr($sheet->monthStart, 0, 7)).'.pdf';

            $disk = Storage::disk(self::DISK);
            if ($disk->exists($path)) {
                return new TeamRosterSheetPdf(self::DISK, $path, $filename, false);
            }

            $html = view('time.team-sheet-pdf', [
                'sheet' => $sheet,
                'locationName' => $locationName,
                'locale' => $locale,
                'css' => $this->css(),
            ])->render();

            $options = new Options;
            $options->setIsRemoteEnabled(false);
            $options->setDefaultFont('DejaVu Sans');
            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();

            $disk->put($path, (string) $dompdf->output());

            foreach ($disk->files($directory) as $file) {
                if ($file !== $path && str_starts_with(basename($file), $prefix)) {
                    $disk->delete($file);
                }
            }

            return new TeamRosterSheetPdf(self::DISK, $path, $filename, true);
        } finally {
            app()->setLocale($previousLocale);
        }
    }

    private function css(): string
    {
        $stripes = 'data:image/png;base64,'.base64_encode((string) file_get_contents(resource_path('pdf/absent-stripes.png')));

        return str_replace('__ABSENT_STRIPES__', $stripes, (string) file_get_contents(resource_path('pdf/team-sheet.css')));
    }
}
