<?php
$title='Support - Antiza';
$authenticated=true;
$activeNav='support';
require dirname(__DIR__).'/partials/header.php';
$e=static fn(mixed $value):string=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$statusClass=static fn(string $status):string=>match($status){'open'=>'text-bg-primary','pending'=>'text-bg-warning','resolved'=>'text-bg-success','closed'=>'text-bg-secondary',default=>'text-bg-light'};
?>
<main class="content">
  <section class="card p-4 p-lg-5 mb-4" style="background:linear-gradient(120deg,#fff,#f0f4ff);border-color:#dfe6fb">
    <div class="section-kicker">BUSINESS SUPPORT</div>
    <h1 class="h2 fw-bold mt-2 mb-2">Support & help</h1>
    <p class="text-secondary mb-0">Send a request to the Antiza support team and follow replies here.</p>
  </section>
  <?php if($flash): ?><div class="alert alert-success"><?= $e($flash) ?></div><?php endif; ?>
  <?php if($error): ?><div class="alert alert-danger"><?= $e($error) ?></div><?php endif; ?>

  <section class="card p-4 mb-4">
    <div class="mb-3"><h2 class="h5 fw-bold mb-1">Create a support ticket</h2><p class="small text-secondary mb-0">Include the page, steps, and any error message so we can help faster.</p></div>
    <form method="post" action="<?= $e(\App\Helpers\Url::to('/support')) ?>"><?= \App\Helpers\Csrf::input() ?>
      <div class="row g-3"><div class="col-md-8"><label class="form-label" for="ticket-subject">Subject</label><input class="form-control" id="ticket-subject" name="subject" maxlength="180" required placeholder="Briefly describe the issue"></div><div class="col-md-4"><label class="form-label" for="ticket-priority">Priority</label><select class="form-select" id="ticket-priority" name="priority"><option value="normal">Normal</option><option value="low">Low</option><option value="high">High</option><option value="urgent">Urgent</option></select></div><div class="col-12"><label class="form-label" for="ticket-message">How can we help?</label><textarea class="form-control" id="ticket-message" name="message" rows="5" maxlength="10000" required placeholder="Describe what happened and what you expected to happen."></textarea></div><div class="col-12 d-flex justify-content-end"><button class="btn btn-primary">Submit ticket</button></div></div>
    </form>
  </section>

  <section>
    <div class="d-flex flex-wrap justify-content-between align-items-end mb-3"><div><h2 class="h4 fw-bold mb-1">Your tickets</h2><p class="text-secondary mb-0">Only your business can see these requests and replies.</p></div></div>
    <?php foreach($tickets as $ticket): ?>
      <article class="card p-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2"><div><div class="small text-secondary">Ticket #<?= (int)$ticket['id'] ?> · <?= $e($ticket['created_at']) ?></div><h3 class="h5 fw-bold mt-1 mb-1"><?= $e($ticket['subject']) ?></h3></div><div class="d-flex gap-2"><span class="badge <?= $statusClass((string)$ticket['status']) ?>"><?= $e(ucfirst($ticket['status'])) ?></span><span class="badge text-bg-light"><?= $e(ucfirst($ticket['priority'])) ?> priority</span></div></div>
        <div class="rounded-3 bg-light p-3 mt-3"><div class="small fw-semibold mb-1">Your request</div><div class="text-break" style="white-space:pre-wrap"><?= $e($ticket['message']) ?></div></div>
        <?php foreach($replies[(int)$ticket['id']]??[] as $reply): ?>
          <div class="rounded-3 border p-3 mt-2"><div class="d-flex justify-content-between gap-2 small fw-semibold"><span><?= $reply['sender_type']==='platform'?'Antiza Support':$e($reply['sender_name']?:'Business owner') ?></span><span class="text-secondary fw-normal"><?= $e($reply['created_at']) ?></span></div><div class="text-break mt-2" style="white-space:pre-wrap"><?= $e($reply['message']) ?></div></div>
        <?php endforeach; ?>
        <?php if($ticket['status']!=='closed'): ?><form method="post" action="<?= $e(\App\Helpers\Url::to('/support/reply')) ?>" class="mt-3"><?= \App\Helpers\Csrf::input() ?><input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>"><label class="form-label" for="reply-<?= (int)$ticket['id'] ?>">Add a reply</label><div class="d-flex flex-wrap gap-2"><textarea class="form-control flex-grow-1" id="reply-<?= (int)$ticket['id'] ?>" name="message" rows="2" maxlength="10000" required placeholder="Reply to the support team"></textarea><button class="btn btn-outline-primary align-self-end">Send reply</button></div></form><?php else: ?><div class="small text-secondary mt-3">This ticket is closed. Submit a new ticket if you need more help.</div><?php endif; ?>
      </article>
    <?php endforeach; ?>
    <?php if(!$tickets): ?><div class="card p-4 text-center text-secondary">You haven't submitted any support tickets yet.</div><?php endif; ?>
  </section>
</main>
<?php require dirname(__DIR__).'/partials/footer.php'; ?>
