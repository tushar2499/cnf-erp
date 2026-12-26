<?php

namespace App\Services\Chevron\BillDetails;

use App\Models\Chevron\ChevronJobNumberChange;
use Illuminate\Support\Facades\DB;

/**
 * Finds the ERP job a bill file names (context/plans/046, phase 5). A file writes `765/2026`, `172/2026(EXPORT)`,
 * `2026/159` or a full number; the ERP writes `CF_IMCTG-2026-000765`. A file copied from another bill often keeps the
 * old job number, so a job must belong to the customer of the bill. A job of another customer record is accepted only
 * when its B/E or B/L number is the one in the file, or when saved bills already pair the two customers (phase 8).
 */
final class BillDetailJobFinder
{
    /** Added to the number on the bill by the ERP: Dhaka import, Dhaka export, Chittagong export, Transport. */
    private const DHAKA_IMPORT = 100000;

    private const DHAKA_EXPORT = 110000;

    private const CTG_EXPORT = 800000;

    private const TRANSPORT = 200000;

    /** @var list<array{id: int, job_no: string, customer_id: ?int, customer: string, be: string, bl: list<string>, partial: bool}>|null */
    private ?array $jobs = null;

    /** @var array<string, true>|null Bill customer and job customer that saved bills have together, as `bill|job`. */
    private ?array $pairs = null;

    /** @var array<string, array<string, true>> Directions (IM, EX) of the Dhaka jobs of each customer. */
    private array $dhakaDirections = [];

    /** @var array<string, int> The highest job number by `CF|IM|CTG|2026`. */
    private array $highest = [];

    /** @var array<string, list<int>> Positions in `$jobs` by `CF|IM|CTG|2026|765`. */
    private array $byKey = [];

    /**
     * @return array{job: array{id: int, job_no: string, customer_id: ?int}|null, reason: string, message: string}
     */
    public function find(string $jobText, string $billNo, string $customer, string $beNo = '', string $blNo = ''): array
    {
        $this->load();

        $jobText = trim($jobText);
        $found = $jobText === '' ? $this->byPapers($customer, $beNo, $blNo) : $this->byNumber($jobText, $billNo, $customer);

        if ($found === []) {
            return $this->none('job_not_found', $jobText === ''
                ? 'The file has no job number, and no job of this customer has its B/E or B/L number.'
                : 'No job has the number "'.$jobText.'".');
        }

        $name = self::normal($customer);
        $own = array_values(array_filter($found, fn (array $job) => $job['customer'] === $name));

        if ($own === []) {
            $own = array_values(array_filter($found, fn (array $job) => $this->belongsTo($job, $name, $beNo, $blNo)));
        }

        if ($own === []) {
            return $this->none('job_other_customer', 'The job "'.$jobText.'" ('.$found[0]['job_no'].') belongs to another customer.');
        }

        // A partial job (`_PJ`) has the number of its main job. The bill belongs to the main job.
        $main = array_values(array_filter($own, fn (array $job) => ! $job['partial']));
        $own = $main !== [] ? $main : $own;

        if (count($own) > 1) {
            return $this->none('job_ambiguous', 'Several jobs fit "'.$jobText.'": '.implode(', ', array_column($own, 'job_no')).'.');
        }

        return ['job' => ['id' => $own[0]['id'], 'job_no' => $own[0]['job_no'], 'customer_id' => $own[0]['customer_id']], 'reason' => '', 'message' => ''];
    }

    /**
     * The jobs a text can mean, as keys such as `CF|IM|CTG|2026|765`. A partial job has the key of its main job.
     *
     * @return list<string>
     */
    public function keysOf(string $text, string $billNo, string $customer): array
    {
        $this->load();

        return $this->keys(trim($text), $billNo, self::normal($customer));
    }

    /**
     * The number of a job that the file names and the ERP lacks, so that it can be registered from the bill. Null when
     * the text is no clear job number, when the ERP has the job, or when a Chittagong number is not after the last one
     * of its year: the Chittagong list is complete up to there, so a number it lacks is a typing mistake.
     */
    public function missingJob(string $text, string $billNo, string $customer): ?string
    {
        $this->load();

        $name = self::normal($customer);
        $keys = $this->keys(trim($text), $billNo, $name);
        if (count($keys) > 1) {
            // Import or export is not written: a customer without Dhaka jobs so far imports, as nearly all do.
            $keys = array_values(array_filter($keys, fn (string $key) => str_starts_with($key, 'CF|IM|')));
        }

        if (count($keys) !== 1 || isset($this->byKey[$keys[0]]) || ! str_starts_with($keys[0], 'CF|')) {
            return null;
        }

        [$series, $direction, $station, $year, $serial] = explode('|', $keys[0]);
        if ($station === 'CTG' && (int) $serial <= ($this->highest["{$series}|{$direction}|{$station}|{$year}"] ?? PHP_INT_MAX)) {
            return null;
        }

        return sprintf('%s_%s%s-%s-%06d', $series, $direction, $station, $year, $serial);
    }

