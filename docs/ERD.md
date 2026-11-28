# BusinessFlow ERP Entity Relationship Design

## Core relationships

```mermaid
erDiagram
    USERS ||--o{ BUSINESS_USERS : joins
    BUSINESSES ||--o{ BUSINESS_USERS : contains
    BUSINESSES ||--o{ BRANCHES : has
    BUSINESSES ||--o{ WAREHOUSES : has

    BUSINESSES ||--o{ PRODUCTS : owns
    CATEGORIES ||--o{ PRODUCTS : groups
    BRANDS ||--o{ PRODUCTS : identifies
    PRODUCTS ||--o{ PRODUCT_VARIANTS : defines
    PRODUCTS ||--o{ PRODUCT_ATTRIBUTES : defines
    PRODUCT_ATTRIBUTES ||--o{ ATTRIBUTE_VALUES : has
    PRODUCT_VARIANTS ||--o{ STOCK_LEVELS : stocked_in
    WAREHOUSES ||--o{ STOCK_LEVELS : stores
    PRODUCT_VARIANTS ||--o{ STOCK_MOVEMENTS : moved

    BUSINESSES ||--o{ CUSTOMERS : owns
    CUSTOMERS ||--o{ CUSTOMER_ADDRESSES : has
    CUSTOMERS ||--o{ ORDERS : places
    ORDERS ||--o{ ORDER_ITEMS : contains
    PRODUCT_VARIANTS ||--o{ ORDER_ITEMS : referenced_by
    ORDERS ||--o{ ORDER_STATUS_HISTORIES : tracks
    ORDERS ||--o{ PAYMENTS : has

    ORDERS ||--o{ INVOICES : billed_by
    INVOICES ||--o{ INVOICE_ITEMS : contains
    BUSINESSES ||--o{ INVOICE_TEMPLATES : designs

    ORDERS ||--o{ SHIPMENTS : ships
    COURIER_ACCOUNTS ||--o{ SHIPMENTS : fulfills
    SHIPMENTS ||--o{ TRACKING_EVENTS : records
    BUSINESSES ||--o{ COURIER_ACCOUNTS : configures

    BUSINESSES ||--o{ SUPPLIERS : owns
    SUPPLIERS ||--o{ PURCHASE_ORDERS : receives
    PURCHASE_ORDERS ||--o{ PURCHASE_ITEMS : contains
    PURCHASE_ORDERS ||--o{ STOCK_RECEIVINGS : receives

    BUSINESSES ||--o{ ACCOUNTS : owns
    ACCOUNTS ||--o{ LEDGER_ENTRIES : records
    BUSINESSES ||--o{ JOURNAL_ENTRIES : posts
    JOURNAL_ENTRIES ||--o{ JOURNAL_ENTRY_LINES : contains

    ORDERS ||--o{ RETURNS : generates
    RETURNS ||--o{ RETURN_ITEMS : contains
    ORDERS ||--o{ EXCHANGES : generates

    BUSINESSES ||--o{ SUBSCRIPTIONS : has
    SUBSCRIPTION_PLANS ||--o{ SUBSCRIPTIONS : defines
```

## Tenant boundary

`business_id` is the tenant boundary on all business-owned records. Membership is stored in `business_users`. `roles` and `permissions` are independent of tenant data and assigned through `role_permissions` and `business_users.role_id`.

## Financial integrity

Money uses `DECIMAL(18,4)`. Posted financial records are never deleted. Corrections use reversing or adjustment journal entries. Stock changes require `stock_movements`; stock deduction and reservation use transactions and row locks.
