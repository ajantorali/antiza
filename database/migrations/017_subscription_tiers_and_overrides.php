<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('CREATE TABLE business_subscription_overrides (
        business_id BIGINT UNSIGNED NOT NULL,
        monthly_order_limit INT UNSIGNED NULL,
        staff_create_allowed TINYINT(1) NULL,
        reason VARCHAR(500) NOT NULL,
        updated_by_admin BIGINT UNSIGNED NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (business_id),
        CONSTRAINT fk_business_subscription_override_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
        CONSTRAINT fk_business_subscription_override_admin FOREIGN KEY (updated_by_admin) REFERENCES platform_super_admins(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $db->exec('CREATE TABLE business_user_permission_overrides (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        business_id BIGINT UNSIGNED NOT NULL,
        membership_id BIGINT UNSIGNED NOT NULL,
        permission_id BIGINT UNSIGNED NOT NULL,
        effect ENUM("allow","deny") NOT NULL,
        reason VARCHAR(500) NOT NULL,
        granted_by_admin BIGINT UNSIGNED NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_business_member_permission_override (membership_id,permission_id),
        KEY idx_permission_override_business (business_id),
        CONSTRAINT fk_permission_override_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
        CONSTRAINT fk_permission_override_membership FOREIGN KEY (membership_id) REFERENCES business_users(id) ON DELETE CASCADE,
        CONSTRAINT fk_permission_override_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE,
        CONSTRAINT fk_permission_override_admin FOREIGN KEY (granted_by_admin) REFERENCES platform_super_admins(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $db->exec('CREATE TABLE subscription_change_requests (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        business_id BIGINT UNSIGNED NOT NULL,
        requested_by BIGINT UNSIGNED NOT NULL,
        requested_plan_id BIGINT UNSIGNED NOT NULL,
        note VARCHAR(500) NULL,
        status ENUM("pending","approved","rejected","cancelled") NOT NULL DEFAULT "pending",
        reviewed_by_admin BIGINT UNSIGNED NULL,
        reviewed_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_subscription_request_business (business_id,status,created_at),
        CONSTRAINT fk_subscription_request_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
        CONSTRAINT fk_subscription_request_user FOREIGN KEY (requested_by) REFERENCES users(id),
        CONSTRAINT fk_subscription_request_plan FOREIGN KEY (requested_plan_id) REFERENCES subscription_plans(id),
        CONSTRAINT fk_subscription_request_admin FOREIGN KEY (reviewed_by_admin) REFERENCES platform_super_admins(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $plans = [
        ['Basic','basic',0,50,0],
        ['Starter','starter',500,500,1],
        ['Standard','standard',1000,1500,3],
        ['Premium','premium',2000,2500,8],
        ['Gold','gold',5000,7000,20],
        ['Enterprise','enterprise',10000,null,null],
    ];
    $save = $db->prepare('INSERT INTO subscription_plans (name,slug,price_monthly,price_yearly,limits_json,status) VALUES (:name,:slug,:monthly,:yearly,:limits,"active") ON DUPLICATE KEY UPDATE name=VALUES(name),price_monthly=VALUES(price_monthly),price_yearly=VALUES(price_yearly),limits_json=VALUES(limits_json),status="active"');
    foreach ($plans as [$name,$slug,$monthly,$orders,$staffLimit]) {
        $save->execute(['name'=>$name,'slug'=>$slug,'monthly'=>$monthly,'yearly'=>$monthly*12,'limits'=>json_encode(['monthly_orders'=>$orders,'staff_limit'=>$staffLimit,'staff_create'=>$staffLimit===null||$staffLimit>0,'full_features'=>$slug==='enterprise'],JSON_THROW_ON_ERROR)]);
    }
    $db->exec('UPDATE subscriptions s JOIN subscription_plans old_plan ON old_plan.id=s.plan_id JOIN subscription_plans new_plan ON new_plan.slug=CASE old_plan.slug WHEN "free" THEN "basic" WHEN "business" THEN "standard" WHEN "enterprise" THEN "gold" ELSE old_plan.slug END SET s.plan_id=new_plan.id WHERE old_plan.slug IN ("free","starter","business","enterprise")');
    $db->exec('UPDATE subscription_plans SET status="inactive" WHERE slug IN ("free","business")');
    $db->exec('INSERT INTO subscriptions (business_id,plan_id,status,starts_at) SELECT b.id,p.id,"active",UTC_TIMESTAMP() FROM businesses b JOIN subscription_plans p ON p.slug="basic" LEFT JOIN subscriptions s ON s.business_id=b.id WHERE s.id IS NULL');
};
