# BusinessFlow ERP

Multi-tenant ERP foundation for Bangladesh-based small businesses, built with PHP 8.3+, MySQL 8+, Apache, PDO and server-rendered PHP.

## Current implementation phase

This repository starts the phased implementation with:

- Architecture, ERD, and roadmap in `docs/`.
- Initial normalized MySQL schema in `database/schema.sql`.
- Registration creating a user, workspace, owner membership, default setting, and warehouse transactionally.
- Password-hashed login with session ID rotation, CSRF, secure cookie flags, and failed-login throttling.
- Tenant-scoped dashboard queries.
- Tenant-scoped product creation and listing with an initial variant and auditable opening stock.
- Variant-level size/color stock management, separate order entry, automatic invoices with Code 128 barcodes, and scan-to-pack fulfillment.

The full specification is intentionally not claimed as complete. Password recovery/email verification, server-side PDF generation, additional courier adapters, accounting workflows, staff administration, and additional modules remain roadmap items. Steadfast account credentials are encrypted at rest and its order-booking API is used for live parcel bookings.

## Local setup (XAMPP)

1. Install PHP 8.3+, Composer, Apache and MySQL 8+.
2. Create an empty database named `todaycommerce` using `utf8mb4`.
3. Copy `.env.example` to `.env`; set the local database credentials and a private `CREDENTIALS_ENCRYPTION_KEY`. Generate a 32-byte key with `php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"`. Keep `.env` private and back up the encryption key securely; losing or changing it makes saved courier credentials unreadable.
4. Run `composer install`.
5. Run `php database/migrate.php`.
6. Run `php database/seed.php`.
7. Point an Apache virtual host's document root to this project's `public/` directory. Enable `mod_rewrite` and `AllowOverride All`.
8. Open the configured local host and register a business.

The SQL scripts expect the database itself to exist. Migration SQL is logged in the `migrations` table; the initial schema migration must be applied to an empty database. DDL auto-commit behavior differs by MySQL operation, so if the initial migration fails partway, inspect the database before retrying.

For a fresh install on another MySQL 8+ server, `database/full_schema.sql` is a consolidated SQL import containing the current schema through migration 030 and the essential built-in roles, permissions, plans, and courier providers. Select/create an empty target database first, then import this file. It is not an upgrade script and must not be imported over a populated database. Existing installations should keep their data and run `php database/migrate.php` instead. The consolidated file does not include business data, user passwords, courier credentials, or uploaded files.

For local development set `APP_DEBUG=true`. Use `APP_DEBUG=false` and HTTPS in deployments. The `storage/` directory must be writable by the PHP worker and must not be web-accessible.

## Order, packing, and courier workflow

Create orders from `/orders/new`; each order may contain multiple product variants. Available stock is reserved when the order is submitted. If any selected variant is short, the full order is saved as pending without reserving partial quantities. Its invoice is still generated, and scanning its barcode later reserves stock only after the full order can be packed.

After submission, print the memo later from the order desk. When the package is complete, scan its barcode on `/fulfillment` with a USB barcode scanner or enter the invoice number. Each successful scan records the fulfillment time and user. Only fulfilled orders can be sent to an enabled Pathao or Steadfast account from the fulfillment page. This action creates a real courier parcel. The page then shows the consignment ID and courier status.

Pending or confirmed orders can be edited from the order desk until they are packed or booked with a courier. Edits recalculate totals, refresh invoice lines, and safely release/reapply stock reservations; an order total cannot be lowered below its recorded payments. For Steadfast, **Sync courier status** on an individual order fetches the latest status immediately without waiting for the scheduled sync. If the returned status is missing or incorrect, set the shipment to delivered, returned, exchange, another standard state, or a custom status from the order desk or Courier management. Manual overrides are retained and pause scheduled Steadfast sync for that shipment; explicitly syncing it again fetches the provider status and clears the override. Delivered status consumes reserved stock; returned status releases outstanding reservations, while received return/exchange inventory should be inspected and recorded through Returns & Exchanges.

On `/invoices`, select multiple rows to print a batch of barcode stickers, one 100 × 150 mm label per invoice. The Document settings page controls the workspace logo, a separate invoice logo, invoice heading, and invoice/general PDF memo text. Logo and memo settings are workspace-specific and require the `settings.manage` permission. Browser print can also save the labels as a PDF.

