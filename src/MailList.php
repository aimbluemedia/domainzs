<?php
declare(strict_types=1);

namespace Domainzs;

use PDO;

/**
 * The mailing-list side of a member account: whether they're on the Kit list,
 * and the controls for pausing/leaving it.
 *
 * Rules:
 *  1. Nobody is pushed to Kit before they confirm their email — the push runs
 *     in verify.php, not signup.php (keeps bots/typos off the list).
 *  2. Unsubscribe is one-way (Kit's API can't revive a cancelled subscriber).
 *  3. Pause is the reversible one, built on tag membership, so it only works
 *     when a tag is configured.
 *  4. The member's wish is recorded LOCALLY FIRST, regardless of Kit being up,
 *     so an opt-out is never lost to an API outage.
 *
 * Local columns mirror Kit so pages render without an API call each.
 */
final class MailList
{
    /** Add the list columns to users, once. Self-migrating. */
    public static function ensureColumns(PDO $pdo): void
    {
        if (self::available($pdo)) {
            return;
        }
        try {
            $pdo->exec('ALTER TABLE users
                ADD COLUMN email_optout_at DATETIME DEFAULT NULL,
                ADD COLUMN email_paused_at DATETIME DEFAULT NULL,
                ADD COLUMN kit_synced_at   DATETIME DEFAULT NULL,
                ADD COLUMN kit_status      VARCHAR(32) DEFAULT NULL');
        } catch (\Throwable $e) {
            // ALTER refused — the site keeps working; status() reports unknown
            // and the Kit push is skipped rather than throwing.
        }
    }

    public static function available(PDO $pdo): bool
    {
        try {
            $pdo->query('SELECT email_optout_at FROM users LIMIT 1');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Local list state (no API call — safe on every page load).
     * @return array{optout:bool,paused:bool,synced:bool,state:string,since:?string}
     */
    public static function status(PDO $pdo, int $userId): array
    {
        $blank = ['optout' => false, 'paused' => false, 'synced' => false, 'state' => 'unknown', 'since' => null];
        try {
            $q = $pdo->prepare('SELECT email_optout_at, email_paused_at, kit_synced_at, kit_status FROM users WHERE id = ?');
            $q->execute([$userId]);
            $r = $q->fetch();
        } catch (\Throwable $e) {
            return $blank;
        }
        if (!$r) {
            return $blank;
        }
        return [
            'optout' => $r['email_optout_at'] !== null,
            'paused' => $r['email_paused_at'] !== null,
            'synced' => $r['kit_synced_at'] !== null,
            'state'  => (string) ($r['kit_status'] ?: 'unknown'),
            'since'  => $r['email_optout_at'] ?: null,
        ];
    }

    /**
     * Put a confirmed member on the list. Refuses if they've opted out.
     * @return array{0:bool,1:string}
     */
    public static function subscribe(PDO $pdo, int $userId, string $email, string $name = ''): array
    {
        $cfg = \kit_config();
        if (!Kit::hasKey($cfg)) {
            return [false, 'No Kit API key configured.'];
        }
        $st = self::status($pdo, $userId);
        if ($st['optout']) {
            return [false, 'This member has unsubscribed — not re-adding them.'];
        }
        [$ok, $msg] = Kit::subscribe($cfg, $email, $name);
        if ($ok) {
            self::mark($pdo, $userId, ['kit_synced_at' => date('Y-m-d H:i:s'), 'kit_status' => 'active', 'email_paused_at' => null]);
        } else {
            self::mark($pdo, $userId, ['kit_status' => 'sync_failed']);
            try { \set_setting('kit_last_error', date('M j, g:ia') . ' — signup push failed: ' . $msg); } catch (\Throwable $e) {}
        }
        return [$ok, $msg];
    }

    /** Pause a member's emails (reversible). @return array{0:bool,1:string} */
    public static function pause(PDO $pdo, int $userId, string $email): array
    {
        return self::setPaused($pdo, $userId, $email, true);
    }

    /** Resume a paused member. @return array{0:bool,1:string} */
    public static function resume(PDO $pdo, int $userId, string $email): array
    {
        if (self::status($pdo, $userId)['optout']) {
            return [false, 'This account has unsubscribed, which cannot be undone from here.'];
        }
        return self::setPaused($pdo, $userId, $email, false);
    }

    /** @return array{0:bool,1:string} */
    private static function setPaused(PDO $pdo, int $userId, string $email, bool $paused): array
    {
        $cfg = \kit_config();
        if (Kit::hasKey($cfg) && !Kit::canPause($cfg)) {
            return [false, 'Pausing is not set up yet (no Kit tag configured). You can unsubscribe instead.'];
        }
        // Record the wish first, regardless of Kit.
        self::mark($pdo, $userId, ['email_paused_at' => $paused ? date('Y-m-d H:i:s') : null]);
        if (!Kit::canPause($cfg)) {
            return [true, $paused ? 'Emails paused.' : 'Emails resumed.'];
        }
        [$ok, $msg] = Kit::setTag($cfg, $email, !$paused);
        if (!$ok) {
            self::mark($pdo, $userId, ['kit_status' => $paused ? 'pause_failed' : 'resume_failed']);
            try { \set_setting('kit_last_error', date('M j, g:ia') . ' — ' . ($paused ? 'pause' : 'resume') . ' failed: ' . $msg); } catch (\Throwable $e) {}
            return [false, $msg];
        }
        self::mark($pdo, $userId, ['kit_status' => $paused ? 'paused' : 'active']);
        return [true, $msg];
    }

    /**
     * Take a member off the list (one-way). Local flag is set even if Kit fails.
     * @return array{0:bool,1:string}
     */
    public static function unsubscribe(PDO $pdo, int $userId, string $email): array
    {
        self::mark($pdo, $userId, ['email_optout_at' => date('Y-m-d H:i:s'), 'kit_status' => 'cancelled']);
        $cfg = \kit_config();
        if (!Kit::hasKey($cfg)) {
            return [true, 'You have been unsubscribed.'];
        }
        [$ok, $msg] = Kit::unsubscribe($cfg, $email);
        if (!$ok) {
            self::mark($pdo, $userId, ['kit_status' => 'cancel_failed']);
            try { \set_setting('kit_last_error', date('M j, g:ia') . ' — unsubscribe failed: ' . $msg); } catch (\Throwable $e) {}
        }
        return [$ok, $msg];
    }

    /**
     * Push verified members who aren't on the list yet (for accounts created
     * before Kit existed). Skips unverified / opted-out / already-synced.
     * @return array{sent:int,failed:int,skipped:int,errors:array<int,string>}
     */
    public static function backfill(PDO $pdo, int $limit = 100): array
    {
        $out = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'errors' => []];
        $cfg = \kit_config();
        if (!Kit::hasKey($cfg)) {
            $out['errors'][] = 'No Kit API key configured.';
            return $out;
        }
        $sql = "SELECT id, email, username FROM users
                 WHERE role = 'member' AND email <> ''
                   AND email_optout_at IS NULL AND kit_synced_at IS NULL
                   AND email_verified_at IS NOT NULL
                 ORDER BY id LIMIT " . max(1, min(500, $limit));
        try {
            $rows = $pdo->query($sql)->fetchAll();
        } catch (\Throwable $e) {
            $out['errors'][] = 'Could not read members: ' . $e->getMessage();
            return $out;
        }
        foreach ($rows as $r) {
            [$ok, $msg] = Kit::subscribe($cfg, (string) $r['email'], (string) ($r['username'] ?? ''));
            if ($ok) {
                $out['sent']++;
                self::mark($pdo, (int) $r['id'], ['kit_synced_at' => date('Y-m-d H:i:s'), 'kit_status' => 'active']);
            } else {
                $out['failed']++;
                if (count($out['errors']) < 5) {
                    $out['errors'][] = $msg;
                }
            }
        }
        return $out;
    }

    /** @param array<string,?string> $cols */
    private static function mark(PDO $pdo, int $userId, array $cols): void
    {
        if ($cols === []) {
            return;
        }
        $set = implode(', ', array_map(static fn (string $c): string => $c . ' = ?', array_keys($cols)));
        try {
            $pdo->prepare('UPDATE users SET ' . $set . ' WHERE id = ?')->execute([...array_values($cols), $userId]);
        } catch (\Throwable $e) {
            // columns missing (ALTER refused) — nothing to record
        }
    }
}
