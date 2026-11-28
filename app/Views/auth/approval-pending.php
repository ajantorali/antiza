<?php
declare(strict_types=1);

use App\Helpers\Csrf;
use App\Helpers\Url;
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$approved = ($business['status'] ?? '') === 'active';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $approved ? 'Workspace approved' : 'Approval in progress' ?> · Antiza</title>
  <link rel="stylesheet" href="<?= $e(Url::to('/assets/css/workspace.css')) ?>">
  <style>
    *{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:radial-gradient(ellipse at 12% 8%,#e7efff 0,transparent 42%),#f4f7fc;color:#17233b;font:15px/1.55 Inter,system-ui,-apple-system,"Segoe UI",sans-serif}.approval{width:min(100%,620px);padding:clamp(26px,6vw,48px);background:#fff;border:1px solid #e1e8f3;border-radius:24px;box-shadow:0 24px 70px #203b6618}.brand{font-size:18px;font-weight:800;letter-spacing:-.04em}.brand span{color:#4165e8}.icon{width:60px;height:60px;display:grid;place-items:center;margin:34px 0 20px;border-radius:18px;background:<?= $approved ? '#e8f8f0' : '#fff5df' ?>;color:<?= $approved ? '#13865f' : '#bd7b08' ?>;font-size:28px}.eyebrow{color:#62738f;font-size:11px;font-weight:800;letter-spacing:.14em;text-transform:uppercase}h1{margin:8px 0 10px;font-size:clamp(27px,5vw,36px);line-height:1.15;letter-spacing:-.04em}.muted{color:#64748b}.business{margin:24px 0;padding:18px 20px;border:1px solid #e7ecf4;border-radius:15px;background:#f9fbff}.business strong{display:block;font-size:18px}.details{display:flex;flex-wrap:wrap;gap:8px 20px;margin-top:9px;color:#66758c;font-size:13px}.steps{display:grid;gap:11px;margin:24px 0 0;padding:0;list-style:none}.steps li{display:flex;gap:11px;align-items:flex-start;color:#475569}.dot{flex:0 0 22px;height:22px;display:grid;place-items:center;border-radius:50%;background:#eef2ff;color:#4165e8;font-size:12px;font-weight:800}.actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:28px}.button{min-height:44px;display:inline-flex;align-items:center;justify-content:center;padding:0 17px;border:1px solid #d8e0ee;border-radius:11px;background:#fff;color:#263653;text-decoration:none;font:inherit;font-weight:700;cursor:pointer}.primary{border-color:#3659d9;background:#3659d9;color:#fff}.actions form{margin:0}@media(max-width:480px){body{padding:14px}.approval{border-radius:19px}.actions>*{flex:1}}
  </style>
</head>
<body>
  <main class="approval">
    <div class="brand">Antiza <span>ERP</span></div>
    <div class="icon" aria-hidden="true"><?= $approved ? '✓' : '◷' ?></div>
    <div class="eyebrow"><?= $approved ? 'Approval complete' : 'Workspace review' ?></div>
    <h1><?= $approved ? 'Your business is approved' : 'Your account is under review' ?></h1>
    <p class="muted"><?= $approved ? 'Your workspace is ready. Continue to sign in and manage your business.' : 'Thanks for registering. Our team will review your business before enabling workspace access.' ?></p>
    <section class="business" aria-label="Registration details">
      <span class="eyebrow">Registered business</span>
      <strong><?= $e($business['name'] ?? 'Business workspace') ?></strong>
      <div class="details"><span><?= $e($business['owner_name'] ?? '') ?></span><span><?= $e($business['email'] ?? '') ?></span><?php if (!empty($business['plan_name'])): ?><span>Selected plan: <?= $e($business['plan_name']) ?> · BDT <?= number_format((float)($business['price_monthly'] ?? 0)) ?>/month</span><?php endif; ?><?php if (!empty($business['created_at'])): ?><span>Submitted <?= $e(date('M j, Y', strtotime((string)$business['created_at']))) ?></span><?php endif; ?></div>
    </section>
    <?php if (!$approved): ?>
      <ul class="steps"><li><span class="dot">1</span><span>Your registration details are saved securely.</span></li><li><span class="dot">2</span><span>Once approved, sign in with your registered email and password to access the workspace.</span></li></ul>
      <p class="muted" style="font-size:13px;margin:20px 0 0">This page updates automatically when approval is completed. You can also refresh it to check again.</p>
    <?php endif; ?>
    <div class="actions">
      <?php if ($approved): ?><a class="button primary" href="<?= $e(Url::to('/welcome')) ?>">Open my workspace</a><?php else: ?><button class="button primary" type="button" onclick="location.reload()">Check approval status</button><?php endif; ?>
      <form method="post" action="<?= $e(Url::to('/logout')) ?>"><?= Csrf::input() ?><button class="button" type="submit">Sign out</button></form>
    </div>
  </main>
</body>
</html>
