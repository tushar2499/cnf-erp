<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Chittagong's Export jobs, and their bills, move to the customer NAS Freights & Logistics Ltd. The customer each job
 * had becomes its supplier. British American Tobacco and Odessa Fashions keep their jobs. Job and bill numbers stay.
 *
 * Records are found by name, as ids may differ between databases. With jobs to move and one of the three customers
 * missing, the migration fails and nothing is changed. What is replaced is written to chevron_fix_export_supplier for
 * the rollback.
 */
return new class extends Migration
{
    private const SAVED = 'chevron_fix_export_supplier';

    /** Customer names with their letters and digits only, as spaces and dots differ between entries. */
    private const NAS = 'NASFREIGHTSLOGISTICSLTD';

    private const KEPT = ['BRITISHAMERICANTOBACCOBDCOLTD', 'ODESSAFASHIONSLTD'];

    public function up(): void
    {
        DB::transaction(function (): void {
            $customers = DB::table('chevron_customers')->get(['id', 'name', 'address'])->keyBy('id');
            $nas = $customers->filter(fn (object $customer) => $this->key($customer->name) === self::NAS);
            $kept = $customers->filter(fn (object $customer) => in_array($this->key($customer->name), self::KEPT, true));

            $jobs = DB::table('chevron_jobs')
                ->where('branch_id', DB::table('chevron_branches')->where('name', 'Chittagong')->value('id') ?? 0)
                ->where('job_type_id', DB::table('chevron_job_types')->where('name', 'Export')->value('id') ?? 0)
                ->whereIn('customer_id', $customers->except([...$nas->keys(), ...$kept->keys()])->keys())
                ->orderBy('id')
                ->get(['id', 'customer_id', 'supplier_id', 'party_name', 'party_address']);

            if ($jobs->isEmpty()) {
                return;
            }

            if ($nas->count() !== 1 || $kept->map(fn (object $customer) => $this->key($customer->name))->unique()->count() !== count(self::KEPT)) {
                throw new RuntimeException('Nothing changed: NAS Freights & Logistics Ltd. (exactly one), British American Tobacco and Odessa Fashions must all be Chevron customers.');
            }

            $nas = $nas->first();
            $suppliers = DB::table('chevron_suppliers')->get(['id', 'name'])
                ->mapWithKeys(fn (object $supplier) => [$this->key($supplier->name) => (int) $supplier->id])
                ->all();

            foreach ($jobs as $job) {
                $customer = $customers[$job->customer_id];
                $suppliers[$this->key($customer->name)] ??= $this->newSupplier($customer);

                $this->save('job', $job->id, Arr::except((array) $job, 'id'));
                DB::table('chevron_jobs')->where('id', $job->id)->update([
                    'customer_id'   => $nas->id,
                    'supplier_id'   => $suppliers[$this->key($customer->name)],
                    'party_name'    => $nas->name,
                    'party_address' => $nas->address,
                ]);
            }

            foreach (DB::table('chevron_bills')->whereIn('job_id', $jobs->pluck('id'))->get(['id', 'customer_id']) as $bill) {
                if ((int) $bill->customer_id === (int) $nas->id) {
                    continue;
                }

                $this->save('bill', $bill->id, ['customer_id' => $bill->customer_id]);
                DB::table('chevron_bills')->where('id', $bill->id)->update(['customer_id' => $nas->id]);
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $saved = DB::table(self::SAVED)->get()->groupBy('kind');

            foreach (['job' => 'chevron_jobs', 'bill' => 'chevron_bills'] as $kind => $table) {
                foreach ($saved->get($kind, []) as $row) {
                    DB::table($table)->where('id', $row->record_id)->update(json_decode($row->payload, true));
                }
            }

            // A new supplier stays when a job saved since uses it
            foreach ($saved->get('new_supplier', []) as $row) {
                if (! DB::table('chevron_jobs')->where('supplier_id', $row->record_id)->exists()) {
                    DB::table('chevron_suppliers')->where('id', $row->record_id)->delete();
                }
            }

            DB::table(self::SAVED)->delete();
        });
    }

    private function key(string $name): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper($name));
    }

    private function newSupplier(object $customer): int
    {
        $id = (int) DB::table('chevron_suppliers')->insertGetId([
            'name'       => Str::squish($customer->name),
            'address'    => $customer->address,
            'is_active'  => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->save('new_supplier', $id);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function save(string $kind, int $recordId, array $payload = []): void
    {
        DB::table(self::SAVED)->updateOrInsert(['kind' => $kind, 'record_id' => $recordId], ['payload' => json_encode($payload)]);
    }
};
