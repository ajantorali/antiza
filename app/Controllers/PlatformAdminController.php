<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Csrf;
use App\Helpers\Url;
use PDO;
use Throwable;

final class PlatformAdminController extends Controller
{
    public function index(): void
    {
        $this->guard();
        $q = trim((string) ($_GET['q'] ?? ''));
        $status = (string) ($_GET['status'] ?? '');
        $where = [];
        $params = [];
        if ($q !== '') {
            $searchParts=[];
            foreach(['b.name','b.slug','b.email','b.phone','u.name','u.email'] as $index=>$column){$placeholder='search_'.$index;$searchParts[]='CONVERT('.$column.' USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE CONVERT(:'.$placeholder.' USING utf8mb4) COLLATE utf8mb4_unicode_ci';$params[$placeholder]='%'.$q.'%';}
            $where[]='('.implode(' OR ',$searchParts).')';
        }
        if ($status === 'deleted') {
            $where[] = 'b.deleted_at IS NOT NULL';
        } else {
            $where[] = 'b.deleted_at IS NULL';
        }
        if (in_array($status, ['active', 'pending', 'suspended'], true)) {
            $where[] = 'b.status=:status'; $params['status'] = $status;
        }
        $sqlWhere = implode(' AND ', $where);
        $count = $this->db->prepare('SELECT COUNT(DISTINCT b.id) FROM businesses b LEFT JOIN business_users bu ON bu.business_id=b.id AND bu.status="active" LEFT JOIN roles r ON r.id=bu.role_id AND r.slug="owner" LEFT JOIN users u ON u.id=bu.user_id WHERE ' . $sqlWhere);
        $count->execute($params);
        $paging = $this->pagination((int) $count->fetchColumn());
        $list = $this->db->prepare('SELECT b.id,b.name,b.slug,b.status,b.business_type,b.country,b.currency,b.timezone,b.phone,b.email,b.created_at,
                (SELECT COUNT(*) FROM business_users x WHERE x.business_id=b.id AND x.status="active") AS active_members,
                (SELECT COUNT(*) FROM business_users sx JOIN roles sr ON sr.id=sx.role_id WHERE sx.business_id=b.id AND sx.status="active" AND sr.slug<>"owner") AS active_staff,
                (SELECT COUNT(*) FROM orders o WHERE o.business_id=b.id) AS order_count,
                (SELECT COALESCE(SUM(o.total),0) FROM orders o WHERE o.business_id=b.id AND o.created_at >= UTC_DATE()) AS today_sales,
                COALESCE(perf.orders_30d,0) AS orders_30d,COALESCE(perf.sales_30d,0) AS sales_30d,
                COALESCE(ROUND(100*perf.delivered_30d/NULLIF(perf.orders_30d,0),1),0) AS delivered_rate_30d,
                (SELECT COUNT(DISTINCT oo.id) FROM orders oo JOIN business_users ob ON ob.business_id=oo.business_id AND (ob.id=oo.taken_by_membership_id OR (oo.taken_by_membership_id IS NULL AND ob.user_id=oo.created_by)) JOIN roles obr ON obr.id=ob.role_id AND obr.slug="owner" WHERE oo.business_id=b.id AND oo.created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 DAY)) AS owner_orders_30d,
                (SELECT CONCAT(owner.name,"|",COALESCE(owner.email,owner.phone,"")) FROM business_users ob INNER JOIN roles rr ON rr.id=ob.role_id AND rr.slug="owner" INNER JOIN users owner ON owner.id=ob.user_id WHERE ob.business_id=b.id AND ob.status="active" ORDER BY ob.id LIMIT 1) AS owner
            FROM businesses b LEFT JOIN business_users bu ON bu.business_id=b.id AND bu.status="active" LEFT JOIN roles r ON r.id=bu.role_id AND r.slug="owner" LEFT JOIN users u ON u.id=bu.user_id
            LEFT JOIN (SELECT business_id,COUNT(*) AS orders_30d,SUM(total) AS sales_30d,SUM(order_status="delivered") AS delivered_30d FROM orders WHERE created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 DAY) GROUP BY business_id) perf ON perf.business_id=b.id
            WHERE ' . $sqlWhere . ' GROUP BY b.id ORDER BY b.created_at DESC LIMIT ' . (int)$paging['perPage'] . ' OFFSET ' . (int)$paging['offset']);
        $list->execute($params);
        $stats = [
            'businesses' => (int)$this->db->query('SELECT COUNT(*) FROM businesses WHERE deleted_at IS NULL')->fetchColumn(),
            'active' => (int)$this->db->query('SELECT COUNT(*) FROM businesses WHERE status="active" AND deleted_at IS NULL')->fetchColumn(),
            'users' => (int)$this->db->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL')->fetchColumn(),
            'orders' => (int)$this->db->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
            'tickets' => (int)$this->db->query('SELECT COUNT(*) FROM support_tickets WHERE status IN ("open","pending")')->fetchColumn(),
        ];
        $platformPerformance=$this->db->query('SELECT COUNT(*) AS orders_30d,COALESCE(SUM(total),0) AS sales_30d,SUM(order_status="delivered") AS delivered_30d FROM orders WHERE created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 DAY)')->fetch();
        $stats['orders_30d']=(int)($platformPerformance['orders_30d']??0);$stats['sales_30d']=(float)($platformPerformance['sales_30d']??0);$stats['delivered_rate_30d']=$stats['orders_30d']?(float)$platformPerformance['delivered_30d']*100/$stats['orders_30d']:0;
        $stats['staff']=(int)$this->db->query('SELECT COUNT(*) FROM business_users bu JOIN roles r ON r.id=bu.role_id JOIN businesses b ON b.id=bu.business_id WHERE bu.status="active" AND b.status="active" AND b.deleted_at IS NULL AND r.slug<>"owner"')->fetchColumn();
        $stats['suspended']=(int)$this->db->query('SELECT COUNT(*) FROM businesses WHERE status="suspended" AND deleted_at IS NULL')->fetchColumn();
        $stats['pending_businesses']=(int)$this->db->query('SELECT COUNT(*) FROM businesses WHERE status="pending" AND deleted_at IS NULL')->fetchColumn();
        $stats['new_businesses_30d']=(int)$this->db->query('SELECT COUNT(*) FROM businesses WHERE deleted_at IS NULL AND created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 DAY)')->fetchColumn();
        $stats['tickets_urgent']=(int)$this->db->query('SELECT COUNT(*) FROM support_tickets WHERE status IN ("open","pending") AND priority="urgent"')->fetchColumn();
        $revenue = $this->db->query('SELECT COALESCE(SUM(i.amount),0) AS billed,COALESCE(SUM(i.amount-i.paid_amount),0) AS outstanding FROM platform_subscription_invoices i WHERE i.status<>"void"')->fetch(PDO::FETCH_ASSOC) ?: [];
        $stats['subscription_billed'] = (float) ($revenue['billed'] ?? 0);
        $stats['subscription_outstanding'] = (float) ($revenue['outstanding'] ?? 0);
        $stats['subscription_collected'] = (float) $this->db->query('SELECT COALESCE(SUM(amount),0) FROM platform_subscription_payments')->fetchColumn();
        $monthPayment = $this->db->query('SELECT COALESCE(SUM(amount),0) FROM platform_subscription_payments WHERE paid_at>=DATE_FORMAT(UTC_TIMESTAMP(),"%Y-%m-01")')->fetchColumn();
        $stats['subscription_collected_month'] = (float) $monthPayment;
        $trendRows = $this->db->query('SELECT DATE_FORMAT(paid_at,"%Y-%m") AS month_key,COALESCE(SUM(amount),0) AS amount FROM platform_subscription_payments WHERE paid_at>=DATE_SUB(DATE_FORMAT(UTC_TIMESTAMP(),"%Y-%m-01"),INTERVAL 5 MONTH) GROUP BY DATE_FORMAT(paid_at,"%Y-%m") ORDER BY month_key')->fetchAll(PDO::FETCH_ASSOC);
        $trendMap = []; foreach ($trendRows as $trendRow) $trendMap[$trendRow['month_key']] = (float) $trendRow['amount'];
        $subscriptionRevenueTrend = [];
        $monthStart = new \DateTimeImmutable('first day of this month', new \DateTimeZone('UTC'));
        for ($offset = 5; $offset >= 0; $offset--) { $month = $monthStart->modify('-' . $offset . ' months'); $key = $month->format('Y-m'); $subscriptionRevenueTrend[] = ['label' => $month->format('M'), 'amount' => $trendMap[$key] ?? 0.0]; }
        $recentSubscriptionInvoices = $this->db->query('SELECT i.id,i.invoice_number,i.business_name,i.plan_name,i.amount,i.paid_amount,i.status,i.created_at FROM platform_subscription_invoices i ORDER BY i.id DESC LIMIT 8')->fetchAll(PDO::FETCH_ASSOC);
        $companyName = $this->platformSetting('company_name', 'Antiza');
        $activity = $this->db->query('SELECT a.id,a.business_id,a.user_id,a.action,a.entity_type,a.entity_id,a.created_at,b.name AS business_name,COALESCE(u.name,JSON_UNQUOTE(JSON_EXTRACT(a.new_values,"$.platform_admin")),"System") AS actor FROM audit_logs a LEFT JOIN businesses b ON b.id=a.business_id LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 20')->fetchAll();
        $this->render('operations/superadmin', ['businesses'=>$list->fetchAll(),'stats'=>$stats,'activity'=>$activity,'subscriptionRevenueTrend'=>$subscriptionRevenueTrend,'recentSubscriptionInvoices'=>$recentSubscriptionInvoices,'companyName'=>$companyName,'q'=>$q,'statusFilter'=>$status,'pagination'=>$paging,'pageTitle'=>'Platform command center','activeNav'=>'superadmin','authenticated'=>true,'business'=>['name'=>'Platform Admin']]);
    }

    public function subscriptionInvoices(): void
    {
        $this->guard();
        $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 120, 'UTF-8');
        $status = (string) ($_GET['status'] ?? '');
        $where = []; $params = [];
        if ($search !== '') {
            $where[] = '(i.invoice_number LIKE :q_invoice OR i.business_name LIKE :q_business OR i.recipient_name LIKE :q_recipient OR i.recipient_email LIKE :q_email)';
            foreach (['q_invoice','q_business','q_recipient','q_email'] as $key) $params[$key] = '%' . $search . '%';
        }
        if (in_array($status, ['pending','partial','paid','void'], true)) { $where[] = 'i.status=:status'; $params['status'] = $status; }
        $sqlWhere = $where ? implode(' AND ', $where) : '1=1';
        $count = $this->db->prepare('SELECT COUNT(*) FROM platform_subscription_invoices i WHERE ' . $sqlWhere); $count->execute($params);
        $paging = $this->pagination((int) $count->fetchColumn());
        $list = $this->db->prepare('SELECT i.*,(SELECT COALESCE(SUM(p.amount),0) FROM platform_subscription_payments p WHERE p.invoice_id=i.id) AS total_paid FROM platform_subscription_invoices i WHERE ' . $sqlWhere . ' ORDER BY i.id DESC LIMIT ' . (int) $paging['perPage'] . ' OFFSET ' . (int) $paging['offset']);
        $list->execute($params);
        $flash = (string) ($_SESSION['_flash_success'] ?? ''); unset($_SESSION['_flash_success']);
        $error = (string) ($_SESSION['_flash_error'] ?? ''); unset($_SESSION['_flash_error']);
        $this->render('operations/superadmin-invoices', [
            'invoices' => $list->fetchAll(PDO::FETCH_ASSOC), 'search' => $search, 'statusFilter' => $status,
            'pagination' => $paging, 'success' => $flash, 'error' => $error,
            'companyName' => $this->platformSetting('company_name', 'Antiza'),
            'activeNav' => 'subscription-invoices', 'pageTitle' => 'Subscription invoices', 'authenticated' => true,
            'business' => ['name' => 'Platform Admin'],
        ]);
    }

    public function plans(): void
    {
        $this->guard();
        $plans = $this->db->query(
            'SELECT p.*,(SELECT COUNT(*) FROM subscriptions s WHERE s.plan_id=p.id AND s.status IN ("active","trial")) AS active_businesses
             FROM subscription_plans p ORDER BY p.price_monthly,p.id'
        )->fetchAll(PDO::FETCH_ASSOC);
        $editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
        $editing = null;
        if ($editId !== false && $editId !== null && $editId > 0) {
            $find = $this->db->prepare('SELECT * FROM subscription_plans WHERE id=:id');
            $find->execute(['id'=>$editId]);
            $editing = $find->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$editing) $this->fail('Subscription plan not found.');
        }
        $this->render('operations/superadmin-plans', [
            'plans'=>$plans,
            'editingPlan'=>$editing,
            'featureCatalog'=>\App\Services\SubscriptionService::FEATURE_CATALOG,
            'editingFeatures'=>$editing
                ? \App\Services\SubscriptionService::featuresForPlanFromLimits((string)$editing['slug'], json_decode((string)$editing['limits_json'], true) ?: [])
                : [],
            'pageTitle'=>'Subscription plans',
            'activeNav'=>'subscription-plans',
            'business'=>['name'=>'Platform Admin'],
            'authenticated'=>true,
        ]);
    }

    public function savePlan(): void
    {
        $this->guard();
        $this->csrf();
        $rawId = trim((string)($_POST['plan_id'] ?? ''));
        $id = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT);
        if ($id === false || ($id !== null && $id < 1)) $this->fail('Choose a valid plan.');
        $name = trim((string)($_POST['name'] ?? ''));
        $slug = strtolower(trim((string)($_POST['slug'] ?? '')));
        $priceRaw = trim((string)($_POST['price_monthly'] ?? ''));
        $status = (string)($_POST['status'] ?? 'active');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) > 80) {
            $this->fail('Enter a plan name and a unique lowercase URL key (letters, numbers and hyphens).');
        }
        if (!preg_match('/^\d{1,12}(?:\.\d{1,2})?$/', $priceRaw) || !in_array($status, ['active','inactive'], true)) {
            $this->fail('Enter a valid monthly price and plan status.');
        }
        $price = round((float)$priceRaw, 2);
        $old = null;
        if ($id !== null) {
            $find = $this->db->prepare('SELECT name,slug,price_monthly,limits_json,status FROM subscription_plans WHERE id=:id');
            $find->execute(['id'=>$id]);
            $old = $find->fetch(PDO::FETCH_ASSOC);
            if (!$old) $this->fail('Subscription plan not found.');
            if ($old['slug'] === 'basic' && ($slug !== 'basic' || $status !== 'active')) {
                $this->fail('The Basic plan must remain active with the reserved "basic" key for new business registrations.');
            }
        }
        $slugCheck = $this->db->prepare('SELECT id FROM subscription_plans WHERE slug=:slug LIMIT 1');
        $slugCheck->execute(['slug'=>$slug]);
        $slugOwner = $slugCheck->fetchColumn();
        if ($slugOwner && (int)$slugOwner !== (int)($id ?? 0)) $this->fail('That plan URL key is already in use.');

        $rawLimits = is_array($_POST['limits'] ?? null) ? $_POST['limits'] : [];
        $unlimited = is_array($_POST['unlimited'] ?? null) ? $_POST['unlimited'] : [];
        $limits = [];
        foreach (['monthly_orders','staff_limit','supplier_limit','sales_channels'] as $key) {
            if (isset($unlimited[$key]) && $unlimited[$key] === '1') {
                $limits[$key] = null;
                continue;
            }
            $value = trim((string)($rawLimits[$key] ?? ''));
            if (!preg_match('/^\d{1,8}$/', $value)) $this->fail('Enter a whole-number limit or select Unlimited for every limit field.');
            $limits[$key] = (int)$value;
        }
        $catalog = \App\Services\SubscriptionService::FEATURE_CATALOG;
        $selectedFeatures = is_array($_POST['features'] ?? null) ? $_POST['features'] : [];
        $features = [];
        foreach (array_keys($catalog) as $featureKey) $features[$featureKey] = in_array($featureKey, $selectedFeatures, true);
        $fullFeatures = !in_array(false, $features, true);
        $limits['staff_create'] = $limits['staff_limit'] === null || $limits['staff_limit'] > 0;
        $limits['full_features'] = $fullFeatures;
        $limits['features'] = $features;
        $encodedLimits = json_encode($limits, JSON_THROW_ON_ERROR);

        $this->db->beginTransaction();
        try {
            if ($id === null) {
                $save = $this->db->prepare('INSERT INTO subscription_plans (name,slug,price_monthly,price_yearly,limits_json,status) VALUES (:name,:slug,:monthly,:yearly,:limits,:status)');
                $save->execute(['name'=>$name,'slug'=>$slug,'monthly'=>$price,'yearly'=>$price*12,'limits'=>$encodedLimits,'status'=>$status]);
                $id = (int)$this->db->lastInsertId();
                $action = 'subscription.plan_created';
            } else {
                $save = $this->db->prepare('UPDATE subscription_plans SET name=:name,slug=:slug,price_monthly=:monthly,price_yearly=:yearly,limits_json=:limits,status=:status WHERE id=:id');
                $save->execute(['name'=>$name,'slug'=>$slug,'monthly'=>$price,'yearly'=>$price*12,'limits'=>$encodedLimits,'status'=>$status,'id'=>$id]);
                $action = 'subscription.plan_updated';
            }
            $this->auditPlan($action, $id, ['name'=>$name,'slug'=>$slug,'price_monthly'=>$price,'limits'=>$limits,'status'=>$status], $old);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($error instanceof \PDOException && $error->getCode() === '23000') $this->fail('That plan URL key is already in use.');
            throw $error;
        }
        $_SESSION['_flash_success'] = $status === 'active' ? 'Subscription plan saved and available.' : 'Subscription plan saved as archived.';
        $this->redirect('/super-admin/plans');
    }

    public function printSubscriptionInvoice(): void
    {
        $this->guard();
        $id = $this->positiveId($_GET['id'] ?? null);
        $query = $this->db->prepare('SELECT * FROM platform_subscription_invoices WHERE id=:id LIMIT 1');
        $query->execute(['id' => $id]); $invoice = $query->fetch(PDO::FETCH_ASSOC);
        if (!$invoice) $this->notFound();
        $payments = $this->db->prepare('SELECT amount,payment_method,reference,note,paid_at FROM platform_subscription_payments WHERE invoice_id=:id ORDER BY paid_at,id');
        $payments->execute(['id' => $id]);
        $this->render('operations/superadmin-invoice-print', ['invoice' => $invoice, 'payments' => $payments->fetchAll(PDO::FETCH_ASSOC)]);
    }

    public function recordSubscriptionPayment(): void
    {
        $this->guard(); $this->csrf();
        $invoiceId = $this->positiveId($_POST['invoice_id'] ?? null);
        $rawAmount = trim((string) ($_POST['amount'] ?? ''));
        $method = (string) ($_POST['payment_method'] ?? '');
        $reference = trim((string) ($_POST['reference'] ?? ''));
        $note = trim((string) ($_POST['note'] ?? ''));
        $methods = ['cash','bank_transfer','bkash','nagad','card','other'];
        if (!preg_match('/^\d{1,14}(?:\.\d{1,2})?$/', $rawAmount) || (float) $rawAmount <= 0 || !in_array($method, $methods, true) || mb_strlen($reference) > 150 || mb_strlen($note) > 500) $this->fail('Enter a valid payment amount, method, and reference.');
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT id,business_id,amount,paid_amount,status FROM platform_subscription_invoices WHERE id=:id FOR UPDATE');
            $query->execute(['id' => $invoiceId]); $invoice = $query->fetch(PDO::FETCH_ASSOC);
            if (!$invoice || $invoice['status'] === 'void') throw new \RuntimeException('This invoice cannot receive a payment.');
            $amount = round((float) $rawAmount, 2); $due = round((float) $invoice['amount'] - (float) $invoice['paid_amount'], 2);
            if ($amount > $due + 0.001) throw new \RuntimeException('Payment cannot exceed the invoice balance.');
            $this->db->prepare('INSERT INTO platform_subscription_payments (invoice_id,amount,payment_method,reference,note,paid_at,received_by_admin) VALUES (:invoice_id,:amount,:method,:reference,:note,UTC_TIMESTAMP(),:admin_id)')->execute([
                'invoice_id' => $invoiceId, 'amount' => $amount, 'method' => $method,
                'reference' => $reference !== '' ? $reference : null, 'note' => $note !== '' ? $note : null,
                'admin_id' => $this->platformAdminId(),
            ]);
            $newPaid = round((float) $invoice['paid_amount'] + $amount, 2);
            $newStatus = $newPaid + 0.001 >= (float) $invoice['amount'] ? 'paid' : 'partial';
            $this->db->prepare('UPDATE platform_subscription_invoices SET paid_amount=:paid,status=:status WHERE id=:id')->execute(['paid' => $newPaid, 'status' => $newStatus, 'id' => $invoiceId]);
            $this->platformAudit('subscription.invoice_payment_received', (int) $invoice['business_id'], ['invoice_id' => $invoiceId, 'amount' => $amount, 'method' => $method, 'reference' => $reference]);
            $this->db->commit();
            $_SESSION['_flash_success'] = 'Subscription payment recorded.';
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($error instanceof \RuntimeException) { $_SESSION['_flash_error'] = $error->getMessage(); $this->redirect('/super-admin/invoices'); }
            throw $error;
        }
        $this->redirect('/super-admin/invoices');
    }

    public function savePlatformSettings(): void
    {
        $this->guard(); $this->csrf();
        $name = trim((string) ($_POST['company_name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 190) $this->fail('Company name must be between 2 and 190 characters.');
        $this->db->prepare('INSERT INTO platform_settings (setting_key,setting_value,updated_by_admin) VALUES ("company_name",:value,:admin_id) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by_admin=VALUES(updated_by_admin)')->execute(['value' => $name, 'admin_id' => $this->platformAdminId()]);
        $_SESSION['_flash_success'] = 'Platform company name saved. New invoices will use this name.';
        $this->redirect('/super-admin/invoices');
    }

    public function tickets(): void
    {
        $this->guard();
        $search=trim((string)($_GET['q']??''));
        $status=(string)($_GET['status']??'');
        $priority=(string)($_GET['priority']??'');
        $requesterId=filter_var($_GET['user_id']??null,FILTER_VALIDATE_INT);
        $businessId=filter_var($_GET['business_id']??null,FILTER_VALIDATE_INT);
        $where=[];$params=[];
        if($search!==''){
            $clauses=[];
            foreach(['t.subject','t.message','b.name','b.slug','u.name','u.email'] as $i=>$column){$key='search_'.$i;$clauses[]='CONVERT('.$column.' USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE CONVERT(:'.$key.' USING utf8mb4) COLLATE utf8mb4_unicode_ci';$params[$key]='%'.$search.'%';}
            $where[]='('.implode(' OR ',$clauses).')';
        }
        if(in_array($status,['open','pending','resolved','closed'],true)){$where[]='t.status=:status';$params['status']=$status;}
        if(in_array($priority,['low','normal','high','urgent'],true)){$where[]='t.priority=:priority';$params['priority']=$priority;}
        if($requesterId!==false&&$requesterId!==null&&$requesterId>0){$where[]='t.user_id=:requester_id';$params['requester_id']=$requesterId;}
        if($businessId!==false&&$businessId!==null&&$businessId>0){$where[]='t.business_id=:business_id';$params['business_id']=$businessId;}
        $sqlWhere=$where?implode(' AND ',$where):'1=1';
        $baseJoin=' FROM support_tickets t LEFT JOIN businesses b ON b.id=t.business_id LEFT JOIN users u ON u.id=t.user_id';
        $count=$this->db->prepare('SELECT COUNT(*)'.$baseJoin.' WHERE '.$sqlWhere);$count->execute($params);
        $paging=$this->pagination((int)$count->fetchColumn());
        $list=$this->db->prepare('SELECT t.id,t.business_id,t.user_id,t.subject,t.message,t.status,t.priority,t.created_at,t.updated_at,b.name AS business_name,b.slug AS business_slug,u.name AS requester,u.email AS requester_email'.$baseJoin.' WHERE '.$sqlWhere.' ORDER BY CASE WHEN t.status IN ("open","pending") THEN 0 ELSE 1 END,FIELD(t.priority,"urgent","high","normal","low"),t.updated_at DESC LIMIT '.(int)$paging['perPage'].' OFFSET '.(int)$paging['offset']);
        $list->execute($params);$ticketRows=$list->fetchAll(PDO::FETCH_ASSOC);$ticketReplies=[];
        if($ticketRows!==[]){$ids=array_map(static fn(array $ticket):int=>(int)$ticket['id'],$ticketRows);$slots=implode(',',array_fill(0,count($ids),'?'));$replies=$this->db->prepare('SELECT r.ticket_id,r.sender_type,r.message,r.created_at,u.name AS sender_name FROM support_ticket_replies r LEFT JOIN users u ON u.id=r.user_id WHERE r.ticket_id IN ('.$slots.') ORDER BY r.ticket_id,r.id');$replies->execute($ids);foreach($replies->fetchAll(PDO::FETCH_ASSOC) as $reply)$ticketReplies[(int)$reply['ticket_id']][]=$reply;}
        $ticketStats=$this->db->query('SELECT COUNT(CASE WHEN status="open" THEN 1 END) AS open_count,COUNT(CASE WHEN status="pending" THEN 1 END) AS pending_count,COUNT(CASE WHEN status="resolved" THEN 1 END) AS resolved_count,COUNT(CASE WHEN status="closed" THEN 1 END) AS closed_count,COUNT(CASE WHEN status IN ("open","pending") AND priority IN ("high","urgent") THEN 1 END) AS priority_count FROM support_tickets')->fetch(PDO::FETCH_ASSOC);
        $requesterOptions=$this->db->query('SELECT u.id,u.name,u.email,COUNT(t.id) AS ticket_count FROM support_tickets t JOIN users u ON u.id=t.user_id GROUP BY u.id,u.name,u.email ORDER BY u.name,u.id')->fetchAll(PDO::FETCH_ASSOC);
        $businessOptions=$this->db->query('SELECT b.id,b.name,COUNT(t.id) AS ticket_count FROM support_tickets t JOIN businesses b ON b.id=t.business_id GROUP BY b.id,b.name ORDER BY b.name')->fetchAll(PDO::FETCH_ASSOC);
        $query=$_GET;unset($query['page'],$query['per_page']);$returnTo='/super-admin/tickets'.($query?'?'.http_build_query($query):'');
        $this->render('operations/superadmin-tickets',['tickets'=>$ticketRows,'ticketReplies'=>$ticketReplies,'ticketStats'=>$ticketStats,'requesterOptions'=>$requesterOptions,'businessOptions'=>$businessOptions,'q'=>$search,'statusFilter'=>$status,'priorityFilter'=>$priority,'requesterFilter'=>$requesterId?:'','businessFilter'=>$businessId?:'','pagination'=>$paging,'paginationPath'=>'/super-admin/tickets','returnTo'=>$returnTo,'activeNav'=>'support-tickets','pageTitle'=>'Support tickets · Platform Admin','authenticated'=>true,'business'=>['name'=>'Platform Admin']]);
    }

    public function business(): void
    {
        $this->guard(); $id = $this->positiveId($_GET['id'] ?? null);
        $query = $this->db->prepare('SELECT b.*, (SELECT CONCAT(u.name,"|",COALESCE(u.email,u.phone,"")) FROM business_users bu JOIN roles r ON r.id=bu.role_id AND r.slug="owner" JOIN users u ON u.id=bu.user_id WHERE bu.business_id=b.id AND bu.status="active" ORDER BY bu.id LIMIT 1) AS owner FROM businesses b WHERE b.id=:id');
        $query->execute(['id'=>$id]); $business=$query->fetch(); if (!$business) $this->notFound();
        $tables=$this->tenantTableCounts($id);
        $metricsQuery=$this->db->prepare('SELECT COUNT(*) AS orders_all,COALESCE(SUM(total),0) AS sales_all,COUNT(CASE WHEN created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 DAY) THEN 1 END) AS orders_30d,COALESCE(SUM(CASE WHEN created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 DAY) THEN total ELSE 0 END),0) AS sales_30d,SUM(CASE WHEN created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 DAY) AND order_status="delivered" THEN 1 ELSE 0 END) AS delivered_30d,SUM(CASE WHEN created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 DAY) AND order_status="cancelled" THEN 1 ELSE 0 END) AS cancelled_30d,COALESCE(AVG(CASE WHEN created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 DAY) THEN total END),0) AS average_order_30d FROM orders WHERE business_id=:id');$metricsQuery->execute(['id'=>$id]);$metrics=$metricsQuery->fetch();
        $takerQuery=$this->db->prepare('SELECT bu.id AS membership_id,bu.user_id,u.name,r.name AS role_name,bu.status AS access_status,COUNT(o.id) AS orders_30d,COALESCE(SUM(o.order_status="delivered"),0) AS delivered_30d,COALESCE(SUM(o.order_status="cancelled"),0) AS cancelled_30d,COALESCE(SUM(o.total),0) AS sales_30d,COALESCE(SUM(o.paid_amount),0) AS paid_30d,MAX(o.created_at) AS last_order FROM business_users bu JOIN users u ON u.id=bu.user_id JOIN roles r ON r.id=bu.role_id LEFT JOIN orders o ON o.business_id=bu.business_id AND o.created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 DAY) AND (o.taken_by_membership_id=bu.id OR (o.taken_by_membership_id IS NULL AND o.created_by=bu.user_id)) WHERE bu.business_id=:id GROUP BY bu.id,bu.user_id,u.name,r.name,bu.status ORDER BY orders_30d DESC,sales_30d DESC,u.name');$takerQuery->execute(['id'=>$id]);$takerPerformance=$takerQuery->fetchAll();
        $trendQuery=$this->db->prepare('SELECT DATE(created_at) AS day,COUNT(*) AS orders,SUM(total) AS sales,SUM(order_status="delivered") AS delivered FROM orders WHERE business_id=:id AND created_at>=DATE_SUB(UTC_DATE(),INTERVAL 13 DAY) GROUP BY DATE(created_at) ORDER BY day');$trendQuery->execute(['id'=>$id]);$trendRows=$trendQuery->fetchAll();$trendByDay=[];foreach($trendRows as $trendRow)$trendByDay[$trendRow['day']]=$trendRow;$dailyTrend=[];$maxDailyOrders=1;$firstDay=(new \DateTimeImmutable('today',new \DateTimeZone('UTC')))->modify('-13 days');for($dayIndex=0;$dayIndex<14;$dayIndex++){$day=$firstDay->modify('+'.$dayIndex.' days')->format('Y-m-d');$row=$trendByDay[$day]??['day'=>$day,'orders'=>0,'sales'=>0,'delivered'=>0];$dailyTrend[]=$row;$maxDailyOrders=max($maxDailyOrders,(int)$row['orders']);}
        $activeStaffCount=$this->db->prepare('SELECT COUNT(*) FROM business_users bu JOIN roles r ON r.id=bu.role_id WHERE bu.business_id=:id AND bu.status="active" AND r.slug<>"owner"');$activeStaffCount->execute(['id'=>$id]);$activeStaff=(int)$activeStaffCount->fetchColumn();
        $members=$this->db->prepare('SELECT bu.id AS membership_id,u.id,u.name,u.email,u.phone,u.status AS user_status,bu.staff_code,bu.status AS access_status,r.name AS role,bu.created_at FROM business_users bu JOIN users u ON u.id=bu.user_id JOIN roles r ON r.id=bu.role_id WHERE bu.business_id=:id ORDER BY bu.created_at DESC LIMIT 100'); $members->execute(['id'=>$id]);
        $memberRows=$members->fetchAll();
        $subscriptionSummary=\App\Services\SubscriptionService::summary($this->db,$id);
        $businessInvoices=$this->db->prepare('SELECT id,invoice_number,plan_name,amount,paid_amount,status,created_at FROM platform_subscription_invoices WHERE business_id=:id ORDER BY id DESC LIMIT 20');$businessInvoices->execute(['id'=>$id]);
        $subscriptionPlans=$this->db->query('SELECT id,name,slug,price_monthly,limits_json FROM subscription_plans WHERE status="active" ORDER BY price_monthly,id')->fetchAll();
        $planRequests=$this->db->prepare('SELECT cr.id,cr.note,cr.status,cr.created_at,p.name AS plan_name,p.price_monthly,u.name AS requester FROM subscription_change_requests cr JOIN subscription_plans p ON p.id=cr.requested_plan_id JOIN users u ON u.id=cr.requested_by WHERE cr.business_id=:id AND cr.status="pending" ORDER BY cr.id');$planRequests->execute(['id'=>$id]);
        $subscriptionOverride=$this->db->prepare('SELECT * FROM business_subscription_overrides WHERE business_id=:id');$subscriptionOverride->execute(['id'=>$id]);$subscriptionOverride=$subscriptionOverride->fetch()?:[];
        $permissions=$this->db->query('SELECT id,name,slug FROM permissions ORDER BY slug')->fetchAll();
        $permissionOverrides=$this->db->prepare('SELECT o.id,o.membership_id,o.permission_id,o.effect,o.reason,o.updated_at,u.name AS user_name,bu.staff_code,p.name AS permission_name,p.slug FROM business_user_permission_overrides o JOIN business_users bu ON bu.id=o.membership_id AND bu.business_id=o.business_id JOIN users u ON u.id=bu.user_id JOIN permissions p ON p.id=o.permission_id WHERE o.business_id=:id ORDER BY u.name,p.slug');$permissionOverrides->execute(['id'=>$id]);
        $orders=$this->db->prepare('SELECT o.id,o.order_number,o.order_status,o.payment_status,o.customer_name,o.customer_phone,o.total,o.created_at,creator.name AS creator_name,taker.name AS taken_by,sc.name AS channel_name FROM orders o LEFT JOIN users creator ON creator.id=o.created_by LEFT JOIN business_users tbu ON tbu.id=o.taken_by_membership_id AND tbu.business_id=o.business_id LEFT JOIN users taker ON taker.id=tbu.user_id LEFT JOIN sales_channels sc ON sc.id=o.channel_id AND sc.business_id=o.business_id WHERE o.business_id=:id ORDER BY o.id DESC LIMIT 50'); $orders->execute(['id'=>$id]);
        $logs=$this->db->prepare('SELECT a.*,u.name AS actor FROM business_activity_logs a LEFT JOIN users u ON u.id=a.actor_user_id WHERE a.business_id=:id ORDER BY a.id DESC LIMIT 100'); $logs->execute(['id'=>$id]);
        $tickets=$this->db->prepare('SELECT t.id,t.user_id,t.subject,t.message,t.status,t.priority,t.created_at,t.updated_at,u.name AS requester_name,u.email AS requester_email FROM support_tickets t LEFT JOIN users u ON u.id=t.user_id WHERE t.business_id=:id ORDER BY t.id DESC LIMIT 30'); $tickets->execute(['id'=>$id]);$ticketRows=$tickets->fetchAll();$ticketReplies=[];
        if($ticketRows!==[]){$ticketIds=array_map(static fn(array $ticket):int=>(int)$ticket['id'],$ticketRows);$placeholders=implode(',',array_fill(0,count($ticketIds),'?'));$replyQuery=$this->db->prepare('SELECT r.ticket_id,r.sender_type,r.message,r.created_at,u.name AS sender_name FROM support_ticket_replies r LEFT JOIN users u ON u.id=r.user_id WHERE r.ticket_id IN ('.$placeholders.') ORDER BY r.ticket_id,r.id');$replyQuery->execute($ticketIds);foreach($replyQuery->fetchAll() as $reply)$ticketReplies[(int)$reply['ticket_id']][]=$reply;}
        $this->render('operations/superadmin-business',['business'=>$business,'tenantBusiness'=>$business,'tableCounts'=>$tables,'members'=>$memberRows,'orders'=>$orders->fetchAll(),'metrics'=>$metrics,'takerPerformance'=>$takerPerformance,'dailyTrend'=>$dailyTrend,'maxDailyOrders'=>$maxDailyOrders,'activeStaff'=>$activeStaff,'subscriptionSummary'=>$subscriptionSummary,'subscriptionPlans'=>$subscriptionPlans,'businessInvoices'=>$businessInvoices->fetchAll(PDO::FETCH_ASSOC),'planRequests'=>$planRequests->fetchAll(),'subscriptionOverride'=>$subscriptionOverride,'permissions'=>$permissions,'permissionOverrides'=>$permissionOverrides->fetchAll(),'activity'=>$logs->fetchAll(),'tickets'=>$ticketRows,'ticketReplies'=>$ticketReplies,'activeNav'=>'superadmin','pageTitle'=>'Business detail','authenticated'=>true]);
    }

    public function setBusinessStatus(): void
    {
        $this->guard(); $this->csrf(); $id=$this->positiveId($_POST['business_id']??null); $status=(string)($_POST['status']??''); $reason=trim((string)($_POST['reason']??''));
        if (!in_array($status,['active','suspended','pending'],true) || $reason==='' || mb_strlen($reason)>500) $this->fail('Choose a status and provide a reason (up to 500 characters).');
        $business=$this->businessRow($id); $this->db->beginTransaction();
        try {
            if ($status === 'active') {
                $save = $this->db->prepare('UPDATE businesses SET status="active",deleted_at=NULL,suspension_reason=NULL WHERE id=:id');
                $save->execute(['id' => $id]);
            } elseif ($status === 'suspended') {
                $save = $this->db->prepare('UPDATE businesses SET status="suspended",suspension_reason=:reason WHERE id=:id');
                $save->execute(['reason' => $reason, 'id' => $id]);
            } else {
                $save = $this->db->prepare('UPDATE businesses SET status="pending",suspension_reason=NULL WHERE id=:id');
                $save->execute(['id' => $id]);
            }
            $this->platformAudit('business.status_changed',$id,['from'=>$business['status'],'to'=>$status,'deleted_at'=>$business['deleted_at'],'reason'=>$reason]);
            $this->db->commit();
        }
        catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
        $_SESSION['_flash_success']='Business status updated.'; $this->redirect('/super-admin/business?id='.$id);
    }

    public function updateBusinessSlug(): void
    {
        $this->guard();
        $this->csrf();
        $id = $this->positiveId($_POST['business_id'] ?? null);
        $slug = strtolower(trim((string)($_POST['slug'] ?? '')));
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) < 2 || strlen($slug) > 180) {
            $this->fail('Use 2–180 characters: lowercase English letters, numbers, and single hyphens.');
        }
        $reserved = ['login','register','approval-pending','account-suspended','logout','super-admin','webhooks','assets','uploads','settings','api','welcome','dashboard','products','product-gallery','base-units','orders','fulfillment','invoices','customers','inventory','suppliers','finance','reports','couriers','shipments','staff','channels','subscription','support','returns'];
        if (in_array($slug, $reserved, true)) {
            $this->fail('That URL name is reserved for an Antiza page. Choose another business URL.');
        }
        $business = $this->businessRow($id);
        $check = $this->db->prepare('SELECT id FROM businesses WHERE slug=:slug AND id<>:id LIMIT 1');
        $check->execute(['slug'=>$slug,'id'=>$id]);
        if ($check->fetchColumn()) {
            $this->fail('This business URL is already in use. Choose a different one.');
        }
        $this->db->beginTransaction();
        try {
            $this->db->prepare('UPDATE businesses SET slug=:slug WHERE id=:id')->execute(['slug'=>$slug,'id'=>$id]);
            $this->platformAudit('business.slug_changed', $id, ['from'=>$business['slug'],'to'=>$slug]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
        $_SESSION['_flash_success'] = 'Business URL updated. The workspace is now available at antiza.app/' . $slug . '/';
        $this->redirect('/super-admin/business?id=' . $id);
    }

    public function exportBusiness(): void
    {
        $this->guard(); $id=$this->positiveId($_GET['id']??null); $business=$this->businessRow($id); $snapshot=$this->buildSnapshot($business);
        $this->db->beginTransaction(); try{$this->platformAudit('business.backup_exported',$id,['table_count'=>count($snapshot['tables']),'record_count'=>array_sum(array_map('count',$snapshot['tables']))]);$this->db->commit();}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
        $name=preg_replace('/[^a-zA-Z0-9_-]+/','-',(string)$business['slug']); header('Content-Type: application/json; charset=utf-8');header('Content-Disposition: attachment; filename="business-'.$name.'-backup-'.gmdate('Ymd-His').'.json"');header('Cache-Control: no-store'); echo json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);exit;
    }

    public function restoreBusiness(): void
    {
        $this->guard();$this->csrf();$id=$this->positiveId($_POST['business_id']??null);$business=$this->businessRow($id);
        if (!hash_equals('RESTORE '.$business['slug'],trim((string)($_POST['confirm_text']??''))))$this->fail('Confirmation text did not match.');
        $file=$_FILES['backup']??null;if(!is_array($file)||($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||(int)$file['size']>50*1024*1024)$this->fail('Upload a valid backup file up to 50 MB.');
        $snapshot=json_decode((string)file_get_contents((string)$file['tmp_name']),true);if(!is_array($snapshot)||($snapshot['format']??'')!=='businessflow-tenant-backup-v1'||($snapshot['business']['slug']??'')!==$business['slug']||!is_array($snapshot['tables']??null))$this->fail('This backup is invalid or belongs to another business.');
        $allowed=$this->tenantTableNames();$columns=$this->tenantTableColumns();$count=0;$this->db->beginTransaction();
        try{
            $businessColumns=array_column($this->db->query('SHOW COLUMNS FROM businesses')->fetchAll(),'Field');
            $businessData=array_intersect_key((array)($snapshot['business_data']??[]),array_flip($businessColumns));
            foreach(['id','slug','status','suspension_reason','created_at','updated_at','deleted_at'] as $fixed)unset($businessData[$fixed]);
            if($businessData!==[]){$sets=implode(',',array_map(fn($c)=>'`'.$c.'`=:biz_'.$c,array_keys($businessData)));$restoreBusiness=$this->db->prepare('UPDATE businesses SET '.$sets.' WHERE id=:biz_id');$bind=['biz_id'=>$id];foreach($businessData as $key=>$value)$bind['biz_'.$key]=$value;$restoreBusiness->execute($bind);}
            foreach($this->restoreOrder(array_keys($snapshot['tables'])) as $table){if(!in_array($table,$allowed,true)||!isset($columns[$table])||!is_array($snapshot['tables'][$table]))continue;$cols=$columns[$table];$primary=$this->primaryColumns($table);if($primary===[])continue;
                foreach($snapshot['tables'][$table] as $row){if(!is_array($row)||isset($row['business_id'])&&(int)$row['business_id']!==$id)continue;$row=array_intersect_key($row,array_flip($cols));$row['business_id']=$id;if(array_diff($primary,array_keys($row)))continue;
                    $keys=array_keys($row);$quoted=implode(',',array_map(fn($c)=>'`'.$c.'`',$keys));$values=implode(',',array_map(fn($c)=>':v_'.$c,$keys));$update=array_values(array_diff($keys,$primary));$on=$update?implode(',',array_map(fn($c)=>'`'.$c.'`=VALUES(`'.$c.'`)',$update)):implode(',',array_map(fn($c)=>'`'.$c.'`=`'.$c.'`',$primary));$sql='INSERT INTO `'.$table.'` ('.$quoted.') VALUES ('.$values.') ON DUPLICATE KEY UPDATE '.$on;$save=$this->db->prepare($sql);$bind=[];foreach($row as $col=>$value)$bind['v_'.$col]=$value;$save->execute($bind);$count++;
                }
            }
            $this->platformAudit('business.backup_restored',$id,['source_created_at'=>$snapshot['created_at']??null,'rows_merged'=>$count,'policy'=>'merge_upsert']);$this->db->commit();
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
        $_SESSION['_flash_success']='Backup merged successfully: '.$count.' tenant records restored. Current records absent from the backup were kept.';$this->redirect('/super-admin/business?id='.$id);
    }

    public function updateTicket(): void
    {
        $this->guard();$this->csrf();$ticket=$this->positiveId($_POST['ticket_id']??null);$status=(string)($_POST['status']??'');if(!in_array($status,['open','pending','resolved','closed'],true))$this->fail('Invalid ticket status.');$q=$this->db->prepare('SELECT business_id FROM support_tickets WHERE id=:id');$q->execute(['id'=>$ticket]);$businessId=$q->fetchColumn();if($businessId===false)$this->notFound();
        $this->db->beginTransaction();try{$this->db->prepare('UPDATE support_tickets SET status=:status WHERE id=:id')->execute(['status'=>$status,'id'=>$ticket]);$this->platformAudit('support_ticket.status_changed',(int)$businessId,['ticket_id'=>$ticket,'status'=>$status]);$this->db->commit();}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}$this->redirect($this->ticketReturn((int)$businessId));
    }

    public function replyTicket(): void
    {
        $this->guard();
        $this->csrf();
        $ticketId=$this->positiveId($_POST['ticket_id']??null);
        $message=trim((string)($_POST['message']??''));
        if(mb_strlen($message)<2||mb_strlen($message)>10000)$this->fail('Enter a reply between 2 and 10,000 characters.');
        $this->db->beginTransaction();
        try{
            $q=$this->db->prepare('SELECT business_id FROM support_tickets WHERE id=:id FOR UPDATE');
            $q->execute(['id'=>$ticketId]);
            $businessId=$q->fetchColumn();
            if($businessId===false)$this->notFound();
            $this->db->prepare('INSERT INTO support_ticket_replies (ticket_id,sender_type,user_id,message) VALUES (:ticket_id,"platform",NULL,:message)')
                ->execute(['ticket_id'=>$ticketId,'message'=>$message]);
            $this->db->prepare('UPDATE support_tickets SET status="pending" WHERE id=:id')->execute(['id'=>$ticketId]);
            $this->platformAudit('support_ticket.reply_sent',(int)$businessId,['ticket_id'=>$ticketId]);
            $this->db->commit();
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
        $this->redirect($this->ticketReturn((int)$businessId));
    }

    public function assignPlan(): void
    {
        $this->guard(); $this->csrf();
        $businessId = $this->positiveId($_POST['business_id'] ?? null);
        $planId = $this->positiveId($_POST['plan_id'] ?? null);
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $paidRaw = trim((string) ($_POST['amount_paid'] ?? '0'));
        $method = (string) ($_POST['payment_method'] ?? 'other');
        $reference = trim((string) ($_POST['payment_reference'] ?? ''));
        if ($reason === '' || mb_strlen($reason) > 500) $this->fail('Provide a reason for the plan assignment.');
        if (!preg_match('/^\d{1,14}(?:\.\d{1,2})?$/', $paidRaw) || mb_strlen($reference) > 150 || !in_array($method, ['cash','bank_transfer','bkash','nagad','card','other'], true)) $this->fail('Enter a valid initial payment and payment method.');
        $query = $this->db->prepare('SELECT id,name,slug,price_monthly FROM subscription_plans WHERE id=:id AND status="active"');
        $query->execute(['id' => $planId]); $plan = $query->fetch(PDO::FETCH_ASSOC);
        if (!$plan) $this->fail('Choose an available subscription plan.');
        $paid = round((float) $paidRaw, 2);
        if ($paid > (float) $plan['price_monthly']) $this->fail('Initial payment cannot exceed the package price.');
        $this->db->beginTransaction();
        try {
            $this->businessRow($businessId);
            $this->applyPlan($businessId, $plan);
            $invoiceId = $this->createSubscriptionInvoice($businessId, $plan, $reason, $paid, $method, $reference);
            $this->platformAudit('subscription.plan_assigned', $businessId, ['plan' => $plan['name'], 'monthly_price' => $plan['price_monthly'], 'invoice_id' => $invoiceId, 'amount_paid' => $paid, 'reason' => $reason]);
            $this->db->commit();
        } catch (Throwable $error) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $error; }
        $_SESSION['_flash_success'] = 'Subscription updated and invoice BFE-INV-' . str_pad((string) $invoiceId, 8, '0', STR_PAD_LEFT) . ' issued.';
        $this->redirect('/super-admin/business?id=' . $businessId);
    }

    public function saveSubscriptionOverride(): void
    {
        $this->guard();
        $this->csrf();
        $businessId=$this->positiveId($_POST['business_id']??null);
        $rawOrderLimit=trim((string)($_POST['monthly_order_limit']??''));
        $rawStaffLimit=trim((string)($_POST['staff_limit_override']??''));
        $rawStaffAccess=(string)($_POST['staff_create_allowed']??'');
        $reason=trim((string)($_POST['reason']??''));
        if($reason===''||mb_strlen($reason)>500)$this->fail('Provide a reason for the subscription exception.');
        $orderLimit=null;
        if($rawOrderLimit!==''){if(!preg_match('/^[0-9]{1,8}$/',$rawOrderLimit))$this->fail('Enter an order limit between 0 and 99,999,999.');$orderLimit=(int)$rawOrderLimit;}
        $staffLimit=null;
        if($rawStaffLimit!==''){if(!preg_match('/^[0-9]{1,8}$/',$rawStaffLimit))$this->fail('Enter a staff limit between 0 and 99,999,999.');$staffLimit=(int)$rawStaffLimit;}
        $staffAccess=$rawStaffAccess===''?null:(in_array($rawStaffAccess,['0','1'],true)?(int)$rawStaffAccess:null);
        if($rawStaffAccess!==''&&$staffAccess===null)$this->fail('Choose a valid staff access override.');
        if($staffLimit!==null&&$staffAccess!==null)$this->fail('Use either a custom staff limit or the allow/block override.');
        $adminId=$this->platformAdminId();
        $this->db->beginTransaction();
        try{
            if($orderLimit===null&&$staffAccess===null&&$staffLimit===null){
                $this->db->prepare('DELETE FROM business_subscription_overrides WHERE business_id=:business_id')->execute(['business_id'=>$businessId]);
            }else{
                $q=$this->db->prepare('INSERT INTO business_subscription_overrides (business_id,monthly_order_limit,staff_create_allowed,staff_limit_override,reason,updated_by_admin) VALUES (:business_id,:order_limit,:staff_allowed,:staff_limit,:reason,:admin_id) ON DUPLICATE KEY UPDATE monthly_order_limit=VALUES(monthly_order_limit),staff_create_allowed=VALUES(staff_create_allowed),staff_limit_override=VALUES(staff_limit_override),reason=VALUES(reason),updated_by_admin=VALUES(updated_by_admin)');
                $q->execute(['business_id'=>$businessId,'order_limit'=>$orderLimit,'staff_allowed'=>$staffAccess,'staff_limit'=>$staffLimit,'reason'=>$reason,'admin_id'=>$adminId]);
            }
            $this->platformAudit('subscription.special_access_updated',$businessId,['monthly_order_limit'=>$orderLimit,'staff_create_allowed'=>$staffAccess,'staff_limit_override'=>$staffLimit,'reason'=>$reason]);
            $this->db->commit();
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
        $_SESSION['_flash_success']='Business subscription exception updated.';
        $this->redirect('/super-admin/business?id='.$businessId);
    }

    public function reviewPlanRequest(): void
    {
        $this->guard();$this->csrf();$requestId=$this->positiveId($_POST['request_id']??null);$decision=(string)($_POST['decision']??'');$reason=trim((string)($_POST['reason']??''));if(!in_array($decision,['approved','rejected'],true)||$reason===''||mb_strlen($reason)>500)$this->fail('Choose approve or reject and enter a reason.');$this->db->beginTransaction();try{$q=$this->db->prepare('SELECT cr.*,p.id AS plan_id,p.name AS plan_name,p.slug AS plan_slug,p.price_monthly FROM subscription_change_requests cr JOIN subscription_plans p ON p.id=cr.requested_plan_id WHERE cr.id=:id AND cr.status="pending" FOR UPDATE');$q->execute(['id'=>$requestId]);$request=$q->fetch();if(!$request)throw new \RuntimeException('Plan request is no longer pending.');if($decision==='approved'){$plan=['id'=>$request['plan_id'],'name'=>$request['plan_name'],'slug'=>$request['plan_slug'],'price_monthly'=>$request['price_monthly']];$this->applyPlan((int)$request['business_id'],$plan);$this->createSubscriptionInvoice((int)$request['business_id'],$plan,'Approved subscription request #'.$requestId,0,'other','');}$this->db->prepare('UPDATE subscription_change_requests SET status=:status,reviewed_by_admin=:admin_id,reviewed_at=UTC_TIMESTAMP() WHERE id=:id')->execute(['status'=>$decision,'admin_id'=>$this->platformAdminId(),'id'=>$requestId]);$this->platformAudit('subscription.plan_request_'.$decision,(int)$request['business_id'],['request_id'=>$requestId,'plan'=>$request['plan_name'],'reason'=>$reason]);$this->db->commit();}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}$_SESSION['_flash_success']='Subscription request '.$decision.'.';$this->redirect('/super-admin/business?id='.(int)$request['business_id']);
    }

    public function grantUserAccess(): void
    {
        $this->guard();$this->csrf();$businessId=$this->positiveId($_POST['business_id']??null);$membershipId=$this->positiveId($_POST['membership_id']??null);$permissionId=$this->positiveId($_POST['permission_id']??null);$effect=(string)($_POST['effect']??'');$reason=trim((string)($_POST['reason']??''));if(!in_array($effect,['allow','deny'],true)||$reason===''||mb_strlen($reason)>500)$this->fail('Choose an access effect and provide a reason.');$member=$this->db->prepare('SELECT id FROM business_users WHERE id=:id AND business_id=:business_id');$member->execute(['id'=>$membershipId,'business_id'=>$businessId]);if(!$member->fetchColumn())$this->fail('That team member does not belong to this business.');$permission=$this->db->prepare('SELECT slug,name FROM permissions WHERE id=:id');$permission->execute(['id'=>$permissionId]);$permission=$permission->fetch();if(!$permission)$this->fail('Choose a valid permission.');
        $this->db->beginTransaction();try{$q=$this->db->prepare('INSERT INTO business_user_permission_overrides (business_id,membership_id,permission_id,effect,reason,granted_by_admin) VALUES (:business_id,:membership_id,:permission_id,:effect,:reason,:admin_id) ON DUPLICATE KEY UPDATE effect=VALUES(effect),reason=VALUES(reason),granted_by_admin=VALUES(granted_by_admin)');$q->execute(['business_id'=>$businessId,'membership_id'=>$membershipId,'permission_id'=>$permissionId,'effect'=>$effect,'reason'=>$reason,'admin_id'=>$this->platformAdminId()]);$this->platformAudit('staff.permission_'.$effect,$businessId,['membership_id'=>$membershipId,'permission'=>$permission['slug'],'reason'=>$reason]);$this->db->commit();}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}$_SESSION['_flash_success']='Individual permission override saved.';$this->redirect('/super-admin/business?id='.$businessId);
    }

    public function removeUserAccess(): void
    {
        $this->guard();$this->csrf();$businessId=$this->positiveId($_POST['business_id']??null);$overrideId=$this->positiveId($_POST['override_id']??null);$q=$this->db->prepare('SELECT o.membership_id,p.slug FROM business_user_permission_overrides o JOIN permissions p ON p.id=o.permission_id WHERE o.id=:id AND o.business_id=:business_id');$q->execute(['id'=>$overrideId,'business_id'=>$businessId]);$override=$q->fetch();if(!$override)$this->fail('Permission override not found.');$this->db->beginTransaction();try{$this->db->prepare('DELETE FROM business_user_permission_overrides WHERE id=:id AND business_id=:business_id')->execute(['id'=>$overrideId,'business_id'=>$businessId]);$this->platformAudit('staff.permission_override_removed',$businessId,['membership_id'=>$override['membership_id'],'permission'=>$override['slug']]);$this->db->commit();}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}$_SESSION['_flash_success']='Individual permission override removed.';$this->redirect('/super-admin/business?id='.$businessId);
    }

    private function createSubscriptionInvoice(int $businessId, array $plan, string $note, float $paid, string $method, string $reference): int
    {
        $business = $this->businessRow($businessId);
        $ownerQuery = $this->db->prepare('SELECT u.name,u.email FROM business_users bu JOIN roles r ON r.id=bu.role_id AND r.slug="owner" JOIN users u ON u.id=bu.user_id WHERE bu.business_id=:business_id AND bu.status="active" ORDER BY bu.id LIMIT 1');
        $ownerQuery->execute(['business_id' => $businessId]); $owner = $ownerQuery->fetch(PDO::FETCH_ASSOC) ?: [];
        $amount = round((float) ($plan['price_monthly'] ?? 0), 2);
        $paid = min($amount, max(0, round($paid, 2)));
        $status = $amount <= 0 || $paid >= $amount ? 'paid' : ($paid > 0 ? 'partial' : 'pending');
        $periodStart = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $periodEnd = $amount > 0 ? $periodStart->modify('+1 month')->format('Y-m-d H:i:s') : null;
        $insert = $this->db->prepare('INSERT INTO platform_subscription_invoices (business_id,plan_id,business_name,recipient_name,recipient_email,issuer_name,plan_name,plan_slug,period_start,period_end,amount,paid_amount,status,note,issued_by_admin) VALUES (:business_id,:plan_id,:business_name,:recipient_name,:recipient_email,:issuer_name,:plan_name,:plan_slug,:period_start,:period_end,:amount,:paid,:status,:note,:admin_id)');
        $insert->execute([
            'business_id' => $businessId, 'plan_id' => $plan['id'], 'business_name' => $business['name'],
            'recipient_name' => $owner['name'] ?? null, 'recipient_email' => $owner['email'] ?? null,
            'issuer_name' => $this->platformSetting('company_name', 'Antiza'),
            'plan_name' => $plan['name'] ?? $plan['plan_name'], 'plan_slug' => $plan['slug'] ?? $plan['plan_slug'],
            'period_start' => $periodStart->format('Y-m-d H:i:s'), 'period_end' => $periodEnd,
            'amount' => $amount, 'paid' => $paid, 'status' => $status,
            'note' => mb_substr($note, 0, 500, 'UTF-8'), 'admin_id' => $this->platformAdminId(),
        ]);
        $invoiceId = (int) $this->db->lastInsertId();
        $invoiceNumber = 'BFE-INV-' . str_pad((string) $invoiceId, 8, '0', STR_PAD_LEFT);
        $this->db->prepare('UPDATE platform_subscription_invoices SET invoice_number=:number WHERE id=:id')->execute(['number' => $invoiceNumber, 'id' => $invoiceId]);
        if ($paid > 0) {
            $this->db->prepare('INSERT INTO platform_subscription_payments (invoice_id,amount,payment_method,reference,note,paid_at,received_by_admin) VALUES (:invoice_id,:amount,:method,:reference,:note,UTC_TIMESTAMP(),:admin_id)')->execute([
                'invoice_id' => $invoiceId, 'amount' => $paid, 'method' => $method,
                'reference' => $reference !== '' ? mb_substr($reference, 0, 150, 'UTF-8') : null,
                'note' => 'Initial payment recorded while assigning subscription.', 'admin_id' => $this->platformAdminId(),
            ]);
        }
        return $invoiceId;
    }

    private function platformSetting(string $key, string $default = ''): string
    {
        $query = $this->db->prepare('SELECT setting_value FROM platform_settings WHERE setting_key=:setting_key LIMIT 1');
        $query->execute(['setting_key' => $key]);
        $value = $query->fetchColumn();
        if ($key === 'company_name' && is_string($value) && trim($value) === 'Business Flow ERP') {
            return 'Antiza';
        }
        return is_string($value) && trim($value) !== '' ? $value : $default;
    }

    private function auditPlan(string $action, int $planId, array $newValues, ?array $oldValues = null): void
    {
        $metadata = ['platform_admin'=>(string)($_SESSION['super_admin_email']??'superadmin@mrantorali.com')];
        $query = $this->db->prepare('INSERT INTO audit_logs (business_id,user_id,action,entity_type,entity_id,old_values,new_values,ip_address,user_agent) VALUES (NULL,NULL,:action,"subscription_plan",:entity_id,:old_values,:new_values,:ip,:agent)');
        $query->execute([
            'action'=>$action,
            'entity_id'=>$planId,
            'old_values'=>$oldValues === null ? null : json_encode($oldValues,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
            'new_values'=>json_encode($metadata+$newValues,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
            'ip'=>filter_var($_SERVER['REMOTE_ADDR']??null,FILTER_VALIDATE_IP)?:null,
            'agent'=>substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,255)?:null,
        ]);
    }
    private function platformAdminId(): int {return (int)($_SESSION['super_admin_id']??0);}
    private function applyPlan(int $businessId,array $plan): void {$end=(float)$plan['price_monthly']>0?(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->modify('+1 month')->format('Y-m-d H:i:s'):null;$q=$this->db->prepare('INSERT INTO subscriptions (business_id,plan_id,status,starts_at,ends_at) VALUES (:business_id,:plan_id,"active",UTC_TIMESTAMP(),:ends_at) ON DUPLICATE KEY UPDATE plan_id=VALUES(plan_id),status="active",starts_at=UTC_TIMESTAMP(),ends_at=VALUES(ends_at)');$q->execute(['business_id'=>$businessId,'plan_id'=>$plan['id'],'ends_at'=>$end]);}

    private function ticketReturn(int $businessId): string
    {
        $path=trim((string)($_POST['return_to']??''));
        if(str_contains($path,"\r")||str_contains($path,"\n"))return '/super-admin/business?id='.$businessId;
        if(preg_match('#^/super-admin/tickets(?:\?[A-Za-z0-9%_.=&+\-]*)?$#D',$path))return $path;
        if(preg_match('#^/super-admin/business\?id=[1-9][0-9]*$#D',$path))return $path;
        return '/super-admin/business?id='.$businessId;
    }

    private function guard(): void { $id=filter_var($_SESSION['super_admin_id']??null,FILTER_VALIDATE_INT);if($id===false||$id===null){$this->redirect('/super-admin/login');}$q=$this->db->prepare('SELECT email FROM platform_super_admins WHERE id=:id AND email="superadmin@mrantorali.com" AND totp_enabled=1 LIMIT 1');$q->execute(['id'=>$id]);$email=$q->fetchColumn();if($email===false){unset($_SESSION['super_admin_id'],$_SESSION['super_admin_email']);$this->redirect('/super-admin/login');}$_SESSION['super_admin_email']=(string)$email; }
    private function csrf(): void {if(!Csrf::valid($_POST['_csrf_token']??null))$this->fail('Your session expired.');}
    private function fail(string $message): never {http_response_code(422);\App\Helpers\Response::html('<h1>Request could not be completed</h1><p>'.htmlspecialchars($message,ENT_QUOTES,'UTF-8').'</p><p><a href="'.htmlspecialchars(Url::to('/super-admin'),ENT_QUOTES,'UTF-8').'">Return to Super Admin</a></p>',422);exit;}
    private function notFound(): never {http_response_code(404);\App\Helpers\Response::html('Business or record not found.',404);exit;}
    private function positiveId(mixed $value): int {$id=filter_var($value,FILTER_VALIDATE_INT);if($id===false||$id<1)$this->fail('Choose a valid record.');return (int)$id;}
    private function businessRow(int $id): array {$q=$this->db->prepare('SELECT * FROM businesses WHERE id=:id');$q->execute(['id'=>$id]);$row=$q->fetch();if(!$row)$this->notFound();return $row;}
    private function platformAudit(string $action,int $businessId,array $metadata): void {$metadata['platform_admin']=(string)($_SESSION['super_admin_email']??'superadmin@mrantorali.com');$q=$this->db->prepare('INSERT INTO audit_logs (business_id,user_id,action,entity_type,entity_id,new_values,ip_address,user_agent) VALUES (:business_id,NULL,:action,"platform",:entity_id,:values,:ip,:agent)');$q->execute(['business_id'=>$businessId,'action'=>$action,'entity_id'=>$businessId,'values'=>json_encode($metadata,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'ip'=>filter_var($_SERVER['REMOTE_ADDR']??null,FILTER_VALIDATE_IP)?:null,'agent'=>substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,255)?:null]);}
    private function tenantTableNames(): array {$q=$this->db->prepare('SELECT DISTINCT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME="business_id" ORDER BY TABLE_NAME');$q->execute();return $q->fetchAll(PDO::FETCH_COLUMN);}
    private function tenantTableColumns(): array {$q=$this->db->prepare('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME="business_id" ORDER BY TABLE_NAME,ORDINAL_POSITION');$q->execute();$out=[];foreach($q->fetchAll() as $r)$out[$r['TABLE_NAME']][]=$r['COLUMN_NAME'];foreach($out as $table=>$_){$c=$this->db->query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll();$out[$table]=array_column($c,'Field');}return $out;}
    private function primaryColumns(string $table): array {$q=$this->db->query('SHOW KEYS FROM `'.$table.'` WHERE Key_name="PRIMARY"');return array_column($q->fetchAll(),'Column_name');}
    private function tenantTableCounts(int $id): array {$out=[];foreach($this->tenantTableNames() as $table){try{$q=$this->db->prepare('SELECT COUNT(*) FROM `'.$table.'` WHERE business_id=:id');$q->execute(['id'=>$id]);$n=(int)$q->fetchColumn();if($n)$out[$table]=$n;}catch(Throwable){}}arsort($out);return $out;}
    private function buildSnapshot(array $business): array {$tables=[];foreach($this->tenantTableNames() as $table){$q=$this->db->prepare('SELECT * FROM `'.$table.'` WHERE business_id=:id ORDER BY 1');$q->execute(['id'=>$business['id']]);$rows=$q->fetchAll();if($rows!==[])$tables[$table]=$rows;}return ['format'=>'businessflow-tenant-backup-v1','created_at'=>gmdate('c'),'business'=>['id'=>(int)$business['id'],'name'=>$business['name'],'slug'=>$business['slug'],'status'=>$business['status']],'business_data'=>$business,'tables'=>$tables];}
    private function restoreOrder(array $tables): array {$tables=array_values(array_intersect($this->tenantTableNames(),$tables));$set=array_fill_keys($tables,true);$fk=$this->db->prepare('SELECT TABLE_NAME,REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL');$fk->execute();$deps=[];foreach($fk->fetchAll() as $r)if(isset($set[$r['TABLE_NAME']],$set[$r['REFERENCED_TABLE_NAME']]))$deps[$r['TABLE_NAME']][]=$r['REFERENCED_TABLE_NAME'];$ordered=[];$done=[];while(count($ordered)<count($tables)){$progress=false;foreach($tables as $table){if(isset($done[$table]))continue;$pending=array_filter($deps[$table]??[],fn($d)=>!isset($done[$d]));if($pending===[]) {$ordered[]=$table;$done[$table]=true;$progress=true;}}if(!$progress){foreach($tables as $table)if(!isset($done[$table])){$ordered[]=$table;$done[$table]=true;}break;}}return $ordered;}
}
