<?php

namespace App\Actions\Time;

use App\Enums\ShiftTypeKind;
use App\Exceptions\RosterValidationException;

/**
 * Een dag met glijvensters heeft één werkblok. Afwezigheid mag ernaast staan.
 */
class AssertSingleGlideWorkBlockAction
{
    /**
     * @param  list<array{kind: string, glide: bool}>  $blocks
     */
    public function handle(array $blocks): void
    {
        $work = 0;
        $glide = false;

        foreach ($blocks as $block) {
            if (($block['kind'] ?? '') !== ShiftTypeKind::Work->value) {
                continue;
            }

            $work++;
            if ($block['glide'] ?? false) {
                $glide = true;
            }
        }

        if ($glide && $work > 1) {
            throw new RosterValidationException('time.schedule.errors.glide_one_block');
        }
    }
}
