<?php

namespace App\Http\Controllers\NasFreights;

use App\Http\Controllers\Controller;
use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsCustomerBill;
use App\Models\NasFreights\NasFreightsCustomerBillItem;
use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingBill;
use App\Models\NasFreights\NasFreightsFreightExportBookingExpense;
use App\Models\NasFreights\NasFreightsSupplier;
use App\Models\NasFreights\NasFreightsSupplierBill;
use App\Models\NasFreights\NasFreightsSupplierPayment;
use App\Models\NasFreights\NasFreightsSupplierPaymentItem;
use App\Models\NasFreights\NasFreightsTransportMoneyReceipt;
use App\Models\NasFreights\NasFreightsTransportMoneyReceiptItem;
use App\Models\User;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $monthStart = now()->startOfMonth()->toDateString();

        $canSeeBooking = $user->hasPermission('freight.booking.list');
        $canSeeCustomerBill = $user->hasPermission('freight.customer-bill.list');
        $canSeeSupplierBill = $user->hasPermission('freight.supplier-bill.list');
        $canSeeDueList = $user->hasPermission('freight.due-list.view');
        $canSeeMoneyReceipt = $user->hasPermission('freight.money-receipt.list');
        $canSeeSupplierPayment = $user->hasPermission('freight.supplier-payment.list');
        $canSeeCustomer = $user->hasPermission('freight.customer.list');
        $canSeeSupplier = $user->hasPermission('freight.supplier.list');

        $stats = [];

        if ($canSeeBooking) {
            $stats['bookings_total'] = NasFreightsBooking::count();
            $stats['bookings_month'] = NasFreightsBooking::whereDate('job_date', '>=', $monthStart)->count();
            $stats['bookings_draft'] = NasFreightsBooking::where('status', 'Draft')->count();
            $stats['bookings_approved'] = NasFreightsBooking::where('status', 'Approved')->count();
            $stats['bookings_rejected'] = NasFreightsBooking::where('status', 'Rejected')->count();
        }

        if ($canSeeCustomerBill || $canSeeDueList) {
            $stats['cust_bills_draft'] = NasFreightsCustomerBill::where('status', 'Draft')->count();
            $stats['cust_bills_confirmed'] = NasFreightsCustomerBill::where('status', 'Approved')->count();
            $stats['cust_bills_paid'] = NasFreightsCustomerBill::where('status', 'Paid')->count();
            $stats['cust_due_amount'] = (float) NasFreightsCustomerBill::where('status', 'Approved')
                ->selectRaw('COALESCE(SUM(total_amount - ('.NasFreightsCustomerBill::COVERED_SQL.')), 0) as due')
                ->value('due');
        }

        if ($canSeeSupplierBill || $canSeeDueList) {
            $stats['sup_bills_draft'] = NasFreightsSupplierBill::where('status', 'Draft')->count();
            $stats['sup_bills_confirmed'] = NasFreightsSupplierBill::where('status', 'Approved')->count();
            $stats['sup_bills_paid'] = NasFreightsSupplierBill::where('status', 'Paid')->count();
            $stats['sup_due_amount'] = (float) NasFreightsSupplierBill::where('status', 'Approved')
                ->selectRaw('COALESCE(SUM(total_amount - ('.NasFreightsSupplierBill::COVERED_SQL.')), 0) as due')
                ->value('due');
        }

        if ($canSeeMoneyReceipt) {
            // Money received only: an advance adjustment uses money that was already counted.
            $money = NasFreightsTransportMoneyReceiptItem::where('payment_type', '!=', NasFreightsTransportMoneyReceipt::ADVANCE_ADJUSTMENT);
            $stats['receipts_month'] = (clone $money)->whereHas('receipt', fn ($receipt) => $receipt->whereDate('receipt_date', '>=', $monthStart))->sum('amount');
            $stats['receipts_total'] = $money->sum('amount');
        }

        if ($canSeeSupplierPayment) {
            // Money paid only: an advance adjustment uses money that was already counted.
            $paid = NasFreightsSupplierPaymentItem::where('payment_type', '!=', NasFreightsSupplierPayment::ADVANCE_ADJUSTMENT);
            $stats['payments_month'] = (clone $paid)->whereHas('payment', fn ($payment) => $payment->whereDate('payment_date', '>=', $monthStart))->sum('amount');
            $stats['payments_total'] = $paid->sum('amount');
        }

        if ($canSeeCustomer) {
            $stats['total_customers'] = NasFreightsCustomer::where('status', 'Active')->count();
        }

        if ($canSeeSupplier) {
            $stats['total_suppliers'] = NasFreightsSupplier::where('is_active', true)->count();
        }

        $recentBookings = $canSeeBooking
            ? NasFreightsBooking::where('branch_id', session('nas_freights_branch_id'))->latest()->limit(8)->get()
            : collect();

        $billedBookingIds = $recentBookings->isNotEmpty()
            ? NasFreightsCustomerBillItem::whereIn('booking_id', $recentBookings->pluck('id'))->pluck('booking_id')->flip()->toArray()
            : [];

        $customerDueBills = $canSeeDueList
            ? NasFreightsCustomerBill::where('status', 'Approved')->latest('bill_date')->limit(6)->get()
            : collect();

        $supplierDueBills = $canSeeDueList
            ? NasFreightsSupplierBill::where('status', 'Approved')->latest('bill_date')->limit(6)->get()
            : collect();

        $export = $this->exportOverview($user);

        return view('nas-freights.dashboard', compact(
            'stats', 'recentBookings', 'billedBookingIds', 'customerDueBills', 'supplierDueBills',
            'canSeeBooking', 'canSeeCustomerBill', 'canSeeSupplierBill', 'canSeeDueList',
            'canSeeMoneyReceipt', 'canSeeSupplierPayment', 'canSeeCustomer', 'canSeeSupplier', 'export',
        ));
    }

    /**
     * Freight Export figures of the active branch. A figure is only queried when the user holds the
     * permission of its module.
     *
     * @return array<string, mixed>
     */
    private function exportOverview(User $user): array
    {
        $can = [
            'jobs'      => $user->hasPermission('freight.export-booking.list'),
            'viewJob'   => $user->hasPermission('freight.export-booking.view'),
            'createJob' => $user->hasPermission('freight.export-booking.create'),
            'bills'     => $user->hasPermission('freight.export-booking-bill.list'),
            'viewBill'  => $user->hasPermission('freight.export-booking-bill.view'),
            'expense'   => $user->hasPermission('freight.export-booking.expense-manage'),
            'transport' => $user->hasPermission('freight.export-booking.transport-manage'),
        ];

        $export = [
            'can'     => $can,
            'visible' => $can['jobs'] || $can['bills'] || $can['expense'] || $can['transport'],
        ];

        $branchId = session('nas_freights_branch_id');
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();

        $jobs = fn () => NasFreightsFreightExportBooking::where('branch_id', $branchId);
        $bills = fn () => NasFreightsFreightExportBookingBill::where('branch_id', $branchId);
        $thisMonth = fn ($query, string $column) => $query
            ->whereDate($column, '>=', $monthStart)
            ->whereDate($column, '<=', $monthEnd);

        if ($can['jobs']) {
            $counts = $jobs()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

            $export['statusCounts'] = collect(NasFreightsFreightExportBooking::statuses())
                ->mapWithKeys(fn (string $status) => [$status => (int) ($counts[$status] ?? 0)]);
            $export['jobsTotal'] = (int) $counts->sum();
            $export['jobsMonth'] = $thisMonth($jobs(), 'booking_date')->count();
            $export['recentJobs'] = $jobs()->with('customer')
                ->when($can['bills'], fn ($query) => $query->withExists('bills'))
                ->latest('booking_date')->latest('id')->limit(6)->get();
        }

        if ($can['bills']) {
            $export['billedMonth'] = (float) $thisMonth($bills(), 'bill_date')
                ->selectRaw('COALESCE(SUM(total_bdt_amount + vat_amount_bdt), 0) as total')
                ->value('total');
            $export['draftBills'] = $bills()->where('status', 'Draft')->count();
            $export['recentBills'] = $bills()->with('exportBooking.customer')
                ->latest('bill_date')->latest('id')->limit(6)->get();

            if ($can['jobs']) {
                $export['unbilledJobs'] = $jobs()->where('status', '!=', 'Cancelled')->doesntHave('bills')->count();
            }
        }

        if ($can['expense']) {
            $export['expenseMonth'] = (float) $thisMonth(NasFreightsFreightExportBookingExpense::query(), 'date')
                ->whereIn('booking_id', $jobs()->select('id'))
                ->sum('total_expense_amount');
        }

        if ($can['transport']) {
            $export['transportMonth'] = (float) $thisMonth($jobs(), 'booking_date')->sum('transport_amount');
        }

        return $export;
    }
}
