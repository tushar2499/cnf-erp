<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [

            // ── System (company_id = null) ─────────────────────────────────

            // Admin Users
            ['company_id' => null, 'module' => 'Admin Users', 'name' => 'admin.users.list', 'sorting_order' => 10],
            ['company_id' => null, 'module' => 'Admin Users', 'name' => 'admin.users.view', 'sorting_order' => 11],
            ['company_id' => null, 'module' => 'Admin Users', 'name' => 'admin.users.create', 'sorting_order' => 12],
            ['company_id' => null, 'module' => 'Admin Users', 'name' => 'admin.users.edit', 'sorting_order' => 13],
            ['company_id' => null, 'module' => 'Admin Users', 'name' => 'admin.users.delete', 'sorting_order' => 14],

            // Roles
            ['company_id' => null, 'module' => 'Roles', 'name' => 'admin.roles.list', 'sorting_order' => 20],
            ['company_id' => null, 'module' => 'Roles', 'name' => 'admin.roles.view', 'sorting_order' => 21],
            ['company_id' => null, 'module' => 'Roles', 'name' => 'admin.roles.create', 'sorting_order' => 22],
            ['company_id' => null, 'module' => 'Roles', 'name' => 'admin.roles.edit', 'sorting_order' => 23],
            ['company_id' => null, 'module' => 'Roles', 'name' => 'admin.roles.delete', 'sorting_order' => 24],

            // Companies
            ['company_id' => null, 'module' => 'Companies', 'name' => 'admin.companies.list', 'sorting_order' => 30],
            ['company_id' => null, 'module' => 'Companies', 'name' => 'admin.companies.edit', 'sorting_order' => 31],

            // Employees
            ['company_id' => null, 'module' => 'Employees', 'name' => 'admin.employees.list', 'sorting_order' => 40],
            ['company_id' => null, 'module' => 'Employees', 'name' => 'admin.employees.view', 'sorting_order' => 41],
            ['company_id' => null, 'module' => 'Employees', 'name' => 'admin.employees.create', 'sorting_order' => 42],
            ['company_id' => null, 'module' => 'Employees', 'name' => 'admin.employees.edit', 'sorting_order' => 43],
            ['company_id' => null, 'module' => 'Employees', 'name' => 'admin.employees.delete', 'sorting_order' => 44],
            ['company_id' => null, 'module' => 'Employees', 'name' => 'admin.employees.branch-access', 'sorting_order' => 45],

            // Designations
            ['company_id' => null, 'module' => 'Designations', 'name' => 'admin.designations.list', 'sorting_order' => 50],
            ['company_id' => null, 'module' => 'Designations', 'name' => 'admin.designations.create', 'sorting_order' => 51],
            ['company_id' => null, 'module' => 'Designations', 'name' => 'admin.designations.edit', 'sorting_order' => 52],
            ['company_id' => null, 'module' => 'Designations', 'name' => 'admin.designations.delete', 'sorting_order' => 53],

            // Accounting — Chart of Accounts
            ['company_id' => null, 'module' => 'Chart of Accounts', 'name' => 'admin.accounting.coa.list', 'sorting_order' => 60],
            ['company_id' => null, 'module' => 'Chart of Accounts', 'name' => 'admin.accounting.coa.create', 'sorting_order' => 61],
            ['company_id' => null, 'module' => 'Chart of Accounts', 'name' => 'admin.accounting.coa.edit', 'sorting_order' => 62],
            ['company_id' => null, 'module' => 'Chart of Accounts', 'name' => 'admin.accounting.coa.delete', 'sorting_order' => 63],
            ['company_id' => null, 'module' => 'Chart of Accounts', 'name' => 'admin.accounting.coa.import', 'sorting_order' => 64],
            ['company_id' => null, 'module' => 'Transaction Mapping', 'name' => 'admin.accounting.mapping.list', 'sorting_order' => 65],
            ['company_id' => null, 'module' => 'Transaction Mapping', 'name' => 'admin.accounting.mapping.create', 'sorting_order' => 66],
            ['company_id' => null, 'module' => 'Transaction Mapping', 'name' => 'admin.accounting.mapping.edit', 'sorting_order' => 67],
            ['company_id' => null, 'module' => 'Transaction Mapping', 'name' => 'admin.accounting.mapping.delete', 'sorting_order' => 68],
            ['company_id' => null, 'module' => 'Voucher Posting', 'name' => 'admin.accounting.posting.list', 'sorting_order' => 70],
            ['company_id' => null, 'module' => 'Voucher Posting', 'name' => 'admin.accounting.posting.post', 'sorting_order' => 71],
            ['company_id' => null, 'module' => 'Vouchers', 'name' => 'admin.accounting.voucher.list', 'sorting_order' => 72],
            ['company_id' => null, 'module' => 'Vouchers', 'name' => 'admin.accounting.voucher.view', 'sorting_order' => 73],
            ['company_id' => null, 'module' => 'Vouchers', 'name' => 'admin.accounting.voucher.create', 'sorting_order' => 74],
            ['company_id' => null, 'module' => 'Vouchers', 'name' => 'admin.accounting.voucher.edit', 'sorting_order' => 75],
            ['company_id' => null, 'module' => 'Vouchers', 'name' => 'admin.accounting.voucher.cancel', 'sorting_order' => 76],
            ['company_id' => null, 'module' => 'Statement Upload', 'name' => 'admin.accounting.statement.list', 'sorting_order' => 77],
            ['company_id' => null, 'module' => 'Statement Upload', 'name' => 'admin.accounting.statement.upload', 'sorting_order' => 78],
            ['company_id' => null, 'module' => 'Statement Upload', 'name' => 'admin.accounting.statement.undo', 'sorting_order' => 79],
            ['company_id' => null, 'module' => 'Accounting Reports', 'name' => 'admin.accounting.report.ledger', 'sorting_order' => 80],
            ['company_id' => null, 'module' => 'Accounting Reports', 'name' => 'admin.accounting.report.trial-balance', 'sorting_order' => 81],
            ['company_id' => null, 'module' => 'Accounting Reports', 'name' => 'admin.accounting.report.profit-loss', 'sorting_order' => 82],
            ['company_id' => null, 'module' => 'Accounting Reports', 'name' => 'admin.accounting.report.balance-sheet', 'sorting_order' => 83],
            ['company_id' => null, 'module' => 'Accounting Reports', 'name' => 'admin.accounting.report.day-book', 'sorting_order' => 84],
            ['company_id' => null, 'module' => 'Accounting Reports', 'name' => 'admin.accounting.report.cash-book', 'sorting_order' => 85],

            // Activity Log
            ['company_id' => null, 'module' => 'Activity Log', 'name' => 'admin.activity-logs.list', 'sorting_order' => 90],

            // ── Chevron Lines (C&F) — company_id = 1 ──────────────────────

            // Jobs
            ['company_id' => 1, 'module' => 'Jobs', 'name' => 'cnf.job.list', 'sorting_order' => 10],
            ['company_id' => 1, 'module' => 'Jobs', 'name' => 'cnf.job.view', 'sorting_order' => 11],
            ['company_id' => 1, 'module' => 'Jobs', 'name' => 'cnf.job.create', 'sorting_order' => 12],
            ['company_id' => 1, 'module' => 'Jobs', 'name' => 'cnf.job.edit', 'sorting_order' => 13],
            ['company_id' => 1, 'module' => 'Jobs', 'name' => 'cnf.job.delete', 'sorting_order' => 14],
            ['company_id' => 1, 'module' => 'Jobs', 'name' => 'cnf.job.print', 'sorting_order' => 15],

            // Job Expenses
            ['company_id' => 1, 'module' => 'Job Expenses', 'name' => 'cnf.job-expense.list', 'sorting_order' => 20],
            ['company_id' => 1, 'module' => 'Job Expenses', 'name' => 'cnf.job-expense.create', 'sorting_order' => 21],
            ['company_id' => 1, 'module' => 'Job Expenses', 'name' => 'cnf.job-expense.edit', 'sorting_order' => 22],
            ['company_id' => 1, 'module' => 'Job Expenses', 'name' => 'cnf.job-expense.delete', 'sorting_order' => 23],
            ['company_id' => 1, 'module' => 'Job Expenses', 'name' => 'cnf.job-expense.post-voucher', 'sorting_order' => 24],
            ['company_id' => 1, 'module' => 'Job Expenses', 'name' => 'cnf.job-expense.approve', 'sorting_order' => 25],

            // Bills
            ['company_id' => 1, 'module' => 'Bills', 'name' => 'cnf.bill.list', 'sorting_order' => 30],
            ['company_id' => 1, 'module' => 'Bills', 'name' => 'cnf.bill.create', 'sorting_order' => 31],
            ['company_id' => 1, 'module' => 'Bills', 'name' => 'cnf.bill.edit', 'sorting_order' => 32],
            ['company_id' => 1, 'module' => 'Bills', 'name' => 'cnf.bill.delete', 'sorting_order' => 33],
            ['company_id' => 1, 'module' => 'Bills', 'name' => 'cnf.bill.print', 'sorting_order' => 34],
            ['company_id' => 1, 'module' => 'Bills', 'name' => 'cnf.bill.post-voucher', 'sorting_order' => 35],

            // Money Receipts
            ['company_id' => 1, 'module' => 'Money Receipts', 'name' => 'cnf.money-receipt.list', 'sorting_order' => 40],
            ['company_id' => 1, 'module' => 'Money Receipts', 'name' => 'cnf.money-receipt.create', 'sorting_order' => 41],
            ['company_id' => 1, 'module' => 'Money Receipts', 'name' => 'cnf.money-receipt.edit', 'sorting_order' => 42],
            ['company_id' => 1, 'module' => 'Money Receipts', 'name' => 'cnf.money-receipt.delete', 'sorting_order' => 43],
            ['company_id' => 1, 'module' => 'Money Receipts', 'name' => 'cnf.money-receipt.post-voucher', 'sorting_order' => 44],

            // Money Refunds
            ['company_id' => 1, 'module' => 'Money Refunds', 'name' => 'cnf.money-refund.list', 'sorting_order' => 45],
            ['company_id' => 1, 'module' => 'Money Refunds', 'name' => 'cnf.money-refund.create', 'sorting_order' => 46],
            ['company_id' => 1, 'module' => 'Money Refunds', 'name' => 'cnf.money-refund.edit', 'sorting_order' => 47],
            ['company_id' => 1, 'module' => 'Money Refunds', 'name' => 'cnf.money-refund.delete', 'sorting_order' => 48],
            ['company_id' => 1, 'module' => 'Money Refunds', 'name' => 'cnf.money-refund.post-voucher', 'sorting_order' => 49],

            // Customers
            ['company_id' => 1, 'module' => 'Customers', 'name' => 'cnf.customer.list', 'sorting_order' => 50],
            ['company_id' => 1, 'module' => 'Customers', 'name' => 'cnf.customer.view', 'sorting_order' => 51],
            ['company_id' => 1, 'module' => 'Customers', 'name' => 'cnf.customer.create', 'sorting_order' => 52],
            ['company_id' => 1, 'module' => 'Customers', 'name' => 'cnf.customer.edit', 'sorting_order' => 53],
            ['company_id' => 1, 'module' => 'Customers', 'name' => 'cnf.customer.delete', 'sorting_order' => 54],

            // Settings: Services
            ['company_id' => 1, 'module' => 'Services', 'name' => 'cnf.service.list', 'sorting_order' => 60],
            ['company_id' => 1, 'module' => 'Services', 'name' => 'cnf.service.create', 'sorting_order' => 61],
            ['company_id' => 1, 'module' => 'Services', 'name' => 'cnf.service.edit', 'sorting_order' => 62],
            ['company_id' => 1, 'module' => 'Services', 'name' => 'cnf.service.delete', 'sorting_order' => 63],

            // Settings: Job Types
            ['company_id' => 1, 'module' => 'Job Types', 'name' => 'cnf.job-type.list', 'sorting_order' => 70],
            ['company_id' => 1, 'module' => 'Job Types', 'name' => 'cnf.job-type.create', 'sorting_order' => 71],
            ['company_id' => 1, 'module' => 'Job Types', 'name' => 'cnf.job-type.edit', 'sorting_order' => 72],
            ['company_id' => 1, 'module' => 'Job Types', 'name' => 'cnf.job-type.delete', 'sorting_order' => 73],

            // Settings: Ports
            ['company_id' => 1, 'module' => 'Ports', 'name' => 'cnf.port.list', 'sorting_order' => 80],
            ['company_id' => 1, 'module' => 'Ports', 'name' => 'cnf.port.create', 'sorting_order' => 81],
            ['company_id' => 1, 'module' => 'Ports', 'name' => 'cnf.port.edit', 'sorting_order' => 82],
            ['company_id' => 1, 'module' => 'Ports', 'name' => 'cnf.port.delete', 'sorting_order' => 83],

            // Settings: Items
            ['company_id' => 1, 'module' => 'Items', 'name' => 'cnf.item.list', 'sorting_order' => 90],
            ['company_id' => 1, 'module' => 'Items', 'name' => 'cnf.item.create', 'sorting_order' => 91],
            ['company_id' => 1, 'module' => 'Items', 'name' => 'cnf.item.edit', 'sorting_order' => 92],
            ['company_id' => 1, 'module' => 'Items', 'name' => 'cnf.item.delete', 'sorting_order' => 93],

            // Settings: Branches
            ['company_id' => 1, 'module' => 'Branches', 'name' => 'cnf.branch.list', 'sorting_order' => 100],
            ['company_id' => 1, 'module' => 'Branches', 'name' => 'cnf.branch.create', 'sorting_order' => 101],
            ['company_id' => 1, 'module' => 'Branches', 'name' => 'cnf.branch.edit', 'sorting_order' => 102],
            ['company_id' => 1, 'module' => 'Branches', 'name' => 'cnf.branch.delete', 'sorting_order' => 103],

            // Settings: Expense Heads
            ['company_id' => 1, 'module' => 'Expense Heads', 'name' => 'cnf.expense-head.list', 'sorting_order' => 110],
            ['company_id' => 1, 'module' => 'Expense Heads', 'name' => 'cnf.expense-head.create', 'sorting_order' => 111],
            ['company_id' => 1, 'module' => 'Expense Heads', 'name' => 'cnf.expense-head.edit', 'sorting_order' => 112],
            ['company_id' => 1, 'module' => 'Expense Heads', 'name' => 'cnf.expense-head.delete', 'sorting_order' => 113],

            // Settings: Accounts
            ['company_id' => 1, 'module' => 'Accounts', 'name' => 'cnf.account.list', 'sorting_order' => 120],
            ['company_id' => 1, 'module' => 'Accounts', 'name' => 'cnf.account.create', 'sorting_order' => 121],
            ['company_id' => 1, 'module' => 'Accounts', 'name' => 'cnf.account.edit', 'sorting_order' => 122],

            // Settings: Expense Categories
            ['company_id' => 1, 'module' => 'Expense Categories', 'name' => 'cnf.expense-category.list', 'sorting_order' => 130],
            ['company_id' => 1, 'module' => 'Expense Categories', 'name' => 'cnf.expense-category.create', 'sorting_order' => 131],
            ['company_id' => 1, 'module' => 'Expense Categories', 'name' => 'cnf.expense-category.edit', 'sorting_order' => 132],
            ['company_id' => 1, 'module' => 'Expense Categories', 'name' => 'cnf.expense-category.delete', 'sorting_order' => 133],

            // Reports
            ['company_id' => 1, 'module' => 'Reports', 'name' => 'cnf.report.job-expense-summary', 'sorting_order' => 140],
            ['company_id' => 1, 'module' => 'Reports', 'name' => 'cnf.report.job-expense', 'sorting_order' => 141],
            ['company_id' => 1, 'module' => 'Reports', 'name' => 'cnf.report.job-bill', 'sorting_order' => 142],
            ['company_id' => 1, 'module' => 'Cargo Types', 'name' => 'cnf.cargo-type.list', 'sorting_order' => 150],
            ['company_id' => 1, 'module' => 'Cargo Types', 'name' => 'cnf.cargo-type.create', 'sorting_order' => 151],
            ['company_id' => 1, 'module' => 'Cargo Types', 'name' => 'cnf.cargo-type.edit', 'sorting_order' => 152],
            ['company_id' => 1, 'module' => 'Cargo Types', 'name' => 'cnf.cargo-type.delete', 'sorting_order' => 153],
            ['company_id' => 1, 'module' => 'Suppliers', 'name' => 'cnf.supplier.list', 'sorting_order' => 160],
            ['company_id' => 1, 'module' => 'Suppliers', 'name' => 'cnf.supplier.create', 'sorting_order' => 161],
            ['company_id' => 1, 'module' => 'Suppliers', 'name' => 'cnf.supplier.edit', 'sorting_order' => 162],
            ['company_id' => 1, 'module' => 'Suppliers', 'name' => 'cnf.supplier.delete', 'sorting_order' => 163],

            // ── NAS Freights — company_id = 2 ─────────────────────────────

            // RFQ
            ['company_id' => 2, 'module' => 'RFQ', 'name' => 'freight.rfq.list', 'sorting_order' => 10],
            ['company_id' => 2, 'module' => 'RFQ', 'name' => 'freight.rfq.view', 'sorting_order' => 11],
            ['company_id' => 2, 'module' => 'RFQ', 'name' => 'freight.rfq.create', 'sorting_order' => 12],
            ['company_id' => 2, 'module' => 'RFQ', 'name' => 'freight.rfq.edit', 'sorting_order' => 13],
            ['company_id' => 2, 'module' => 'RFQ', 'name' => 'freight.rfq.delete', 'sorting_order' => 14],
            ['company_id' => 2, 'module' => 'RFQ', 'name' => 'freight.rfq.update-status', 'sorting_order' => 15],
            ['company_id' => 2, 'module' => 'RFQ', 'name' => 'freight.rfq.convert', 'sorting_order' => 16],

            // Freight Import Bookings
            ['company_id' => 2, 'module' => 'Freight Import Bookings', 'name' => 'freight.import-booking.list', 'sorting_order' => 20],
            ['company_id' => 2, 'module' => 'Freight Import Bookings', 'name' => 'freight.import-booking.view', 'sorting_order' => 21],
            ['company_id' => 2, 'module' => 'Freight Import Bookings', 'name' => 'freight.import-booking.create', 'sorting_order' => 22],
            ['company_id' => 2, 'module' => 'Freight Import Bookings', 'name' => 'freight.import-booking.edit', 'sorting_order' => 23],
            ['company_id' => 2, 'module' => 'Freight Import Bookings', 'name' => 'freight.import-booking.delete', 'sorting_order' => 24],

            // Freight Export Bookings
            ['company_id' => 2, 'module' => 'Freight Export Bookings', 'name' => 'freight.export-booking.list', 'sorting_order' => 30],
            ['company_id' => 2, 'module' => 'Freight Export Bookings', 'name' => 'freight.export-booking.view', 'sorting_order' => 31],
            ['company_id' => 2, 'module' => 'Freight Export Bookings', 'name' => 'freight.export-booking.create', 'sorting_order' => 32],
            ['company_id' => 2, 'module' => 'Freight Export Bookings', 'name' => 'freight.export-booking.edit', 'sorting_order' => 33],
            ['company_id' => 2, 'module' => 'Freight Export Bookings', 'name' => 'freight.export-booking.delete', 'sorting_order' => 34],
            ['company_id' => 2, 'module' => 'Freight Export Bookings', 'name' => 'freight.export-booking.transport-manage', 'sorting_order' => 36],
            ['company_id' => 2, 'module' => 'Freight Export Bookings', 'name' => 'freight.export-booking.expense-manage', 'sorting_order' => 37],

            // Transport Bookings
            ['company_id' => 2, 'module' => 'Transport Bookings', 'name' => 'freight.booking.list', 'sorting_order' => 40],
            ['company_id' => 2, 'module' => 'Transport Bookings', 'name' => 'freight.booking.create', 'sorting_order' => 41],
            ['company_id' => 2, 'module' => 'Transport Bookings', 'name' => 'freight.booking.edit', 'sorting_order' => 42],
            ['company_id' => 2, 'module' => 'Transport Bookings', 'name' => 'freight.booking.delete', 'sorting_order' => 43],
            ['company_id' => 2, 'module' => 'Transport Bookings', 'name' => 'freight.booking.confirm', 'sorting_order' => 44],
            ['company_id' => 2, 'module' => 'Transport Bookings', 'name' => 'freight.booking.reject', 'sorting_order' => 45],
            ['company_id' => 2, 'module' => 'Transport Bookings', 'name' => 'freight.booking.print', 'sorting_order' => 46],
            ['company_id' => 2, 'module' => 'Transport Bookings', 'name' => 'freight.booking.view', 'sorting_order' => 47],
            ['company_id' => 2, 'module' => 'Transport Bookings', 'name' => 'freight.booking.correct', 'sorting_order' => 48],

            // Customer Bills
            ['company_id' => 2, 'module' => 'Customer Bills', 'name' => 'freight.customer-bill.list', 'sorting_order' => 50],
            ['company_id' => 2, 'module' => 'Customer Bills', 'name' => 'freight.customer-bill.view', 'sorting_order' => 51],
            ['company_id' => 2, 'module' => 'Customer Bills', 'name' => 'freight.customer-bill.create', 'sorting_order' => 52],
            ['company_id' => 2, 'module' => 'Customer Bills', 'name' => 'freight.customer-bill.edit', 'sorting_order' => 53],
            ['company_id' => 2, 'module' => 'Customer Bills', 'name' => 'freight.customer-bill.delete', 'sorting_order' => 54],
            ['company_id' => 2, 'module' => 'Customer Bills', 'name' => 'freight.customer-bill.print', 'sorting_order' => 55],
            ['company_id' => 2, 'module' => 'Customer Bills', 'name' => 'freight.customer-bill.confirm', 'sorting_order' => 56],

            // Due List
            ['company_id' => 2, 'module' => 'Due List', 'name' => 'freight.due-list.view', 'sorting_order' => 60],

            // Supplier Bills
            ['company_id' => 2, 'module' => 'Supplier Bills', 'name' => 'freight.supplier-bill.list', 'sorting_order' => 70],
            ['company_id' => 2, 'module' => 'Supplier Bills', 'name' => 'freight.supplier-bill.view', 'sorting_order' => 71],
            ['company_id' => 2, 'module' => 'Supplier Bills', 'name' => 'freight.supplier-bill.create', 'sorting_order' => 72],
            ['company_id' => 2, 'module' => 'Supplier Bills', 'name' => 'freight.supplier-bill.edit', 'sorting_order' => 73],
            ['company_id' => 2, 'module' => 'Supplier Bills', 'name' => 'freight.supplier-bill.delete', 'sorting_order' => 74],
            ['company_id' => 2, 'module' => 'Supplier Bills', 'name' => 'freight.supplier-bill.print', 'sorting_order' => 75],
            ['company_id' => 2, 'module' => 'Supplier Bills', 'name' => 'freight.supplier-bill.confirm', 'sorting_order' => 76],

            // Money Receipts
            ['company_id' => 2, 'module' => 'Money Receipts', 'name' => 'freight.money-receipt.list', 'sorting_order' => 80],
            ['company_id' => 2, 'module' => 'Money Receipts', 'name' => 'freight.money-receipt.view', 'sorting_order' => 81],
            ['company_id' => 2, 'module' => 'Money Receipts', 'name' => 'freight.money-receipt.create', 'sorting_order' => 82],
            ['company_id' => 2, 'module' => 'Money Receipts', 'name' => 'freight.money-receipt.print', 'sorting_order' => 83],
            ['company_id' => 2, 'module' => 'Money Receipts', 'name' => 'freight.money-receipt.edit', 'sorting_order' => 84],
            ['company_id' => 2, 'module' => 'Money Receipts', 'name' => 'freight.money-receipt.delete', 'sorting_order' => 85],

            // Supplier Payments
            ['company_id' => 2, 'module' => 'Supplier Payments', 'name' => 'freight.supplier-payment.list', 'sorting_order' => 90],
            ['company_id' => 2, 'module' => 'Supplier Payments', 'name' => 'freight.supplier-payment.view', 'sorting_order' => 91],
            ['company_id' => 2, 'module' => 'Supplier Payments', 'name' => 'freight.supplier-payment.create', 'sorting_order' => 92],
            ['company_id' => 2, 'module' => 'Supplier Payments', 'name' => 'freight.supplier-payment.print', 'sorting_order' => 93],
            ['company_id' => 2, 'module' => 'Supplier Payments', 'name' => 'freight.supplier-payment.edit', 'sorting_order' => 94],
            ['company_id' => 2, 'module' => 'Supplier Payments', 'name' => 'freight.supplier-payment.delete', 'sorting_order' => 95],

            // Vehicles
            ['company_id' => 2, 'module' => 'Vehicles', 'name' => 'freight.vehicle.list', 'sorting_order' => 100],
            ['company_id' => 2, 'module' => 'Vehicles', 'name' => 'freight.vehicle.view', 'sorting_order' => 101],
            ['company_id' => 2, 'module' => 'Vehicles', 'name' => 'freight.vehicle.create', 'sorting_order' => 102],
            ['company_id' => 2, 'module' => 'Vehicles', 'name' => 'freight.vehicle.edit', 'sorting_order' => 103],
            ['company_id' => 2, 'module' => 'Vehicles', 'name' => 'freight.vehicle.delete', 'sorting_order' => 104],

            // Suppliers (Stakeholders)
            ['company_id' => 2, 'module' => 'Suppliers', 'name' => 'freight.supplier.list', 'sorting_order' => 110],
            ['company_id' => 2, 'module' => 'Suppliers', 'name' => 'freight.supplier.create', 'sorting_order' => 111],
            ['company_id' => 2, 'module' => 'Suppliers', 'name' => 'freight.supplier.edit', 'sorting_order' => 112],
            ['company_id' => 2, 'module' => 'Suppliers', 'name' => 'freight.supplier.delete', 'sorting_order' => 113],

            // Customers (Stakeholders)
            ['company_id' => 2, 'module' => 'Customers', 'name' => 'freight.customer.list', 'sorting_order' => 120],
            ['company_id' => 2, 'module' => 'Customers', 'name' => 'freight.customer.view', 'sorting_order' => 121],
            ['company_id' => 2, 'module' => 'Customers', 'name' => 'freight.customer.create', 'sorting_order' => 122],
            ['company_id' => 2, 'module' => 'Customers', 'name' => 'freight.customer.edit', 'sorting_order' => 123],
            ['company_id' => 2, 'module' => 'Customers', 'name' => 'freight.customer.delete', 'sorting_order' => 124],

            // Reports
            ['company_id' => 2, 'module' => 'Reports', 'name' => 'freight.report.booking', 'sorting_order' => 130],
            ['company_id' => 2, 'module' => 'Reports', 'name' => 'freight.report.party-bill-summary', 'sorting_order' => 131],
            ['company_id' => 2, 'module' => 'Reports', 'name' => 'freight.report.bill-details', 'sorting_order' => 132],
            ['company_id' => 2, 'module' => 'Reports', 'name' => 'freight.report.export-job-expense', 'sorting_order' => 133],

            // Settings: Branches
            ['company_id' => 2, 'module' => 'Freight Branches', 'name' => 'freight.branch.list', 'sorting_order' => 150],
            ['company_id' => 2, 'module' => 'Freight Branches', 'name' => 'freight.branch.create', 'sorting_order' => 151],
            ['company_id' => 2, 'module' => 'Freight Branches', 'name' => 'freight.branch.edit', 'sorting_order' => 152],
            ['company_id' => 2, 'module' => 'Freight Branches', 'name' => 'freight.branch.delete', 'sorting_order' => 153],

            // Settings: Container Types
            ['company_id' => 2, 'module' => 'Container Types', 'name' => 'freight.container-type.list', 'sorting_order' => 160],
            ['company_id' => 2, 'module' => 'Container Types', 'name' => 'freight.container-type.create', 'sorting_order' => 161],
            ['company_id' => 2, 'module' => 'Container Types', 'name' => 'freight.container-type.edit', 'sorting_order' => 162],
            ['company_id' => 2, 'module' => 'Container Types', 'name' => 'freight.container-type.delete', 'sorting_order' => 163],

            // Settings: Package Types
            ['company_id' => 2, 'module' => 'Package Types', 'name' => 'freight.package-type.list', 'sorting_order' => 170],
            ['company_id' => 2, 'module' => 'Package Types', 'name' => 'freight.package-type.create', 'sorting_order' => 171],
            ['company_id' => 2, 'module' => 'Package Types', 'name' => 'freight.package-type.edit', 'sorting_order' => 172],
            ['company_id' => 2, 'module' => 'Package Types', 'name' => 'freight.package-type.delete', 'sorting_order' => 173],

            // Settings: Overseas Agents
            ['company_id' => 2, 'module' => 'Overseas Agents', 'name' => 'freight.overseas-agent.list', 'sorting_order' => 180],
            ['company_id' => 2, 'module' => 'Overseas Agents', 'name' => 'freight.overseas-agent.create', 'sorting_order' => 181],
            ['company_id' => 2, 'module' => 'Overseas Agents', 'name' => 'freight.overseas-agent.edit', 'sorting_order' => 182],
            ['company_id' => 2, 'module' => 'Overseas Agents', 'name' => 'freight.overseas-agent.delete', 'sorting_order' => 183],

            // Settings: Shipping Carriers
            ['company_id' => 2, 'module' => 'Shipping Carriers', 'name' => 'freight.shipping-carrier.list', 'sorting_order' => 190],
            ['company_id' => 2, 'module' => 'Shipping Carriers', 'name' => 'freight.shipping-carrier.create', 'sorting_order' => 191],
            ['company_id' => 2, 'module' => 'Shipping Carriers', 'name' => 'freight.shipping-carrier.edit', 'sorting_order' => 192],
            ['company_id' => 2, 'module' => 'Shipping Carriers', 'name' => 'freight.shipping-carrier.delete', 'sorting_order' => 193],

            // Expense Categories
            ['company_id' => 2, 'module' => 'Expense Categories', 'name' => 'freight.expense-category.list', 'sorting_order' => 200],
            ['company_id' => 2, 'module' => 'Expense Categories', 'name' => 'freight.expense-category.create', 'sorting_order' => 201],
            ['company_id' => 2, 'module' => 'Expense Categories', 'name' => 'freight.expense-category.edit', 'sorting_order' => 202],
            ['company_id' => 2, 'module' => 'Expense Categories', 'name' => 'freight.expense-category.delete', 'sorting_order' => 203],

            // Expense Heads
            ['company_id' => 2, 'module' => 'Expense Heads', 'name' => 'freight.expense-head.list', 'sorting_order' => 210],
            ['company_id' => 2, 'module' => 'Expense Heads', 'name' => 'freight.expense-head.create', 'sorting_order' => 211],
            ['company_id' => 2, 'module' => 'Expense Heads', 'name' => 'freight.expense-head.edit', 'sorting_order' => 212],
            ['company_id' => 2, 'module' => 'Expense Heads', 'name' => 'freight.expense-head.delete', 'sorting_order' => 213],

            // Import Booking Expenses
            ['company_id' => 2, 'module' => 'Import Expenses', 'name' => 'freight.import-expense.view', 'sorting_order' => 221],
            ['company_id' => 2, 'module' => 'Import Expenses', 'name' => 'freight.import-expense.create', 'sorting_order' => 222],
            ['company_id' => 2, 'module' => 'Import Expenses', 'name' => 'freight.import-expense.edit', 'sorting_order' => 223],

            // Import Booking Bills
            ['company_id' => 2, 'module' => 'Import Booking Bills', 'name' => 'freight.import-booking-bill.list', 'sorting_order' => 224],
            ['company_id' => 2, 'module' => 'Import Booking Bills', 'name' => 'freight.import-booking-bill.view', 'sorting_order' => 225],
            ['company_id' => 2, 'module' => 'Import Booking Bills', 'name' => 'freight.import-booking-bill.create', 'sorting_order' => 226],
            ['company_id' => 2, 'module' => 'Import Booking Bills', 'name' => 'freight.import-booking-bill.edit', 'sorting_order' => 227],
            ['company_id' => 2, 'module' => 'Import Booking Bills', 'name' => 'freight.import-booking-bill.delete', 'sorting_order' => 228],
            ['company_id' => 2, 'module' => 'Import Booking Bills', 'name' => 'freight.import-booking-bill.print', 'sorting_order' => 229],

            // Export Booking Bills
            ['company_id' => 2, 'module' => 'Export Booking Bills', 'name' => 'freight.export-booking-bill.list', 'sorting_order' => 230],
            ['company_id' => 2, 'module' => 'Export Booking Bills', 'name' => 'freight.export-booking-bill.view', 'sorting_order' => 231],
            ['company_id' => 2, 'module' => 'Export Booking Bills', 'name' => 'freight.export-booking-bill.create', 'sorting_order' => 232],
            ['company_id' => 2, 'module' => 'Export Booking Bills', 'name' => 'freight.export-booking-bill.edit', 'sorting_order' => 233],
            ['company_id' => 2, 'module' => 'Export Booking Bills', 'name' => 'freight.export-booking-bill.delete', 'sorting_order' => 234],
            ['company_id' => 2, 'module' => 'Export Booking Bills', 'name' => 'freight.export-booking-bill.print', 'sorting_order' => 235],

            // Settings: Bill Item Descriptions
            ['company_id' => 2, 'module' => 'Bill Item Descriptions', 'name' => 'freight.bill-item-description.list', 'sorting_order' => 240],
            ['company_id' => 2, 'module' => 'Bill Item Descriptions', 'name' => 'freight.bill-item-description.create', 'sorting_order' => 241],
            ['company_id' => 2, 'module' => 'Bill Item Descriptions', 'name' => 'freight.bill-item-description.edit', 'sorting_order' => 242],
            ['company_id' => 2, 'module' => 'Bill Item Descriptions', 'name' => 'freight.bill-item-description.delete', 'sorting_order' => 243],

            // Settings: Banks
            ['company_id' => 2, 'module' => 'Banks', 'name' => 'freight.bank.list', 'sorting_order' => 250],
            ['company_id' => 2, 'module' => 'Banks', 'name' => 'freight.bank.create', 'sorting_order' => 251],
            ['company_id' => 2, 'module' => 'Banks', 'name' => 'freight.bank.edit', 'sorting_order' => 252],

            // Data Upload (bulk uploads of transport data)
            ['company_id' => 2, 'module' => 'Data Upload', 'name' => 'freight.import.bookings', 'sorting_order' => 260],
            ['company_id' => 2, 'module' => 'Data Upload', 'name' => 'freight.import.booking-updates', 'sorting_order' => 261],
            ['company_id' => 2, 'module' => 'Data Upload', 'name' => 'freight.import.vehicles', 'sorting_order' => 262],
            ['company_id' => 2, 'module' => 'Data Upload', 'name' => 'freight.import.customer-bills', 'sorting_order' => 263],
            ['company_id' => 2, 'module' => 'Data Upload', 'name' => 'freight.import.customer-bill-summary', 'sorting_order' => 264],
            ['company_id' => 2, 'module' => 'Data Upload', 'name' => 'freight.import.supplier-payments', 'sorting_order' => 265],

            // Export Money Receipts
            ['company_id' => 2, 'module' => 'Export Money Receipts', 'name' => 'freight.export-money-receipt.list', 'sorting_order' => 270],
            ['company_id' => 2, 'module' => 'Export Money Receipts', 'name' => 'freight.export-money-receipt.view', 'sorting_order' => 271],
            ['company_id' => 2, 'module' => 'Export Money Receipts', 'name' => 'freight.export-money-receipt.create', 'sorting_order' => 272],
            ['company_id' => 2, 'module' => 'Export Money Receipts', 'name' => 'freight.export-money-receipt.edit', 'sorting_order' => 273],
            ['company_id' => 2, 'module' => 'Export Money Receipts', 'name' => 'freight.export-money-receipt.delete', 'sorting_order' => 274],
            ['company_id' => 2, 'module' => 'Export Money Receipts', 'name' => 'freight.export-money-receipt.print', 'sorting_order' => 275],

            // Import Money Receipts
            ['company_id' => 2, 'module' => 'Import Money Receipts', 'name' => 'freight.import-money-receipt.list', 'sorting_order' => 276],
            ['company_id' => 2, 'module' => 'Import Money Receipts', 'name' => 'freight.import-money-receipt.view', 'sorting_order' => 277],
            ['company_id' => 2, 'module' => 'Import Money Receipts', 'name' => 'freight.import-money-receipt.create', 'sorting_order' => 278],
            ['company_id' => 2, 'module' => 'Import Money Receipts', 'name' => 'freight.import-money-receipt.edit', 'sorting_order' => 279],
            ['company_id' => 2, 'module' => 'Import Money Receipts', 'name' => 'freight.import-money-receipt.delete', 'sorting_order' => 280],
            ['company_id' => 2, 'module' => 'Import Money Receipts', 'name' => 'freight.import-money-receipt.print', 'sorting_order' => 281],

            // ── NAS Trading — company_id = 3 ──────────────────────────────

            // LCs
            ['company_id' => 3, 'module' => 'LCs', 'name' => 'lcs.list', 'sorting_order' => 10],
            ['company_id' => 3, 'module' => 'LCs', 'name' => 'lcs.view', 'sorting_order' => 11],
            ['company_id' => 3, 'module' => 'LCs', 'name' => 'lcs.create', 'sorting_order' => 12],
            ['company_id' => 3, 'module' => 'LCs', 'name' => 'lcs.edit', 'sorting_order' => 13],
            ['company_id' => 3, 'module' => 'LCs', 'name' => 'lcs.delete', 'sorting_order' => 14],
            ['company_id' => 3, 'module' => 'LCs', 'name' => 'lcs.print', 'sorting_order' => 15],
            ['company_id' => 3, 'module' => 'LCs', 'name' => 'lcs.generate_bill', 'sorting_order' => 16],

            // LC Expenses
            ['company_id' => 3, 'module' => 'LC Expenses', 'name' => 'lc-expenses.create', 'sorting_order' => 20],
            ['company_id' => 3, 'module' => 'LC Expenses', 'name' => 'lc-expenses.edit', 'sorting_order' => 21],
            ['company_id' => 3, 'module' => 'LC Expenses', 'name' => 'lc-expenses.delete', 'sorting_order' => 22],

            // Shipments
            ['company_id' => 3, 'module' => 'Shipments', 'name' => 'shipments.list', 'sorting_order' => 30],
            ['company_id' => 3, 'module' => 'Shipments', 'name' => 'shipments.view', 'sorting_order' => 31],
            ['company_id' => 3, 'module' => 'Shipments', 'name' => 'shipments.create', 'sorting_order' => 32],
            ['company_id' => 3, 'module' => 'Shipments', 'name' => 'shipments.edit', 'sorting_order' => 33],
            ['company_id' => 3, 'module' => 'Shipments', 'name' => 'shipments.delete', 'sorting_order' => 34],

            // Customer Bills
            ['company_id' => 3, 'module' => 'Customer Bills', 'name' => 'customer-bills.list', 'sorting_order' => 40],
            ['company_id' => 3, 'module' => 'Customer Bills', 'name' => 'customer-bills.view', 'sorting_order' => 41],
            ['company_id' => 3, 'module' => 'Customer Bills', 'name' => 'customer-bills.create', 'sorting_order' => 42],
            ['company_id' => 3, 'module' => 'Customer Bills', 'name' => 'customer-bills.edit', 'sorting_order' => 43],
            ['company_id' => 3, 'module' => 'Customer Bills', 'name' => 'customer-bills.delete', 'sorting_order' => 44],
            ['company_id' => 3, 'module' => 'Customer Bills', 'name' => 'customer-bills.confirm', 'sorting_order' => 45],

            // LC Bill Statements
            ['company_id' => 3, 'module' => 'LC Bill Statements', 'name' => 'lc-bill-statements.list', 'sorting_order' => 50],
            ['company_id' => 3, 'module' => 'LC Bill Statements', 'name' => 'lc-bill-statements.view', 'sorting_order' => 51],
            ['company_id' => 3, 'module' => 'LC Bill Statements', 'name' => 'lc-bill-statements.create', 'sorting_order' => 52],
            ['company_id' => 3, 'module' => 'LC Bill Statements', 'name' => 'lc-bill-statements.edit', 'sorting_order' => 53],
            ['company_id' => 3, 'module' => 'LC Bill Statements', 'name' => 'lc-bill-statements.delete', 'sorting_order' => 54],
            ['company_id' => 3, 'module' => 'LC Bill Statements', 'name' => 'lc-bill-statements.confirm', 'sorting_order' => 55],
            ['company_id' => 3, 'module' => 'LC Bill Statements', 'name' => 'lc-bill-statements.print', 'sorting_order' => 56],

            // Deliveries
            ['company_id' => 3, 'module' => 'Deliveries', 'name' => 'deliveries.list', 'sorting_order' => 60],
            ['company_id' => 3, 'module' => 'Deliveries', 'name' => 'deliveries.view', 'sorting_order' => 61],
            ['company_id' => 3, 'module' => 'Deliveries', 'name' => 'deliveries.create', 'sorting_order' => 62],
            ['company_id' => 3, 'module' => 'Deliveries', 'name' => 'deliveries.edit', 'sorting_order' => 63],
            ['company_id' => 3, 'module' => 'Deliveries', 'name' => 'deliveries.dispatch', 'sorting_order' => 64],
            ['company_id' => 3, 'module' => 'Deliveries', 'name' => 'deliveries.deliver', 'sorting_order' => 65],

            // Money Receipts
            ['company_id' => 3, 'module' => 'Money Receipts', 'name' => 'money-receipts.list', 'sorting_order' => 70],
            ['company_id' => 3, 'module' => 'Money Receipts', 'name' => 'money-receipts.view', 'sorting_order' => 71],
            ['company_id' => 3, 'module' => 'Money Receipts', 'name' => 'money-receipts.create', 'sorting_order' => 72],

            // Due Lists
            ['company_id' => 3, 'module' => 'Due Lists', 'name' => 'due-lists.customer', 'sorting_order' => 80],

            // Customers
            ['company_id' => 3, 'module' => 'Customers', 'name' => 'customers.list', 'sorting_order' => 90],
            ['company_id' => 3, 'module' => 'Customers', 'name' => 'customers.view', 'sorting_order' => 91],
            ['company_id' => 3, 'module' => 'Customers', 'name' => 'customers.create', 'sorting_order' => 92],
            ['company_id' => 3, 'module' => 'Customers', 'name' => 'customers.edit', 'sorting_order' => 93],
            ['company_id' => 3, 'module' => 'Customers', 'name' => 'customers.delete', 'sorting_order' => 94],

            // Suppliers
            ['company_id' => 3, 'module' => 'Suppliers', 'name' => 'suppliers.list', 'sorting_order' => 100],
            ['company_id' => 3, 'module' => 'Suppliers', 'name' => 'suppliers.view', 'sorting_order' => 101],
            ['company_id' => 3, 'module' => 'Suppliers', 'name' => 'suppliers.create', 'sorting_order' => 102],
            ['company_id' => 3, 'module' => 'Suppliers', 'name' => 'suppliers.edit', 'sorting_order' => 103],
            ['company_id' => 3, 'module' => 'Suppliers', 'name' => 'suppliers.delete', 'sorting_order' => 104],

            // Items
            ['company_id' => 3, 'module' => 'Items', 'name' => 'items.list', 'sorting_order' => 110],
            ['company_id' => 3, 'module' => 'Items', 'name' => 'items.view', 'sorting_order' => 111],
            ['company_id' => 3, 'module' => 'Items', 'name' => 'items.create', 'sorting_order' => 112],
            ['company_id' => 3, 'module' => 'Items', 'name' => 'items.edit', 'sorting_order' => 113],
            ['company_id' => 3, 'module' => 'Items', 'name' => 'items.delete', 'sorting_order' => 114],

            // Banks
            ['company_id' => 3, 'module' => 'Banks', 'name' => 'banks.list', 'sorting_order' => 120],
            ['company_id' => 3, 'module' => 'Banks', 'name' => 'banks.view', 'sorting_order' => 121],
            ['company_id' => 3, 'module' => 'Banks', 'name' => 'banks.create', 'sorting_order' => 122],
            ['company_id' => 3, 'module' => 'Banks', 'name' => 'banks.edit', 'sorting_order' => 123],

            // Importers
            ['company_id' => 3, 'module' => 'Importers', 'name' => 'importers.list', 'sorting_order' => 130],
            ['company_id' => 3, 'module' => 'Importers', 'name' => 'importers.view', 'sorting_order' => 131],
            ['company_id' => 3, 'module' => 'Importers', 'name' => 'importers.create', 'sorting_order' => 132],
            ['company_id' => 3, 'module' => 'Importers', 'name' => 'importers.edit', 'sorting_order' => 133],
            ['company_id' => 3, 'module' => 'Importers', 'name' => 'importers.delete', 'sorting_order' => 134],

            // Expense Heads
            ['company_id' => 3, 'module' => 'Expense Heads', 'name' => 'expense-heads.list', 'sorting_order' => 140],
            ['company_id' => 3, 'module' => 'Expense Heads', 'name' => 'expense-heads.view', 'sorting_order' => 141],
            ['company_id' => 3, 'module' => 'Expense Heads', 'name' => 'expense-heads.create', 'sorting_order' => 142],
            ['company_id' => 3, 'module' => 'Expense Heads', 'name' => 'expense-heads.edit', 'sorting_order' => 143],
            ['company_id' => 3, 'module' => 'Expense Heads', 'name' => 'expense-heads.delete', 'sorting_order' => 144],

            // PSI Companies
            ['company_id' => 3, 'module' => 'PSI Companies', 'name' => 'psi-companies.list', 'sorting_order' => 150],
            ['company_id' => 3, 'module' => 'PSI Companies', 'name' => 'psi-companies.view', 'sorting_order' => 151],
            ['company_id' => 3, 'module' => 'PSI Companies', 'name' => 'psi-companies.create', 'sorting_order' => 152],
            ['company_id' => 3, 'module' => 'PSI Companies', 'name' => 'psi-companies.edit', 'sorting_order' => 153],
            ['company_id' => 3, 'module' => 'PSI Companies', 'name' => 'psi-companies.delete', 'sorting_order' => 154],

            // CNF Agents
            ['company_id' => 3, 'module' => 'CNF Agents', 'name' => 'cnf-agents.list', 'sorting_order' => 160],
            ['company_id' => 3, 'module' => 'CNF Agents', 'name' => 'cnf-agents.view', 'sorting_order' => 161],
            ['company_id' => 3, 'module' => 'CNF Agents', 'name' => 'cnf-agents.create', 'sorting_order' => 162],
            ['company_id' => 3, 'module' => 'CNF Agents', 'name' => 'cnf-agents.edit', 'sorting_order' => 163],
            ['company_id' => 3, 'module' => 'CNF Agents', 'name' => 'cnf-agents.delete', 'sorting_order' => 164],

            // Transport Companies
            ['company_id' => 3, 'module' => 'Transport Companies', 'name' => 'transport-companies.list', 'sorting_order' => 170],
            ['company_id' => 3, 'module' => 'Transport Companies', 'name' => 'transport-companies.view', 'sorting_order' => 171],
            ['company_id' => 3, 'module' => 'Transport Companies', 'name' => 'transport-companies.create', 'sorting_order' => 172],
            ['company_id' => 3, 'module' => 'Transport Companies', 'name' => 'transport-companies.edit', 'sorting_order' => 173],
            ['company_id' => 3, 'module' => 'Transport Companies', 'name' => 'transport-companies.delete', 'sorting_order' => 174],

            // Ports
            ['company_id' => 3, 'module' => 'Ports', 'name' => 'ports.list', 'sorting_order' => 180],
            ['company_id' => 3, 'module' => 'Ports', 'name' => 'ports.view', 'sorting_order' => 181],
            ['company_id' => 3, 'module' => 'Ports', 'name' => 'ports.create', 'sorting_order' => 182],
            ['company_id' => 3, 'module' => 'Ports', 'name' => 'ports.edit', 'sorting_order' => 183],
            ['company_id' => 3, 'module' => 'Ports', 'name' => 'ports.delete', 'sorting_order' => 184],

            // Settings: Branches
            ['company_id' => 3, 'module' => 'Settings: Branches', 'name' => 'settings.branches.list', 'sorting_order' => 200],
            ['company_id' => 3, 'module' => 'Settings: Branches', 'name' => 'settings.branches.create', 'sorting_order' => 201],
            ['company_id' => 3, 'module' => 'Settings: Branches', 'name' => 'settings.branches.edit', 'sorting_order' => 202],
            ['company_id' => 3, 'module' => 'Settings: Branches', 'name' => 'settings.branches.delete', 'sorting_order' => 203],

        ];

        foreach ($permissions as $perm) {
            Permission::updateOrCreate(
                ['name' => $perm['name'], 'company_id' => $perm['company_id']],
                ['guard_name' => 'web', 'module' => $perm['module'], 'sorting_order' => $perm['sorting_order']]
            );
        }

    }
}
