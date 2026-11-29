<?php

namespace Tests\Feature\NasFreights;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * The import step gets the stored file's path back from the browser. Only a file that the preview
 * step stored may be read or deleted.
 */
class ImportFilePathTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();
        Storage::fake();

        $this->actingAs((new User)->forceFill(['id' => 1, 'name' => 'Boss', 'is_super' => true, 'is_active' => true]))
            ->withSession(['active_company_id' => 2, 'active_company_slug' => 'nas-freights', 'nas_freights_branch_id' => 1]);
    }

    private function sheet(): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([['Heading']], null, 'A1');
        $path = tempnam(sys_get_temp_dir(), 'path').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'sheet.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function imports(): array
    {
        return [
            'booking updates'       => ['booking-updates'],
            'bookings'              => ['bookings'],
            'customer bills'        => ['customer-bills'],
            'customer bill summary' => ['customer-bill-summary'],
            'supplier payments'     => ['supplier-payments'],
            'vehicles'              => ['vehicles'],
        ];
    }

    #[DataProvider('imports')]
    public function test_a_path_outside_the_import_folder_is_refused(string $import): void
    {
        // A readable spreadsheet that the preview step did not store.
        Storage::put('private.xlsx', file_get_contents($this->sheet()->getPathname()));
        Storage::put('imports/nested/a.xlsx', file_get_contents($this->sheet()->getPathname()));

        foreach (['private.xlsx', 'imports/../private.xlsx', '../private.xlsx', 'imports/nested/a.xlsx', 'imports\\..\\private.xlsx', "imports/a.xlsx\n", '/etc/passwd'] as $path) {
            $this->post(route("nas-freights.import.{$import}.import"), ['file_path' => $path])
                ->assertSessionHasErrors('file_path');
        }

        Storage::assertExists(['private.xlsx', 'imports/nested/a.xlsx']);
        $this->assertSame(0, Activity::count(), 'Nothing ran.');
    }

    #[DataProvider('imports')]
    public function test_a_file_that_is_no_longer_there_is_reported(string $import): void
    {
        $this->post(route("nas-freights.import.{$import}.import"), ['file_path' => 'imports/gone.xlsx'])
            ->assertSessionHasErrors('file_path');
    }

    public function test_a_file_stored_the_way_the_preview_stores_it_is_accepted_and_then_removed(): void
    {
        $path = $this->sheet()->store('imports');

        $this->post(route('nas-freights.import.vehicles.import'), ['file_path' => $path])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        Storage::assertMissing($path);
    }
}
