<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class ActivityLogger
{
    private static ?string $currentRequestId = null;

    public static function record(
        PDO $db,
        int $businessId,
        ?int $actorUserId,
        string $eventKey,
        string $summary,
        ?string $subjectType = null,
        int|string|null $subjectId = null,
        array $metadata = [],
        ?string $requestId = null
    ): void {
        if (!$db->inTransaction()) {
            throw new \LogicException('Activity records must be saved in the same transaction as the action.');
        }
        $membershipId = null;
        if ($actorUserId !== null) {
            $membership = $db->prepare('SELECT id FROM business_users WHERE business_id=:business_id AND user_id=:user_id LIMIT 1');
            $membership->execute(['business_id'=>$businessId,'user_id'=>$actorUserId]);
            $value = $membership->fetchColumn();
            $membershipId = $value === false ? null : (int)$value;
        }
        $ip = filter_var($_SERVER['REMOTE_ADDR'] ?? null, FILTER_VALIDATE_IP) ?: null;
        $agent = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null;
        if ($requestId === null) {
            self::$currentRequestId ??= sprintf('%s-%s-%s-%s-%s', bin2hex(random_bytes(4)),bin2hex(random_bytes(2)),bin2hex(random_bytes(2)),bin2hex(random_bytes(2)),bin2hex(random_bytes(6)));
            $requestId = self::$currentRequestId;
        }
        $statement = $db->prepare('INSERT INTO business_activity_logs
            (business_id,actor_user_id,actor_membership_id,event_key,subject_type,subject_id,summary,metadata_json,request_id,ip_address,user_agent)
            VALUES (:business_id,:actor_user_id,:actor_membership_id,:event_key,:subject_type,:subject_id,:summary,:metadata_json,:request_id,:ip_address,:user_agent)');
        $statement->execute([
            'business_id'=>$businessId,
            'actor_user_id'=>$actorUserId,
            'actor_membership_id'=>$membershipId,
            'event_key'=>$eventKey,
            'subject_type'=>$subjectType,
            'subject_id'=>$subjectId === null ? null : (string)$subjectId,
            'summary'=>mb_substr($summary,0,255,'UTF-8'),
            'metadata_json'=>$metadata === [] ? null : json_encode($metadata,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
            'request_id'=>$requestId,
            'ip_address'=>$ip,
            'user_agent'=>$agent,
        ]);
    }
}
