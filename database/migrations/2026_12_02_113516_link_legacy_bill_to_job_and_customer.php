<?php

use App\Models\Chevron\ChevronCustomer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Every bill that has no customer, or a customer that no longer exists, cannot be posted: its voucher has no
     * receivable ledger to use. The customer is found the way the bill form finds it: the job's customer, else the one
     * customer carrying the job's party name; a bill without a job uses its own party name. A bill with no job_id gets
     * the job that carries its job number, when exactly one does. Ids are looked up, so they need not match between
     * databases.
     *
     * Left alone: a bill that has a customer, a posted bill, and a bill whose job or customer cannot be found without
     * a guess (no match, or more than one). Amounts, dates and deductions are never changed, because there is no one
     * right value for them. Running this again changes nothing.
     */
    public function up(): void
    {
        DB::transaction(function () {
            $now = now()->toDateTimeString();
            $advanceCustomers = [];

            $bills = DB::table('chevron_bills')
                ->where(fn ($query) => $query->whereNull('customer_id')
                    ->orWhereNotExists(fn ($customers) => $customers->select(DB::raw(1))->from('chevron_customers')
                        ->whereColumn('chevron_customers.id', 'chevron_bills.customer_id')))
                ->whereNotExists(fn ($vouchers) => $vouchers->select(DB::raw(1))->from('acc_vouchers')
                    ->whereColumn('acc_vouchers.source_id', 'chevron_bills.id')
                    ->where('acc_vouchers.source_type', 'chevron.bill')
                    ->where('acc_vouchers.status', 'posted'))
                ->orderBy('id')
                ->get(['id', 'job_id', 'job_no', 'party_name', 'advance_amount']);

            foreach ($bills as $bill) {
                $job = $this->jobOf($bill);
                $customerId = $job ? $this->customerOfJob($job) : $this->customerByName($bill->party_name);

                $changes = [];
                if ($job && (int) $bill->job_id !== (int) $job->id) {
                    $changes['job_id'] = $job->id;
                }
                if ($customerId) {
                    $changes['customer_id'] = $customerId;
                }
                if ($changes === []) {
                    continue;
                }

                DB::table('chevron_bills')->where('id', $bill->id)->update($changes + ['updated_at' => $now]);

                if ($customerId && (float) $bill->advance_amount > 0) {
                    $advanceCustomers[$customerId] = true;
                }
            }

            // A bill that used advance now counts against its customer's advance balance.
            foreach (array_keys($advanceCustomers) as $customerId) {
                ChevronCustomer::refreshAdvanceBalance($customerId);
            }
        });
    }

    /**
     * The bill's own job, else the one job that carries its job number.
     */
    private function jobOf(object $bill): ?object
    {
        if ($bill->job_id && ($job = DB::table('chevron_jobs')->find($bill->job_id))) {
            return $job;
        }

        $jobNo = trim((string) $bill->job_no);
        if ($jobNo === '') {
            return null;
        }

        $jobs = DB::table('chevron_jobs')->where('job_no', $jobNo)->limit(2)->get();

        return $jobs->count() === 1 ? $jobs->first() : null;
    }

    /**
     * The job's linked customer, else the one customer carrying the job's party name.
     */
    private function customerOfJob(object $job): ?int
    {
        if ($job->customer_id && DB::table('chevron_customers')->where('id', $job->customer_id)->exists()) {
            return (int) $job->customer_id;
        }

        return $this->customerByName($job->party_name);
    }

    private function customerByName(?string $name): ?int
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        $ids = DB::table('chevron_customers')->where('name', $name)->limit(2)->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }

    /**
     * Cannot be undone, because the earlier values were empty and are not recorded. Set job_id and customer_id of the
     * bills to NULL by hand if needed.
     */
    public function down(): void {}
};