    /** A customer name without spaces, dots and case, so `NAS Freights & Logistics Ltd.` finds `NAS FREIGHTS & LOGISTICS LTD.` */
    public static function normal(string $name): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($name));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function byNumber(string $text, string $billNo, string $customer): array
    {
        $positions = [];
        foreach ($this->keys($text, $billNo, self::normal($customer)) as $key) {
            array_push($positions, ...($this->byKey[$key] ?? []));
        }

        $exact = array_values(array_filter($this->jobs, fn (array $job) => strcasecmp($job['job_no'], $text) === 0));

        return $exact !== [] ? $exact : array_map(fn (int $position) => $this->jobs[$position], array_values(array_unique($positions)));
    }

    /**
     * Whether a job of another customer record is still the job of this bill.
     *
     * @param  array<string, mixed>  $job
     */
    private function belongsTo(array $job, string $name, string $beNo, string $blNo): bool
    {
        $be = ltrim(self::digits($beNo), '0');
        $jobBe = ltrim($job['be'], '0');
        $bl = self::normal($blNo);

        if ((strlen($be) >= 5 && $jobBe === $be) || (strlen($bl) >= 6 && in_array($bl, $job['bl'], true))) {
            return true;
        }

        if (strlen($be) >= 5 && strlen($jobBe) >= 5) {
            return false;
        }

        $this->pairs ??= DB::table('chevron_bills as b')
            ->join('chevron_jobs as j', 'j.id', '=', 'b.job_id')
            ->join('chevron_customers as cb', 'cb.id', '=', 'b.customer_id')
            ->join('chevron_customers as cj', 'cj.id', '=', 'j.customer_id')
            ->distinct()
            ->get(['cb.name as bill', 'cj.name as job'])
            ->mapWithKeys(fn ($pair) => [self::normal((string) $pair->bill).'|'.self::normal((string) $pair->job) => true])
            ->all();

        return isset($this->pairs[$name.'|'.$job['customer']]);
    }

    /**
     * @param  string  $customer  The normalized customer of the bill. It says import or export where the text does not.
     * @return list<string>
     */
    private function keys(string $text, string $billNo, string $customer = ''): array
    {
        $billSerial = preg_match('#^\d{4}/0*(\d+)#', $billNo, $bill) === 1 ? (int) $bill[1] : 0;
        $dhaka = $billSerial >= self::DHAKA_IMPORT && $billSerial < self::TRANSPORT;

        if (preg_match('/^(CF|TR)_(IM|EX)(CTG|DK|DHK)[-_](\d{4})[-_]0*(\d+)/i', $text, $part) === 1) {
            $station = strtoupper($part[3]) === 'CTG' ? 'CTG' : 'DHK';
            $direction = strtoupper($part[2]);
            $serial = (int) $part[5];
            if ($station === 'DHK' && $serial < self::DHAKA_IMPORT) {
                $serial += $direction === 'EX' ? self::DHAKA_EXPORT : self::DHAKA_IMPORT;
            }

            return [implode('|', [strtoupper($part[1]), $direction, $station, $part[4], $serial])];
        }

        if (preg_match('#^(20\d\d)\s*[/-]\s*0*(\d+)(?!\d)#', $text, $part) === 1 && preg_match('#^20\d\d\s*[/-]\s*20\d\d#', $text) !== 1) {
            [$year, $serial] = [$part[1], (int) $part[2]];
        } elseif (preg_match('#^0*(\d+)\s*[/-]\s*(20\d\d|\d\d)(?!\d)#', $text, $part) === 1) {
            [$serial, $year] = [(int) $part[1], strlen($part[2]) === 2 ? '20'.$part[2] : $part[2]];
        } else {
            return [];
        }

        if ($billSerial >= self::TRANSPORT) {
            return ["TR|IM|CTG|{$year}|".(self::TRANSPORT + $serial)];
        }

        $export = preg_match('/\(\s*EX/i', $text) === 1;
        $import = preg_match('/\(\s*IM/i', $text) === 1;
        $keys = [];

        if ($dhaka) {
            // All Dhaka jobs of NAS Freights are exports, and its files often leave `(EXP)` out.
            if (! $export && ! $import && count($this->dhakaDirections[$customer] ?? []) === 1) {
                $export = isset($this->dhakaDirections[$customer]['EX']);
                $import = ! $export;
            }

            if (! $export) {
                $keys[] = "CF|IM|DHK|{$year}|".(self::DHAKA_IMPORT + $serial);
            }
            if (! $import) {
                $keys[] = "CF|EX|DHK|{$year}|".(self::DHAKA_EXPORT + $serial);
            }

            return $keys;
        }

        if ($export || $serial > 8000) {
            // The statement numbers Chittagong export jobs from 8001, the files from 1.
            return ["CF|EX|CTG|{$year}|".(self::CTG_EXPORT + ($serial > 8000 ? $serial - 8000 : $serial))];
        }

        return ["CF|IM|CTG|{$year}|{$serial}"];
    }

    /**
     * The jobs of the customer with this B/E or B/L number, for a form that has no job number.
     *
     * @return list<array<string, mixed>>
     */
    private function byPapers(string $customer, string $beNo, string $blNo): array
    {
        $be = self::digits($beNo);
        $bl = self::normal($blNo);
        $name = self::normal($customer);

        return array_values(array_filter($this->jobs, fn (array $job) => $job['customer'] === $name && (
            (strlen($be) >= 5 && $job['be'] === $be) || (strlen($bl) >= 6 && in_array($bl, $job['bl'], true))
        )));
    }

    private function load(): void
    {
        if ($this->jobs !== null) {
            return;
        }

        $this->jobs = [];
        $rows = DB::table('chevron_jobs as j')
            ->leftJoin('chevron_customers as c', 'c.id', '=', 'j.customer_id')
            ->orderBy('j.id')
            ->get(['j.id', 'j.job_no', 'j.customer_id', 'j.party_name', 'j.be_no', 'j.bl_no', 'j.hbi_hawb_no', 'j.mbl_mawb_no', 'c.name as customer']);

        foreach ($rows as $row) {
            $number = trim((string) $row->job_no);
            $readable = preg_match('/^(CF|TR)_(IM|EX)(CTG|DHK)-(\d{4})-0*(\d+)(_PJ\d*)?$/i', $number, $part) === 1;

            $this->jobs[] = [
                'id'          => (int) $row->id,
                'job_no'      => $number,
                'customer_id' => $row->customer_id === null ? null : (int) $row->customer_id,
                'customer'    => self::normal((string) ($row->customer ?? $row->party_name)),
                'be'          => self::digits((string) $row->be_no),
                'bl'          => array_values(array_filter([self::normal((string) $row->bl_no), self::normal((string) $row->hbi_hawb_no), self::normal((string) $row->mbl_mawb_no)])),
                'partial'     => isset($part[6]) && $part[6] !== '',
            ];

            if ($readable) {
                $series = strtoupper(implode('|', [$part[1], $part[2], $part[3], $part[4]]));
                $this->highest[$series] = max($this->highest[$series] ?? 0, (int) $part[5]);
                if (strtoupper($part[3]) === 'DHK') {
                    $this->dhakaDirections[self::normal((string) ($row->customer ?? $row->party_name))][strtoupper($part[2])] = true;
                }
                $this->byKey[strtoupper(implode('|', [$part[1], $part[2], $part[3], $part[4], (int) $part[5]]))][] = count($this->jobs) - 1;
            }
        }

        // A workbook may still name a number that was replaced (context/plans/072).
        $positions = array_flip(array_column($this->jobs, 'id'));
        foreach (ChevronJobNumberChange::oldNumbers() as $change) {
            if (preg_match('/^(CF|TR)_(IM|EX)(CTG|DHK)-(\d{4})-0*(\d+)(_PJ\d*)?$/i', trim($change->old_job_no), $part) === 1) {
                $this->byKey[strtoupper(implode('|', [$part[1], $part[2], $part[3], $part[4], (int) $part[5]]))][] = $positions[$change->job_id];
            }
        }
    }

    private static function digits(string $text): string
    {
        return (string) preg_replace('/\D/', '', $text);
    }

    /**
     * @return array{job: null, reason: string, message: string}
     */
    private function none(string $reason, string $message): array
    {
        return ['job' => null, 'reason' => $reason, 'message' => $message];
    }
}
