<?php

namespace Tests\Feature\Chevron;

use App\Services\Chevron\BillDetails\BillDetailBillCandidate;
use App\Services\Chevron\BillDetails\BillDetailBlock;
use App\Services\Chevron\BillDetails\BillDetailLine;
use App\Services\Chevron\BillDetails\BillDetailMatcher;
use App\Services\Chevron\BillDetails\BillDetailStatus;
use Tests\TestCase;

class BillDetailMatcherTest extends TestCase
{
    private BillDetailMatcher $matcher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->matcher = new BillDetailMatcher;
    }

    public function test_a_bill_with_only_an_advance_matches_exactly(): void
    {
        $block = $this->block(lines: [920873.45, 150, 6880, 21531.39], fileTotal: 949434.84, advance: 920873.45, serial: 1765);

        $match = $this->matcher->match($block, $this->index($this->bill(1, '2026/001765', net: 28561.39)));

        $this->assertSame(BillDetailStatus::Ready, $match->status);
        $this->assertSame(1, $match->bill->id);
        $this->assertEquals(0.0, $match->deduction);
    }

    public function test_a_bill_with_tax_is_ready_and_the_deduction_is_the_gap(): void
    {
        $block = $this->block(lines: [11500, 6850, 100, 2390], fileTotal: 20840);

        $match = $this->matcher->match($block, $this->index($this->bill(1, '2026/000700', net: 16850.87)));

        $this->assertSame(BillDetailStatus::Ready, $match->status);
        $this->assertEquals(3989.13, $match->deduction);
    }

    public function test_the_block_title_picks_the_transport_bill_of_the_same_number(): void
    {
        $index = $this->index(
            $this->bill(1, '2026/002429', net: 66379.74),
            $this->bill(2, '2026/002429_PB', type: 'Transport', net: 40608.69),
        );

        $match = $this->matcher->match($this->block(lines: [44000.0, 1000.0], type: BillDetailBlock::TYPE_TRANSPORT, serial: 2429), $index);
        $this->assertSame([BillDetailStatus::Ready, 2], [$match->status, $match->bill->id]);

        $match = $this->matcher->match($this->block(lines: [70000.0], type: BillDetailBlock::TYPE_CNF, serial: 2429), $index);
        $this->assertSame([BillDetailStatus::Ready, 1], [$match->status, $match->bill->id]);
    }

    public function test_a_block_without_a_database_bill_is_listed_as_such(): void
    {
        $match = $this->matcher->match($this->block(lines: [100.0]), []);

        $this->assertSame(BillDetailStatus::NoDbBill, $match->status);
        $this->assertNull($match->bill);
    }

    public function test_a_block_without_lines_has_no_particular_table(): void
    {
        $this->assertSame(BillDetailStatus::NoParticularTable, $this->matcher->match($this->block(lines: [], hasTable: false), [])->status);
        $this->assertSame(BillDetailStatus::NoParticularTable, $this->matcher->match($this->block(lines: []), $this->index($this->bill(1, '2026/000700', net: 10)))->status);
    }

    public function test_a_saved_amount_of_zero_is_ready_only_when_the_advance_covers_the_bill(): void
    {
        $index = $this->index($this->bill(1, '2026/000700', net: 0.0));

        $covered = $this->matcher->match($this->block(lines: [1000.0], advance: 1000.0), $index);
        $more = $this->matcher->match($this->block(lines: [1000.0], advance: 1500.0), $index);
        $less = $this->matcher->match($this->block(lines: [1000.0], advance: 995.0), $index);

        $this->assertSame([BillDetailStatus::Ready, BillDetailStatus::Ready, BillDetailStatus::DeductionTooBig], [$covered->status, $more->status, $less->status]);
        $this->assertEquals([0.0, 0.0, 5.0], [$covered->deduction, $more->deduction, $less->deduction]);
    }

    public function test_a_saved_amount_above_the_file_is_not_written(): void
    {
        $match = $this->matcher->match($this->block(lines: [33151.31], advance: 0.0), $this->index($this->bill(1, '2026/000700', net: 139551.31)));

        $this->assertSame(BillDetailStatus::NetAboveFile, $match->status);
        $this->assertEquals(-106400, $match->deduction);
    }

    public function test_a_gap_over_the_limit_is_not_written(): void
    {
        $match = $this->matcher->match($this->block(lines: [49500.0]), $this->index($this->bill(1, '2026/000700', net: 16850.87)));

        $this->assertSame(BillDetailStatus::DeductionTooBig, $match->status);
    }

    public function test_lines_that_differ_from_the_file_total_are_not_written(): void
    {
        $match = $this->matcher->match($this->block(lines: [100.0, 50.0], fileTotal: 151.0), $this->index($this->bill(1, '2026/000700', net: 150)));

        $this->assertSame(BillDetailStatus::LinesNeTotal, $match->status);
    }

    public function test_a_bill_that_has_lines_already_is_left_alone(): void
    {
        $match = $this->matcher->match($this->block(lines: [100.0]), $this->index($this->bill(1, '2026/000700', net: 100, hasItems: true)));

        $this->assertSame(BillDetailStatus::DetailsExist, $match->status);
    }

    public function test_several_bills_of_one_number_are_told_apart_by_the_amount(): void
    {
        $index = $this->index(
            $this->bill(1, '2026/002429', net: 66379.74),
            $this->bill(3, '2026/002429_PB1', net: 0.0),
        );

        $match = $this->matcher->match($this->block(lines: [66379.74], serial: 2429), $index);

        $this->assertSame([BillDetailStatus::Ready, 1], [$match->status, $match->bill->id]);
    }

    public function test_several_bills_that_all_fit_stay_ambiguous(): void
    {
        $index = $this->index(
            $this->bill(1, '2026/000953', net: 40010.84),
            $this->bill(2, '2026/000953_PB', net: 40000.0),
        );

        $match = $this->matcher->match($this->block(lines: [41000.0], serial: 953), $index);

        $this->assertSame(BillDetailStatus::Ambiguous, $match->status);
    }

    public function test_a_bill_explained_to_the_paisa_wins_over_a_partial_bill_that_only_fits_the_range(): void
    {
        $index = $this->index(
            $this->bill(1, '2026/000111', net: 122046.49),
            $this->bill(2, '2026/000111_PB', net: 58870.0),
        );

        $match = $this->matcher->match($this->block(lines: [253703.49], advance: 131657.0, serial: 111), $index);

        $this->assertSame([BillDetailStatus::Ready, 1], [$match->status, $match->bill->id]);
        $this->assertEquals(0.0, $match->deduction);
    }

    public function test_a_saved_amount_equal_to_the_lines_says_the_advance_was_not_taken_off(): void
    {
        $match = $this->matcher->match($this->block(lines: [392247.02], advance: 310907.0), $this->index($this->bill(1, '2026/000700', net: 392247.02)));

        $this->assertSame(BillDetailStatus::NetAboveFile, $match->status);
        $this->assertStringContainsString('did not take the advance off', $match->note);
    }

    public function test_copies_with_the_same_lines_count_once_and_different_files_are_all_left_out(): void
    {
        $bill = $this->bill(1, '2026/000700', net: 100);
        $original = $this->matcher->match($this->block(lines: [100.0], file: 'a/700.xls'), $this->index($bill));
        $copy = $this->matcher->match($this->block(lines: [100.0], file: 'a/700 - C.xls'), $this->index($bill));
        $other = $this->matcher->match($this->block(lines: [90.0, 10.0], file: 'a/700 - USER.xls'), $this->index($bill));

        $same = $this->matcher->markDuplicates([$original, $copy]);
        $this->assertSame([BillDetailStatus::Ready, BillDetailStatus::SameAsOtherFile], [$same[0]->status, $same[1]->status]);
        $this->assertStringContainsString('a/700.xls', $same[1]->note);

        $different = $this->matcher->markDuplicates([$original, $copy, $other]);
        $this->assertSame(
            [BillDetailStatus::FilesDiffer, BillDetailStatus::FilesDiffer, BillDetailStatus::FilesDiffer],
            array_map(fn ($match) => $match->status, $different),
        );
        $this->assertStringContainsString('a/700 - USER.xls', $different[0]->note);
    }

    public function test_the_one_file_that_explains_the_saved_amount_to_the_paisa_wins_over_a_cancelled_draft(): void
    {
        $bill = $this->bill(1, '2026/000441', net: 194705.55);
        $full = $this->matcher->match($this->block(lines: [665533.84], advance: 470828.29, serial: 441, file: 'nuvista/441.xls'), $this->index($bill));
        $draft = $this->matcher->match($this->block(lines: [270000.0], serial: 441, file: 'nuvista/441 Part_B CANCLE.xls'), $this->index($bill));

        $this->assertSame([BillDetailStatus::Ready, BillDetailStatus::Ready], [$full->status, $draft->status]);

        foreach ([[$full, $draft], [$draft, $full]] as $order) {
            $result = $this->matcher->markDuplicates($order);
            $byFile = [];
            foreach ($result as $match) {
                $byFile[basename($match->block->file)] = $match;
            }

            $this->assertSame(BillDetailStatus::Ready, $byFile['441.xls']->status);
            $this->assertSame(BillDetailStatus::OtherFileUsed, $byFile['441 Part_B CANCLE.xls']->status);
            $this->assertStringContainsString('nuvista/441.xls', $byFile['441 Part_B CANCLE.xls']->note);
        }
    }

    public function test_a_copy_of_the_exact_file_counts_with_it_and_two_different_exact_files_are_all_left_out(): void
    {
        $bill = $this->bill(1, '2026/000700', net: 100);
        $exact = $this->matcher->match($this->block(lines: [100.0], file: 'a/700.xls'), $this->index($bill));
        $copy = $this->matcher->match($this->block(lines: [100.0], file: 'a/700 - C.xls'), $this->index($bill));
        $draft = $this->matcher->match($this->block(lines: [130.0], file: 'a/700 draft.xls'), $this->index($bill));
        $otherExact = $this->matcher->match($this->block(lines: [60.0, 40.0], file: 'a/700 - USER.xls'), $this->index($bill));

        $result = $this->matcher->markDuplicates([$draft, $exact, $copy]);
        $this->assertSame(
            [BillDetailStatus::OtherFileUsed, BillDetailStatus::Ready, BillDetailStatus::SameAsOtherFile],
            array_map(fn ($match) => $match->status, $result),
        );
        $this->assertStringContainsString('Same amounts as a/700.xls', $result[2]->note);

        $result = $this->matcher->markDuplicates([$exact, $otherExact, $draft]);
        $this->assertSame(
            [BillDetailStatus::FilesDiffer, BillDetailStatus::FilesDiffer, BillDetailStatus::FilesDiffer],
            array_map(fn ($match) => $match->status, $result),
        );
    }

    public function test_a_copy_that_spells_a_line_differently_is_the_same_file_and_only_real_conflicts_are_problems(): void
    {
        $bill = $this->bill(1, '2026/001252', net: 100);
        $plain = $this->matcher->match($this->block(lines: [60.0, 40.0], file: 'bat/1252.xls', serial: 1252), $this->index($bill));
        $spelled = $this->matcher->match(new BillDetailBlock('bat/1252-USER.xls', 'BILL', 13, '2026', 1252, '', null, true, [new BillDetailLine('Wharfrent Charge', 40.0), new BillDetailLine('Agency commission', 60.0)], 100.0, null), $this->index($bill));

        $result = $this->matcher->markDuplicates([$plain, $spelled]);
        $this->assertSame([BillDetailStatus::Ready, BillDetailStatus::SameAsOtherFile], array_map(fn ($match) => $match->status, $result));

        $this->assertFalse(BillDetailStatus::Ready->isProblem());
        $this->assertFalse(BillDetailStatus::SameAsOtherFile->isProblem());
        $this->assertFalse(BillDetailStatus::OtherFileUsed->isProblem());
        $this->assertTrue(BillDetailStatus::FilesDiffer->isProblem());
        $this->assertTrue(BillDetailStatus::NoDbBill->isProblem());
    }

    public function test_the_note_of_files_that_differ_says_when_a_file_name_names_another_bill(): void
    {
        $bill = $this->bill(1, '2026/002627_PB', net: 100);
        $named = $this->matcher->match($this->block(lines: [100.0], serial: 2627, file: 'bat/Export/2627.xlsx'), $this->index($bill));
        $copied = $this->matcher->match($this->block(lines: [120.0], serial: 2627, file: 'bat/Export/2629.xlsx'), $this->index($bill));

        $result = $this->matcher->markDuplicates([$named, $copied]);

        // 2627.xlsx explains the saved amount to the paisa, so it is used and the file copied from it is not a problem.
        $this->assertSame([BillDetailStatus::Ready, BillDetailStatus::OtherFileUsed], array_map(fn ($match) => $match->status, $result));

        $a = $this->matcher->match($this->block(lines: [110.0], serial: 2627, file: 'bat/Export/2627.xlsx'), $this->index($bill));
        $b = $this->matcher->match($this->block(lines: [120.0], serial: 2627, file: 'bat/Export/2629.xlsx'), $this->index($bill));
        $result = $this->matcher->markDuplicates([$a, $b]);
        $this->assertSame(BillDetailStatus::FilesDiffer, $result[0]->status);
        $this->assertStringContainsString('2629.xlsx (120.00, file name says 2629)', $result[0]->note);
        $this->assertStringNotContainsString('2627.xlsx (110.00, file name says', $result[0]->note);
    }

    public function test_a_layout_can_allow_a_bigger_deduction_than_the_default(): void
    {
        $index = $this->index($this->bill(1, '2026/000700', net: 40.0));

        $default = $this->matcher->match($this->block(lines: [100.0]), $index);
        $this->assertSame(BillDetailStatus::DeductionTooBig, $default->status);
        $this->assertStringContainsString('over 35%', $default->note);

        $wide = $this->matcher->match($this->block(lines: [100.0], deductionLimit: 0.7), $index);
        $this->assertSame(BillDetailStatus::Ready, $wide->status);
        $this->assertEquals(60.0, $wide->deduction);

        $tooWide = $this->matcher->match($this->block(lines: [100.0], deductionLimit: 0.7), $this->index($this->bill(1, '2026/000700', net: 20.0)));
        $this->assertSame(BillDetailStatus::DeductionTooBig, $tooWide->status);
        $this->assertStringContainsString('over 70%', $tooWide->note);
    }

    public function test_a_block_that_is_not_ready_never_counts_as_a_duplicate(): void
    {
        $bill = $this->bill(1, '2026/000700', net: 100);
        $ready = $this->matcher->match($this->block(lines: [100.0], file: 'a/700.xls'), $this->index($bill));
        $draft = $this->matcher->match($this->block(lines: [500.0], file: 'a/Copy of 700.xls'), $this->index($bill));

        $this->assertSame(BillDetailStatus::DeductionTooBig, $draft->status);

        $result = $this->matcher->markDuplicates([$ready, $draft]);
        $this->assertSame([BillDetailStatus::Ready, BillDetailStatus::DeductionTooBig], [$result[0]->status, $result[1]->status]);
    }

    /**
     * @param  list<float>  $lines
     */
    private function block(array $lines, ?float $fileTotal = null, ?float $advance = null, ?string $type = null, int $serial = 700, bool $hasTable = true, string $file = 'bat/700.xls', ?float $deductionLimit = null): BillDetailBlock
    {
        return new BillDetailBlock(
            file: $file,
            sheet: 'BILL',
            row: 13,
            year: '2026',
            serial: $serial,
            suffix: '',
            type: $type,
            hasTable: $hasTable,
            lines: array_map(fn (float $amount, int $position) => new BillDetailLine('Line '.($position + 1), $amount), $lines, array_keys($lines)),
            fileTotal: $fileTotal,
            advance: $advance,
            deductionLimit: $deductionLimit,
        );
    }

    private function bill(int $id, string $billNo, float $net, string $type = 'C&F', bool $hasItems = false): BillDetailBillCandidate
    {
        return new BillDetailBillCandidate($id, $billNo, $type, $net, $hasItems, 'Customer');
    }

    /**
     * @return array<string, list<BillDetailBillCandidate>>
     */
    private function index(BillDetailBillCandidate ...$bills): array
    {
        $index = [];
        foreach ($bills as $bill) {
            preg_match('#^(\d{4})/0*(\d+)#', $bill->billNo, $parts);
            $index[$parts[1].'|'.$parts[2]][] = $bill;
        }

        return $index;
    }
}
