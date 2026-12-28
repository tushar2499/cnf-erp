<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * British American Tobacco's bills are priced by the number of containers (context/plans/093). Its print format is set,
 * the charges of the sheet "BILL" of "BRITISH AMERICAN TOBBACCO.xlsm" replace the old rows (the two Manik rates stay),
 * and the LCL commission rule and the two "per additional container" notes go, as the charge rows say them now.
 *
 * The customer and the heads are found by name. With one of them missing, or once BAT has a charge per container,
 * nothing is changed. Everything replaced or added is written to chevron_fix_093 for the rollback.
 */
return new class extends Migration
{
    private const SAVED = 'chevron_fix_093';

    /** The customer's name with its letters and digits only, as spaces and dots differ between entries. */
    private const CUSTOMER = 'BRITISHAMERICANTOBACCOBDCOLTD';

    private const AGENCY = 'SEA AGENCY COMMISSION FOR ST CONTAINER CTG';

    private const AFTER = 'SEA PER ADDITIONAL CONTAINER AFTER CONTAINER CTG';

    private const AFTER_ONE = 'SEA PER ADDITIONAL CONTAINER AFTER 1 CONTAINER CTG';

    private const AFTER_THREE = 'SEA PER ADDITIONAL CONTAINER AFTER 3 CONTAINERS CTG';

    private const EXAMINATION = 'EXAMINATION AT PORT UP TO CONTAINERS';

    private const CHASSIS = 'ON CHASSIS DELIVERY PERMISSION FOR TAKING OUT FCL CONTAINERS PER CONSIGNMENT';

    private const STAMP = 'STAMP CHARGE WITH COMMISSION';

    private const TRANSPORT = 'CTG PORT TO';

    private const VAT = 15;

    private const NOTES = [
        'Sea per additional container after 1 container (CTG)',
        'Sea per additional container after 3 containers (CTG)',
    ];

    /**
     * [case, head, rate without VAT, free containers (null: once per consignment), note]
     */
    private const CHARGES = [
        ['FCL', self::AGENCY, 10000.00, null, null],
        ['FCL', self::AFTER_ONE, 3304.35, 1, null],
        ['FCL', self::EXAMINATION, 5956.52, null, null],
        ['FCL', self::AFTER_THREE, 3478.26, 3, null],
        ['FCL', self::CHASSIS, 5700.00, null, null],
        ['FCL', self::STAMP, 880.00, null, '110 x 8'],
        ['LCL', self::AGENCY, 8695.65, null, null],
        ['LCL', self::EXAMINATION, 4347.83, null, null],
        ['LCL', self::CHASSIS, 5700.00, null, null],
        ['LCL', self::STAMP, 880.00, null, '110 x 8'],
        ['20 ft: Gazipur', self::TRANSPORT, 39826.09, 0, 'GAZIPUR, TRAILER'],
        ['20 ft: Savar', self::TRANSPORT, 39826.09, 0, 'SAVAR, TRAILER'],
        ['20 ft: Kushtia', self::TRANSPORT, 65043.48, 0, 'KUSHTIA, TRAILER'],
        ['40 ft: Gazipur', self::TRANSPORT, 40608.70, 0, 'GAZIPUR, TRAILER'],
        ['40 ft: Savar', self::TRANSPORT, 43043.48, 0, 'SAVAR, TRAILER'],
        ['40 ft: Kushtia', self::TRANSPORT, 69565.22, 0, 'KUSHTIA, TRAILER'],
        ['Cover van', self::TRANSPORT, 22956.52, 0, 'COVERVAN'],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $customer = $this->customer();

            if (! $customer || DB::table('chevron_customer_head_amounts')->where('customer_id', $customer->id)->where('charge_basis', 'container')->exists()) {
                return;
            }

            $heads = $this->heads();

            if ($heads === null) {
                return;
            }

            $this->save('format', $customer->id, ['bill_format' => $customer->bill_format]);
            DB::table('chevron_customers')->where('id', $customer->id)->update(['bill_format' => 'bat']);

            $this->replaceCharges($customer->id, $heads);

            // "LCL: 10,000" was the only commission rule, so a new FCL bill took it up as well
            $this->remove('commission', 'chevron_customer_commission_rules', DB::table('chevron_customer_commission_rules')
                ->where('customer_id', $customer->id)->where('case_label', 'LCL')->get()
                ->filter(fn (object $rule) => (float) $rule->fixed_amount === 10000.0));

            $this->remove('note', 'chevron_customer_bill_rules', DB::table('chevron_customer_bill_rules')
                ->where('customer_id', $customer->id)->whereIn('charge', self::NOTES)->get());
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $saved = DB::table(self::SAVED)->get()->groupBy('kind');

            // up() changed nothing
            if (! $saved->has('format')) {
                return;
            }

            DB::table('chevron_customer_head_amounts')->whereIn('id', $saved->get('new_charge', collect())->pluck('record_id'))->delete();

            foreach (['charge' => 'chevron_customer_head_amounts', 'commission' => 'chevron_customer_commission_rules', 'note' => 'chevron_customer_bill_rules'] as $kind => $table) {
                foreach ($saved->get($kind, []) as $row) {
                    DB::table($table)->updateOrInsert(['id' => $row->record_id], json_decode($row->payload, true));
                }
            }

            foreach ($saved['format'] as $row) {
                DB::table('chevron_customers')->where('id', $row->record_id)->update(json_decode($row->payload, true));
            }

            // A new head stays when something was entered on it since
            foreach ($saved->get('new_head', []) as $row) {
                $used = collect(['chevron_bill_items', 'chevron_job_expense_items', 'chevron_customer_head_amounts', 'chevron_expense_head_employees'])
                    ->contains(fn (string $table) => DB::table($table)->where('expense_head_id', $row->record_id)->exists());

                if (! $used) {
                    DB::table('chevron_expense_heads')->where('id', $row->record_id)->delete();
                }
            }

            DB::table(self::SAVED)->delete();
        });
    }

    private function customer(): ?object
    {
        $matches = DB::table('chevron_customers')->where('name', 'like', 'BRITISH%')->get(['id', 'name', 'bill_format'])
            ->filter(fn (object $customer) => preg_replace('/[^A-Z0-9]/', '', strtoupper($customer->name)) === self::CUSTOMER);

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * The id of every head the charges use, by name. The two "after" heads are made here, as a copy of the old "after
     * container" head. Null, with nothing made, when another head is missing.
     *
     * @return array<string, int>|null
     */
    private function heads(): ?array
    {
        $required = [self::AGENCY, self::AFTER, self::EXAMINATION, self::CHASSIS, self::STAMP, self::TRANSPORT];

        // Newest first, so that the oldest of two heads with one name is the one kept
        $heads = DB::table('chevron_expense_heads')->whereIn('name', [...$required, self::AFTER_ONE, self::AFTER_THREE])
            ->orderByDesc('id')->get(['id', 'name'])
            ->mapWithKeys(fn (object $head) => [strtoupper(trim($head->name)) => (int) $head->id])
            ->all();

        if (array_diff($required, array_keys($heads)) !== []) {
            return null;
        }

        foreach ([self::AFTER_ONE, self::AFTER_THREE] as $name) {
            if (isset($heads[$name])) {
                continue;
            }

            $old = (array) DB::table('chevron_expense_heads')->where('id', $heads[self::AFTER])->first();
            $heads[$name] = (int) DB::table('chevron_expense_heads')->insertGetId([
                'name'       => $name,
                'is_bill'    => 1,
                'is_active'  => 1,
                'created_by' => null,
                'updated_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ] + Arr::except($old, 'id'));
            $this->save('new_head', $heads[$name]);
        }

        return $heads;
    }

    /**
     * @param  array<string, int>  $heads
     */
    private function replaceCharges(int $customerId, array $heads): void
    {
        [$manik, $old] = DB::table('chevron_customer_head_amounts')->where('customer_id', $customerId)->orderBy('sort_order')->orderBy('id')->get()
            ->partition(fn (object $row) => str_contains(strtoupper((string) $row->case_label), 'MANIK'));

        $this->remove('charge', 'chevron_customer_head_amounts', $old);

        foreach (self::CHARGES as $position => [$case, $head, $rate, $free, $note]) {
            $id = DB::table('chevron_customer_head_amounts')->insertGetId([
                'customer_id'     => $customerId,
                'sort_order'      => $position,
                'expense_head_id' => $heads[$head],
                'case_label'      => $case,
                'amount'          => $rate,
                'charge_basis'    => $free === null ? 'consignment' : 'container',
                'free_containers' => $free ?? 0,
                'vat_rate'        => self::VAT,
                'note'            => $note,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
            $this->save('new_charge', (int) $id);
        }

        // The Manik rates are only in a cell note of the sheet: they stay as they are, after the new rows
        foreach ($manik->values() as $position => $row) {
            $this->save('charge', $row->id, (array) $row);
            DB::table('chevron_customer_head_amounts')->where('id', $row->id)->update(['sort_order' => count(self::CHARGES) + $position]);
        }
    }

    /**
     * Keeps the rows for the rollback, then deletes them.
     *
     * @param  iterable<int, object>  $rows
     */
    private function remove(string $kind, string $table, iterable $rows): void
    {
        foreach ($rows as $row) {
            $this->save($kind, $row->id, (array) $row);
            DB::table($table)->where('id', $row->id)->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function save(string $kind, int $recordId, array $payload = []): void
    {
        DB::table(self::SAVED)->updateOrInsert(['kind' => $kind, 'record_id' => $recordId], ['payload' => json_encode($payload)]);
    }
};
