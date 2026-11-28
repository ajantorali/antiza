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
use Throwable;

final class ChannelsController extends Controller
{
    public function index(): void
    {
        $context=$this->context();$businessId=(int)$context['business']['id'];
        $channels=$this->db->prepare('SELECT c.id,c.name,c.status,c.created_at,COUNT(DISTINCT s.id) AS source_count,(SELECT COUNT(*) FROM orders o WHERE o.business_id=c.business_id AND o.channel_id=c.id AND o.deleted_at IS NULL) AS order_count,(SELECT COALESCE(SUM(o.total),0) FROM orders o WHERE o.business_id=c.business_id AND o.channel_id=c.id AND o.deleted_at IS NULL) AS order_total FROM sales_channels c LEFT JOIN sales_channel_sources s ON s.business_id=c.business_id AND s.channel_id=c.id WHERE c.business_id=:business_id GROUP BY c.id,c.name,c.status,c.created_at ORDER BY c.name');$channels->execute(['business_id'=>$businessId]);$channelRows=$channels->fetchAll(PDO::FETCH_ASSOC);
        $sources=$this->db->prepare('SELECT s.id,s.channel_id,s.name,s.status,(SELECT COUNT(*) FROM orders o WHERE o.business_id=s.business_id AND o.source_id=s.id AND o.deleted_at IS NULL) AS order_count FROM sales_channel_sources s WHERE s.business_id=:business_id ORDER BY s.channel_id,s.name');$sources->execute(['business_id'=>$businessId]);$sourceRows=[];foreach($sources->fetchAll(PDO::FETCH_ASSOC) as $row)$sourceRows[(int)$row['channel_id']][]=$row;
        $this->render('operations/channels',['business'=>$context['business'],'authenticated'=>true,'activeNav'=>'channels','channels'=>$channelRows,'sources'=>$sourceRows,'channelSummary'=>SubscriptionService::summary($this->db,$businessId),'success'=>$_SESSION['channel_success']??'','error'=>$_SESSION['channel_error']??'']);unset($_SESSION['channel_success'],$_SESSION['channel_error']);
    }

    public function saveChannel(): void
    {
        $ctx=$this->context();$id=filter_var($_POST['channel_id']??null,FILTER_VALIDATE_INT);$name=trim((string)($_POST['name']??''));if(!Csrf::valid($_POST['_csrf_token']??null))$this->fail('Your session expired.');if(mb_strlen($name)<2||mb_strlen($name)>120||($id!==false&&$id!==null&&$id<1))$this->fail('Enter a channel name between 2 and 120 characters.');$businessId=(int)$ctx['business']['id'];
        $this->transaction(function()use($ctx,$businessId,$id,$name):void{if($id!==false&&$id!==null){$q=$this->db->prepare('UPDATE sales_channels SET name=:name WHERE id=:id AND business_id=:business_id');$q->execute(['name'=>$name,'id'=>$id,'business_id'=>$businessId]);if($q->rowCount()===0){$check=$this->db->prepare('SELECT id FROM sales_channels WHERE id=:id AND business_id=:business_id');$check->execute(['id'=>$id,'business_id'=>$businessId]);if(!$check->fetchColumn())throw new RuntimeException('Channel not found in this workspace.');}$channelId=(int)$id;$event='channel.updated';}else{SubscriptionService::assertCanCreateSalesChannel($this->db,$businessId);$this->db->prepare('INSERT INTO sales_channels (business_id,name,created_by) VALUES (:business_id,:name,:created_by)')->execute(['business_id'=>$businessId,'name'=>$name,'created_by'=>$ctx['user_id']]);$channelId=(int)$this->db->lastInsertId();$event='channel.created';}ActivityLogger::record($this->db,$businessId,(int)$ctx['user_id'],$event,'Saved channel '.$name,'sales_channel',$channelId,['name'=>$name]);});$this->success('Channel saved.');
    }

    public function toggleChannel(): void
    {
        $ctx=$this->context();if(!Csrf::valid($_POST['_csrf_token']??null))$this->fail('Your session expired.');$id=filter_var($_POST['channel_id']??null,FILTER_VALIDATE_INT);if($id===false||$id<1)$this->fail('Choose a valid channel.');$businessId=(int)$ctx['business']['id'];$this->transaction(function()use($ctx,$businessId,$id):void{$businessLock=$this->db->prepare('SELECT id FROM businesses WHERE id=:business_id FOR UPDATE');$businessLock->execute(['business_id'=>$businessId]);if(!$businessLock->fetchColumn())throw new RuntimeException('Workspace not found.');$q=$this->db->prepare('SELECT name,status FROM sales_channels WHERE id=:id AND business_id=:business_id FOR UPDATE');$q->execute(['id'=>$id,'business_id'=>$businessId]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)throw new RuntimeException('Channel not found.');$status=$row['status']==='active'?'inactive':'active';if($status==='active')SubscriptionService::assertCanCreateSalesChannel($this->db,$businessId);$this->db->prepare('UPDATE sales_channels SET status=:status WHERE id=:id AND business_id=:business_id')->execute(['status'=>$status,'id'=>$id,'business_id'=>$businessId]);ActivityLogger::record($this->db,$businessId,(int)$ctx['user_id'],'channel.status_changed','Set channel '.$row['name'].' to '.$status,'sales_channel',$id,['status'=>$status]);});$this->success('Channel status updated.');
    }

