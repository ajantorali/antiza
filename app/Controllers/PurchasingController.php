<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Csrf;
use App\Helpers\Response;
use App\Helpers\Url;
use App\Services\StockLedgerService;
use App\Services\SubscriptionService;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class PurchasingController extends Controller
{
    public function index(): void
    {
        $context = $this->businessContext();
        $businessId = (int) $context['business']['id'];
        $success = (string) ($_SESSION['purchasing_success'] ?? '');
        $error = (string) ($_SESSION['purchasing_error'] ?? '');
        unset($_SESSION['purchasing_success'], $_SESSION['purchasing_error']);

        $supplierQuery = $this->db->prepare(
            'SELECT s.id,s.name,s.phone,s.email,s.address,s.opening_due,s.status,s.created_at,
                    COALESCE(purchases.total_amount,0) AS purchase_total,
                    COALESCE(payments.total_paid,0)+COALESCE(ledger_entries.credits,0) AS paid_total,
                    s.opening_due+COALESCE(purchases.total_amount,0)+COALESCE(ledger_entries.debits,0)+COALESCE(ledger_openings.opening_balance,0)-COALESCE(payments.total_paid,0)-COALESCE(ledger_entries.credits,0) AS balance_due
             FROM suppliers s
             LEFT JOIN (
               SELECT supplier_id,SUM(subtotal) AS total_amount FROM purchase_orders
               WHERE business_id=:purchase_business_id AND status<>"cancelled" GROUP BY supplier_id
             ) purchases ON purchases.supplier_id=s.id
             LEFT JOIN (
               SELECT supplier_id,SUM(amount) AS total_paid FROM supplier_payments
               WHERE business_id=:payment_business_id GROUP BY supplier_id
             ) payments ON payments.supplier_id=s.id
             LEFT JOIN (
               SELECT supplier_id,SUM(CASE WHEN entry_type IN ("purchase","adjustment") THEN amount ELSE 0 END) AS debits,
                      SUM(CASE WHEN entry_type="payment" THEN amount ELSE 0 END) AS credits
               FROM supplier_ledger_entries WHERE business_id=:entry_business_id GROUP BY supplier_id
             ) ledger_entries ON ledger_entries.supplier_id=s.id
             LEFT JOIN (
               SELECT supplier_id,SUM(opening_balance) AS opening_balance FROM supplier_ledgers
               WHERE business_id=:ledger_business_id GROUP BY supplier_id
             ) ledger_openings ON ledger_openings.supplier_id=s.id
             WHERE s.business_id=:business_id AND s.deleted_at IS NULL
             ORDER BY s.status,s.name LIMIT 250'
        );
        $supplierQuery->execute([
            'purchase_business_id' => $businessId,
            'payment_business_id' => $businessId,
            'entry_business_id' => $businessId,
            'ledger_business_id' => $businessId,
            'business_id' => $businessId,
        ]);
        $suppliers = $supplierQuery->fetchAll(PDO::FETCH_ASSOC);

        $supplierDetail = null;
        $viewId = filter_var($_GET['view'] ?? null, FILTER_VALIDATE_INT);
        if ($viewId !== false && $viewId !== null && $viewId > 0) {
            $detail = $this->db->prepare('SELECT id,name,phone,email,address,opening_due,status FROM suppliers WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL');
            $detail->execute(['id' => $viewId, 'business_id' => $businessId]);
            $supplierDetail = $detail->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($supplierDetail) {
                $ledgers = $this->db->prepare('SELECT id,name,opening_balance FROM supplier_ledgers WHERE business_id=:business_id AND supplier_id=:supplier_id ORDER BY id');
                $ledgers->execute(['business_id' => $businessId, 'supplier_id' => $viewId]);
                $supplierDetail['ledgers'] = $ledgers->fetchAll(PDO::FETCH_ASSOC);
                $ledgerSourceSql = 'SELECT e.entry_date,e.entry_type,e.product_name,e.unit_type,e.quantity,e.rate,e.amount,e.notes,e.receipt_path,e.receipt_paths,e.payment_method,e.received_by,l.name AS ledger_name,e.id AS source_id,"entry" AS source_type,e.id AS sort_id,3 AS source_rank FROM supplier_ledger_entries e LEFT JOIN supplier_ledgers l ON l.id=e.ledger_id WHERE e.business_id=:custom_business AND e.supplier_id=:custom_supplier
                    UNION ALL SELECT DATE(po.created_at),"purchase",CONCAT("Purchase ",po.purchase_number),NULL,NULL,NULL,po.subtotal,po.notes,NULL,NULL,NULL,NULL,NULL,po.id,"purchase",po.id,2 FROM purchase_orders po WHERE po.business_id=:purchase_business AND po.supplier_id=:purchase_supplier AND po.status<>"cancelled"
                    UNION ALL SELECT DATE(COALESCE(sp.paid_at,sp.created_at)),"payment",CONCAT("Supplier payment / ",sp.payment_method),NULL,NULL,NULL,sp.amount,sp.transaction_reference,NULL,NULL,sp.payment_method,NULL,NULL,sp.id,"payment",sp.id,1 FROM supplier_payments sp WHERE sp.business_id=:payment_business AND sp.supplier_id=:payment_supplier';
                $ledgerParams=['custom_business'=>$businessId,'custom_supplier'=>$viewId,'purchase_business'=>$businessId,'purchase_supplier'=>$viewId,'payment_business'=>$businessId,'payment_supplier'=>$viewId];
                $entryCount=$this->db->prepare('SELECT COUNT(*) FROM ('.$ledgerSourceSql.') ledger_count');$entryCount->execute($ledgerParams);
                $ledgerPagination=$this->pagination((int)$entryCount->fetchColumn());
                $entries=$this->db->prepare('SELECT entry_date,entry_type,product_name,unit_type,quantity,rate,amount,notes,receipt_path,receipt_paths,payment_method,received_by,ledger_name,source_id,source_type FROM ('.$ledgerSourceSql.') ledger ORDER BY entry_date DESC,source_rank DESC,sort_id DESC LIMIT '.(int)$ledgerPagination['perPage'].' OFFSET '.(int)$ledgerPagination['offset']);
                $entries->execute($ledgerParams);
                $supplierDetail['entries'] = $entries->fetchAll(PDO::FETCH_ASSOC);
                $supplierDetail['pagination'] = $ledgerPagination;
                $supplierDetail['purchases'] = 0.0;
                foreach ($purchaseRows = $this->supplierPurchaseTotals($businessId, (int) $viewId) as $row) $supplierDetail['purchases'] += (float) $row['total'];
                $supplierDetail['payments'] = (float) $this->supplierPaymentTotal($businessId, (int) $viewId);
                $customTotals=$this->db->prepare('SELECT COALESCE(SUM(CASE WHEN entry_type IN ("purchase","adjustment") THEN amount ELSE 0 END),0) AS debit,COALESCE(SUM(CASE WHEN entry_type="payment" THEN amount ELSE 0 END),0) AS credit FROM supplier_ledger_entries WHERE business_id=:business_id AND supplier_id=:supplier_id');$customTotals->execute(['business_id'=>$businessId,'supplier_id'=>$viewId]);$customTotalRow=$customTotals->fetch(PDO::FETCH_ASSOC);
                $supplierDetail['custom_debit'] = (float)$customTotalRow['debit'];
                $supplierDetail['custom_credit'] = (float)$customTotalRow['credit'];
                $ledgerOpening = $this->db->prepare('SELECT COALESCE(SUM(opening_balance),0) FROM supplier_ledgers WHERE business_id=:business_id AND supplier_id=:supplier_id');
                $ledgerOpening->execute(['business_id'=>$businessId,'supplier_id'=>$viewId]);
                $supplierDetail['ledger_opening'] = (float)$ledgerOpening->fetchColumn();
                $supplierDetail['custom_debit'] += $supplierDetail['ledger_opening'];
                $supplierDetail['balance'] = (float)$supplierDetail['opening_due'] + $supplierDetail['purchases'] + $supplierDetail['custom_debit'] - $supplierDetail['payments'] - $supplierDetail['custom_credit'];
                $priorNet=0.0;
                if($ledgerPagination['offset']>0){$prior=$this->db->prepare('SELECT COALESCE(SUM(CASE WHEN entry_type IN ("purchase","adjustment") THEN amount WHEN entry_type="payment" THEN -amount ELSE 0 END),0) FROM (SELECT entry_type,amount,entry_date,source_rank,sort_id FROM ('.$ledgerSourceSql.') prior_ledger ORDER BY entry_date DESC,source_rank DESC,sort_id DESC LIMIT '.(int)$ledgerPagination['offset'].') page_prefix');$prior->execute($ledgerParams);$priorNet=(float)$prior->fetchColumn();}
                $supplierDetail['balance_at_page'] = $supplierDetail['balance'] - $priorNet;
            }
        }

        $editSupplier = null;
        $editId = filter_var($_GET['edit_supplier'] ?? null, FILTER_VALIDATE_INT);
        if ($editId !== false && $editId !== null && $editId > 0) {
            $edit = $this->db->prepare(
                'SELECT id,name,phone,email,address,opening_due FROM suppliers
                 WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL'
            );
            $edit->execute(['id' => $editId, 'business_id' => $businessId]);
            $editSupplier = $edit->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        $warehouses = $this->db->prepare(
            'SELECT id,name,code FROM warehouses WHERE business_id=:business_id AND status="active" ORDER BY name'
        );
        $warehouses->execute(['business_id' => $businessId]);
        $variants = $this->db->prepare(
            'SELECT pv.id,pv.sku,pv.purchase_price,p.name AS product_name
             FROM product_variants pv
             INNER JOIN products p ON p.id=pv.product_id AND p.business_id=pv.business_id
             WHERE pv.business_id=:business_id AND pv.deleted_at IS NULL AND p.deleted_at IS NULL
             ORDER BY p.name,pv.sku'
        );
        $variants->execute(['business_id' => $businessId]);

        $purchaseOrders = $this->db->prepare(
            'SELECT po.id,po.purchase_number,po.status,po.subtotal,po.paid_amount,po.notes,po.created_at,
                    s.name AS supplier_name,w.name AS warehouse_name,
                    COALESCE(SUM(pi.quantity),0) AS ordered_units,
                    COALESCE(SUM(pi.received_quantity),0) AS received_units
             FROM purchase_orders po
             INNER JOIN suppliers s ON s.id=po.supplier_id AND s.business_id=po.business_id
             INNER JOIN warehouses w ON w.id=po.warehouse_id AND w.business_id=po.business_id
             LEFT JOIN purchase_items pi ON pi.purchase_order_id=po.id
             WHERE po.business_id=:business_id
             GROUP BY po.id,po.purchase_number,po.status,po.subtotal,po.paid_amount,po.notes,po.created_at,s.name,w.name
             ORDER BY po.id DESC LIMIT 50'
        );
        $purchaseOrders->execute(['business_id' => $businessId]);
        $purchaseRows = $purchaseOrders->fetchAll(PDO::FETCH_ASSOC);

        $purchaseItems = $this->db->prepare(
            'SELECT pi.id,pi.purchase_order_id,pi.variant_id,pi.quantity,pi.received_quantity,pi.unit_cost,pi.line_total,
                    pv.sku,p.name AS product_name
             FROM purchase_items pi
             INNER JOIN (
               SELECT id,business_id FROM purchase_orders
               WHERE business_id=:business_id ORDER BY id DESC LIMIT 50
             ) po ON po.id=pi.purchase_order_id
             INNER JOIN product_variants pv ON pv.id=pi.variant_id
             INNER JOIN products p ON p.id=pv.product_id AND p.business_id=po.business_id
             ORDER BY pi.purchase_order_id DESC,pi.id'
        );
        $purchaseItems->execute(['business_id' => $businessId]);
        $itemsByPurchase = [];
        foreach ($purchaseItems->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $itemsByPurchase[(int) $item['purchase_order_id']][] = $item;
        }

        $payments = $this->db->prepare(
            'SELECT sp.id,sp.amount,sp.payment_method,sp.transaction_reference,sp.paid_at,sp.created_at,
                    s.name AS supplier_name,po.purchase_number
             FROM supplier_payments sp
             INNER JOIN suppliers s ON s.id=sp.supplier_id AND s.business_id=sp.business_id
             LEFT JOIN purchase_orders po ON po.id=sp.purchase_order_id AND po.business_id=sp.business_id
             WHERE sp.business_id=:business_id ORDER BY sp.id DESC LIMIT 50'
        );
        $payments->execute(['business_id' => $businessId]);

        $this->renderPage('operations/suppliers', [
            'activeNav' => 'suppliers',
            'suppliers' => $suppliers,
            'supplierDetail' => $supplierDetail,
            'editSupplier' => $editSupplier,
            'warehouses' => $warehouses->fetchAll(PDO::FETCH_ASSOC),
            'variants' => $variants->fetchAll(PDO::FETCH_ASSOC),
            'purchaseOrders' => $purchaseRows,
            'itemsByPurchase' => $itemsByPurchase,
            'payments' => $payments->fetchAll(PDO::FETCH_ASSOC),
            'supplierPlanUsage' => SubscriptionService::summary($this->db, $businessId),
            'success' => $success,
            'error' => $error,
        ], $context['business']);
    }

    private function supplierPurchaseTotals(int $businessId, int $supplierId): array
    {
        $q = $this->db->prepare('SELECT subtotal AS total FROM purchase_orders WHERE business_id=:business_id AND supplier_id=:supplier_id AND status<>"cancelled"');
        $q->execute(['business_id'=>$businessId,'supplier_id'=>$supplierId]); return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private function supplierPaymentTotal(int $businessId, int $supplierId): float
    {
        $q=$this->db->prepare('SELECT COALESCE(SUM(amount),0) FROM supplier_payments WHERE business_id=:business_id AND supplier_id=:supplier_id');
        $q->execute(['business_id'=>$businessId,'supplier_id'=>$supplierId]); return (float)$q->fetchColumn();
    }

    public function createLedger(): void
    {
        $context=$this->businessContext('suppliers.manage');
        if (!Csrf::valid($_POST['_csrf_token']??null)) $this->redirectWithError('Your session expired.');
        $supplierId=filter_var($_POST['supplier_id']??null,FILTER_VALIDATE_INT); $name=trim((string)($_POST['name']??'')); $opening=trim((string)($_POST['opening_balance']??'0'));
        if ($supplierId===false || $supplierId<1 || mb_strlen($name)<2 || mb_strlen($name)>150 || !$this->isNonNegativeDecimal($opening)) $this->redirectWithError('Enter a valid ledger name and opening balance.');
        $dbid=(int)$context['business']['id'];
        $q=$this->db->prepare('INSERT INTO supplier_ledgers (business_id,supplier_id,name,opening_balance) SELECT :business_id,id,:name,:opening FROM suppliers WHERE id=:supplier_id AND business_id=:business_id2 AND deleted_at IS NULL');
        $q->execute(['business_id'=>$dbid,'name'=>$name,'opening'=>$opening,'supplier_id'=>$supplierId,'business_id2'=>$dbid]);
        $_SESSION['purchasing_success']='Custom ledger created.'; $this->redirect('/suppliers?view='.$supplierId);
    }

    public function supplierInvoice(): void
    {
        $context=$this->businessContext('purchases.manage');
        $type=(string)($_GET['type']??''); $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
        if(!in_array($type,['entry','purchase','payment'],true)||$id===false||$id<1){http_response_code(404);Response::html('Supplier record not found.',404);return;}
        $businessId=(int)$context['business']['id']; $lines=[]; $attachments=[];
        if($type==='entry'){
            $q=$this->db->prepare('SELECT e.*,s.name AS supplier_name,s.phone AS supplier_phone,s.email AS supplier_email,s.address AS supplier_address,b.name AS business_name,b.currency,l.name AS ledger_name FROM supplier_ledger_entries e JOIN suppliers s ON s.id=e.supplier_id AND s.business_id=e.business_id JOIN businesses b ON b.id=e.business_id LEFT JOIN supplier_ledgers l ON l.id=e.ledger_id WHERE e.id=:id AND e.business_id=:business_id');
            $q->execute(['id'=>$id,'business_id'=>$businessId]);$document=$q->fetch(PDO::FETCH_ASSOC);
            if($document){$attachments=json_decode((string)($document['receipt_paths']??''),true)?:[];if(!empty($document['receipt_path']))$attachments[]=$document['receipt_path'];$lines[]=['description'=>$document['product_name']?:ucfirst($document['entry_type']),'quantity'=>$document['quantity'],'rate'=>$document['rate'],'amount'=>$document['amount']];}
            $documentType='Supplier ledger '.ucfirst($document['entry_type']??'entry');$dateKey='entry_date';
        }elseif($type==='purchase'){
            $q=$this->db->prepare('SELECT po.*,s.name AS supplier_name,s.phone AS supplier_phone,s.email AS supplier_email,s.address AS supplier_address,b.name AS business_name,b.currency,w.name AS warehouse_name FROM purchase_orders po JOIN suppliers s ON s.id=po.supplier_id AND s.business_id=po.business_id JOIN businesses b ON b.id=po.business_id JOIN warehouses w ON w.id=po.warehouse_id AND w.business_id=po.business_id WHERE po.id=:id AND po.business_id=:business_id');
            $q->execute(['id'=>$id,'business_id'=>$businessId]);$document=$q->fetch(PDO::FETCH_ASSOC);
            if($document){$items=$this->db->prepare('SELECT p.name AS description,pv.sku,pi.quantity,pi.unit_cost AS rate,pi.line_total AS amount FROM purchase_items pi JOIN product_variants pv ON pv.id=pi.variant_id JOIN products p ON p.id=pv.product_id AND p.business_id=:business_id WHERE pi.purchase_order_id=:purchase_id');$items->execute(['business_id'=>$businessId,'purchase_id'=>$id]);$lines=$items->fetchAll(PDO::FETCH_ASSOC);}
            $documentType='Supplier purchase invoice';$dateKey='created_at';
        }else{
            $q=$this->db->prepare('SELECT sp.*,s.name AS supplier_name,s.phone AS supplier_phone,s.email AS supplier_email,s.address AS supplier_address,b.name AS business_name,b.currency,po.purchase_number FROM supplier_payments sp JOIN suppliers s ON s.id=sp.supplier_id AND s.business_id=sp.business_id JOIN businesses b ON b.id=sp.business_id LEFT JOIN purchase_orders po ON po.id=sp.purchase_order_id AND po.business_id=sp.business_id WHERE sp.id=:id AND sp.business_id=:business_id');
            $q->execute(['id'=>$id,'business_id'=>$businessId]);$document=$q->fetch(PDO::FETCH_ASSOC);
            if($document)$lines[]=['description'=>'Payment to supplier'.(!empty($document['purchase_number'])?' · '.$document['purchase_number']:''),'quantity'=>1,'rate'=>$document['amount'],'amount'=>$document['amount']];
            $documentType='Supplier payment voucher';$dateKey='paid_at';
        }
        if(!$document){http_response_code(404);Response::html('Supplier record not found.',404);return;}
        $document['record_date']=$document[$dateKey]??$document['created_at']??'';
        $document['document_number']=strtoupper($type).'-'.str_pad((string)$id,7,'0',STR_PAD_LEFT);
        $this->render('operations/supplier-invoice',['business'=>$context['business'],'authenticated'=>false,'document'=>$document,'documentType'=>$documentType,'lines'=>$lines,'attachments'=>$attachments]);
    }

    public function createLedgerEntry(): void
    {
        $context=$this->businessContext('purchases.manage');
        if (!Csrf::valid($_POST['_csrf_token']??null)) $this->redirectWithError('Your session expired.');
        $dbid=(int)$context['business']['id']; $supplierId=filter_var($_POST['supplier_id']??null,FILTER_VALIDATE_INT); $ledgerRaw=trim((string)($_POST['ledger_id']??''));
        $ledgerId=$ledgerRaw===''?null:filter_var($ledgerRaw,FILTER_VALIDATE_INT); $type=(string)($_POST['entry_type']??''); $product=trim((string)($_POST['product_name']??'')); $unit=(string)($_POST['unit_type']??'product');
        $qty=trim((string)($_POST['quantity']??'')); $rate=trim((string)($_POST['rate']??'')); $mode=(string)($_POST['calculation_mode']??'auto'); $amount=trim((string)($_POST['amount']??''));
        $date=(string)($_POST['entry_date']??''); $notes=trim((string)($_POST['notes']??''));
        $paymentMethod=trim((string)($_POST['payment_method']??'')); $receivedBy=trim((string)($_POST['received_by']??''));
        if ($supplierId===false||$supplierId<1||($ledgerId!==null&&($ledgerId===false||$ledgerId<1))||!in_array($type,['purchase','payment','adjustment'],true)||!in_array($unit,['dozen','pair','product'],true)||!in_array($mode,['auto','manual'],true)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||mb_strlen($product)>255||mb_strlen($notes)>5000) $this->redirectWithError('Check the ledger entry fields.');
        if ($type==='payment') $mode='manual';
        if ($mode==='auto') { if(!$this->isPositiveDecimal($qty)||!$this->isNonNegativeDecimal($rate)) $this->redirectWithError('Enter a valid quantity and rate.'); $amount=number_format((float)$qty*(float)$rate,4,'.',''); }
        if (!$this->isPositiveDecimal($amount)) $this->redirectWithError('Entry amount must be greater than zero.');
        if ($type==='payment' && (!in_array($paymentMethod,['cash','bank_transfer','mobile_banking','cheque','card','other'],true)||mb_strlen($receivedBy)<2||mb_strlen($receivedBy)>150)) $this->redirectWithError('Choose a payment method and enter who received the payment.');
        $file=null; $upload=$_FILES['receipt']??null;
        if(is_array($upload)&&($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
            if(($upload['error']??UPLOAD_ERR_OK)!==UPLOAD_ERR_OK||!is_uploaded_file((string)($upload['tmp_name']??''))||(int)($upload['size']??0)>5*1024*1024) $this->redirectWithError('Receipt image must be a valid upload under 5 MB.');
            $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']); $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
            if(!$ext||@getimagesize($upload['tmp_name'])===false)$this->redirectWithError('Upload a JPG, PNG, or WebP receipt image.');
            $dir=$this->basePath.'/public/uploads/supplier-receipts'; if(!is_dir($dir))mkdir($dir,0750,true); $name=bin2hex(random_bytes(16)).'.'.$ext;
            if(!move_uploaded_file($upload['tmp_name'],$dir.'/'.$name))$this->redirectWithError('Could not save receipt image.'); $file='uploads/supplier-receipts/'.$name;
        }
        $receiptPaths=[]; $uploads=$_FILES['receipts']??null;
        if(is_array($uploads)&&is_array($uploads['name']??null)){
            if(count($uploads['name'])>10)$this->redirectWithError('Upload no more than 10 receipt files at a time.');
            $dir=$this->basePath.'/public/uploads/supplier-receipts'; if(!is_dir($dir))mkdir($dir,0750,true);
            foreach(array_keys($uploads['name']) as $i){$err=(int)($uploads['error'][$i]??UPLOAD_ERR_NO_FILE);if($err===UPLOAD_ERR_NO_FILE)continue;if($err!==UPLOAD_ERR_OK||!is_uploaded_file((string)($uploads['tmp_name'][$i]??''))||(int)($uploads['size'][$i]??0)>5*1024*1024)$this->redirectWithError('Each memo or receipt must be a valid file under 5 MB.');$tmp=$uploads['tmp_name'][$i];$mime=(new \finfo(FILEINFO_MIME_TYPE))->file($tmp);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf'][$mime]??null;if(!$ext||($ext!=='pdf'&&@getimagesize($tmp)===false))$this->redirectWithError('Upload JPG, PNG, WebP, or PDF memo/receipt files.');$stored=bin2hex(random_bytes(16)).'.'.$ext;if(!move_uploaded_file($tmp,$dir.'/'.$stored))$this->redirectWithError('Could not save a memo or receipt.');$receiptPaths[]='uploads/supplier-receipts/'.$stored;}
        }
        $check=$this->db->prepare('SELECT id FROM suppliers WHERE id=:supplier_id AND business_id=:business_id AND deleted_at IS NULL');$check->execute(['supplier_id'=>$supplierId,'business_id'=>$dbid]); if(!$check->fetchColumn())$this->redirectWithError('Supplier not found.');
        if($ledgerId!==null){$check=$this->db->prepare('SELECT id FROM supplier_ledgers WHERE id=:ledger_id AND supplier_id=:supplier_id AND business_id=:business_id');$check->execute(['ledger_id'=>$ledgerId,'supplier_id'=>$supplierId,'business_id'=>$dbid]);if(!$check->fetchColumn())$this->redirectWithError('Ledger not found.');}
        $q=$this->db->prepare('INSERT INTO supplier_ledger_entries (business_id,supplier_id,ledger_id,entry_date,entry_type,product_name,unit_type,quantity,rate,amount,calculation_mode,payment_method,received_by,notes,receipt_path,receipt_paths,created_by) VALUES (:business_id,:supplier_id,:ledger_id,:entry_date,:entry_type,:product_name,:unit_type,:quantity,:rate,:amount,:calculation_mode,:payment_method,:received_by,:notes,:receipt_path,:receipt_paths,:created_by)');
        $q->execute(['business_id'=>$dbid,'supplier_id'=>$supplierId,'ledger_id'=>$ledgerId,'entry_date'=>$date,'entry_type'=>$type,'product_name'=>$product===''?null:$product,'unit_type'=>$type==='payment'?null:$unit,'quantity'=>$type==='payment'||$qty===''?null:$qty,'rate'=>$type==='payment'||$rate===''?null:$rate,'amount'=>$amount,'calculation_mode'=>$mode,'payment_method'=>$type==='payment'?$paymentMethod:null,'received_by'=>$type==='payment'?$receivedBy:null,'notes'=>$notes===''?null:$notes,'receipt_path'=>$file,'receipt_paths'=>$receiptPaths?json_encode($receiptPaths,JSON_THROW_ON_ERROR):null,'created_by'=>$context['user_id']]);
        $_SESSION['purchasing_success']='Ledger entry saved.';$this->redirect('/suppliers?view='.$supplierId);
    }

    public function saveSupplier(): void
    {
        $context = $this->businessContext('suppliers.manage');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/suppliers'));
        }
        $supplierId = filter_var($_POST['supplier_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($_POST['name'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));
        $openingDue = trim((string) ($_POST['opening_due'] ?? '0'));
        if (
            mb_strlen($name) < 2 || mb_strlen($name) > 150
            || mb_strlen($phone) > 32 || mb_strlen($email) > 190 || mb_strlen($address) > 5000
            || ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false)
            || !$this->isNonNegativeDecimal($openingDue)
            || ($supplierId !== false && $supplierId !== null && $supplierId < 1)
        ) {
            $this->redirectWithError('Enter a valid supplier name, contact details, and non-negative opening due.');
        }

        $this->runTransaction(function () use ($context, $supplierId, $name, $phone, $email, $address, $openingDue): void {
            $businessId = (int) $context['business']['id'];
            if ($supplierId !== false && $supplierId !== null) {
                $update = $this->db->prepare(
                    'UPDATE suppliers SET name=:name,phone=:phone,email=:email,address=:address,opening_due=:opening_due
                     WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL'
                );
                $update->execute([
                    'name' => $name,
                    'phone' => $phone === '' ? null : $phone,
                    'email' => $email === '' ? null : $email,
                    'address' => $address === '' ? null : $address,
                    'opening_due' => $openingDue,
                    'id' => $supplierId,
                    'business_id' => $businessId,
                ]);
                if ($update->rowCount() === 0) {
                    $exists = $this->db->prepare('SELECT 1 FROM suppliers WHERE id=:id AND business_id=:business_id');
                    $exists->execute(['id' => $supplierId, 'business_id' => $businessId]);
                    if (!$exists->fetchColumn()) {
                        throw new RuntimeException('Supplier not found in this business.');
                    }
                }
                return;
            }

            SubscriptionService::assertCanCreateSupplier($this->db, $businessId);
            $this->db->prepare(
                'INSERT INTO suppliers (business_id,name,phone,email,address,opening_due)
                 VALUES (:business_id,:name,:phone,:email,:address,:opening_due)'
            )->execute([
                'business_id' => $businessId,
                'name' => $name,
                'phone' => $phone === '' ? null : $phone,
                'email' => $email === '' ? null : $email,
                'address' => $address === '' ? null : $address,
                'opening_due' => $openingDue,
            ]);
        }, $supplierId !== false && $supplierId !== null ? 'Supplier details updated.' : 'Supplier added.');
    }

    public function toggleSupplier(): void
    {
        $context = $this->businessContext('suppliers.manage');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/suppliers'));
        }
        $supplierId = filter_var($_POST['supplier_id'] ?? null, FILTER_VALIDATE_INT);
        if ($supplierId === false || $supplierId < 1) {
            $this->redirectWithError('Choose a valid supplier.');
        }
        $toggle = $this->db->prepare(
            'UPDATE suppliers SET status=IF(status="active","inactive","active")
             WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL'
        );
        $toggle->execute(['id' => $supplierId, 'business_id' => (int) $context['business']['id']]);
        if ($toggle->rowCount() !== 1) {
            $this->redirectWithError('Supplier not found in this business.');
        }
        $_SESSION['purchasing_success'] = 'Supplier status updated.';
        Response::redirect(Url::to('/suppliers'));
    }

    public function createPurchase(): void
    {
        $context = $this->businessContext('purchases.manage');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/suppliers'));
        }
        $supplierId = filter_var($_POST['supplier_id'] ?? null, FILTER_VALIDATE_INT);
        $warehouseId = filter_var($_POST['warehouse_id'] ?? null, FILTER_VALIDATE_INT);
        $variantIds = $_POST['variant_ids'] ?? [];
        $quantities = $_POST['quantities'] ?? [];
        $unitCosts = $_POST['unit_costs'] ?? [];
        if (
            $supplierId === false || $supplierId < 1 || $warehouseId === false || $warehouseId < 1
            || !is_array($variantIds) || !is_array($quantities) || !is_array($unitCosts)
        ) {
            $this->redirectWithError('Choose a supplier, warehouse, and at least one valid purchase line.');
        }
        $lines = $this->validatePurchaseLines($variantIds, $quantities, $unitCosts);
        if ($lines === []) {
            $this->redirectWithError('Add at least one purchase line with a positive quantity and unit cost.');
        }
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if (mb_strlen($notes) > 2000) {
            $this->redirectWithError('Purchase notes must be 2,000 characters or fewer.');
        }

        $this->runTransaction(function () use ($context, $supplierId, $warehouseId, $lines, $notes): void {
            $businessId = (int) $context['business']['id'];
            $supplier = $this->db->prepare(
                'SELECT id FROM suppliers WHERE id=:id AND business_id=:business_id AND status="active" AND deleted_at IS NULL FOR UPDATE'
            );
            $supplier->execute(['id' => $supplierId, 'business_id' => $businessId]);
            if (!$supplier->fetchColumn()) {
                throw new RuntimeException('Choose an active supplier belonging to this business.');
            }
            $warehouse = $this->db->prepare(
                'SELECT id FROM warehouses WHERE id=:id AND business_id=:business_id AND status="active"'
            );
            $warehouse->execute(['id' => $warehouseId, 'business_id' => $businessId]);
            if (!$warehouse->fetchColumn()) {
                throw new RuntimeException('Choose an active warehouse belonging to this business.');
            }
            $variantParameters = ['business_id' => $businessId];
            $variantPlaceholders = [];
            foreach ($lines as $index => $line) {
                $placeholder = 'variant_' . $index;
                $variantPlaceholders[] = ':' . $placeholder;
                $variantParameters[$placeholder] = $line['variant_id'];
            }
            $variantCheck = $this->db->prepare(
                'SELECT COUNT(*) FROM product_variants pv
                 INNER JOIN products p ON p.id=pv.product_id AND p.business_id=pv.business_id
                 WHERE pv.business_id=:business_id AND pv.deleted_at IS NULL AND p.deleted_at IS NULL
                   AND pv.id IN (' . implode(',', $variantPlaceholders) . ')'
            );
            $variantCheck->execute($variantParameters);
            if ((int) $variantCheck->fetchColumn() !== count($lines)) {
                throw new RuntimeException('One or more selected product variants are unavailable.');
            }

            $subtotal = 0.0;
            foreach ($lines as $line) {
                $subtotal += (float) $line['quantity'] * (float) $line['unit_cost'];
            }
            $purchaseNumber = 'PO-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $purchase = $this->db->prepare(
                'INSERT INTO purchase_orders
                 (business_id,supplier_id,warehouse_id,purchase_number,status,subtotal,paid_amount,notes,created_by)
                 VALUES (:business_id,:supplier_id,:warehouse_id,:purchase_number,"ordered",:subtotal,0,:notes,:created_by)'
            );
            $purchase->execute([
                'business_id' => $businessId,
                'supplier_id' => $supplierId,
                'warehouse_id' => $warehouseId,
                'purchase_number' => $purchaseNumber,
                'subtotal' => number_format($subtotal, 4, '.', ''),
                'notes' => $notes === '' ? null : $notes,
                'created_by' => $context['user_id'],
            ]);
            $purchaseId = (int) $this->db->lastInsertId();
            $insert = $this->db->prepare(
                'INSERT INTO purchase_items (purchase_order_id,variant_id,quantity,unit_cost,line_total)
                 VALUES (:purchase_order_id,:variant_id,:quantity,:unit_cost,:line_total)'
            );
            foreach ($lines as $line) {
                $lineTotal = round((float) $line['quantity'] * (float) $line['unit_cost'], 4);
                $insert->execute([
                    'purchase_order_id' => $purchaseId,
                    'variant_id' => $line['variant_id'],
                    'quantity' => $line['quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'line_total' => number_format($lineTotal, 4, '.', ''),
                ]);
            }
        }, 'Purchase order created. Stock will change when items are received.');
    }

    public function receivePurchase(): void
    {
        $context = $this->businessContext('purchases.manage');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/suppliers'));
        }
        $purchaseId = filter_var($_POST['purchase_order_id'] ?? null, FILTER_VALIDATE_INT);
        $received = $_POST['received_quantities'] ?? [];
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if ($purchaseId === false || $purchaseId < 1 || !is_array($received) || mb_strlen($notes) > 2000) {
            $this->redirectWithError('Choose a valid purchase order and receipt quantities.');
        }

        $this->runTransaction(function () use ($context, $purchaseId, $received, $notes): void {
            $businessId = (int) $context['business']['id'];
            $purchase = $this->db->prepare(
                'SELECT id,supplier_id,warehouse_id,status FROM purchase_orders
                 WHERE id=:id AND business_id=:business_id FOR UPDATE'
            );
            $purchase->execute(['id' => $purchaseId, 'business_id' => $businessId]);
            $purchaseRow = $purchase->fetch(PDO::FETCH_ASSOC);
            if (!$purchaseRow || !in_array($purchaseRow['status'], ['ordered', 'partially_received'], true)) {
                throw new RuntimeException('Only open purchase orders can receive stock.');
            }
            $itemQuery = $this->db->prepare(
                'SELECT pi.id,pi.variant_id,pi.quantity,pi.received_quantity
                 FROM purchase_items pi INNER JOIN purchase_orders po ON po.id=pi.purchase_order_id
                 WHERE pi.purchase_order_id=:purchase_order_id AND po.business_id=:business_id
                 ORDER BY pi.id FOR UPDATE'
            );
            $itemQuery->execute(['purchase_order_id' => $purchaseId, 'business_id' => $businessId]);
            $items = $itemQuery->fetchAll(PDO::FETCH_ASSOC);
            $receiveLines = [];
            $totalReceived = 0.0;
            foreach ($items as $item) {
                $itemId = (int) $item['id'];
                $amount = trim((string) ($received[$itemId] ?? '0'));
                if (!$this->isNonNegativeDecimal($amount)) {
                    throw new RuntimeException('Receipt quantities must be zero or a valid positive quantity.');
                }
                $amountValue = (float) $amount;
                $remaining = (float) $item['quantity'] - (float) $item['received_quantity'];
                if ($amountValue > $remaining + 0.0000001) {
                    throw new RuntimeException('A received quantity cannot exceed the remaining quantity on its purchase line.');
                }
                if ($amountValue > 0) {
                    $receiveLines[] = [
                        'item_id' => $itemId,
                        'variant_id' => (int) $item['variant_id'],
                        'quantity' => $amount,
                        'new_received' => number_format((float) $item['received_quantity'] + $amountValue, 4, '.', ''),
                        'ordered' => (float) $item['quantity'],
                    ];
                    $totalReceived += $amountValue;
                }
            }
            if ($receiveLines === []) {
                throw new RuntimeException('Enter at least one quantity to receive.');
            }

            $receipt = $this->db->prepare(
                'INSERT INTO stock_receivings
                 (business_id,purchase_order_id,warehouse_id,received_quantity,notes,created_by)
                 VALUES (:business_id,:purchase_order_id,:warehouse_id,:received_quantity,:notes,:created_by)'
            );
            $receipt->execute([
                'business_id' => $businessId,
                'purchase_order_id' => $purchaseId,
                'warehouse_id' => $purchaseRow['warehouse_id'],
                'received_quantity' => number_format($totalReceived, 4, '.', ''),
                'notes' => $notes === '' ? null : $notes,
                'created_by' => $context['user_id'],
            ]);
            $receiptId = (int) $this->db->lastInsertId();
            $updateItem = $this->db->prepare(
                'UPDATE purchase_items SET received_quantity=:received WHERE id=:id'
            );
            $receiptItem = $this->db->prepare(
                'INSERT INTO stock_receiving_items (stock_receiving_id,purchase_item_id,variant_id,quantity)
                 VALUES (:receipt_id,:purchase_item_id,:variant_id,:quantity)'
            );
            $ledger = new StockLedgerService($this->db);
            foreach ($receiveLines as $line) {
                $updateItem->execute(['received' => $line['new_received'], 'id' => $line['item_id']]);
                $receiptItem->execute([
                    'receipt_id' => $receiptId,
                    'purchase_item_id' => $line['item_id'],
                    'variant_id' => $line['variant_id'],
                    'quantity' => $line['quantity'],
                ]);
                $ledger->change(
                    $businessId,
                    (int) $purchaseRow['warehouse_id'],
                    $line['variant_id'],
                    $line['quantity'],
                    'stock_in',
                    'Received on ' . $this->purchaseNumber($purchaseId),
                    (int) $context['user_id'],
                    'stock_receiving',
                    $receiptId
                );
            }
            $allReceived = true;
            foreach ($items as $item) {
                $newReceived = (float) $item['received_quantity'];
                foreach ($receiveLines as $line) {
                    if ($line['item_id'] === (int) $item['id']) {
                        $newReceived = (float) $line['new_received'];
                        break;
                    }
                }
                if ($newReceived + 0.0000001 < (float) $item['quantity']) {
                    $allReceived = false;
                    break;
                }
            }
            $this->db->prepare(
                'UPDATE purchase_orders SET status=:status WHERE id=:id AND business_id=:business_id'
            )->execute([
                'status' => $allReceived ? 'received' : 'partially_received',
                'id' => $purchaseId,
                'business_id' => $businessId,
            ]);
        }, 'Receipt saved and stock updated.');
    }

    public function recordPayment(): void
    {
        $context = $this->businessContext('purchases.manage');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/suppliers'));
        }
        $supplierId = filter_var($_POST['supplier_id'] ?? null, FILTER_VALIDATE_INT);
        $purchaseId = trim((string) ($_POST['purchase_order_id'] ?? ''));
        $purchaseId = $purchaseId === '' ? null : filter_var($purchaseId, FILTER_VALIDATE_INT);
        $amount = trim((string) ($_POST['amount'] ?? ''));
        $method = trim((string) ($_POST['payment_method'] ?? ''));
        $reference = trim((string) ($_POST['transaction_reference'] ?? ''));
        if (
            $supplierId === false || $supplierId < 1 || ($purchaseId !== null && ($purchaseId === false || $purchaseId < 1))
            || !$this->isPositiveDecimal($amount)
            || !in_array($method, ['cash', 'bank_transfer', 'mobile_banking', 'card', 'other'], true)
            || mb_strlen($reference) > 150
        ) {
            $this->redirectWithError('Enter a valid supplier payment amount and method.');
        }

        $this->runTransaction(function () use ($context, $supplierId, $purchaseId, $amount, $method, $reference): void {
            $businessId = (int) $context['business']['id'];
            $supplier = $this->db->prepare(
                'SELECT id FROM suppliers WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL FOR UPDATE'
            );
            $supplier->execute(['id' => $supplierId, 'business_id' => $businessId]);
            if (!$supplier->fetchColumn()) {
                throw new RuntimeException('Supplier not found in this business.');
            }
            if ($purchaseId !== null) {
                $purchase = $this->db->prepare(
                    'SELECT id,subtotal,paid_amount FROM purchase_orders
                     WHERE id=:id AND supplier_id=:supplier_id AND business_id=:business_id
                       AND status<>"cancelled" FOR UPDATE'
                );
                $purchase->execute([
                    'id' => $purchaseId,
                    'supplier_id' => $supplierId,
                    'business_id' => $businessId,
                ]);
                $purchaseRow = $purchase->fetch(PDO::FETCH_ASSOC);
                if (!$purchaseRow) {
                    throw new RuntimeException('Choose an open purchase order for this supplier.');
                }
                $due = (float) $purchaseRow['subtotal'] - (float) $purchaseRow['paid_amount'];
                if ((float) $amount > $due + 0.0000001) {
                    throw new RuntimeException('Payment cannot be more than the remaining balance on this purchase order.');
                }
                $this->db->prepare(
                    'UPDATE purchase_orders SET paid_amount=paid_amount+:amount WHERE id=:id AND business_id=:business_id'
                )->execute(['amount' => $amount, 'id' => $purchaseId, 'business_id' => $businessId]);
            }
            $this->db->prepare(
                'INSERT INTO supplier_payments
                 (business_id,supplier_id,purchase_order_id,amount,payment_method,transaction_reference,paid_at)
                 VALUES (:business_id,:supplier_id,:purchase_order_id,:amount,:payment_method,:reference,UTC_TIMESTAMP())'
            )->execute([
                'business_id' => $businessId,
                'supplier_id' => $supplierId,
                'purchase_order_id' => $purchaseId,
                'amount' => $amount,
                'payment_method' => $method,
                'reference' => $reference === '' ? null : $reference,
            ]);
        }, 'Supplier payment recorded.');
    }

    private function validatePurchaseLines(array $variantIds, array $quantities, array $unitCosts): array
    {
        $lines = [];
        $seen = [];
        foreach ($variantIds as $index => $rawVariantId) {
            $rawQuantity = $quantities[$index] ?? '';
            $rawUnitCost = $unitCosts[$index] ?? '';
            if (!is_scalar($rawVariantId) || !is_scalar($rawQuantity) || !is_scalar($rawUnitCost)) {
                throw new RuntimeException('Purchase lines contain invalid values.');
            }
            $variantValue = trim((string) $rawVariantId);
            $quantity = trim((string) $rawQuantity);
            $unitCost = trim((string) $rawUnitCost);
            if ($variantValue === '' && $quantity === '' && $unitCost === '') {
                continue;
            }
            $variantId = filter_var($variantValue, FILTER_VALIDATE_INT);
            if ($variantId === false || $variantId < 1 || !$this->isPositiveDecimal($quantity) || !$this->isNonNegativeDecimal($unitCost)) {
                throw new RuntimeException('Every purchase line needs a valid product, positive quantity, and non-negative unit cost.');
            }
            if (isset($seen[$variantId])) {
                throw new RuntimeException('Each product variant can appear only once in a purchase order.');
            }
            $seen[$variantId] = true;
            $lines[] = ['variant_id' => $variantId, 'quantity' => $quantity, 'unit_cost' => $unitCost];
        }

        return $lines;
    }

    private function purchaseNumber(int $purchaseId): string
    {
        $number = $this->db->prepare(
            'SELECT purchase_number FROM purchase_orders WHERE id=:id'
        );
        $number->execute(['id' => $purchaseId]);

        return (string) $number->fetchColumn();
    }

    private function businessContext(string $permission = 'purchases.manage'): array
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, $permission);

        return ['business' => $business, 'user_id' => $userId];
    }

    private function isPositiveDecimal(string $value): bool
    {
        return $this->isNonNegativeDecimal($value) && (float) $value > 0;
    }

    private function isNonNegativeDecimal(string $value): bool
    {
        return preg_match('/^(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,4})?$/', $value) === 1;
    }

    private function runTransaction(callable $operation, string $success): void
    {
        try {
            $this->db->beginTransaction();
            $operation();
            $this->db->commit();
            $_SESSION['purchasing_success'] = $success;
        } catch (PDOException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        } catch (RuntimeException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $_SESSION['purchasing_error'] = $error->getMessage();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        Response::redirect(Url::to('/suppliers'));
    }

    private function redirectWithError(string $message): never
    {
        $_SESSION['purchasing_error'] = $message;
        Response::redirect(Url::to('/suppliers'));
    }

    private function renderPage(string $view, array $data, array $business): void
    {
        $this->render($view, array_merge($data, [
            'business' => $business,
            'authenticated' => true,
        ]));
    }
}
