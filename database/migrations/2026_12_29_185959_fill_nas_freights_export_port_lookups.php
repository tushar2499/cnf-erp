<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Fills the export POL and POD lists with the names saved on export bookings. No booking is changed. */
return new class extends Migration
{
    /** Misspelled names saved on old bookings. Those bookings keep them; the lists do not offer them. */
    private const MISSPELLED = ['MAYANMAR', 'ZIMABWE', 'BARBADOSE', 'GREAT BRITEN', 'YANGON,MYANMAR'];

    public function up(): void
    {
        foreach (['pol' => 'export_pol', 'pod' => 'export_pod'] as $column => $type) {
            $rows = DB::table('nas_freights_freight_export_bookings')
                ->whereNotNull($column)
                ->distinct()
                ->pluck($column)
                ->map(fn (string $name) => Str::upper(Str::squish($name)))
                ->filter(fn (string $name) => $name !== '' && mb_strlen($name) <= 100)
                ->unique()
                ->diff(self::MISSPELLED)
                ->map(fn (string $name) => ['type' => $type, 'name' => $name, 'created_at' => now(), 'updated_at' => now()])
                ->values()
                ->all();

            DB::table('nas_freights_lookups')->insertOrIgnore($rows);
        }
    }

    public function down(): void
    {
        DB::table('nas_freights_lookups')->whereIn('type', ['export_pol', 'export_pod'])->delete();
    }
};
