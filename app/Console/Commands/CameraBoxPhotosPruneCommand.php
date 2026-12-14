<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Retention\PruneCameraPhotosAction;
use Illuminate\Console\Command;

class CameraBoxPhotosPruneCommand extends Command
{
    protected $signature = 'winprox:camera-photos-prune';

    protected $description = 'Wis camerafoto\'s na hun bewaartermijn en boven het maximum per camera (config/camera.php)';

    public function handle(PruneCameraPhotosAction $prune): int
    {
        $stats = $prune->handle();
        $this->info(sprintf('Camerafoto\'s: %d gescand, %d verwijderd', $stats['scanned'], $stats['removed']));

        return self::SUCCESS;
    }
}
