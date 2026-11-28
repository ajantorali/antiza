<?php
declare(strict_types=1);

use App\Helpers\Csrf;
use App\Helpers\Url;
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Workspace suspended · Antiza</title>
  <style>
    *{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:radial-gradient(ellipse at 12% 8%,#fff0ed 0,transparent 42%),#f5f7fb;color:#17233b;font:15px/1.55 Inter,system-ui,-apple-system,"Segoe UI",sans-serif}.card{width:min(100%,620px);padding:clamp(26px,6vw,48px);background:#fff;border:1px solid #e5e9f1;border-radius:24px;box-shadow:0 24px 70px #203b6618}.brand{font-size:18px;font-weight:800;letter-spacing:-.04em}.brand span{color:#4165e8}.icon{width:60px;height:60px;display:grid;place-items:center;margin:34px 0 20px;border-radius:18px;background:#fff0ed;color:#c24132;font-size:27px;font-weight:800}.eyebrow{color:#a3483e;font-size:11px;font-weight:800;letter-spacing:.14em;text-transform:uppercase}h1{margin:8px 0 10px;font-size:clamp(27px,5vw,36px);line-height:1.15;letter-spacing:-.04em}.muted{color:#64748b}.business{margin:24px 0;padding:18px 20px;border:1px solid #e7ecf4;border-radius:15px;background:#f9fbff}.business strong{display:block;font-size:18px}.reason{margin-top:18px;padding:16px 18px;border-left:3px solid #dc6150;border-radius:8px;background:#fff5f3;color:#713b35}.actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:26px}.button{min-height:44px;display:inline-flex;align-items:center;justify-content:center;padding:0 17px;border:1px solid #d8e0ee;border-radius:11px;background:#fff;color:#263653;text-decoration:none;font:inherit;font-weight:700;cursor:pointer}.actions form{margin:0}@media(max-width:480px){body{padding:14px}.card{border-radius:19px}.actions>*{flex:1}}
  </style>
</head>
<body>
  <main class="card">
    <div class="brand">Antiza <span>ERP</span></div>
    <div class="icon" aria-hidden="true">!</div>
    <div class="eyebrow">Workspace access paused</div>
    <h1>This business workspace is suspended</h1>
    <p class="muted">Workspace access is currently disabled. Contact Antiza support if you need more information or want to discuss reactivation.</p>
    <section class="business">
      <span class="eyebrow">Business</span>
      <strong><?= $e($business['name']) ?></strong>
      <div class="muted"><?= $e($business['owner_name']) ?><?= !empty($business['email']) ? ' · '.$e($business['email']) : '' ?></div>
      <div class="reason"><strong style="font-size:13px">Reason provided</strong><div><?= nl2br($e($business['suspension_reason'] ?: 'Please contact platform support for details.')) ?></div></div>
    </section>
    <div class="actions"><form method="post" action="<?= $e(Url::to('/logout')) ?>"><?= Csrf::input() ?><button class="button" type="submit">Sign out</button></form></div>
  </main>
</body>
</html>
