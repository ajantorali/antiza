<?php
use App\Helpers\Csrf;
use App\Helpers\Url;
$title = 'Create account - Antiza';
$authPage = 'register';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$limits = is_array($plan['limits'] ?? null) ? $plan['limits'] : [];
$limitLabel = static fn (mixed $value): string => $value === null ? 'Unlimited' : number_format((int)$value);
$planLimit = static fn (string $key): mixed => array_key_exists($key, $limits) ? $limits[$key] : 0;
require dirname(__DIR__) . '/partials/header.php';
?>
<main class="auth-page auth-register">
  <aside class="auth-aside" aria-label="About Antiza">
    <a class="auth-brand" href="<?= $e(Url::to('/')) ?>"><img class="auth-logo auth-logo-white" src="<?= $e(Url::to('/logo_white.png')) ?>" alt="Antiza"><span class="auth-brand-caption">BUSINESS WORKSPACE</span></a>
    <div class="auth-aside-copy">
      <span class="auth-kicker"><i></i> A BETTER WAY TO RUN BUSINESS</span>
      <h1>Make room<br>to <em>grow.</em></h1>
      <p>Set up your workspace once. Then manage orders, products, inventory, couriers and your team from one connected place.</p>
      <div class="auth-feature-board" aria-label="Antiza business tools">
        <div class="auth-board-top"><span><i></i><i></i><i></i></span><b>YOUR BUSINESS OVERVIEW</b><span class="auth-live">LIVE</span></div>
        <div class="auth-board-stats"><div><small>Orders</small><b>One clear queue</b></div><div><small>Operations</small><b>All connected</b></div></div>
        <div class="auth-board-chart"><span style="--h:38%"></span><span style="--h:57%"></span><span style="--h:44%"></span><span style="--h:75%"></span><span style="--h:62%"></span><span style="--h:92%"></span><span style="--h:70%"></span><span style="--h:100%"></span></div>
        <div class="auth-board-caption"><span>Workspace setup</span><b>Ready for your team <i>✓</i></b></div>
      </div>
    </div>
    <div class="auth-aside-bottom"><span>ANTIZA ERP</span><span>Built for the way you work.</span></div>
    <div class="auth-orbit auth-orbit-one"></div><div class="auth-orbit auth-orbit-two"></div>
  </aside>

  <section class="auth-content auth-content-register">
    <a class="auth-mobile-brand" href="<?= $e(Url::to('/')) ?>" aria-label="Antiza home"><img class="auth-logo auth-logo-white auth-logo-mobile" src="<?= $e(Url::to('/logo_white.png')) ?>" alt="Antiza"></a>
    <div class="auth-card auth-card-register">
      <div class="auth-card-heading">
        <span class="auth-step">01 <i></i> CREATE YOUR WORKSPACE</span>
        <h2>Start with your business</h2>
        <p>Create an owner account. Our team will review the workspace before access is enabled.</p>
      </div>
      <?php if ($error): ?><div class="auth-error" role="alert"><span aria-hidden="true">!</span><div><?= $e($error) ?></div></div><?php endif; ?>

      <section class="auth-plan" aria-label="Selected subscription plan">
        <div class="auth-plan-icon" aria-hidden="true">✦</div>
        <div class="auth-plan-main"><span>SELECTED PLAN</span><strong><?= $e($plan['name']) ?></strong><small><?= $e($limitLabel($planLimit('monthly_orders'))) ?> monthly orders · <?= $e($limitLabel($planLimit('staff_limit'))) ?> staff</small></div>
        <div class="auth-plan-price"><strong><?= (float)$plan['price_monthly'] === 0.0 ? 'Free' : '৳' . number_format((float)$plan['price_monthly']) ?></strong><small><?= (float)$plan['price_monthly'] === 0.0 ? 'forever' : 'per month' ?></small></div>
        <a class="auth-plan-change" href="<?= $e(Url::to('/pricing.html')) ?>" aria-label="Change selected plan">Change</a>
        <div class="auth-plan-limits"><span><b><?= $e($limitLabel($planLimit('supplier_limit'))) ?></b> suppliers</span><span><b><?= $e($limitLabel($planLimit('sales_channels'))) ?></b> channels</span></div>
      </section>

      <form method="post" action="<?= $e(Url::to('/register')) ?>" class="auth-form auth-register-form">
        <?= Csrf::input() ?>
        <input type="hidden" name="plan_slug" value="<?= $e($plan['slug']) ?>">
        <div class="auth-form-section"><span class="auth-form-number">A</span><div><b>About you</b><small>Owner account details</small></div></div>
        <div class="auth-grid">
          <div class="auth-field"><label for="name">Full name</label><input class="form-control" id="name" name="name" value="<?= $e($old['name'] ?? '') ?>" autocomplete="name" placeholder="Your full name" required maxlength="150"></div>
          <div class="auth-field"><label for="business_name">Business name</label><input class="form-control" id="business_name" name="business_name" value="<?= $e($old['business_name'] ?? '') ?>" autocomplete="organization" placeholder="Your store or company" required maxlength="180"></div>
          <div class="auth-field"><label for="email">Business email</label><input class="form-control" type="email" id="email" name="email" value="<?= $e($old['email'] ?? '') ?>" autocomplete="email" placeholder="you@business.com" required maxlength="190"></div>
          <div class="auth-field"><label for="phone">Phone number</label><input class="form-control" type="tel" id="phone" name="phone" value="<?= $e($old['phone'] ?? '') ?>" autocomplete="tel" placeholder="+880 1XXX-XXXXXX" required></div>
          <div class="auth-field"><label for="business_type">Business type</label><select class="form-select" id="business_type" name="business_type" required><option value="">Choose your business type</option><?php foreach (['Retail shop','Clothing','Footwear','Cosmetics','Electronics','Online shop','Wholesale','Other'] as $type): ?><option value="<?= $e($type) ?>" <?= ($old['business_type'] ?? '') === $type ? 'selected' : '' ?>><?= $e($type) ?></option><?php endforeach; ?></select></div>
          <div class="auth-field"><label for="country">Country</label><select class="form-select" id="country" name="country" required><?php foreach (['BD' => 'Bangladesh','US' => 'United States','GB' => 'United Kingdom','IN' => 'India'] as $code => $countryName): ?><option value="<?= $e($code) ?>" <?= ($old['country'] ?? 'BD') === $code ? 'selected' : '' ?>><?= $e($countryName) ?></option><?php endforeach; ?></select></div>
          <div class="auth-field"><label for="currency">Workspace currency</label><select class="form-select" id="currency" name="currency" required><option value="BDT" <?= ($old['currency'] ?? 'BDT') === 'BDT' ? 'selected' : '' ?>>BDT — Bangladeshi Taka</option><option value="USD" <?= ($old['currency'] ?? 'BDT') === 'USD' ? 'selected' : '' ?>>USD — US Dollar</option></select></div>
        </div>
        <div class="auth-form-section auth-security-heading"><span class="auth-form-number">B</span><div><b>Secure your account</b><small>Use at least 10 characters for your password</small></div></div>
        <div class="auth-grid">
          <div class="auth-field"><label for="password">Password</label><div class="auth-input-wrap"><input class="form-control" type="password" id="password" name="password" minlength="10" autocomplete="new-password" placeholder="At least 10 characters" required><button class="auth-reveal" type="button" data-password-toggle="password" aria-label="Show password">Show</button></div></div>
          <div class="auth-field"><label for="password_confirmation">Confirm password</label><div class="auth-input-wrap"><input class="form-control" type="password" id="password_confirmation" name="password_confirmation" minlength="10" autocomplete="new-password" placeholder="Enter it again" required><button class="auth-reveal" type="button" data-password-toggle="password_confirmation" aria-label="Show password">Show</button></div></div>
        </div>
        <button class="auth-submit" type="submit"><span>Create my workspace</span><span aria-hidden="true">→</span></button>
        <p class="auth-review-note"><span aria-hidden="true">◷</span> Workspace access starts after administrator approval.</p>
      </form>
      <div class="auth-divider"><span>ALREADY HAVE AN ACCOUNT?</span></div>
      <a class="auth-secondary" href="<?= $e(Url::to('/login')) ?>">Sign in to your workspace <span aria-hidden="true">↗</span></a>
    </div>
    <footer class="auth-footer"><span>© <?= date('Y') ?> Antiza</span><a href="<?= $e(Url::to('/')) ?>">Back to Antiza</a></footer>
  </section>
</main>
<script>
document.querySelectorAll('[data-password-toggle]').forEach((button) => button.addEventListener('click', () => {
  const field = document.getElementById(button.dataset.passwordToggle);
  const visible = field.type === 'password';
  field.type = visible ? 'text' : 'password';
  button.textContent = visible ? 'Hide' : 'Show';
  button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
}));
</script>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
