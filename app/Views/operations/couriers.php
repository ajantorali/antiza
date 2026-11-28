<?php
$title = 'Courier accounts - Antiza';
$authenticated = true;
$activeNav = 'couriers';
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<main class="content">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div><div class="text-primary small fw-bold text-uppercase">DELIVERY OPERATIONS</div><h1 class="h2 fw-bold mb-1">Courier accounts</h1><p class="text-secondary mb-0">Connect courier services and manage the accounts used for dispatch.</p></div>
    <a class="btn btn-primary" href="<?= $e(\App\Helpers\Url::to('/shipments')) ?>">Open Shipments &amp; tracking</a>
  </div>
  <?php if (!empty($error)): ?><div class="alert alert-danger"><?= $e($error) ?></div><?php endif; ?>
  <?php if (!empty($success)): ?><div class="alert alert-success"><?= $e($success) ?></div><?php endif; ?>
  <section class="card overflow-hidden mb-4">
    <div class="p-4 border-bottom"><h2 class="h5 fw-bold mb-1">Connected accounts</h2><p class="text-secondary small mb-0">Only enabled accounts are available when dispatching an order.</p></div>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Courier</th><th>Account</th><th>Environment</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($accounts as $account): ?>
        <tr>
          <td><span class="badge bg-light text-dark"><?= $e(strtoupper($account['provider_code'])) ?></span></td>
          <td class="fw-semibold"><?= $e($account['name']) ?></td>
          <td><?= $e(ucfirst($account['environment'])) ?></td>
          <td><span class="badge <?= $account['enabled'] ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $account['enabled'] ? 'Enabled' : 'Disabled' ?></span></td>
          <td><div class="d-flex flex-wrap align-items-start gap-2">
            <form method="post" action="<?= $e(\App\Helpers\Url::to('/couriers/accounts/toggle')) ?>"><?= \App\Helpers\Csrf::input() ?><input type="hidden" name="account_id" value="<?= (int) $account['id'] ?>"><button class="btn btn-sm btn-outline-secondary" type="submit"><?= $account['enabled'] ? 'Disable' : 'Enable' ?></button></form>
            <button class="btn btn-sm btn-outline-primary" type="button" onclick="document.getElementById('courier-edit-<?= (int) $account['id'] ?>').showModal()">Edit credentials</button>
            <dialog class="courier-account-edit-dialog" id="courier-edit-<?= (int) $account['id'] ?>" aria-labelledby="courier-edit-title-<?= (int) $account['id'] ?>">
              <div class="courier-account-edit-header"><div><div class="section-kicker">CONNECTED ACCOUNT</div><h2 class="h5 fw-bold mb-0" id="courier-edit-title-<?= (int) $account['id'] ?>">Edit <?= $e($account['provider_name']) ?> credentials</h2></div><button class="btn-close" type="button" aria-label="Close" onclick="this.closest('dialog').close()"></button></div>
              <div class="small text-secondary mb-3">Secrets are hidden. Leave a field blank to keep its current value.</div>
              <form method="post" action="<?= $e(\App\Helpers\Url::to('/couriers/accounts/update')) ?>" class="courier-account-edit-form"><?= \App\Helpers\Csrf::input() ?><input type="hidden" name="account_id" value="<?= (int) $account['id'] ?>">
                <?php if ($account['provider_code'] === 'steadfast'): ?>
                  <label class="form-label small">API key<input class="form-control form-control-sm" type="password" name="api_key" autocomplete="new-password" placeholder="New API key"></label>
                  <label class="form-label small">API secret<input class="form-control form-control-sm" type="password" name="api_secret" autocomplete="new-password" placeholder="New API secret"></label>
                  <label class="form-label small">Webhook authentication token<input class="form-control form-control-sm" type="password" name="webhook_token" autocomplete="new-password" placeholder="New webhook token"></label>
                <?php elseif ($account['provider_code'] === 'pathao'): ?>
                  <label class="form-label small">Client ID<input class="form-control form-control-sm" type="password" name="client_id" autocomplete="new-password" placeholder="New client ID"></label>
                  <label class="form-label small">Client secret<input class="form-control form-control-sm" type="password" name="client_secret" autocomplete="new-password" placeholder="New client secret"></label>
                  <label class="form-label small">Merchant login email<input class="form-control form-control-sm" type="email" name="username" autocomplete="username" placeholder="New email"></label>
                  <label class="form-label small">Merchant login password<input class="form-control form-control-sm" type="password" name="password" autocomplete="new-password" placeholder="New password"></label>
                  <label class="form-label small">Pathao store ID<input class="form-control form-control-sm" type="number" min="1" step="1" name="store_id" placeholder="New store ID"></label>
                <?php endif; ?>
                <button class="btn btn-sm btn-primary w-100 mt-1" type="submit">Save credentials</button>
              </form>
            </dialog>
            <form method="post" action="<?= $e(\App\Helpers\Url::to('/couriers/accounts/delete')) ?>" onsubmit="return confirm('Remove this courier account? Existing shipment and reconciliation history will be preserved.');"><?= \App\Helpers\Csrf::input() ?><input type="hidden" name="account_id" value="<?= (int) $account['id'] ?>"><button class="btn btn-sm btn-outline-danger" type="submit">Delete</button></form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$accounts): ?><tr><td colspan="5" class="text-center text-secondary py-5">No courier account added yet.</td></tr><?php endif; ?>
    </tbody></table></div>
  </section>
  <div class="row g-4">
    <div class="col-xl-6"><section class="card p-4 h-100"><h2 class="h5 fw-bold mb-1">Connect Steadfast</h2><p class="small text-secondary mb-3">Order and recipient details will be sent when a parcel is dispatched.</p>
      <form method="post" action="<?= $e(\App\Helpers\Url::to('/couriers/accounts')) ?>"><?= \App\Helpers\Csrf::input() ?><label class="form-label" for="steadfast-api-key">API key</label><input class="form-control mb-3" id="steadfast-api-key" name="api_key" autocomplete="off" required><label class="form-label" for="steadfast-api-secret">Secret key</label><input class="form-control mb-3" type="password" id="steadfast-api-secret" name="api_secret" autocomplete="new-password" required><label class="form-label" for="steadfast-webhook-token">Webhook authentication token</label><input class="form-control mb-3" type="password" id="steadfast-webhook-token" name="webhook_token" autocomplete="new-password" required><div class="form-text mb-3">Use Steadfast's webhook auth token. Set this callback URL in its merchant panel and configure Authorization: Bearer plus X-Signature (HMAC-SHA256 of the raw body): <code><?= $e(\App\Helpers\Url::to('/webhooks/steadfast')) ?></code></div><button class="btn btn-primary w-100" type="submit">Save Steadfast credentials</button><div class="form-text mt-2">Credentials are encrypted at rest. Delivery webhooks update parcel status and courier charge.</div></form>
    </section></div>
    <div class="col-xl-6"><section class="card p-4 h-100"><h2 class="h5 fw-bold mb-1">Connect Pathao</h2><p class="small text-secondary mb-3">Enter the production merchant credentials and store ID.</p>
      <form method="post" action="<?= $e(\App\Helpers\Url::to('/couriers/accounts/pathao')) ?>"><?= \App\Helpers\Csrf::input() ?><label class="form-label" for="pathao-client-id">Client ID</label><input class="form-control mb-3" id="pathao-client-id" name="client_id" autocomplete="off" required><label class="form-label" for="pathao-client-secret">Client secret</label><input class="form-control mb-3" type="password" id="pathao-client-secret" name="client_secret" autocomplete="new-password" required><label class="form-label" for="pathao-username">Merchant login email</label><input class="form-control mb-3" type="email" id="pathao-username" name="username" autocomplete="username" required><label class="form-label" for="pathao-password">Merchant login password</label><input class="form-control mb-3" type="password" id="pathao-password" name="password" autocomplete="new-password" required><label class="form-label" for="pathao-store-id">Pathao store ID</label><input class="form-control mb-3" type="number" min="1" step="1" id="pathao-store-id" name="store_id" required><button class="btn btn-primary w-100" type="submit">Save Pathao credentials</button><div class="form-text mt-2">Credentials are encrypted at rest.</div></form>
    </section></div>
  </div>
</main>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
