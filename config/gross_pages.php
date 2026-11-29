<?php

/**
 * Mohra Gross sidebar page keys (Admin assigns per non-Manager employee).
 * Labels: employees.gross_pages.{key}
 */
return [
    'keys' => [
        'items',
        'categories',
        'attributes',
        'stock',
        'suppliers',
        'purchases',
        'customers',
        'sales',
        'sales_stats',
        'shipping',
        'treasury',
        'expense_types',
        'receipt_purposes',
    ],

    /** Default pages for existing/new Sales (with Product module). */
    'defaults_sales' => [
        'items',
        'stock',
        'customers',
        'sales',
        'shipping',
    ],

    /** Default Mahra pages for Customer Care (GH-05; configurable on employee form). */
    'defaults_customer_care' => [
        'customers',
        'sales',
    ],

    /** Default pages for existing Accountants (preserve prior master/finance access). */
    'defaults_accountant' => [
        'items',
        'categories',
        'attributes',
        'stock',
        'suppliers',
        'purchases',
        'customers',
        'sales',
        'sales_stats',
        'shipping',
        'treasury',
        'expense_types',
        'receipt_purposes',
    ],
];
