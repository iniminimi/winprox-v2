<?php

use App\Models\CameraPhoto;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Productie draait geen volle migrate, alleen de paden in pull-deploy.sh.
 * Grootte van elke camerafoto, zodat Toestellen per organisatie kan tonen
 * hoeveel schijfruimte de foto's innemen. Bestaande foto's: grootte van het bestand.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('camera_photos') || Schema::hasColumn('camera_photos', 'bytes')) {
            return;
        }

        Schema::table('camera_photos', function (Blueprint $table) {
            $table->unsignedInteger('bytes')->default(0);
        });

        $disk = Storage::disk(CameraPhoto::DISK);
        DB::table('camera_photos')->select(['id', 'path'])->orderBy('id')->chunkById(500, function ($rows) use ($disk): void {
            foreach ($rows as $row) {
                $bytes = $disk->exists($row->path) ? (int) $disk->size($row->path) : 0;
                DB::table('camera_photos')->where('id', $row->id)->update(['bytes' => $bytes]);
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('camera_photos') && Schema::hasColumn('camera_photos', 'bytes')) {
            Schema::table('camera_photos', function (Blueprint $table) {
                $table->dropColumn('bytes');
            });
        }
    }
};
