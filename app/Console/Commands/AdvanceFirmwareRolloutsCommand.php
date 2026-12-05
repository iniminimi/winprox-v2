<?php

namespace App\Console\Commands;

use App\Actions\Ota\AdvanceFirmwareRolloutsAction;
use Illuminate\Console\Command;

class AdvanceFirmwareRolloutsCommand extends Command
{
    protected $signature = 'winprox:ota-advance';

    protected $description = 'Updates op afstand: fase 1 (testtoestellen) afronden en klant-prikklokken in groepjes vrijgeven';

    public function handle(AdvanceFirmwareRolloutsAction $advance): int
    {
        $steps = $advance->handle();
        $this->info("Uitrol-stappen: {$steps}");

        return self::SUCCESS;
    }
}
