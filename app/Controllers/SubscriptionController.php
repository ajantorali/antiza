<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Csrf;
use App\Helpers\Response;
use App\Helpers\Url;
use App\Services\ActivityLogger;
use App\Services\SubscriptionService;
use PDO;
use RuntimeException;

final class SubscriptionController extends Controller
{
    public function index(): void
    {
        $ctx=$this->ownerContext();$businessId=(int)$ctx['business']['id'];$summary=SubscriptionService::summary($this->db,$businessId);
        $plans=$this->db->query('SELECT id,name,slug,price_monthly,limits_json FROM subscription_plans WHERE status="active" ORDER BY price_monthly,id')->fetchAll();
        $requests=$this->db->prepare('SELECT cr.id,cr.note,cr.status,cr.created_at,cr.reviewed_at,p.name AS plan_name,p.price_monthly FROM subscription_change_requests cr JOIN subscription_plans p ON p.id=cr.requested_plan_id WHERE cr.business_id=:business_id ORDER BY cr.id DESC LIMIT 20');$requests->execute(['business_id'=>$businessId]);
        $invoices=$this->db->prepare('SELECT id,invoice_number,issuer_name,plan_name,period_start,period_end,amount,paid_amount,status,created_at FROM platform_subscription_invoices WHERE business_id=:business_id ORDER BY id DESC LIMIT 50');$invoices->execute(['business_id'=>$businessId]);
        $flash=(string)($_SESSION['subscription_message']??'');$error=(string)($_SESSION['subscription_error']??'');unset($_SESSION['subscription_message'],$_SESSION['subscription_error']);
        $this->render('operations/subscription',['business'=>$ctx['business'],'summary'=>$summary,'plans'=>$plans,'requests'=>$requests->fetchAll(),'subscriptionInvoices'=>$invoices->fetchAll(),'flash'=>$flash,'error'=>$error,'activeNav'=>'subscription','title'=>'Subscription & plans','authenticated'=>true]);
    }

    public function printInvoice(): void
    {
        $ctx = $this->ownerContext();
        $invoiceId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($invoiceId === false || $invoiceId === null || $invoiceId < 1) $this->fail('Choose a valid invoice.');
        $query = $this->db->prepare('SELECT * FROM platform_subscription_invoices WHERE id=:id AND business_id=:business_id LIMIT 1');
        $query->execute(['id' => $invoiceId, 'business_id' => (int) $ctx['business']['id']]);
        $invoice = $query->fetch(PDO::FETCH_ASSOC);
        if (!$invoice) { http_response_code(404); Response::html('Invoice not found.', 404); return; }
        $payments = $this->db->prepare('SELECT amount,payment_method,reference,note,paid_at FROM platform_subscription_payments WHERE invoice_id=:id ORDER BY paid_at,id');
        $payments->execute(['id' => $invoiceId]);
        $this->render('operations/superadmin-invoice-print', ['invoice' => $invoice, 'payments' => $payments->fetchAll(PDO::FETCH_ASSOC), 'ownerView' => true]);
    }

    public function requestPlan(): void
    {
        $ctx=$this->ownerContext();if(!Csrf::valid($_POST['_csrf_token']??null))$this->fail('Your session expired.');$businessId=(int)$ctx['business']['id'];$planId=filter_var($_POST['plan_id']??null,FILTER_VALIDATE_INT);$note=trim((string)($_POST['note']??''));if($planId===false||$planId<1||mb_strlen($note)>500)$this->fail('Choose a plan and keep your note under 500 characters.');
        $plan=$this->db->prepare('SELECT id,name FROM subscription_plans WHERE id=:id AND status="active" LIMIT 1');$plan->execute(['id'=>$planId]);$selected=$plan->fetch();if(!$selected)$this->fail('That plan is not available.');$current=SubscriptionService::summary($this->db,$businessId);if((int)$current['plan']['plan_id']===(int)$planId)$this->fail('This business already has that plan.');
        $existing=$this->db->prepare('SELECT id FROM subscription_change_requests WHERE business_id=:business_id AND status="pending" LIMIT 1');$existing->execute(['business_id'=>$businessId]);if($existing->fetchColumn())$this->fail('A plan request is already waiting for review.');
        $this->db->beginTransaction();try{$this->db->prepare('INSERT INTO subscription_change_requests (business_id,requested_by,requested_plan_id,note) VALUES (:business_id,:user_id,:plan_id,:note)')->execute(['business_id'=>$businessId,'user_id'=>$ctx['user_id'],'plan_id'=>$planId,'note'=>$note?:null]);ActivityLogger::record($this->db,$businessId,(int)$ctx['user_id'],'subscription.plan_requested','Requested '.$selected['name'].' subscription plan','subscription_plan',$planId,['plan'=>$selected['name'],'note'=>$note]);$this->db->commit();}catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
        $_SESSION['subscription_message']='Plan request submitted. The platform team will review it.';$this->redirect('/subscription');
    }

    private function ownerContext(): array
    {
        $userId=$this->requireUser();$business=$this->tenant->requireBusiness($userId);$owner=$this->db->prepare('SELECT 1 FROM business_users bu JOIN roles r ON r.id=bu.role_id WHERE bu.business_id=:business_id AND bu.user_id=:user_id AND bu.status="active" AND r.slug="owner" LIMIT 1');$owner->execute(['business_id'=>$business['id'],'user_id'=>$userId]);if(!$owner->fetchColumn()){http_response_code(403);Response::html('Only the business owner can manage subscriptions.',403);exit;}return ['business'=>$business,'user_id'=>$userId];
    }
    private function fail(string $message): never {$_SESSION['subscription_error']=$message;$this->redirect('/subscription');}
}
