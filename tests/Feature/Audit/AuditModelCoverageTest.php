<?php

namespace Tests\Feature\Audit;

use App\Models\Accounting\AccVoucherLine;
use App\Models\Chevron\ChevronBillItem;
use App\Models\Chevron\ChevronJobAssessableValue;
use App\Models\Chevron\ChevronJobCargoLine;
use App\Models\Chevron\ChevronJobExpenseItem;
use App\Models\Chevron\ChevronJobPacking;
use App\Models\Chevron\ChevronMoneyReceiptAllocation;
use App\Models\Chevron\ChevronMoneyReceiptItem;
use App\Models\Chevron\ChevronMoneyRefundItem;
use App\Models\Concerns\HasAuditUsers;
use App\Models\EmployeeBranchAccess;
use App\Models\NasFreights;
use App\Models\NasTrading;
use App\Models\Permission;
use App\Models\UserBranchAccess;
use Illuminate\Database\Eloquent\Model;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * A new model must either record who wrote it or be listed as not needing that. This does not
 * prove that a controller fills the columns; the module tests do.
 */
class AuditModelCoverageTest extends TestCase
{
    /** Line rows (their document is stamped), pivots and framework tables. */
    private const EXCLUDED = [
        AccVoucherLine::class,
        ChevronBillItem::class,
        ChevronJobAssessableValue::class,
        ChevronJobCargoLine::class,
        ChevronJobExpenseItem::class,
        ChevronJobPacking::class,
        ChevronMoneyReceiptAllocation::class,
        ChevronMoneyReceiptItem::class,
        ChevronMoneyRefundItem::class,
        NasFreights\NasFreightsBookingItem::class,
        NasFreights\NasFreightsBookingProduct::class,
        NasFreights\NasFreightsCustomerBillItem::class,
        NasFreights\NasFreightsFreightBookingExpenseItem::class,
        NasFreights\NasFreightsFreightBookingItem::class,
        NasFreights\NasFreightsFreightBookingOtherCost::class,
        NasFreights\NasFreightsFreightExportBookingBillItem::class,
        NasFreights\NasFreightsFreightExportBookingItem::class,
        NasFreights\NasFreightsFreightExportBookingPartyInvoice::class,
        NasFreights\NasFreightsFreightExportBookingTransportItem::class,
        NasFreights\NasFreightsFreightImportBookingBillItem::class,
        NasFreights\NasFreightsExportMoneyReceiptAllocation::class,
        NasFreights\NasFreightsExportMoneyReceiptItem::class,
        NasFreights\NasFreightsImportMoneyReceiptAllocation::class,
        NasFreights\NasFreightsImportMoneyReceiptItem::class,
        NasFreights\NasFreightsTransportMoneyReceiptAllocation::class,
        NasFreights\NasFreightsTransportMoneyReceiptItem::class,
        NasFreights\NasFreightsSupplierPaymentAllocation::class,
        NasFreights\NasFreightsSupplierPaymentItem::class,
        NasFreights\NasFreightsRfqItem::class,
        NasFreights\NasFreightsSupplierBillItem::class,
        NasTrading\NasTradingCustomerBillItem::class,
        NasTrading\NasTradingDeliveryItem::class,
        NasTrading\NasTradingLcBillOfEntry::class,
        NasTrading\NasTradingLcBillPaid::class,
        NasTrading\NasTradingLcBillStatementItem::class,
        NasTrading\NasTradingLcDutyAdvance::class,
        NasTrading\NasTradingLcInvoiceValue::class,
        NasTrading\NasTradingLcItem::class,
        NasTrading\NasTradingLcOtherCharge::class,
        NasTrading\NasTradingLcPayment::class,
        NasTrading\NasTradingLcRtValue::class,
        NasTrading\NasTradingShipmentCost::class,
        NasTrading\NasTradingShipmentItem::class,
        EmployeeBranchAccess::class,
        Permission::class,
        UserBranchAccess::class,
    ];

    /**
     * @return list<class-string<Model>>
     */
    private function models(): array
    {
        $models = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Models'), RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            $class = 'App\\Models\\'.str_replace(['/', '\\', '.php'], ['\\', '\\', ''], substr($file->getPathname(), strlen(app_path('Models')) + 1));

            if (class_exists($class) && is_subclass_of($class, Model::class)) {
                $models[] = $class;
            }
        }

        return $models;
    }

    /**
     * @return list<class-string<Model>>
     */
    private function auditedModels(): array
    {
        return array_values(array_filter($this->models(), fn (string $class) => in_array(HasAuditUsers::class, class_uses_recursive($class), true)));
    }

    public function test_every_model_is_audited_or_excluded(): void
    {
        $audited = $this->auditedModels();

        $undecided = array_values(array_filter(
            $this->models(),
            fn (string $class) => in_array($class, $audited, true) === in_array($class, self::EXCLUDED, true),
        ));

        $this->assertSame([], $undecided, 'Use HasAuditUsers and add the columns, or list the model in EXCLUDED.');
    }

    public function test_every_table_of_the_audit_migration_has_an_audited_model(): void
    {
        $migration = require glob(database_path('migrations/*_add_audit_user_columns.php'))[0];
        $tables = array_map(fn (string $class) => (new $class)->getTable(), $this->auditedModels());

        $this->assertSame([], array_values(array_diff($migration::TABLES, $tables)));
    }

    public function test_audit_columns_can_be_filled(): void
    {
        foreach ($this->auditedModels() as $class) {
            $model = new $class;

            $this->assertTrue($model->isFillable('created_by') && $model->isFillable('updated_by'), $class);
        }
    }
}
