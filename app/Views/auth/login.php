<?php
use App\Helpers\Csrf;
use App\Helpers\Url;
$title = 'Sign in - Antiza';
$authPage = 'login';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
require dirname(__DIR__) . '/partials/header.php';
?>
<main class="auth-page auth-login">
  <aside class="auth-aside" aria-label="Antiza workspace benefits">
    <a class="auth-brand" href="<?= $e(Url::to('/')) ?>"><img class="auth-logo auth-logo-white" src="<?= $e(Url::to('/logo_white.png')) ?>" alt="Antiza"><span class="auth-brand-caption">BUSINESS WORKSPACE</span></a>
    <div class="auth-aside-copy">
      <span class="auth-kicker"><i></i> YOUR BUSINESS, IN SYNC</span>
      <h1>Good to see<br>you <em>again.</em></h1>
      <p>Pick up right where your business left off. Orders, stock, deliveries and your team are all waiting in one clear workspace.</p>
      <div class="auth-benefits">
        <div><span class="auth-benefit-icon">↗</span><span><b>Stay on top of orders</b><small>Know what needs attention today.</small></span></div>
        <div><span class="auth-benefit-icon">◇</span><span><b>Keep work connected</b><small>Bring your team and operations together.</small></span></div>
      </div>
    </div>
    <div class="auth-aside-bottom"><span>ANTIZA ERP</span><span>One workspace. Your whole business.</span></div>
    <div class="auth-orbit auth-orbit-one"></div><div class="auth-orbit auth-orbit-two"></div>
  </aside>

  <section class="auth-content">
    <a class="auth-mobile-brand" href="<?= $e(Url::to('/')) ?>" aria-label="Antiza home"><img class="auth-logo auth-logo-white auth-logo-mobile" src="<?= $e(Url::to('/logo_white.png')) ?>" alt="Antiza"></a>
    <div class="auth-card">
      <div class="auth-card-heading">
        <span class="auth-step">WORKSPACE ACCESS</span>
        <h2>Welcome back</h2>
        <p>Sign in to continue to your business workspace.</p>
      </div>
      <?php if ($error): ?><div class="auth-error" role="alert"><span aria-hidden="true">!</span><div><?= $e($error) ?></div></div><?php endif; ?>
      <form method="post" action="<?= $e(Url::to('/login')) ?>" class="auth-form">
        <?= Csrf::input() ?>
        <div class="auth-field">
          <label for="identity">Username, email, or phone</label>
          <div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true">@</span><input id="identity" name="identity" autocomplete="username" placeholder="you@yourbusiness.com" required autofocus></div>
        </div>
        <div class="auth-field">
          <label for="password">Password</label>
          <div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true">⌑</span><input type="password" id="password" name="password" autocomplete="current-password" placeholder="Enter your password" required><button class="auth-reveal" type="button" data-password-toggle="password" aria-label="Show password">Show</button></div>
        </div>
        <button class="auth-submit" type="submit"><span>Sign in to workspace</span><span aria-hidden="true">→</span></button>
      </form>
      <div class="auth-divider"><span>NEW TO ANTIZA?</span></div>
      <a class="auth-secondary" href="<?= $e(Url::to('/register')) ?>">Create a business account <span aria-hidden="true">↗</span></a>
      <p class="auth-safe"><span aria-hidden="true">▣</span> Your workspace is protected with secure sign-in.</p>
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
