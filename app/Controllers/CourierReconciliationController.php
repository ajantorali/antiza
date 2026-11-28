<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Csrf;
use App\Helpers\Response;
use App\Helpers\Url;
use PDO;
use Throwable;

final class CourierReconciliationController extends Controller
{
    private function context(string $permission = 'couriers.manage'): array
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, $permission);
        return ['business' => $business, 'user_id' => $userId];
    }

    public function index(): void
    {
        $context = $this->context();
        $businessId = (int) $context['business']['id'];
        $accountsQuery = $this->db->prepare('SELECT ca.id,ca.name,ca.enabled,cp.name AS provider_name FROM courier_accounts ca JOIN courier_providers cp ON cp.id=ca.provider_id WHERE ca.business_id=:business_id AND ca.deleted_at IS NULL ORDER BY cp.name,ca.name');
        $accountsQuery->execute(['business_id' => $businessId]);
        $accounts = $accountsQuery->fetchAll(PDO::FETCH_ASSOC);
        $imports = $this->db->prepare('SELECT i.*,ca.name AS account_name,cp.name AS provider_name FROM courier_statement_imports i JOIN courier_accounts ca ON ca.id=i.courier_account_id AND ca.business_id=i.business_id JOIN courier_providers cp ON cp.id=ca.provider_id WHERE i.business_id=:business_id ORDER BY i.id DESC LIMIT 20');
        $imports->execute(['business_id' => $businessId]);
        $statementRows = $this->db->prepare('SELECT r.*,o.order_number,o.customer_name,o.customer_phone,s.cod_amount AS expected_cod,s.courier_charge AS expected_delivery_fee,ca.name AS account_name,cp.name AS provider_name FROM courier_statement_rows r LEFT JOIN shipments s ON s.id=r.shipment_id AND s.business_id=r.business_id LEFT JOIN orders o ON o.id=s.order_id AND o.business_id=s.business_id JOIN courier_accounts ca ON ca.id=r.courier_account_id AND ca.business_id=r.business_id JOIN courier_providers cp ON cp.id=ca.provider_id WHERE r.business_id=:business_id ORDER BY r.id DESC LIMIT 100');
        $statementRows->execute(['business_id' => $businessId]);
        $reconciliationSummary = $this->db->prepare('SELECT SUM(result="unmatched") AS unmatched_rows,SUM(result="short_payment") AS short_payments,SUM(result="cod_mismatch") AS cod_mismatches,SUM(result="fee_mismatch") AS fee_mismatches,SUM(result="duplicate") AS duplicate_rows FROM courier_statement_rows WHERE business_id=:business_id');
        $reconciliationSummary->execute(['business_id' => $businessId]);
        $transactions = $this->db->prepare('SELECT t.*,ca.name AS account_name,cp.name AS provider_name,a.name AS bank_account FROM courier_financial_transactions t JOIN courier_accounts ca ON ca.id=t.courier_account_id AND ca.business_id=t.business_id JOIN courier_providers cp ON cp.id=ca.provider_id LEFT JOIN accounts a ON a.id=t.account_id AND a.business_id=t.business_id WHERE t.business_id=:business_id ORDER BY t.transaction_date DESC,t.id DESC LIMIT 50');
        $transactions->execute(['business_id' => $businessId]);
        $disputes = $this->db->prepare('SELECT d.*,ca.name AS account_name,cp.name AS provider_name,o.order_number FROM courier_disputes d JOIN courier_accounts ca ON ca.id=d.courier_account_id AND ca.business_id=d.business_id JOIN courier_providers cp ON cp.id=ca.provider_id LEFT JOIN shipments s ON s.id=d.shipment_id AND s.business_id=d.business_id LEFT JOIN orders o ON o.id=s.order_id AND o.business_id=s.business_id WHERE d.business_id=:business_id ORDER BY FIELD(d.status,"open","submitted","waiting_courier","resolved","rejected"),d.updated_at DESC LIMIT 50');
        $disputes->execute(['business_id' => $businessId]);
        $profilesQuery = $this->db->prepare('SELECT ca.id AS courier_account_id,ca.name AS account_name,cp.name AS provider_name,p.* FROM courier_accounts ca JOIN courier_providers cp ON cp.id=ca.provider_id LEFT JOIN courier_cost_profiles p ON p.courier_account_id=ca.id AND p.business_id=ca.business_id WHERE ca.business_id=:business_id AND ca.deleted_at IS NULL ORDER BY cp.name,ca.name');
        $profilesQuery->execute(['business_id' => $businessId]);
        $performanceQuery = $this->db->prepare('SELECT s.courier_account_id,ca.name AS account_name,cp.name AS provider_name,COUNT(*) AS parcels,SUM(s.status="delivered") AS delivered,SUM(s.status="returned") AS returned,SUM(s.status IN ("failed","lost","unknown")) AS lost,SUM(s.status IN ("submitted","picked_up","in_transit","pending_manual")) AS pending,AVG(CASE WHEN s.delivered_at IS NOT NULL AND s.booked_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR,s.booked_at,s.delivered_at) END) AS avg_delivery_hours,COALESCE(SUM(s.courier_charge),0) AS courier_cost FROM shipments s LEFT JOIN courier_accounts ca ON ca.id=s.courier_account_id AND ca.business_id=s.business_id LEFT JOIN courier_providers cp ON cp.id=ca.provider_id WHERE s.business_id=:business_id GROUP BY s.courier_account_id,ca.name,cp.name ORDER BY parcels DESC');
        $performanceQuery->execute(['business_id' => $businessId]);
        $performance = $performanceQuery->fetchAll(PDO::FETCH_ASSOC);
        foreach ($performance as &$row) {
            $row['success_rate'] = (int) $row['parcels'] > 0 ? (100 * (float) $row['delivered'] / (int) $row['parcels']) : 0;
            $row['return_rate'] = (int) $row['parcels'] > 0 ? (100 * (float) $row['returned'] / (int) $row['parcels']) : 0;
            $row['cost_per_delivery'] = (int) $row['delivered'] > 0 ? (float) $row['courier_cost'] / (int) $row['delivered'] : 0;
        }
        unset($row);

        $customerPhone = trim((string) ($_GET['customer_phone'] ?? ''));
        $customerProfile = null;
        if ($customerPhone !== '' && mb_strlen($customerPhone, 'UTF-8') <= 32) {
            $customerQuery = $this->db->prepare('SELECT COUNT(*) AS total_orders,SUM(o.order_status="delivered" OR o.fulfillment_status="delivered") AS delivered_orders,SUM(o.order_status="returned" OR o.fulfillment_status="returned") AS returned_orders,SUM(o.order_status="cancelled" OR o.fulfillment_status="cancelled") AS cancelled_orders,MIN(o.created_at) AS first_order_at,MAX(o.created_at) AS last_order_at,AVG(CASE WHEN s.delivered_at IS NOT NULL AND s.booked_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR,s.booked_at,s.delivered_at) END) AS avg_delivery_hours FROM orders o LEFT JOIN shipments s ON s.order_id=o.id AND s.business_id=o.business_id WHERE o.business_id=:business_id AND o.deleted_at IS NULL AND o.customer_phone=:phone');
            $customerQuery->execute(['business_id' => $businessId, 'phone' => $customerPhone]);
            $customerProfile = $customerQuery->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($customerProfile && (int) $customerProfile['total_orders'] === 0) $customerProfile = null;
            if ($customerProfile) {
                $customerProfile['success_rate'] = 100 * (int) $customerProfile['delivered_orders'] / max(1, (int) $customerProfile['total_orders']);
                $customerProfile['orders_per_month'] = (int) $customerProfile['total_orders'] / max(1, ((strtotime((string) $customerProfile['last_order_at']) - strtotime((string) $customerProfile['first_order_at'])) / 2592000) + 1);
            }
        }

        $profitQuery = $this->db->prepare('SELECT s.id,s.status,s.delivery_zone,s.parcel_weight_kg,s.cod_amount,s.courier_charge,o.total,o.subtotal,o.discount,COALESCE(p.inside_dhaka_fee,0) AS inside_dhaka_fee,COALESCE(p.outside_dhaka_fee,0) AS outside_dhaka_fee,COALESCE(p.cod_percent,0) AS cod_percent,COALESCE(p.return_fee,0) AS return_fee,COALESCE(p.exchange_fee,0) AS exchange_fee,COALESCE(p.packaging_cost,0) AS packaging_cost,COALESCE(p.included_weight_kg,0.5) AS included_weight_kg,COALESCE(p.extra_weight_fee_per_kg,0) AS extra_weight_fee_per_kg,COALESCE(p.remote_area_surcharge,0) AS remote_area_surcharge,COALESCE(p.marketing_cost,0) AS marketing_cost,(SELECT COALESCE(SUM(oi.quantity*COALESCE(pv.purchase_price,0)),0) FROM order_items oi LEFT JOIN product_variants pv ON pv.id=oi.variant_id AND pv.business_id=oi.business_id WHERE oi.business_id=s.business_id AND oi.order_id=s.order_id) AS estimated_cost_of_goods FROM shipments s JOIN orders o ON o.id=s.order_id AND o.business_id=s.business_id LEFT JOIN courier_cost_profiles p ON p.courier_account_id=s.courier_account_id AND p.business_id=s.business_id WHERE s.business_id=:business_id AND DATE(COALESCE(s.delivered_at,s.booked_at,s.created_at))>=DATE_SUB(CURRENT_DATE(),INTERVAL 30 DAY)');
        $profitQuery->execute(['business_id' => $businessId]);
        $profit = ['delivered_revenue' => 0.0, 'product_cost' => 0.0, 'delivery_cost' => 0.0, 'cod_cost' => 0.0, 'return_cost' => 0.0, 'exchange_cost' => 0.0, 'packaging_cost' => 0.0, 'marketing_cost' => 0.0, 'net_profit' => 0.0, 'parcel_count' => 0];
        foreach ($profitQuery->fetchAll(PDO::FETCH_ASSOC) as $parcel) {
            $profit['parcel_count']++;
            $zone = $parcel['delivery_zone'];
            $baseDelivery = $zone === 'inside_dhaka' ? (float) $parcel['inside_dhaka_fee'] : (float) $parcel['outside_dhaka_fee'];
            if ($zone === 'remote') $baseDelivery = (float) $parcel['outside_dhaka_fee'] + (float) $parcel['remote_area_surcharge'];
            $delivery = $parcel['courier_charge'] !== null ? (float) $parcel['courier_charge'] : $baseDelivery;
            $extraWeight = max(0, (float) ($parcel['parcel_weight_kg'] ?? $parcel['included_weight_kg']) - (float) $parcel['included_weight_kg']) * (float) $parcel['extra_weight_fee_per_kg'];
            $cod = (float) $parcel['cod_amount'] * (float) $parcel['cod_percent'] / 100;
            $isReturned = $parcel['status'] === 'returned';
            $isExchange = $parcel['status'] === 'exchange';
            $revenue = $parcel['status'] === 'delivered' ? max(0, (float) $parcel['subtotal'] - (float) $parcel['discount']) : 0;
            $cogs = $parcel['status'] === 'delivered' ? (float) $parcel['estimated_cost_of_goods'] : 0;
            $return = $isReturned ? (float) $parcel['return_fee'] : 0;
            $exchange = $isExchange ? (float) $parcel['exchange_fee'] : 0;
            $pack = (float) $parcel['packaging_cost'];
            $marketing = (float) $parcel['marketing_cost'];
            $profit['delivered_revenue'] += $revenue;
            $profit['product_cost'] += $cogs;
            $profit['delivery_cost'] += $delivery + $extraWeight;
            $profit['cod_cost'] += $cod;
            $profit['return_cost'] += $return;
            $profit['exchange_cost'] += $exchange;
            $profit['packaging_cost'] += $pack;
            $profit['marketing_cost'] += $marketing;
        }
        $profit['net_profit'] = $profit['delivered_revenue'] - $profit['product_cost'] - $profit['delivery_cost'] - $profit['cod_cost'] - $profit['return_cost'] - $profit['exchange_cost'] - $profit['packaging_cost'] - $profit['marketing_cost'];

        $unsettled = $this->db->prepare('SELECT COUNT(*) AS parcels,COALESCE(SUM(s.cod_amount),0) AS expected_cod FROM shipments s WHERE s.business_id=:business_id AND s.status="delivered" AND NOT EXISTS (SELECT 1 FROM courier_statement_rows r WHERE r.business_id=s.business_id AND r.shipment_id=s.id AND r.result IN ("matched","short_payment","fee_mismatch"))');
        $unsettled->execute(['business_id' => $businessId]);
        $accountsForBank = $this->db->prepare('SELECT id,name FROM accounts WHERE business_id=:business_id AND status="active" ORDER BY name');
        $accountsForBank->execute(['business_id' => $businessId]);
        $this->render('operations/courier-reconciliation', [
            'authenticated' => true, 'activeNav' => 'shipments', 'business' => $context['business'],
            'courierAccounts' => $accounts, 'imports' => $imports->fetchAll(PDO::FETCH_ASSOC),
            'statementRows' => $statementRows->fetchAll(PDO::FETCH_ASSOC), 'transactions' => $transactions->fetchAll(PDO::FETCH_ASSOC),
            'reconciliationSummary' => $reconciliationSummary->fetch(PDO::FETCH_ASSOC) ?: [],
            'disputes' => $disputes->fetchAll(PDO::FETCH_ASSOC), 'profiles' => $profilesQuery->fetchAll(PDO::FETCH_ASSOC),
            'performance' => $performance, 'customerPhone' => $customerPhone, 'customerProfile' => $customerProfile,
            'profit' => $profit, 'unsettled' => $unsettled->fetch(PDO::FETCH_ASSOC) ?: [],
            'bankAccounts' => $accountsForBank->fetchAll(PDO::FETCH_ASSOC),
            'error' => (string) ($_SESSION['reconciliation_error'] ?? ''), 'success' => (string) ($_SESSION['reconciliation_success'] ?? ''),
        ]);
        unset($_SESSION['reconciliation_error'], $_SESSION['reconciliation_success']);
    }

    public function importStatement(): void
    {
        $context = $this->context();
        $businessId = (int) $context['business']['id'];
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) $this->fail('Your session expired. Please upload the statement again.');
        $accountId = filter_var($_POST['courier_account_id'] ?? null, FILTER_VALIDATE_INT);
        $account = $this->accountExists($businessId, $accountId);
        $file = $_FILES['statement_file'] ?? null;
        if (!$account || !is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int) ($file['size'] ?? 0) > 8 * 1024 * 1024) $this->fail('Choose a courier account and a CSV or XLSX statement smaller than 8 MB.');
        $name = basename((string) ($file['name'] ?? 'statement.csv'));
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($extension, ['csv','xlsx'], true)) $this->fail('Only CSV and Excel XLSX statement files are supported.');
        try {
            $rows = $extension === 'csv' ? $this->readCsv((string) $file['tmp_name']) : $this->readXlsx((string) $file['tmp_name']);
            if (count($rows) < 2 || count($rows) > 5001) throw new \RuntimeException('The statement must contain a header and between 1 and 5,000 data rows.');
            $headers = array_map([$this, 'normalizeHeader'], array_shift($rows));
            $index = [];
            foreach ($headers as $column => $header) $index[$header] = $column;
            $trackingColumn = $this->findColumn($index, ['tracking_id','consignment_id','tracking','consignment','memo_id','parcel_id']);
            if ($trackingColumn === null) throw new \RuntimeException('A Tracking ID or Consignment ID column is required.');
            $codColumn = $this->findColumn($index, ['cod','cod_amount','cod_collected','collected_cod']);
            $deliveryColumn = $this->findColumn($index, ['delivery_fee','delivery_charge','courier_charge','delivery_cost']);
            $returnColumn = $this->findColumn($index, ['return_fee','return_charge','return_cost']);
            $settlementColumn = $this->findColumn($index, ['settlement_amount','payout','paid_amount','net_amount','settled_amount']);
            $referenceColumn = $this->findColumn($index, ['payment_reference','reference','transaction_id','bank_reference']);
            if ($codColumn === null) throw new \RuntimeException('A COD or COD collected column is required for reconciliation.');
            $this->db->beginTransaction();
            $insertImport = $this->db->prepare('INSERT INTO courier_statement_imports (business_id,courier_account_id,file_name,row_count,imported_by) VALUES (:business_id,:account_id,:file_name,:row_count,:user_id)');
            $insertImport->execute(['business_id'=>$businessId,'account_id'=>$accountId,'file_name'=>mb_substr($name,0,255,'UTF-8'),'row_count'=>count($rows),'user_id'=>$context['user_id']]);
            $importId = (int) $this->db->lastInsertId();
            $insertRow = $this->db->prepare('INSERT INTO courier_statement_rows (business_id,import_id,courier_account_id,shipment_id,tracking_id,statement_cod,delivery_fee,return_fee,settlement_amount,payment_reference,result,raw_json) VALUES (:business_id,:import_id,:account_id,:shipment_id,:tracking_id,:cod,:delivery,:return_fee,:settlement,:reference,:result,:raw)');
            $seen = [];
            $matchedCount = 0;
            foreach ($rows as $line) {
                $tracking = trim((string) ($line[$trackingColumn] ?? ''));
                if ($tracking === '') continue;
                if (mb_strlen($tracking,'UTF-8') > 150) $tracking = mb_substr($tracking,0,150,'UTF-8');
                if (trim((string)($line[$codColumn]??''))==='') throw new \RuntimeException('A statement row with tracking ID '.$tracking.' has no COD amount.');
                $cod = $this->numberAt($line,$codColumn); $fee = $this->numberAt($line,$deliveryColumn); $returnFee = $this->numberAt($line,$returnColumn); $settlement = $this->numberAt($line,$settlementColumn);
                $shipmentQuery = $this->db->prepare('SELECT s.id,s.cod_amount,s.courier_charge,s.delivery_zone,s.parcel_weight_kg,cp.inside_dhaka_fee,cp.outside_dhaka_fee,cp.extra_weight_fee_per_kg,cp.included_weight_kg,cp.remote_area_surcharge FROM shipments s LEFT JOIN courier_cost_profiles cp ON cp.courier_account_id=s.courier_account_id AND cp.business_id=s.business_id WHERE s.business_id=:business_id AND s.courier_account_id=:account_id AND s.consignment_id=:tracking LIMIT 1');
                $shipmentQuery->execute(['business_id'=>$businessId,'account_id'=>$accountId,'tracking'=>$tracking]);
                $shipment = $shipmentQuery->fetch(PDO::FETCH_ASSOC) ?: null;
                $already = $this->db->prepare('SELECT 1 FROM courier_statement_rows WHERE business_id=:business_id AND courier_account_id=:account_id AND tracking_id=:tracking LIMIT 1');
                $already->execute(['business_id'=>$businessId,'account_id'=>$accountId,'tracking'=>$tracking]);
                $result = isset($seen[$tracking]) || $already->fetchColumn() ? 'duplicate' : (!$shipment ? 'unmatched' : 'matched');
                if ($result === 'matched' && $cod + 0.01 < (float) $shipment['cod_amount']) $result = 'short_payment';
                elseif ($result === 'matched' && $cod > (float) $shipment['cod_amount'] + 0.01) $result = 'cod_mismatch';
                $expectedFee = $shipment['courier_charge'] !== null ? (float) $shipment['courier_charge'] : 0.0;
                if ($shipment && $expectedFee <= 0) {
                    $baseFee = ($shipment['delivery_zone'] ?? 'outside_dhaka') === 'inside_dhaka' ? (float) $shipment['inside_dhaka_fee'] : (float) $shipment['outside_dhaka_fee'];
                    if (($shipment['delivery_zone'] ?? '') === 'remote') $baseFee += (float) $shipment['remote_area_surcharge'];
                    $expectedFee = $baseFee + max(0,(float)($shipment['parcel_weight_kg']??$shipment['included_weight_kg']??0.5)-(float)($shipment['included_weight_kg']??0.5)) * (float)($shipment['extra_weight_fee_per_kg']??0);
                }
                if ($result === 'matched' && $expectedFee > 0 && abs($fee - $expectedFee) > 0.01) $result = 'fee_mismatch';
                if ($shipment && $result !== 'duplicate' && $result !== 'unmatched') $matchedCount++;
                $seen[$tracking] = true;
                $insertRow->execute(['business_id'=>$businessId,'import_id'=>$importId,'account_id'=>$accountId,'shipment_id'=>$shipment['id']??null,'tracking_id'=>$tracking,'cod'=>$cod,'delivery'=>$fee,'return_fee'=>$returnFee,'settlement'=>$settlement,'reference'=>$referenceColumn===null?null:mb_substr(trim((string)($line[$referenceColumn]??'')),0,150,'UTF-8'),'result'=>$result,'raw'=>json_encode($line,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)]);
                // A courier statement is also an authoritative source for the
                // per-parcel charge. Keep it on the shipment for totals/reports.
                if ($shipment && $deliveryColumn !== null && $result !== 'duplicate' && $result !== 'unmatched'
                    && trim((string) ($line[$deliveryColumn] ?? '')) !== '') {
                    $this->db->prepare('UPDATE shipments SET courier_charge=:charge WHERE id=:id AND business_id=:business_id')
                        ->execute(['charge' => $fee, 'id' => $shipment['id'], 'business_id' => $businessId]);
                }
            }
            $this->db->prepare('UPDATE courier_statement_imports SET matched_count=:matched WHERE id=:id AND business_id=:business_id')->execute(['matched'=>$matchedCount,'id'=>$importId,'business_id'=>$businessId]);
            $this->db->commit();
            $_SESSION['reconciliation_success'] = 'Statement imported. ' . $matchedCount . ' rows matched to shipments.';
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $_SESSION['reconciliation_error'] = $error instanceof \RuntimeException ? $error->getMessage() : 'Could not read this statement. Confirm it is a valid CSV or XLSX file.';
        }
        $this->redirectToReconciliation();
    }

    public function recordSettlement(): void
    {
        $context = $this->context();
        $businessId = (int) $context['business']['id'];
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) $this->fail('Your session expired. Please try again.');
        $accountId = filter_var($_POST['courier_account_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$this->accountExists($businessId,$accountId)) $this->fail('Choose a courier account for this settlement.');
        $date = (string) ($_POST['transaction_date'] ?? '');
        if (!$this->validDate($date)) $this->fail('Choose a valid settlement date.');
        $cod = $this->postAmount('cod_collected'); $charges = $this->postAmount('courier_charge'); $returns = $this->postAmount('return_adjustment'); $courierPaid = $this->postAmount('courier_settlement'); $bankReceived = $this->postAmount('bank_received');
        $accountIdBank = filter_var($_POST['bank_account_id'] ?? null, FILTER_VALIDATE_INT);
        if ($bankReceived > 0 && ($accountIdBank === false || $accountIdBank < 1)) $this->fail('Choose the bank or cash account where the courier payout arrived.');
        if ($accountIdBank !== false && $accountIdBank !== null && $accountIdBank > 0) {
            $bankCheck=$this->db->prepare('SELECT 1 FROM accounts WHERE id=:id AND business_id=:business_id AND status="active"');$bankCheck->execute(['id'=>$accountIdBank,'business_id'=>$businessId]);if(!$bankCheck->fetchColumn())$this->fail('Choose an active account from this business.');
        }
        if ($cod + $charges + $returns + $courierPaid + $bankReceived <= 0) $this->fail('Enter at least one settlement amount.');
        $expected = max(0,$cod-$charges-$returns); $difference = $courierPaid-$expected;
        try {
            $this->db->beginTransaction();
            $batch=$this->db->prepare('INSERT INTO courier_settlements (business_id,courier_account_id,delivered_amount,courier_charge,return_adjustment,expected_amount,actual_amount,difference_amount,settlement_date,status) VALUES (:business_id,:account_id,:cod,:charges,:returns,:expected,:actual,:difference,:date,:status)');
            $batch->execute(['business_id'=>$businessId,'account_id'=>$accountId,'cod'=>$cod,'charges'=>$charges,'returns'=>$returns,'expected'=>$expected,'actual'=>$courierPaid,'difference'=>$difference,'date'=>$date,'status'=>$courierPaid<=0?'pending':(abs($difference)<=0.01?'settled':'partial')]);
            $settlementId=(int)$this->db->lastInsertId();
            $insert=$this->db->prepare('INSERT INTO courier_financial_transactions (business_id,courier_account_id,account_id,transaction_type,amount,transaction_date,reference,notes,created_by) VALUES (:business_id,:courier_id,:account_id,:type,:amount,:date,:reference,:notes,:user_id)');
            $events=[['cod_collected',$cod,null],['courier_settlement',$courierPaid,null],['bank_received',$bankReceived,$bankReceived>0?$accountIdBank:null]];
            $reference=mb_substr(trim((string)($_POST['reference']??'')),0,150,'UTF-8')?:'Settlement #'.$settlementId;
            foreach($events as [$type,$amount,$bankAccount]) if($amount>0){
                $insert->execute(['business_id'=>$businessId,'courier_id'=>$accountId,'account_id'=>$bankAccount,'type'=>$type,'amount'=>$amount,'date'=>$date,'reference'=>$reference,'notes'=>'Courier reconciliation batch #'.$settlementId,'user_id'=>$context['user_id']]);
                if($type==='bank_received')$this->db->prepare('INSERT INTO account_transactions (business_id,account_id,transaction_type,amount,transaction_date,reference,notes,created_by) VALUES (:business_id,:account_id,"deposit",:amount,:date,:reference,:notes,:user_id)')->execute(['business_id'=>$businessId,'account_id'=>$bankAccount,'amount'=>$amount,'date'=>$date,'reference'=>$reference,'notes'=>'Courier settlement received - reconciliation #'.$settlementId,'user_id'=>$context['user_id']]);
            }
            $this->db->commit();
            $_SESSION['reconciliation_success']='Settlement recorded as separate COD collected, courier settlement, and bank received entries.';
        } catch(Throwable $error) { if($this->db->inTransaction())$this->db->rollBack(); $_SESSION['reconciliation_error']='Settlement could not be recorded. Please review amounts and try again.'; }
        $this->redirectToReconciliation();
    }

    public function saveCostProfile(): void
    {
        $context=$this->context();$businessId=(int)$context['business']['id'];
        if(!Csrf::valid($_POST['_csrf_token']??null))$this->fail('Your session expired. Save the cost profile again.');
        $accountId=filter_var($_POST['courier_account_id']??null,FILTER_VALIDATE_INT);if(!$this->accountExists($businessId,$accountId))$this->fail('Choose a courier account.');
        $fields=['inside_dhaka_fee','outside_dhaka_fee','cod_percent','return_fee','exchange_fee','packaging_cost','included_weight_kg','extra_weight_fee_per_kg','remote_area_surcharge','marketing_cost'];$values=[];
        foreach($fields as $field){$raw=trim((string)($_POST[$field]??'0'));if(!is_numeric($raw)||(float)$raw<0||(float)$raw>999999999){$this->fail('Courier costs and rates must be valid non-negative numbers.');} $values[$field]=(float)$raw;}
        if($values['cod_percent']>100||$values['included_weight_kg']>1000)$this->fail('COD rate or included parcel weight is outside the allowed range.');
        $values += ['business_id'=>$businessId,'account_id'=>$accountId];
        $this->db->prepare('INSERT INTO courier_cost_profiles (business_id,courier_account_id,inside_dhaka_fee,outside_dhaka_fee,cod_percent,return_fee,exchange_fee,packaging_cost,included_weight_kg,extra_weight_fee_per_kg,remote_area_surcharge,marketing_cost) VALUES (:business_id,:account_id,:inside_dhaka_fee,:outside_dhaka_fee,:cod_percent,:return_fee,:exchange_fee,:packaging_cost,:included_weight_kg,:extra_weight_fee_per_kg,:remote_area_surcharge,:marketing_cost) ON DUPLICATE KEY UPDATE inside_dhaka_fee=VALUES(inside_dhaka_fee),outside_dhaka_fee=VALUES(outside_dhaka_fee),cod_percent=VALUES(cod_percent),return_fee=VALUES(return_fee),exchange_fee=VALUES(exchange_fee),packaging_cost=VALUES(packaging_cost),included_weight_kg=VALUES(included_weight_kg),extra_weight_fee_per_kg=VALUES(extra_weight_fee_per_kg),remote_area_surcharge=VALUES(remote_area_surcharge),marketing_cost=VALUES(marketing_cost)')->execute($values);
        $_SESSION['reconciliation_success']='Courier cost profile saved.';$this->redirectToReconciliation();
    }

    public function saveDispute(): void
    {
        $context=$this->context();$businessId=(int)$context['business']['id'];
        if(!Csrf::valid($_POST['_csrf_token']??null))$this->fail('Your session expired. Submit the dispute again.');
        $accountId=filter_var($_POST['courier_account_id']??null,FILTER_VALIDATE_INT);if(!$this->accountExists($businessId,$accountId))$this->fail('Choose a courier account.');
        $type=(string)($_POST['issue_type']??'');$allowed=['missing_payment','short_payment','duplicate_payment','cod_mismatch','delivery_fee','return_fee','lost_parcel','other'];
        $tracking=trim((string)($_POST['tracking_id']??''));$description=trim((string)($_POST['description']??''));
        if(!in_array($type,$allowed,true)||$description===''||mb_strlen($description,'UTF-8')>5000||mb_strlen($tracking,'UTF-8')>150)$this->fail('Choose a dispute type and add a short description.');
        $expected=$this->nullableAmount('expected_amount');$claimed=$this->nullableAmount('claimed_amount');$shipmentId=null;
        if($tracking!==''){$s=$this->db->prepare('SELECT id FROM shipments WHERE business_id=:business_id AND courier_account_id=:account_id AND consignment_id=:tracking LIMIT 1');$s->execute(['business_id'=>$businessId,'account_id'=>$accountId,'tracking'=>$tracking]);$shipmentId=$s->fetchColumn()?:null;}
        $this->db->prepare('INSERT INTO courier_disputes (business_id,courier_account_id,shipment_id,tracking_id,issue_type,expected_amount,claimed_amount,description,created_by) VALUES (:business_id,:account_id,:shipment_id,:tracking,:type,:expected,:claimed,:description,:user_id)')->execute(['business_id'=>$businessId,'account_id'=>$accountId,'shipment_id'=>$shipmentId,'tracking'=>$tracking?:null,'type'=>$type,'expected'=>$expected,'claimed'=>$claimed,'description'=>$description,'user_id'=>$context['user_id']]);
        $_SESSION['reconciliation_success']='Courier dispute created.';$this->redirectToReconciliation();
    }

    public function updateDispute(): void
    {
        $context=$this->context();$businessId=(int)$context['business']['id'];if(!Csrf::valid($_POST['_csrf_token']??null))$this->fail('Your session expired. Update the dispute again.');
        $id=filter_var($_POST['dispute_id']??null,FILTER_VALIDATE_INT);$status=(string)($_POST['status']??'');$resolution=trim((string)($_POST['resolution']??''));
        if($id===false||$id<1||!in_array($status,['open','submitted','waiting_courier','resolved','rejected'],true)||mb_strlen($resolution,'UTF-8')>5000)$this->fail('Choose a valid dispute status.');
        $this->db->prepare('UPDATE courier_disputes SET status=:status,resolution=:resolution WHERE id=:id AND business_id=:business_id')->execute(['status'=>$status,'resolution'=>$resolution?:null,'id'=>$id,'business_id'=>$businessId]);
        $_SESSION['reconciliation_success']='Dispute updated.';$this->redirectToReconciliation();
    }

    private function readCsv(string $path): array
    {
        $handle=fopen($path,'rb');if(!$handle)throw new \RuntimeException('Cannot open the uploaded CSV file.');$rows=[];
        while(($row=fgetcsv($handle,0,',','"','\\'))!==false){if($row===[null])continue;$rows[]=$row;if(count($rows)>5001)break;}fclose($handle);return $rows;
    }

    private function readXlsx(string $path): array
    {
        $binary=file_get_contents($path);if($binary===false)throw new \RuntimeException('Cannot read the uploaded Excel file.');
        $eocd=strrpos($binary,"PK\x05\x06");if($eocd===false)throw new \RuntimeException('Invalid XLSX file.');
        $end=unpack('vdisk/vcd_disk/ventries_disk/ventries/Vcd_size/Vcd_offset/vcomment',substr($binary,$eocd+4,18));$offset=(int)$end['cd_offset'];$files=[];
        for($i=0;$i<(int)$end['entries']&&substr($binary,$offset,4)==="PK\x01\x02";$i++){$h=unpack('v_made/v_need/v_flags/v_method/v_time/v_date/V_crc/V_csize/V_size/v_name/v_extra/v_comment/v_disk/v_iattr/V_eattr/V_offset',substr($binary,$offset+4,42));$name=substr($binary,$offset+46,$h['name']);$files[$name]=$h+['name_value'=>$name];$offset+=46+$h['name']+$h['extra']+$h['comment'];}
        $readEntry=static function(string $entry)use($binary,$files):string{$h=$files[$entry]??null;if(!$h)throw new \RuntimeException('The Excel workbook is missing '.$entry.'.');if((int)$h['_size']>16*1024*1024)throw new \RuntimeException('An Excel workbook component is too large to safely import.');$p=(int)$h['_offset'];$local=unpack('vversion/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vname/vextra',substr($binary,$p+4,26));$data=substr($binary,$p+30+$local['name']+$local['extra'],(int)$h['_csize']);$content=(int)$h['_method']===8?gzinflate($data):$data;if($content===false)throw new \RuntimeException('Could not decompress the Excel worksheet.');return $content;};
        $shared=[];if(isset($files['xl/sharedStrings.xml'])){$xml=simplexml_load_string($readEntry('xl/sharedStrings.xml'));if($xml)foreach($xml->si as $si)$shared[]=(string)($si->t??implode('',array_map('strval',(array)$si->r->t)));}
        $sheetName=isset($files['xl/worksheets/sheet1.xml'])?'xl/worksheets/sheet1.xml':null;if(!$sheetName)throw new \RuntimeException('Excel workbook has no first worksheet.');$xml=simplexml_load_string($readEntry($sheetName));if(!$xml)throw new \RuntimeException('The Excel worksheet XML is invalid.');$rows=[];
        foreach($xml->sheetData->row??[] as $row){$values=[];foreach($row->c as $cell){$ref=(string)$cell['r'];preg_match('/^[A-Z]+/i',$ref,$m);$letters=strtoupper($m[0]??'A');$col=0;foreach(str_split($letters) as $letter)$col=$col*26+ord($letter)-64;$col--; $value=(string)($cell->v??'');if((string)$cell['t']==='s')$value=$shared[(int)$value]??'';elseif((string)$cell['t']==='inlineStr')$value=(string)($cell->is->t??'');$values[$col]=$value;}if($values){ksort($values);$max=max(array_keys($values));$line=array_fill(0,$max+1,'');foreach($values as $col=>$value)$line[$col]=$value;$rows[]=$line;}}
        return $rows;
    }

    private function normalizeHeader(mixed $header): string { $value=preg_replace('/^\xEF\xBB\xBF/','',trim((string)$header));return preg_replace('/[^a-z0-9]+/','_',strtolower((string)$value))?:''; }
    private function findColumn(array $headers,array $aliases): ?int { foreach($aliases as $alias)if(array_key_exists($alias,$headers))return (int)$headers[$alias];return null; }
    private function numberAt(array $row,?int $index): float { if($index===null)return 0.0;$raw=trim((string)($row[$index]??''));if($raw==='')return 0.0;$value=preg_replace('/[\s,\x{9F3}]/u','',str_ireplace('BDT','',$raw));if(!is_string($value)||!is_numeric($value)||(float)$value<0||!is_finite((float)$value))throw new \RuntimeException('Statement contains a non-numeric or negative COD or charge value.');return (float)$value; }
    private function postAmount(string $key): float { $v=trim((string)($_POST[$key]??'0'));if($v===''||!is_numeric($v)||(float)$v<0||(float)$v>999999999999)$this->fail('Enter a valid non-negative settlement amount.');return (float)$v; }
    private function nullableAmount(string $key): ?float { $v=trim((string)($_POST[$key]??''));if($v==='')return null;if(!is_numeric($v)||(float)$v<0||(float)$v>999999999999)$this->fail('Enter valid dispute amounts.');return (float)$v; }
    private function accountExists(int $businessId,mixed $accountId): bool { if($accountId===false||$accountId===null||(int)$accountId<1)return false;$q=$this->db->prepare('SELECT 1 FROM courier_accounts WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL');$q->execute(['id'=>$accountId,'business_id'=>$businessId]);return (bool)$q->fetchColumn(); }
    private function validDate(string $date): bool { if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date))return false;$p=explode('-',$date);return checkdate((int)$p[1],(int)$p[2],(int)$p[0]); }
    private function fail(string $message): never { $_SESSION['reconciliation_error']=$message;$this->redirectToReconciliation(); }
    private function redirectToReconciliation(): never { Response::redirect(Url::to('/courier-reconciliation')); }
}
