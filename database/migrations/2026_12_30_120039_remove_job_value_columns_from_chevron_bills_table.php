<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A bill keeps no copy of its job's values (context/plans/131). ChevronBill reads them from the job.
 */
return new class extends Migration
{
    private const SAVED = 'chevron_fix_131';

    /** Bill column => [job column, kind of value]. A unit says nothing without its number. */
    private const VALUES = [
        'delivery_date'     => ['delivery_date', 'date'],
        'goods_description' => ['goods_name', 'text'],
        'mate_code'         => ['mate_code', 'text'],
        'po_no'             => ['po_no', 'text'],
        'quantity'          => ['pack_quantity', 'number'],
        'quantity_unit'     => ['pack_unit', 'unit'],
        'gross_weight'      => ['gross_weight', 'number'],
        'gross_weight_unit' => ['gross_weight_unit', 'unit'],
        'lc_no'             => ['lc_no', 'text'],
        'lc_ref'            => ['lca_no', 'text'],
        'be_no'             => ['be_no', 'text'],
        'be_date'           => ['be_date', 'date'],
        'invoice_no'        => ['invoice_no', 'text'],
        'invoice_ref'       => ['hbi_hawb_no', 'text'],
        'invoice_date'      => ['invoice_date', 'date'],
        'bl_no'             => ['bl_no', 'text'],
        'bl_ref'            => ['mbl_mawb_no', 'text'],
        'bl_date'           => ['bl_date', 'date'],
        'assessable_value'  => ['assessable_value', 'number'],
        'invoice_value_bdt' => ['invoice_value_2', 'number'],
        'invoice_value'     => ['invoice_value_1', 'number'],
        'currency_type'     => ['currency_type', 'text'],
        'currency_rate'     => ['currency_rate', 'number'],
    ];

    public function up(): void
    {
        // The columns are gone already, on a database changed before this migration was recorded.
        if (! Schema::hasColumn('chevron_bills', 'goods_description')) {
            return;
        }

        $this->stopWhenABillValueWouldBeLost();

        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->dropColumn(array_keys(self::VALUES));
        });
    }

    public function down(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->date('delivery_date')->nullable()->after('bill_date');
            $table->string('goods_description')->nullable()->after('customer_id');
            $table->string('mate_code')->nullable()->after('goods_description');
            $table->string('po_no')->nullable()->after('mate_code');
            $table->decimal('quantity', 15, 3)->nullable()->after('po_no');
            $table->string('quantity_unit')->nullable()->default('KG')->after('quantity');
            $table->decimal('gross_weight', 15, 3)->nullable()->after('quantity_remark');
            $table->string('gross_weight_unit')->nullable()->after('gross_weight');
            $table->string('lc_no')->nullable()->after('gross_weight_unit');
            $table->string('lc_ref')->nullable()->after('lc_no');
            $table->string('be_no')->nullable()->after('lc_ref');
            $table->date('be_date')->nullable()->after('be_no');
            $table->string('invoice_no')->nullable()->after('be_date');
            $table->string('invoice_ref')->nullable()->after('invoice_no');
            $table->date('invoice_date')->nullable()->after('invoice_ref');
            $table->string('bl_no')->nullable()->after('invoice_date');
            $table->string('bl_ref')->nullable()->after('bl_no');
            $table->date('bl_date')->nullable()->after('bl_ref');
            $table->decimal('assessable_value', 15, 2)->nullable()->after('hs_code');
            $table->decimal('invoice_value_bdt', 15, 2)->nullable()->after('assessable_value');
            $table->decimal('invoice_value', 15, 2)->nullable()->after('invoice_value_bdt');
            $table->string('currency_type', 10)->nullable()->after('invoice_value');
            $table->decimal('currency_rate', 12, 4)->nullable()->after('currency_type');
        });

        $saved = DB::table(self::SAVED)->where('kind', 'bill')->pluck('payload', 'record_id');
        $jobColumns = array_combine(array_keys(self::VALUES), array_column(self::VALUES, 0));

        // A bill made since then never had a copy: it takes its job's values, as a new bill did.
        DB::table('chevron_bills')->select(['id', 'job_id'])->chunkById(500, function (Collection $bills) use ($saved, $jobColumns): void {
            $jobs = DB::table('chevron_jobs')->whereIn('id', $bills->whereNotIn('id', $saved->keys())->pluck('job_id'))->get()->keyBy('id');

            DB::transaction(function () use ($bills, $jobs, $saved, $jobColumns): void {
                foreach ($bills as $bill) {
                    $job = $jobs->get($bill->job_id);
                    $values = $saved->has($bill->id)
                        ? json_decode($saved[$bill->id], true)
                        : array_map(fn (string $column): mixed => $job?->{$column}, $jobColumns);

                    DB::table('chevron_bills')->where('id', $bill->id)->update($values);
                }
            });
        });
    }

    /** Stops before anything is dropped when a bill holds a value that neither its job nor the job's main job has. */
    private function stopWhenABillValueWouldBeLost(): void
    {
        $billNumbers = DB::table('chevron_bills as b')
            ->leftJoin('chevron_jobs as j', 'j.id', '=', 'b.job_id')
            ->leftJoin('chevron_jobs as p', 'p.id', '=', 'j.parent_job_id')
            ->where(function (Builder $query): void {
                foreach (self::VALUES as $billColumn => [$jobColumn, $kind]) {
                    if ($kind !== 'unit') {
                        $query->orWhereRaw("({$this->holds("b.{$billColumn}", $kind)} AND NOT ({$this->holds("j.{$jobColumn}", $kind)}) AND NOT ({$this->holds("p.{$jobColumn}", $kind)}))");
                    }
                }
            })
            ->orderBy('b.id')
            ->pluck('b.bill_no');

        if ($billNumbers->isNotEmpty()) {
            throw new RuntimeException($billNumbers->count().' bill(s) hold a value that their job does not have. Fill it in the job, then migrate again: '.$billNumbers->take(20)->implode(', '));
        }
    }

    /** SQL: the column says something. A text of only zeros and dashes does not. */
    private function holds(string $column, string $kind): string
    {
        return match ($kind) {
            'number' => "COALESCE({$column}, 0) > 0",
            'date'   => "{$column} IS NOT NULL",
            default  => "REPLACE(REPLACE(REPLACE(REPLACE(COALESCE({$column}, ''), '0', ''), '-', ''), '.', ''), ' ', '') <> ''",
        };
    }
};
