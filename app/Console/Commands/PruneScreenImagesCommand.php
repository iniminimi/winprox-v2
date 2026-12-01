<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Screens\PruneOrphanScreenImagesAction;
use Illuminate\Console\Command;

class PruneScreenImagesCommand extends Command
{
    protected $signature = 'winprox:prune-screen-images {--force : Wis de gevonden bestanden echt}';

    protected $description = 'Screensaverfoto\'s zonder record tonen, en met --force wissen';

    public function handle(PruneOrphanScreenImagesAction $prune): int
    {
        $force = (bool) $this->option('force');
        $result = $prune->handle($force);

        foreach ($result['files'] as $file) {
            $this->line($file);
        }

        $count = count($result['files']);
        $mb = number_format($result['bytes'] / 1048576, 1, ',', '.');

        $this->info($force
            ? "{$count} weesfoto's gewist ({$mb} MB)."
            : "{$count} weesfoto's gevonden ({$mb} MB). Draai opnieuw met --force om ze te wissen.");

        return self::SUCCESS;
    }
}
