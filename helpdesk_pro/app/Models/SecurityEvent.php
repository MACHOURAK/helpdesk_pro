<?php
declare(strict_types=1);

namespace App\Models;

use App\Database;

final class SecurityEvent
{
    public static function record(?int $userId, string $eventType, string $severity, ?string $remoteAddress): void
    {
        if (!in_array($eventType, ['login_success', 'login_failed', 'logout'], true)) {
            throw new \InvalidArgumentException('Type d’événement de sécurité invalide.');
        }
        if (!in_array($severity, ['info', 'warning', 'critical'], true)) {
            throw new \InvalidArgumentException('Sévérité invalide.');
        }
        $ip = self::validatedIpAddress($remoteAddress);
        $statement = Database::connection()->prepare(
            'INSERT INTO security_events (user_id,event_type,severity,ip_address) VALUES (?,?,?,?)'
        );
        $statement->execute([$userId, $eventType, $severity, $ip]);
    }

    public static function validatedIpAddress(?string $remoteAddress): ?string
    {
        return $remoteAddress !== null && filter_var($remoteAddress, FILTER_VALIDATE_IP) !== false
            ? $remoteAddress
            : null;
    }

    public static function adminFeed(array $filters, int $page = 1): array
    {
        $activityWhere = [];
        $securityWhere = [];
        $activityParams = [];
        $securityParams = [];
        foreach (['from' => 'created_at>=', 'to' => 'created_at<'] as $key => $operator) {
            if (($filters[$key] ?? '') === '') {
                continue;
            }
            $value = $key === 'from'
                ? $filters[$key] . ' 00:00:00'
                : date('Y-m-d', strtotime($filters[$key] . ' +1 day')) . ' 00:00:00';
            $placeholder = $key === 'from' ? 'date_from' : 'date_to';
            $activityPlaceholder = 'activity_' . $placeholder;
            $securityPlaceholder = 'security_' . $placeholder;
            $activityWhere[] = 'a.' . $operator . ':' . $activityPlaceholder;
            $securityWhere[] = 's.' . $operator . ':' . $securityPlaceholder;
            $activityParams[$activityPlaceholder] = $value;
            $securityParams[$securityPlaceholder] = $value;
        }
        if (($filters['type'] ?? '') !== '') {
            $activityWhere[] = 'a.action=:activity_type';
            $securityWhere[] = 's.event_type=:security_type';
            $activityParams['activity_type'] = $filters['type'];
            $securityParams['security_type'] = $filters['type'];
        }
        if (($filters['severity'] ?? '') !== '') {
            $securityWhere[] = 's.severity=:severity';
            $activityWhere[] = '1=0';
            $securityParams['severity'] = $filters['severity'];
        }
        if (($filters['q'] ?? '') !== '') {
            $activityWhere[] = '(a.action LIKE :activity_query OR a.details LIKE :activity_details OR u.name LIKE :activity_user)';
            $securityWhere[] = '(s.event_type LIKE :security_type_query OR s.ip_address LIKE :security_ip OR u.name LIKE :security_user)';
            $query = '%' . $filters['q'] . '%';
            $activityParams += ['activity_query' => $query, 'activity_details' => $query, 'activity_user' => $query];
            $securityParams += ['security_type_query' => $query, 'security_ip' => $query, 'security_user' => $query];
        }
        $activitySql = $activityWhere ? ' WHERE ' . implode(' AND ', $activityWhere) : '';
        $securitySql = $securityWhere ? ' WHERE ' . implode(' AND ', $securityWhere) : '';
        $pdo = Database::connection();
        $countSql = 'SELECT (SELECT COUNT(*) FROM activity_log a LEFT JOIN users u ON u.id=a.user_id' . $activitySql . ')
                   + (SELECT COUNT(*) FROM security_events s LEFT JOIN users u ON u.id=s.user_id' . $securitySql . ')';
        $count = $pdo->prepare($countSql);
        $count->execute($activityParams + $securityParams);
        $total = (int) $count->fetchColumn();

        $limit = 20;
        $pages = max(1, (int) ceil($total / $limit));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $limit;
        $sql = 'SELECT * FROM (
                    SELECT a.id,\'activity\' source,a.action event_type,NULL severity,
                           a.details, a.user_id,u.name actor_name,NULL ip_address,a.created_at
                    FROM activity_log a LEFT JOIN users u ON u.id=a.user_id' . $activitySql . '
                    UNION ALL
                    SELECT s.id,\'security\' source,s.event_type,s.severity,
                           NULL details,s.user_id,u.name actor_name,s.ip_address,s.created_at
                    FROM security_events s LEFT JOIN users u ON u.id=s.user_id' . $securitySql . '
                ) combined_events
                ORDER BY created_at DESC,id DESC
                LIMIT ' . $limit . ' OFFSET ' . $offset;
        $statement = $pdo->prepare($sql);
        $statement->execute($activityParams + $securityParams);
        return [
            'items' => $statement->fetchAll(),
            'total' => $total,
            'pages' => $pages,
        ];
    }

    public static function repeatedFailures(int $minutes = 15, int $threshold = 5): array
    {
        $minutes = max(1, min($minutes, 1440));
        $threshold = max(2, min($threshold, 100));
        $statement = Database::connection()->query(
            "SELECT ip_address,COUNT(*) failure_count,MAX(created_at) last_seen
             FROM security_events
             WHERE event_type='login_failed'
               AND ip_address IS NOT NULL
               AND created_at>=DATE_SUB(NOW(),INTERVAL {$minutes} MINUTE)
             GROUP BY ip_address
             HAVING COUNT(*) >= {$threshold}
             ORDER BY failure_count DESC,last_seen DESC
             LIMIT 20"
        );
        return $statement->fetchAll();
    }
}