Cancelling an order requires a reason, which is kept in its status history and shown on the order desk. A cancelled order without a courier shipment can be restored with **Undo cancel**; previously reserved stock is re-reserved only when enough remains available.

Product stock is maintained per SKU/variant. Add attributes such as `Size` and `Color`, generate combinations, and update each variant's stock in the variant stock table.

Product management has a dedicated catalog list and separate create/edit forms. Products support a default website link, pricing, status, variants, and multiple JPEG, PNG, or WebP gallery images (up to 5 MB each, ten per upload). Manage reusable Size and Color values on the Base units page and assign images to a specific color and size. The separate product gallery is read-only and has a one-click Bengali product-details copy button. Run `php database/migrate.php` to apply pending catalog migrations to an existing database.

## Inventory, suppliers, purchases, returns, and exchanges

The Inventory page reports on-hand, reserved, available, and damaged quantities per variant and warehouse. Manual receipts, removals, and damage adjustments require a reason and cannot reduce sellable stock below order reservations. Warehouse transfers remove stock from the source when sent; receiving adds it at the destination, while cancellation restores it to the source. Every change is recorded in the stock movement ledger.

Supplier management tracks contact details, opening balances, purchases, and recorded payments. Purchase orders do not change inventory until quantities are received; partial receipts update stock and the remaining quantities on each line. Supplier payments may be assigned to a purchase order (and are capped at its outstanding balance) or recorded as unapplied supplier credit. These forms record payments but do not move money.

Returns and exchanges can be opened against delivered orders, with remaining quantities checked against previous requests. Requests must be approved before goods can be received and inspected. Sellable returns increase stock; damaged returns are tracked separately. Exchanges record returned and replacement items, update stock only when completed, and show any amount due or refund owed. Refunds and exchange differences are records for manual settlement only.

Run `php database/migrate.php` and `php database/seed.php` on existing installations to apply the operations tables and grant owner/admin access to the new module permissions.

Supplier management opens with supplier account cards and add/edit controls. Select **Open ledger** to view the supplier's main ledger, running balance summary, existing purchase orders and payments, and custom ledgers. Ledger entries support purchase/payment/adjustment amounts and optional quantity × rate calculation. Payment entries record the method and receiver and can attach multiple JPG, PNG, WebP, or PDF memos/receipts (up to 5 MB each). Apply migrations `008_supplier_ledgers` and `009_supplier_payment_receipts` with `php database/migrate.php` on existing databases.

Staff access is granted through business-specific memberships. Create staff logins, activate or deactivate workspace access, update credentials, and assign either a predefined role or a custom role with workspace-specific permissions. Apply migrations through `011_courier_permission` with `php database/migrate.php` on existing installations; staff can log in with their username, email, or phone.

Staff membership rows have stable IDs and workspace staff codes. Removing a staff member marks the membership removed and blocks workspace login access while retaining the user and history; a removed membership can be restored. `business_activity_logs` stores the workspace, actor user and membership IDs, event, subject, request ID, timestamp, IP, and safe metadata. Staff/role changes, successful sign-ins, and order creation, packing, and status changes are written transactionally. Apply migration `012_staff_identity_activity_log` with `php database/migrate.php` on existing installations.

## Pathao courier integration

Run `php database/migrate.php` on existing installations to register Pathao as a live courier provider and apply the manual courier-status override migration. In Courier management, save the production client ID, client secret, merchant login email and password, and Pathao store ID. These credentials are encrypted at rest. The account can be enabled or disabled there; changing its credentials does not re-enable a disabled account.

On the fulfillment page, **Send to courier** lists only enabled Pathao and Steadfast accounts. Choosing Pathao requests an access token and creates a live order using the ERP order number, recipient details, order items, remaining COD amount, normal delivery, parcel item type, and the entered parcel weight (0.5-10 kg). Verify the order before confirming because this creates a real Pathao parcel. Pathao shipment statuses can be updated in Courier management; the scheduled automatic status sync currently applies to Steadfast only.

## Steadfast status sync

Courier booking stays a deliberate button action to prevent accidentally creating real parcels. Once a Steadfast shipment has been booked, the CLI job automatically fetches its status by consignment ID at most once per 60 seconds, records status changes, and marks the ERP order delivered or returned only after Steadfast confirms the corresponding final state. Delivery consumes reserved inventory; a fully received return releases it. The job skips delivered, exceptional, and fully received return statuses, caps each run at 900 API calls, and uses a MySQL lock to prevent overlapping runs.

