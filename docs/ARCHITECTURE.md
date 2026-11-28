# BusinessFlow ERP Architecture

## Runtime

- PHP 8.3+
- Apache/XAMPP
- MySQL 8+
- PDO
- Composer
- Bootstrap 5
- Vanilla JavaScript with Fetch/AJAX

## MVC request flow

`public/index.php` creates the application container, loads routes and middleware, and dispatches a controller action. Controllers validate input and call services/repositories. Models and repositories use PDO. Views receive already authorized data and escape output.

```text
Browser
  -> Front Controller (public/index.php)
  -> Router
  -> Middleware (session, CSRF, authentication, tenant, permission)
  -> Controller
  -> Service / Validator
  -> Repository
  -> MySQL
  -> View or JSON Response
```

## Tenant isolation

Every authenticated request selects a business only after verifying membership in `business_users`. The selected ID is stored in `$_SESSION['active_business_id']` and exposed through `TenantContext`.

All business-owned repositories must:

1. Include `business_id = :business_id` in reads.
2. Include `business_id` in inserts.
3. Verify ownership of nested records before updates or deletes.
4. Never trust browser-provided IDs without authorization.

Cross-tenant access is prevented by tenant predicates and foreign-key constraints.

## Major services

- `AuthService`: login, logout, registration, password reset and email verification.
- `TenantContext`: active business resolution and isolation.
- `PermissionService`: role and permission authorization.
- `CsrfProtection`: state-changing web request protection.
- `OrderService`: calculations, status transitions and stock reservation.
- `InventoryService`: locked stock changes and movement audit records.
- `InvoiceService`: HTML/PDF invoice rendering.
- `CourierService`: provider adapters and shipment workflows.
- `AccountingService`: journal entries and posted transaction reversals.

## Security boundaries

- Passwords use `password_hash()` and `password_verify()`.
- SQL uses PDO prepared statements.
- HTML uses contextual escaping.
- Cookies use `HttpOnly`, `Secure` on HTTPS and `SameSite=Lax`.
- CSRF tokens protect all state-changing web requests.
- API keys and courier credentials are encrypted at rest.
- Production responses hide exceptions and write details to application logs.

## Folder structure

```text
app/
  Controllers/        HTTP request handlers
  Models/             Domain data structures
  Services/           Business workflows
  Repositories/       Tenant-scoped SQL access
  Middleware/         Security and request middleware
  Helpers/            Shared escaping and response helpers
  Validators/         Server-side input validation
  Jobs/               Queued or scheduled jobs
  Events/             Domain events
  Views/              Server-rendered UI
config/               Runtime and database configuration
database/migrations/  Ordered schema migrations
database/seeders/     Plan and permission seeders
database/schema.sql   Complete baseline schema
public/               Web document root
routes/               Web and API route definitions
storage/              Logs, uploads and generated documents
tests/                Unit and integration tests
docs/                 Architecture and operations documentation
```
