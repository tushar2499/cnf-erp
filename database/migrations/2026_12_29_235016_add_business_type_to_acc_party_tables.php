<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each business of NAS Freights (Transport, Import, Export) has its own ledger heads and ledgers (context/plans/128).
 * '' means the company is not split, and is also used for every fund. It is not NULL, because a unique key lets NULL
 * repeat.
 */
return new class extends Migration
{
    /** table => the unique key without and with the business, each as [name, columns] */
    private const KEYS = [
        'acc_party_control_heads' => [
            'old' => ['acc_party_heads_unique', ['company_id', 'party_type', 'role']],
            'new' => ['acc_party_heads_business_unique', ['company_id', 'party_type', 'business_type', 'role']],
        ],
        'acc_party_ledgers' => [
            'old' => ['acc_party_ledgers_party_unique', ['company_id', 'party_type', 'party_id', 'role']],
            'new' => ['acc_party_ledgers_business_unique', ['company_id', 'party_type', 'business_type', 'party_id', 'role']],
        ],
    ];

    public function up(): void
    {
        foreach (self::KEYS as $tableName => $keys) {
            if (! Schema::hasColumn($tableName, 'business_type')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->string('business_type', 20)->default('')->after('party_type');
                });
            }

            $this->swapKey($tableName, $keys['old'], $keys['new']);
        }
    }

    /**
     * The old keys have no room for the rows of a business, so those rows go. Their ledgers stay in the chart.
     */
    public function down(): void
    {
        foreach (self::KEYS as $tableName => $keys) {
            if (! Schema::hasColumn($tableName, 'business_type')) {
                continue;
            }

            DB::table($tableName)->where('business_type', '!=', '')->delete();
            $this->swapKey($tableName, $keys['new'], $keys['old']);

            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('business_type');
            });
        }
    }

    /**
     * The new key is made before the old one goes: on MySQL the foreign key on company_id needs one of them.
     *
     * @param  array{0: string, 1: list<string>}  $from
     * @param  array{0: string, 1: list<string>}  $to
     */
    private function swapKey(string $tableName, array $from, array $to): void
    {
        if (! Schema::hasIndex($tableName, $to[0])) {
            Schema::table($tableName, function (Blueprint $table) use ($to) {
                $table->unique($to[1], $to[0]);
            });
        }

        if (Schema::hasIndex($tableName, $from[0])) {
            Schema::table($tableName, function (Blueprint $table) use ($from) {
                $table->dropUnique($from[0]);
            });
        }
    }
};