Courier requests use PHP's cURL extension when available. On XAMPP, clients can fall back to the bundled `curl.exe` if Apache PHP cannot load that extension.

On Windows, use a PHP CLI executable reporting version 8.3 or newer. Run `php app/Jobs/sync_courier_status.php --dry-run` to verify database access without making courier API calls, then create a Windows Task Scheduler task:

1. Set the trigger to repeat every 1 minute indefinitely.
2. Set the action program to the compatible PHP CLI executable used for the dry run.
3. Set the argument to the full path of `app\Jobs\sync_courier_status.php`, and set “Start in” to the project root.
4. Run it as a Windows user that can access the project's `.env` and MySQL database. The task created on this workstation runs while that user is signed in.

The job reads courier keys from the encrypted account record and loads database settings from `.env`; do not put credentials in the scheduled task command.

## Bulk courier dispatch

On Fulfillment, select packed orders, choose one enabled Steadfast or Pathao account, and add them to the bulk dispatch queue. The queue worker books parcels sequentially and waits 2 seconds between courier requests. Failed or interrupted jobs are not retried automatically; check the courier portal before manually retrying a parcel because a timed-out request may already have been accepted.

Run `php database/migrate.php` after updating an existing installation. To process queued batches, add a Windows Task Scheduler task using the same PHP CLI and project `.env` access as the status-sync task:

1. Repeat the task every 1 minute indefinitely, and configure it not to start a second instance while the first is still running.
2. Set the action argument to the full path of `app\Jobs\process_courier_dispatch_queue.php` and set **Start in** to the project root.
3. The worker starts on the next scheduler run (up to 1 minute after queuing), then sends each parcel 2 seconds apart. Keep the scheduled task enabled while dispatch batches are pending.

## Validation

Run `composer test` for the project test runner. PHP syntax can be checked with:

```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
```

Database integration checks require a configured local MySQL server and are not run against production data.
# Platform Super Admin

Super Admin uses an isolated platform account, separate from every business user. The fixed account is `superadmin@mrantorali.com`; first-time setup at `/super-admin/setup` requires the private `PLATFORM_SUPERADMIN_SETUP_KEY` from `.env`, then lets the administrator set a 14+ character password and enroll Google Authenticator. Setup is one-time; normal owners and staff cannot create or grant this account. Sign in at `/super-admin/login` with that password and the current 6-digit authenticator code.

The `/super-admin` console provides a platform overview, business health metrics, a searchable business directory, audit history, subscription/access controls, and recovery tools. Support has a dedicated `/super-admin/tickets` queue with requester-user and business filters, status and priority filters, paginated conversations, replies, and status management. Business detail pages can merge a prior export back into the matching workspace after an explicit `RESTORE <business-slug>` confirmation. Restore runs transactionally and upserts tenant rows by their primary keys; it retains current rows absent from the backup and does not restore global user credentials or automatically reactivate a suspended business. Store downloaded backups outside the web server and use scheduled encrypted off-site database backups for full disaster recovery.

Subscription tiers are seeded by database migration `017_subscription_tiers_and_overrides`; migration `018_subscription_staff_limits` applies active staff-seat limits: Basic (BDT 0, 50 orders/month, 0 staff), Starter (BDT 500, 500 orders/month, 1 staff), Standard (BDT 1,000, 1,500 orders/month, 3 staff), Premium (BDT 2,000, 2,500 orders/month, 8 staff), Gold (BDT 5,000, 7,000 orders/month, 20 staff), and Enterprise (BDT 10,000, unlimited orders and staff, all-features flag). Seat usage counts active non-owner workspace memberships. Adding, reactivating, or restoring a staff membership checks the package limit transactionally. Order limits are enforced in the order creation transaction; the month usage window is the UTC calendar month. Owners can submit a plan-change request; Super Admin manually approves and assigns it. Super Admin can set per-business order and staff limits or allow unlimited staff, and can allow/deny permissions for individual memberships, with changes recorded in platform audit logs.

Business owners can submit tenant-private support tickets, set a priority, review status, and continue a ticket conversation at `/support`. Platform support replies from the business detail page in Super Admin; owner replies reopen a non-closed ticket. Migration `019_support_ticket_replies` stores the conversation separately from the original request.