    public function saveSource(): void
    {
        $ctx=$this->context();if(!Csrf::valid($_POST['_csrf_token']??null))$this->fail('Your session expired.');$businessId=(int)$ctx['business']['id'];$channelId=filter_var($_POST['channel_id']??null,FILTER_VALIDATE_INT);$sourceId=filter_var($_POST['source_id']??null,FILTER_VALIDATE_INT);$name=trim((string)($_POST['name']??''));if($channelId===false||$channelId<1||mb_strlen($name)<2||mb_strlen($name)>120||($sourceId!==false&&$sourceId!==null&&$sourceId<1))$this->fail('Enter a valid source name and channel.');
        $this->transaction(function()use($ctx,$businessId,$channelId,$sourceId,$name):void{$check=$this->db->prepare('SELECT id FROM sales_channels WHERE id=:channel_id AND business_id=:business_id');$check->execute(['channel_id'=>$channelId,'business_id'=>$businessId]);if(!$check->fetchColumn())throw new RuntimeException('Choose a channel in this workspace.');if($sourceId!==false&&$sourceId!==null){$save=$this->db->prepare('UPDATE sales_channel_sources SET channel_id=:channel_id,name=:name WHERE id=:source_id AND business_id=:business_id');$save->execute(['channel_id'=>$channelId,'name'=>$name,'source_id'=>$sourceId,'business_id'=>$businessId]);if($save->rowCount()===0){$verify=$this->db->prepare('SELECT id FROM sales_channel_sources WHERE id=:source_id AND business_id=:business_id');$verify->execute(['source_id'=>$sourceId,'business_id'=>$businessId]);if(!$verify->fetchColumn())throw new RuntimeException('Source not found in this workspace.');}$id=(int)$sourceId;$event='channel.source_updated';}else{$this->db->prepare('INSERT INTO sales_channel_sources (business_id,channel_id,name,created_by) VALUES (:business_id,:channel_id,:name,:created_by)')->execute(['business_id'=>$businessId,'channel_id'=>$channelId,'name'=>$name,'created_by'=>$ctx['user_id']]);$id=(int)$this->db->lastInsertId();$event='channel.source_created';}ActivityLogger::record($this->db,$businessId,(int)$ctx['user_id'],$event,'Saved source '.$name,'sales_channel_source',$id,['channel_id'=>$channelId,'name'=>$name]);});$this->success('Source saved.');
    }

    public function toggleSource(): void
    {
        $ctx=$this->context();if(!Csrf::valid($_POST['_csrf_token']??null))$this->fail('Your session expired.');$id=filter_var($_POST['source_id']??null,FILTER_VALIDATE_INT);if($id===false||$id<1)$this->fail('Choose a valid source.');$businessId=(int)$ctx['business']['id'];$this->transaction(function()use($ctx,$businessId,$id):void{$q=$this->db->prepare('SELECT name,status FROM sales_channel_sources WHERE id=:id AND business_id=:business_id FOR UPDATE');$q->execute(['id'=>$id,'business_id'=>$businessId]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)throw new RuntimeException('Source not found.');$status=$row['status']==='active'?'inactive':'active';$this->db->prepare('UPDATE sales_channel_sources SET status=:status WHERE id=:id AND business_id=:business_id')->execute(['status'=>$status,'id'=>$id,'business_id'=>$businessId]);ActivityLogger::record($this->db,$businessId,(int)$ctx['user_id'],'channel.source_status_changed','Set source '.$row['name'].' to '.$status,'sales_channel_source',$id,['status'=>$status]);});$this->success('Source status updated.');
    }

    private function context():array{$userId=$this->requireUser();$business=$this->tenant->requireBusiness($userId);$this->requirePermission($business,'channels.manage');return ['user_id'=>$userId,'business'=>$business];}
    private function transaction(callable $fn):void{try{$this->db->beginTransaction();$fn();$this->db->commit();}catch(Throwable $error){if($this->db->inTransaction())$this->db->rollBack();if($error instanceof RuntimeException)$this->fail($error->getMessage());if($error instanceof \PDOException&&$error->getCode()==='23000')$this->fail('This channel/source name already exists in this group.');throw $error;}}
    private function success(string $message):never{$_SESSION['channel_success']=$message;Response::redirect(Url::to('/channels'));}
    private function fail(string $message):never{$_SESSION['channel_error']=$message;Response::redirect(Url::to('/channels'));}
}
