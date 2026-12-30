<?php

namespace App\Enums\Activity;

use Illuminate\Support\Str;

/**
 * The module an activity belongs to. Company modules carry the company in the value
 * (for example `chevron_customer`), so the report can tell them apart.
 */
enum ActivityLogNameEnum: string
{
    case AUTH = 'auth';
    case PROFILE = 'profile';

    // Admin and accounting
    case USER = 'user';
    case ROLE = 'role';
    case COMPANY = 'company';
    case DESIGNATION = 'designation';
    case EMPLOYEE = 'employee';
    case CHEVRON_EMPLOYEE = 'chevron_employee';
    case NAS_FREIGHTS_EMPLOYEE = 'nas_freights_employee';
    case NAS_TRADING_EMPLOYEE = 'nas_trading_employee';
    case ACCOUNT = 'account';
    case ACCOUNT_MAPPING = 'account_mapping';
    case VOUCHER = 'voucher';

    // Chevron Lines
    case CHEVRON_ACCOUNT = 'chevron_account';
    case CHEVRON_BILL = 'chevron_bill';
    case CHEVRON_BRANCH = 'chevron_branch';
    case CHEVRON_CARGO_TYPE = 'chevron_cargo_type';
    case CHEVRON_CUSTOMER = 'chevron_customer';
    case CHEVRON_EXPENSE_CATEGORY = 'chevron_expense_category';
    case CHEVRON_EXPENSE_HEAD = 'chevron_expense_head';
    case CHEVRON_ITEM = 'chevron_item';
    case CHEVRON_JOB = 'chevron_job';
    case CHEVRON_JOB_EXPENSE = 'chevron_job_expense';
    case CHEVRON_JOB_TYPE = 'chevron_job_type';
    case CHEVRON_MONEY_RECEIPT = 'chevron_money_receipt';
    case CHEVRON_MONEY_REFUND = 'chevron_money_refund';
    case CHEVRON_PORT = 'chevron_port';
    case CHEVRON_SERVICE = 'chevron_service';
    case CHEVRON_SUPPLIER = 'chevron_supplier';

    // NAS Freights
    case NAS_FREIGHTS_BANK = 'nas_freights_bank';
    case NAS_FREIGHTS_BILL_ITEM_DESCRIPTION = 'nas_freights_bill_item_description';
    case NAS_FREIGHTS_BOOKING = 'nas_freights_booking';
    case NAS_FREIGHTS_BOOKING_EXPENSE = 'nas_freights_booking_expense';
    case NAS_FREIGHTS_BRANCH = 'nas_freights_branch';
    case NAS_FREIGHTS_CONTAINER_TYPE = 'nas_freights_container_type';
    case NAS_FREIGHTS_CUSTOMER = 'nas_freights_customer';
    case NAS_FREIGHTS_CUSTOMER_BILL = 'nas_freights_customer_bill';
    case NAS_FREIGHTS_EXPENSE_CATEGORY = 'nas_freights_expense_category';
    case NAS_FREIGHTS_EXPENSE_HEAD = 'nas_freights_expense_head';
    case NAS_FREIGHTS_EXPORT_BOOKING = 'nas_freights_export_booking';
    case NAS_FREIGHTS_EXPORT_BOOKING_BILL = 'nas_freights_export_booking_bill';
    case NAS_FREIGHTS_EXPORT_BOOKING_EXPENSE = 'nas_freights_export_booking_expense';
    case NAS_FREIGHTS_EXPORT_BOOKING_TRANSPORT = 'nas_freights_export_booking_transport';
    case NAS_FREIGHTS_IMPORT_BOOKING = 'nas_freights_import_booking';
    case NAS_FREIGHTS_IMPORT_BOOKING_BILL = 'nas_freights_import_booking_bill';
    case NAS_FREIGHTS_CARGO_SERVICE_TYPE = 'nas_freights_cargo_service_type';
    case NAS_FREIGHTS_LOOKUP = 'nas_freights_lookup';
    case NAS_FREIGHTS_MONEY_RECEIPT = 'nas_freights_money_receipt';
    case NAS_FREIGHTS_EXPORT_MONEY_RECEIPT = 'nas_freights_export_money_receipt';
    case NAS_FREIGHTS_IMPORT_MONEY_RECEIPT = 'nas_freights_import_money_receipt';
    case NAS_FREIGHTS_OVERSEAS_AGENT = 'nas_freights_overseas_agent';
    case NAS_FREIGHTS_PACKAGE_TYPE = 'nas_freights_package_type';
    case NAS_FREIGHTS_RFQ = 'nas_freights_rfq';
    case NAS_FREIGHTS_SHIPPING_CARRIER = 'nas_freights_shipping_carrier';
    case NAS_FREIGHTS_SUPPLIER = 'nas_freights_supplier';
    case NAS_FREIGHTS_SUPPLIER_BILL = 'nas_freights_supplier_bill';
    case NAS_FREIGHTS_SUPPLIER_PAYMENT = 'nas_freights_supplier_payment';
    case NAS_FREIGHTS_VEHICLE = 'nas_freights_vehicle';

    // NAS Trading
    case NAS_TRADING_BANK = 'nas_trading_bank';
    case NAS_TRADING_BRANCH = 'nas_trading_branch';
    case NAS_TRADING_CNF_AGENT = 'nas_trading_cnf_agent';
    case NAS_TRADING_CUSTOMER = 'nas_trading_customer';
    case NAS_TRADING_CUSTOMER_BILL = 'nas_trading_customer_bill';
    case NAS_TRADING_DELIVERY = 'nas_trading_delivery';
    case NAS_TRADING_EXPENSE_HEAD = 'nas_trading_expense_head';
    case NAS_TRADING_IMPORTER = 'nas_trading_importer';
    case NAS_TRADING_ITEM = 'nas_trading_item';
    case NAS_TRADING_LC = 'nas_trading_lc';
    case NAS_TRADING_LC_BILL_STATEMENT = 'nas_trading_lc_bill_statement';
    case NAS_TRADING_LC_EXPENSE = 'nas_trading_lc_expense';
    case NAS_TRADING_MONEY_RECEIPT = 'nas_trading_money_receipt';
    case NAS_TRADING_PORT = 'nas_trading_port';
    case NAS_TRADING_PSI_COMPANY = 'nas_trading_psi_company';
    case NAS_TRADING_SHIPMENT = 'nas_trading_shipment';
    case NAS_TRADING_SUPPLIER = 'nas_trading_supplier';
    case NAS_TRADING_TRANSPORT_COMPANY = 'nas_trading_transport_company';

    public function label(): string
    {
        return match ($this) {
            self::ACCOUNT         => 'Chart of Accounts',
            self::ACCOUNT_MAPPING => 'Transaction Mapping',
            default               => str_replace(['Nas ', 'Rfq', 'Cnf', 'Psi'], ['NAS ', 'RFQ', 'CNF', 'PSI'], preg_replace('/\bLc\b/', 'LC', Str::headline($this->value))),
        };
    }
}
