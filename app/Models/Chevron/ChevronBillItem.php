<?php

namespace App\Models\Chevron;

use App\Services\Chevron\BillReceiptable;
use Illuminate\Database\Eloquent\Model;

class ChevronBillItem extends Model
{
    /** "As per receipt" or "As per agreement", with or without its bracket, as an imported note carries it. */
    private const AS_PER_TEXT = '/\(\s*as\s+per\s+(?:receipt|agre{1,2}ment)\b[^()]*\)|\bas\s+per\s+(?:receipt|agre{1,2}ment)\b(?:\s+attached\s+with\s+bill)?/iu';

    protected $fillable = [
        'bill_id', 'expense_category_id', 'expense_head_id', 'amount', 'apply_vat', 'receiptable', 'note', 'rate', 'qty',
    ];

    /**
     * The saved value, else the rule of the bill format the item is shown in.
     */
    public function isReceiptable(?string $format): bool
    {
        $value = $this->receiptable
            ?: BillReceiptable::fromRule($format, $this->expenseHead?->name, $this->expenseCategory?->name);

        return $value === BillReceiptable::YES;
    }

    /**
     * The "as per" column of the prints that have one (context/plans/097). A VAT, duty or transport line has no text
     * there, except a Radiant transport line, which its sheet marks "As per Bill".
     */
    public function asPerText(string $format): string
    {
        $head = strtoupper(trim((string) $this->expenseHead?->name));
        $category = strtoupper(trim((string) $this->expenseCategory?->name));

        if (preg_match('/\b(VAT|DUTY)\b/', $head)) {
            return '';
        }

        if (str_contains($category, 'TRANSPORT') || preg_match('/TRANSPORT|^CTG PORT TO\b/', $head)) {
            return $format === 'radiant' ? '(As per Bill)' : '';
        }

        return $this->isReceiptable($format) ? '(As per receipt)' : '(As per agreement)';
    }

    /**
     * The note as it prints beside the head name. An imported note often repeats the head name, which is then left
     * out. Brackets are added only when the rest has none, and none is ever taken off.
     *
     * @param  bool  $hasAsPerColumn  the print has an "as per" column, so "as per receipt / agreement" is left out
     */
    public function printNote(bool $hasAsPerColumn = false): string
    {
        $note = trim((string) $this->note);
        $head = (string) $this->expenseHead?->name;

        if ($hasAsPerColumn) {
            $note = trim((string) preg_replace(self::AS_PER_TEXT, '', $note));
            $head = trim((string) preg_replace(self::AS_PER_TEXT, '', $head));
        }

        if (! preg_match('/[\p{L}\p{N}]/u', $note)) {
            return '';
        }

        $note = $this->withoutHeadName($note, $head);

        if ($note === '') {
            return '';
        }

        return str_starts_with($note, '(') && str_ends_with($note, ')') ? $note : "({$note})";
    }

    /**
     * Nothing when the note is the head name, only the bracket text when that is all that follows the name, else the
     * note as it is.
     */
    private function withoutHeadName(string $note, string $head): string
    {
        $words = fn (string $text): string => trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtoupper($text)));
        // A head such as "PORT CHARGE NO:" or "NOC CHARGE 03" ends with a serial that its note does not have.
        $names = array_filter([$words($head), preg_replace('/( (NO|\d+))+$/', '', $words($head))]);

        if (in_array($words($note), $names, true)) {
            return '';
        }

        for ($at = strpos($note, '('); $at !== false; $at = strpos($note, '(', $at + 1)) {
            $rest = substr($note, $at);

            if (str_ends_with($rest, ')') && in_array($words(substr($note, 0, $at)), $names, true)) {
                return $rest;
            }
        }

        return $note;
    }

    protected function casts(): array
    {
        return [
            'rate'      => 'decimal:2',
            'qty'       => 'decimal:3',
            'apply_vat' => 'boolean',
        ];
    }

    public function expenseCategory()
    {
        return $this->belongsTo(ChevronExpenseCategory::class, 'expense_category_id');
    }

    public function expenseHead()
    {
        return $this->belongsTo(ChevronExpenseHead::class, 'expense_head_id');
    }
}
