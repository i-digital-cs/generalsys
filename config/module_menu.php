<?php

/**
 * Sidebars for Service and Product (same shell as HR, different items).
 *
 * Product (Mohra Gross) groups: Overview → Catalog → Inventory → Purchasing → Sales → Finance.
 * Items with type "heading" render as section labels (no link).
 * Product link items use `page` keys from config/gross_pages.php (Manager always; others assigned).
 */
return [
    'service' => [
        ['key' => 'nav.dashboard', 'route' => 'portal.service', 'icon' => 'bi-speedometer2'],
        ['key' => 'nav.gh_dashboard', 'route' => 'gh.dashboard', 'icon' => 'bi-graph-up'],
        ['key' => 'nav.gh_settings', 'route' => 'gh.settings', 'icon' => 'bi-gear'],
        ['key' => 'nav.valuation', 'route' => 'valuation.sheets.index', 'params' => ['module' => 'service'], 'icon' => 'bi-clipboard-data'],

        ['type' => 'heading', 'key' => 'nav.gh_section_catalog'],
        ['key' => 'nav.gh_categories', 'route' => 'gh.categories.index', 'icon' => 'bi-tags'],
        ['key' => 'nav.gh_products', 'route' => 'gh.products.index', 'icon' => 'bi-box-seam'],
        ['key' => 'nav.gh_treatments', 'route' => 'gh.treatments.index', 'icon' => 'bi-droplet'],
        ['key' => 'nav.gh_offerings', 'route' => 'gh.offerings.index', 'icon' => 'bi-tag'],

        ['type' => 'heading', 'key' => 'nav.gh_section_customers'],
        ['key' => 'nav.gh_customers', 'route' => 'gh.customers.index', 'icon' => 'bi-people'],
        ['key' => 'nav.gh_zones', 'route' => 'gh.zones.index', 'icon' => 'bi-geo-alt'],
        ['key' => 'nav.gh_contracts', 'route' => 'gh.contracts.index', 'icon' => 'bi-file-earmark-text'],
        ['key' => 'nav.gh_price_lists', 'route' => 'gh.price-lists.index', 'icon' => 'bi-cash-stack'],

        ['type' => 'heading', 'key' => 'nav.gh_section_orders'],
        ['key' => 'nav.gh_orders', 'route' => 'gh.orders.index', 'icon' => 'bi-clipboard-check'],
        ['key' => 'nav.gh_orders_create', 'route' => 'gh.orders.create', 'icon' => 'bi-plus-circle'],

        ['type' => 'heading', 'key' => 'nav.gh_section_finance'],
        ['key' => 'nav.gh_invoices', 'route' => 'gh.invoices.index', 'icon' => 'bi-receipt'],
        ['key' => 'nav.gh_payments', 'route' => 'gh.payments.index', 'icon' => 'bi-cash-coin'],
        ['key' => 'nav.gh_driver_cash', 'route' => 'gh.driver-cash.index', 'icon' => 'bi-wallet2'],
        ['key' => 'nav.gh_driver_settlements', 'route' => 'gh.driver-cash.settlements.index', 'icon' => 'bi-arrow-left-right'],
        ['key' => 'nav.gh_credit_notes', 'route' => 'gh.credit-notes.index', 'icon' => 'bi-journal-minus'],
        ['key' => 'nav.gh_debit_adjustments', 'route' => 'gh.debit-adjustments.index', 'icon' => 'bi-journal-plus'],
        ['key' => 'nav.gh_refunds', 'route' => 'gh.refunds.index', 'icon' => 'bi-arrow-counterclockwise'],
        ['key' => 'nav.gh_financial_corrections', 'route' => 'gh.financial-corrections.index', 'icon' => 'bi-shield-exclamation'],

        ['type' => 'heading', 'key' => 'nav.gh_section_reports'],
        ['key' => 'nav.gh_reports', 'route' => 'gh.reports.index', 'icon' => 'bi-file-earmark-bar-graph'],
        ['key' => 'nav.gh_reports_outstanding', 'route' => 'gh.reports.outstanding', 'icon' => 'bi-exclamation-circle'],
        ['key' => 'nav.gh_reports_driver_cash', 'route' => 'gh.reports.driver-cash', 'icon' => 'bi-wallet2'],
    ],
    'product' => [
        ['key' => 'nav.dashboard', 'route' => 'portal.product', 'icon' => 'bi-speedometer2'],
        ['key' => 'nav.valuation', 'route' => 'valuation.sheets.index', 'params' => ['module' => 'product'], 'icon' => 'bi-clipboard-data'],

        ['type' => 'heading', 'key' => 'nav.gross_section_catalog'],
        ['key' => 'nav.gross_items', 'route' => 'gross.items.index', 'icon' => 'bi-box-seam', 'page' => 'items'],
        ['key' => 'nav.gross_categories', 'route' => 'gross.categories.index', 'icon' => 'bi-tags', 'page' => 'categories'],
        ['key' => 'nav.gross_attributes', 'route' => 'gross.attributes.index', 'icon' => 'bi-palette', 'page' => 'attributes'],

        ['type' => 'heading', 'key' => 'nav.gross_section_inventory'],
        ['key' => 'nav.gross_stock', 'route' => 'gross.stock.index', 'icon' => 'bi-boxes', 'page' => 'stock'],
        ['key' => 'nav.gross_stock_movements', 'route' => 'gross.stock.movements', 'icon' => 'bi-arrow-left-right', 'page' => 'stock'],

        ['type' => 'heading', 'key' => 'nav.gross_section_purchasing'],
        ['key' => 'nav.gross_suppliers', 'route' => 'gross.suppliers.index', 'icon' => 'bi-truck-flatbed', 'page' => 'suppliers'],
        ['key' => 'nav.gross_purchases', 'route' => 'gross.purchases.index', 'icon' => 'bi-cart-plus', 'page' => 'purchases'],

        ['type' => 'heading', 'key' => 'nav.gross_section_sales'],
        ['key' => 'nav.gross_customers', 'route' => 'gross.customers.index', 'icon' => 'bi-people', 'page' => 'customers'],
        ['key' => 'nav.gross_sales', 'route' => 'gross.sales.index', 'icon' => 'bi-receipt', 'page' => 'sales'],
        ['key' => 'nav.gross_sales_stats', 'route' => 'gross.sales.stats', 'icon' => 'bi-bar-chart-line', 'page' => 'sales_stats'],
        ['key' => 'nav.gross_collections', 'route' => 'gross.sales.collections', 'icon' => 'bi-cash-coin', 'page' => 'sales'],
        ['key' => 'nav.gross_shipping', 'route' => 'gross.shipping.index', 'icon' => 'bi-truck', 'page' => 'shipping'],
        ['type' => 'heading', 'key' => 'nav.gross_section_fulfillment'],
        ['key' => 'nav.gross_fulfillment_preparing', 'route' => 'gross.sales.fulfillment', 'params' => ['queue' => 'preparing'], 'icon' => 'bi-hourglass-split', 'page' => 'sales'],
        ['key' => 'nav.gross_fulfillment_ready', 'route' => 'gross.sales.fulfillment', 'params' => ['queue' => 'ready'], 'icon' => 'bi-box-seam', 'page' => 'sales'],
        ['key' => 'nav.gross_fulfillment_with_courier', 'route' => 'gross.sales.fulfillment', 'params' => ['queue' => 'with_courier'], 'icon' => 'bi-bicycle', 'page' => 'sales'],
        ['key' => 'nav.gross_fulfillment_delivered', 'route' => 'gross.sales.fulfillment', 'params' => ['queue' => 'delivered'], 'icon' => 'bi-check2-circle', 'page' => 'sales'],
        ['key' => 'nav.gross_fulfillment_returned', 'route' => 'gross.sales.fulfillment', 'params' => ['queue' => 'returned'], 'icon' => 'bi-arrow-return-left', 'page' => 'sales'],

        ['type' => 'heading', 'key' => 'nav.gross_section_finance'],
        ['key' => 'nav.gross_treasury', 'route' => 'gross.treasury.index', 'icon' => 'bi-wallet2', 'page' => 'treasury'],
        ['key' => 'nav.gross_expense_types', 'route' => 'gross.expense-types.index', 'icon' => 'bi-ui-checks-grid', 'page' => 'expense_types'],
        ['key' => 'nav.gross_receipt_purposes', 'route' => 'gross.receipt-purposes.index', 'icon' => 'bi-cash-coin', 'page' => 'receipt_purposes'],
    ],
];
