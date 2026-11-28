<?php $e=static fn(mixed $value):string=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#111a2e">
  <title><?= $e($title??'Super Admin · Antiza') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    :root{--platform-ink:#172033;--platform-muted:#748097;--platform-line:#e3e8f1;--platform-blue:#3459d9;--platform-bg:#f3f6fb}
    body{background:var(--platform-bg);color:var(--platform-ink);font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif}
    .platform-top{min-height:72px;background:#111a2e;color:white;display:flex;align-items:center;justify-content:space-between;gap:28px;padding:0 30px;box-shadow:0 3px 16px #111a2e20}
    .platform-brand{flex:0 0 auto;font-weight:780;letter-spacing:-.035em;font-size:1.05rem}
    .platform-brand span{color:#8daaff;font-weight:650}
    .platform-nav{display:flex;align-items:center;gap:6px;margin-right:auto}
    .platform-nav a{color:#c3ccdc;text-decoration:none;padding:10px 13px;border-radius:9px;font-size:.88rem;font-weight:620}
    .platform-nav a:hover,.platform-nav a.active{color:#fff;background:#ffffff18}
    .platform-nav a.active{box-shadow:inset 0 -2px #8daaff}
    .platform-account{display:flex;align-items:center;gap:16px}
    .platform-shell{max-width:1580px;margin:0 auto;padding:30px}
    .platform-shell .card{border-color:var(--platform-line);border-radius:15px;box-shadow:0 4px 18px #24365a0a}
    .platform-shell .table{font-size:.86rem}
    .platform-shell .btn{border-radius:9px;font-weight:600}
    .platform-eyebrow{color:var(--platform-blue);font-size:.7rem;font-weight:800;letter-spacing:.14em;text-transform:uppercase}
    .platform-hero{border:1px solid #dce5fb!important;background:linear-gradient(120deg,#fff,#f0f4ff);border-radius:18px!important}
    .platform-stat{height:100%;padding:18px;border:1px solid var(--platform-line);border-radius:14px;background:#fff}
    .platform-stat-label{color:var(--platform-muted);font-size:.78rem;font-weight:600}
    .platform-stat-value{font-size:1.7rem;font-weight:780;letter-spacing:-.045em;margin-top:5px}
    .platform-stat-note{color:var(--platform-muted);font-size:.72rem;margin-top:4px}
    .platform-stat-blue{border-top:3px solid #4268e8}.platform-stat-green{border-top:3px solid #21a477}.platform-stat-violet{border-top:3px solid #8a61d6}.platform-stat-amber{border-top:3px solid #df9a29}.platform-stat-teal{border-top:3px solid #21a5a5}.platform-stat-slate{border-top:3px solid #64748b}
    .support-queue-card{background:linear-gradient(145deg,#fff,#f5f7ff)}
    .support-queue-icon,.empty-ticket-icon{display:grid;place-items:center;width:38px;height:38px;border-radius:12px;color:#3659d9;background:#eef1ff;font-weight:800}
    .ticket-filter-form{display:grid;grid-template-columns:minmax(180px,1.5fr) repeat(4,minmax(125px,.85fr)) auto auto;gap:8px}
    .ticket-card{box-shadow:0 2px 10px #24365a08!important}
    .ticket-message{padding:14px 16px;border:1px solid #e6ebf3;border-radius:12px;background:#f8f9fc}
    .ticket-reply{padding:13px 15px;border:1px solid #e6ebf3;border-radius:12px;background:#fff}
    .ticket-reply-platform{border-color:#dce5fb;background:#f3f6ff}
    @media(max-width:760px){.ticket-filter-form{width:100%;grid-template-columns:1fr 1fr}.ticket-filter-form input{grid-column:1/-1}.ticket-filter-form button,.ticket-filter-form>a{grid-row:auto}}
    @media(max-width:900px){.platform-top{flex-wrap:wrap;gap:6px;padding:12px 18px}.platform-nav{order:3;width:100%;overflow:auto}.platform-nav a{white-space:nowrap}.platform-account{margin-left:auto}.platform-shell{padding:20px 16px}}
    @media(max-width:520px){.platform-brand span{display:none}.platform-account small{display:none!important}.platform-shell{padding:16px 11px}.platform-nav{margin-top:8px}}
    .platform-shell{min-width:0;overflow-x:clip}
    .platform-shell .table-responsive{-webkit-overflow-scrolling:touch;overscroll-behavior-x:contain;scrollbar-width:thin}
    @media(max-width:600px){
      body{font-size:.93rem;padding-bottom:env(safe-area-inset-bottom)}
      .platform-top{position:sticky;top:0;z-index:1020;min-height:62px;gap:8px;padding:8px 12px}
      .platform-brand{font-size:.93rem}
      .platform-nav{gap:3px;padding-bottom:2px}
      .platform-nav a{padding:9px 11px;font-size:.78rem}
      .platform-account{gap:7px}
      .platform-account .btn{min-height:40px;padding:6px 10px}
      .platform-shell{padding:14px 11px calc(22px + env(safe-area-inset-bottom))}
      .platform-shell .card{border-radius:13px}
      .platform-shell .card>.p-4{padding:14px!important}
      .platform-shell .form-control,.platform-shell .form-select{min-height:44px;font-size:16px}
      .platform-shell .btn{min-height:40px;touch-action:manipulation}
      .platform-shell .btn-sm{min-height:37px}
      .platform-stat{padding:13px}
      .platform-stat-value{font-size:1.38rem}
      .ticket-filter-form{grid-template-columns:1fr 1fr;gap:8px}
      .ticket-filter-form input{grid-column:1/-1}
    }
  </style>
</head>
<body>
<header class="platform-top">
  <a class="platform-brand text-white text-decoration-none" href="<?= $e(\App\Helpers\Url::to('/super-admin')) ?>">Antiza <span>Platform Admin</span></a>
  <nav class="platform-nav" aria-label="Platform navigation">
    <a class="<?= ($activeNav??'')==='superadmin'?'active':'' ?>" href="<?= $e(\App\Helpers\Url::to('/super-admin')) ?>">Overview</a>
    <a class="<?= ($activeNav??'')==='subscription-plans'?'active':'' ?>" href="<?= $e(\App\Helpers\Url::to('/super-admin/plans')) ?>">Plans & features</a>
    <a class="<?= ($activeNav??'')==='subscription-invoices'?'active':'' ?>" href="<?= $e(\App\Helpers\Url::to('/super-admin/invoices')) ?>">Subscription invoices</a>
    <a class="<?= ($activeNav??'')==='support-tickets'?'active':'' ?>" href="<?= $e(\App\Helpers\Url::to('/super-admin/tickets')) ?>">Support tickets</a>
  </nav>
  <div class="platform-account"><small class="text-white-50 d-none d-sm-inline"><?= $e($_SESSION['super_admin_email']??'') ?></small><form method="post" action="<?= $e(\App\Helpers\Url::to('/super-admin/logout')) ?>"><?= \App\Helpers\Csrf::input() ?><button class="btn btn-sm btn-outline-light">Sign out</button></form></div>
</header>
<div class="platform-shell">
