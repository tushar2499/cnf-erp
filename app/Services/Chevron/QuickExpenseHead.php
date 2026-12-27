<?php

namespace App\Services\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\ExpenseHeadActivityEnum;
use App\Models\Chevron\ChevronExpenseHead;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * An expense head added from the bill form or the job expense form (context/plans/082).
 */
class QuickExpenseHead
{
    public function __construct(private ActivityLogService $activityLogService) {}

    /**
     * The head of that name in the category, open to the form it was added from. One is made when there is none.
     * The default amount is for a new head: an existing head keeps its own.
     *
     * @param  'is_bill'|'is_job'  $side
     *
     * @throws ValidationException when the only head of that name is inactive
     */
    public function save(string $name, int $categoryId, string $side, ?float $amount = null): ChevronExpenseHead
    {
        return DB::transaction(function () use ($name, $categoryId, $side, $amount): ChevronExpenseHead {
            $head = ChevronExpenseHead::where('expense_category_id', $categoryId)
                ->whereRaw('LOWER(TRIM(name)) = ?', [Str::lower($name)])
                ->orderByDesc('is_active')
                ->orderByDesc($side)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($head === null) {
                return $this->create($name, $categoryId, $side, $amount);
            }

            if (! $head->is_active) {
                throw ValidationException::withMessages(['name' => 'This expense head is inactive.']);
            }

            if (! $head->{$side}) {
                $this->open($head, $side);
            }

            return $head;
        });
    }

    /**
     * What the form needs to add the head to its dropdowns.
     *
     * @return array{id: int, name: string, category_id: int, amount: float, message: string}
     */
    public function answer(ChevronExpenseHead $head): array
    {
        return [
            'id'          => $head->id,
            'name'        => $head->name,
            'category_id' => (int) $head->expense_category_id,
            'amount'      => (float) $head->amount,
            'message'     => $head->wasRecentlyCreated ? 'Expense head added.' : 'This expense head already exists. It is selected.',
        ];
    }

    private function create(string $name, int $categoryId, string $side, ?float $amount): ChevronExpenseHead
    {
        $head = ChevronExpenseHead::create([
            'name'                => $name,
            'expense_category_id' => $categoryId,
            'is_bill'             => $side === 'is_bill',
            'is_job'              => $side === 'is_job',
            'type'                => 'External',
            'amount'              => $amount,
            'is_active'           => true,
            'created_by'          => auth()->id(),
            'updated_by'          => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_EXPENSE_HEAD,
            description: ExpenseHeadActivityEnum::CREATE->value.': '.$head->name,
            subject: $head,
            additionalProperties: ['attributes' => $this->activityLogService->values($head)],
            event: ExpenseHeadActivityEnum::CREATE->name,
        );

        return $head;
    }

    private function open(ChevronExpenseHead $head, string $side): void
    {
        $original = $head->getRawOriginal();

        $head->update([$side => true, 'updated_by' => auth()->id()]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_EXPENSE_HEAD,
            description: ExpenseHeadActivityEnum::UPDATE->value.': '.$head->name,
            subject: $head,
            additionalProperties: $this->activityLogService->changes($head, $original),
            event: ExpenseHeadActivityEnum::UPDATE->name,
        );
    }
}
