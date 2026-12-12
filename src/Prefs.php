<?php
declare(strict_types=1);

namespace Domainzs;

use PDO;

/**
 * Per-member preferences & activation state (onboarding answers, email
 * preferences, Getting-Started checklist state, welcome-bonus timestamps).
 *
 * Backed by the self-creating member_prefs table (one row per user). All reads
 * return a fully-defaulted row so callers never have to null-check, and JSON
 * columns come back as PHP arrays.
 */
final class Prefs
{
    /** Columns we allow set() to write, and whether each is a JSON array. */
    private const JSON_FIELDS   = ['goals', 'interests', 'email_prefs'];
    private const SCALAR_FIELDS = [
        'budget', 'onboarding_step', 'onboarding_done', 'onboarding_skipped',
        'checklist_dismissed', 'drops_viewed', 'bonus_started_at', 'bonus_expires_at',
    ];

    public static function ensureTable(PDO $pdo): void
    {
        try {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS member_prefs (
                    user_id             INT UNSIGNED NOT NULL,
                    goals               TEXT        NULL,
                    interests           TEXT        NULL,
                    budget              VARCHAR(40) NULL,
                    email_prefs         TEXT        NULL,
                    onboarding_step     TINYINT UNSIGNED NOT NULL DEFAULT 0,
                    onboarding_done     TINYINT(1)  NOT NULL DEFAULT 0,
                    onboarding_skipped  TINYINT(1)  NOT NULL DEFAULT 0,
                    checklist_dismissed TINYINT(1)  NOT NULL DEFAULT 0,
                    drops_viewed        TINYINT(1)  NOT NULL DEFAULT 0,
                    bonus_started_at    DATETIME    NULL,
                    bonus_expires_at    DATETIME    NULL,
                    updated_at          TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            );
        } catch (\Throwable $e) {
            // surfaced by later queries
        }
    }

    /** @return array fully-defaulted prefs row (JSON fields decoded to arrays). */
    public static function get(PDO $pdo, int $uid): array
    {
        self::ensureTable($pdo);
        $defaults = [
            'goals' => [], 'interests' => [], 'budget' => '', 'email_prefs' => [],
            'onboarding_step' => 0, 'onboarding_done' => 0, 'onboarding_skipped' => 0,
            'checklist_dismissed' => 0, 'drops_viewed' => 0,
            'bonus_started_at' => null, 'bonus_expires_at' => null,
        ];
        try {
            $stmt = $pdo->prepare('SELECT * FROM member_prefs WHERE user_id = ?');
            $stmt->execute([$uid]);
            $row = $stmt->fetch();
        } catch (\Throwable $e) {
            $row = false;
        }
        if (!$row) {
            return $defaults;
        }
        foreach (self::JSON_FIELDS as $f) {
            $row[$f] = $row[$f] ? (json_decode((string)$row[$f], true) ?: []) : [];
        }
        foreach (['onboarding_step', 'onboarding_done', 'onboarding_skipped', 'checklist_dismissed', 'drops_viewed'] as $f) {
            $row[$f] = (int)($row[$f] ?? 0);
        }
        return array_merge($defaults, $row);
    }

    /** Upsert a whitelisted set of fields for a user. */
    public static function set(PDO $pdo, int $uid, array $fields): void
    {
        self::ensureTable($pdo);
        $cols = [];
        $vals = [];
        foreach ($fields as $k => $v) {
            if (in_array($k, self::JSON_FIELDS, true)) {
                $cols[$k] = is_string($v) ? $v : json_encode(array_values((array)$v), JSON_UNESCAPED_SLASHES);
            } elseif (in_array($k, self::SCALAR_FIELDS, true)) {
                $cols[$k] = $v;
            }
        }
        if (!$cols) {
            return;
        }
        $names   = array_keys($cols);
        $place   = implode(', ', array_fill(0, count($names), '?'));
        $updates = implode(', ', array_map(fn ($c) => "$c = VALUES($c)", $names));
        $sql = 'INSERT INTO member_prefs (user_id, ' . implode(', ', $names) . ') VALUES (?, ' . $place . ')'
             . ' ON DUPLICATE KEY UPDATE ' . $updates;
        $pdo->prepare($sql)->execute(array_merge([$uid], array_values($cols)));
    }
}
