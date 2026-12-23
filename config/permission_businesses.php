<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Businesses of a company
    |--------------------------------------------------------------------------
    |
    | Keyed by company type. The role form groups the permission modules of a
    | listed type by the businesses that use them. A type that is not listed
    | gets no business tabs.
    |
    | Module names are the values of permissions.module. List them in the order
    | the groups should appear. A module that is not listed counts as used by
    | every business, so it can never disappear from the form.
    |
    */

    'freight' => [

        'businesses' => [
            'transport' => 'Transport',
            'import'    => 'Import',
            'export'    => 'Export',
        ],

        'modules' => [
            // Transport
            'Transport Bookings' => ['transport'],
            'Customer Bills'     => ['transport'],
            'Supplier Bills'     => ['transport'],
            'Money Receipts'     => ['transport'],
            'Supplier Payments'  => ['transport'],
            'Due List'           => ['transport'],
            'Reports'            => ['transport'],
            'Data Upload'        => ['transport'],

            // Import
            'RFQ'                     => ['import'],
            'Freight Import Bookings' => ['import'],
            'Import Expenses'         => ['import'],
            'Import Money Receipts'   => ['import'],

            // Export
            'Freight Export Bookings' => ['export'],
            'Export Booking Bills'    => ['export'],
            'Banks'                   => ['export'],
            'Bill Item Descriptions'  => ['export'],
            'Export Money Receipts'   => ['export'],

            // Import + Export
            'Overseas Agents'    => ['import', 'export'],
            'Shipping Carriers'  => ['import', 'export'],
            'Container Types'    => ['import', 'export'],
            'Package Types'      => ['import', 'export'],
            'Expense Categories' => ['import', 'export'],
            'Expense Heads'      => ['import', 'export'],

            // Transport + Export
            'Vehicles'  => ['transport', 'export'],
            'Suppliers' => ['transport', 'export'],

            // All businesses
            'Customers'        => ['transport', 'import', 'export'],
            'Freight Branches' => ['transport', 'import', 'export'],
        ],

    ],

];
