<?php
declare(strict_types=1);

namespace Domainzs;

/**
 * Kit (formerly ConvertKit) V4 subscriber client.
 *
 * Pushes confirmed members onto the Kit mailing list and applies a configured
 * tag, so Kit broadcasts/automations can target them. Authenticated with an
 * X-Kit-Api-Key header (a V4 key from Kit → Settings → Developer).
 *
 * Design constraints baked in (verified against Kit's V4 docs):
 *   - POST /v4/subscribers is an upsert but CANNOT change subscriber state, so
 *     it never revives someone who unsubscribed.
 *   - Unsubscribe is one-way and consent-revoking; nothing here undoes it.
 *   - The only reversible lever is TAG membership, so "pause" = remove the tag,
 *     "resume" = add it back. The subscriber stays active at Kit throughout.
 */
final class Kit
{
    private const BASE    = 'https://api.kit.com/v4';
    private const TIMEOUT = 20;

    /** Last transport/API error, for the admin Settings page. */
    public static string $lastError = '';

    /** Is there a V4 key to talk to Kit with? */
    public static function hasKey(array $cfg): bool
    {
        return trim((string) ($cfg['api_key'] ?? '')) !== '';
    }

    /** Is the integration switched on AND keyed? */
    public static function enabled(array $cfg): bool
    {
        return !empty($cfg['enabled']) && self::hasKey($cfg);
    }

    /** Can a pause work? Only if a tag is configured (that's what we toggle). */
    public static function canPause(array $cfg): bool
    {
        return self::hasKey($cfg) && (int) ($cfg['tag_id'] ?? 0) > 0;
    }

    private static function base(array $cfg): string
    {
        $url = rtrim(trim((string) ($cfg['endpoint'] ?? '')), '/');
        return $url !== '' ? $url : self::BASE;
    }

    /**
     * Add an address to the list and apply the configured tag.
     * Upsert — safe to call twice. Cannot revive an unsubscribed address.
     *
     * @return array{0:bool,1:string,2:?int} [ok, message, subscriber id]
     */
    public static function subscribe(array $cfg, string $email, string $firstName = ''): array
    {
        $email = trim($email);
        if ($email === '') {
            self::$lastError = 'No email address to subscribe.';
            return [false, self::$lastError, null];
        }

        $payload = ['email_address' => $email, 'state' => 'active'];
        if (trim($firstName) !== '') {
            $payload['first_name'] = trim($firstName);
        }

        [$ok, $msg, $json] = self::call($cfg, 'POST', self::base($cfg) . '/subscribers', $payload);
        if (!$ok) {
            return [false, $msg, null];
        }

        $id    = isset($json['subscriber']['id']) ? (int) $json['subscriber']['id'] : null;
        $state = (string) ($json['subscriber']['state'] ?? '');

        // Tagging is a second call and needs the id; a tag failure doesn't undo the subscribe.
        $tag = (int) ($cfg['tag_id'] ?? 0);
        if ($id !== null && $tag > 0) {
            [$tok, $tmsg] = self::call($cfg, 'POST', self::base($cfg) . '/tags/' . $tag . '/subscribers/' . $id, []);
            if (!$tok) {
                return [true, 'Subscribed, but tagging failed: ' . $tmsg, $id];
            }
        }

        if ($state !== '' && $state !== 'active') {
            return [true, 'Kit holds this address as "' . $state . '" — on the list, but not receiving email.', $id];
        }
        return [true, 'Subscribed to Kit.', $id];
    }

    /**
     * Look someone up by address, in ANY state (status=all — the default is
     * active only, which would read a cancelled subscriber as absent).
     *
     * @return array{0:bool,1:string,2:?array{id:int,state:string}}
     */
    public static function findSubscriber(array $cfg, string $email): array
    {
        $email = trim($email);
        $url = self::base($cfg) . '/subscribers?status=all&email_address=' . rawurlencode($email);
        [$ok, $msg, $json] = self::call($cfg, 'GET', $url, null);
        if (!$ok) {
            return [false, $msg, null];
        }
        foreach ((is_array($json['subscribers'] ?? null) ? $json['subscribers'] : []) as $r) {
            if (is_array($r) && strcasecmp((string) ($r['email_address'] ?? ''), $email) === 0) {
                return [true, 'Found.', ['id' => (int) ($r['id'] ?? 0), 'state' => (string) ($r['state'] ?? '')]];
            }
        }
        return [true, 'Not on the Kit list.', null];
    }

    /** Add or remove the configured tag for one address (pause/resume). @return array{0:bool,1:string} */
    public static function setTag(array $cfg, string $email, bool $on): array
    {
        $tag = (int) ($cfg['tag_id'] ?? 0);
        if ($tag <= 0) {
            return [false, 'No Kit tag is configured, so there is nothing to pause.'];
        }
        [$ok, $msg, $sub] = self::findSubscriber($cfg, $email);
        if (!$ok) {
            return [false, $msg];
        }
        if ($sub === null) {
            return [false, 'Not on the Kit list.'];
        }
        [$ok2, $msg2] = self::call(
            $cfg,
            $on ? 'POST' : 'DELETE',
            self::base($cfg) . '/tags/' . $tag . '/subscribers/' . $sub['id'],
            $on ? [] : null
        );
        return $ok2 ? [true, $on ? 'Emails resumed.' : 'Emails paused.'] : [false, $msg2];
    }

    /** Take someone off the list — one-way, consent-revoking. @return array{0:bool,1:string} */
    public static function unsubscribe(array $cfg, string $email): array
    {
        [$ok, $msg, $sub] = self::findSubscriber($cfg, $email);
        if (!$ok) {
            return [false, $msg];
        }
        if ($sub === null) {
            return [true, 'Not on the Kit list — nothing to unsubscribe.'];
        }
        if ($sub['state'] === 'cancelled') {
            return [true, 'Already unsubscribed at Kit.'];
        }
        [$ok2, $msg2] = self::call($cfg, 'POST', self::base($cfg) . '/subscribers/' . $sub['id'] . '/unsubscribe', []);
        return $ok2 ? [true, 'Unsubscribed at Kit.'] : [false, $msg2];
    }

    /**
     * Every tag on the account, with its id (Kit's UI hides tag IDs).
     * @return array{0:bool,1:string,2:array<int,array{id:int,name:string}>}
     */
    public static function tags(array $cfg): array
    {
        [$ok, $msg, $json] = self::call($cfg, 'GET', self::base($cfg) . '/tags', null);
        if (!$ok) {
            return [false, $msg, []];
        }
        $out = [];
        foreach ((is_array($json['tags'] ?? null) ? $json['tags'] : []) as $t) {
            if (is_array($t) && isset($t['id'])) {
                $out[] = ['id' => (int) $t['id'], 'name' => (string) ($t['name'] ?? '')];
            }
        }
        return [true, count($out) . ' tag' . (count($out) === 1 ? '' : 's') . ' found.', $out];
    }

    /** Does the saved key work? Lists tags (harmless) rather than creating anything. @return array{0:bool,1:string} */
    public static function testConnection(array $cfg): array
    {
        if (!self::hasKey($cfg)) {
            return [false, 'No API key saved.'];
        }
        [$code, $raw, $err] = self::http('GET', self::base($cfg) . '/tags?per_page=1', trim((string) $cfg['api_key']), null);
        if ($err !== '') {
            return [false, 'Could not reach Kit: ' . $err];
        }
        if ($code === 401) {
            return [false, 'Kit rejected that API key (HTTP 401). Use a V4 key from Kit → Settings → Developer.'];
        }
        if ($code >= 400) {
            return [false, 'Kit returned HTTP ' . $code . ': ' . self::errorText($raw)];
        }
        return [true, 'Connected. Kit accepted the key.'];
    }

    /**
     * Create a Kit broadcast from recap HTML.
     *
     * Draft vs send is governed ENTIRELY by send_at:
     *   - broadcast mode 0 → send_at null → saved as a DRAFT (review in Kit).
     *   - broadcast mode 1 → send_at now + delay minutes → SENT to the tagged
     *     subscribers (delay 0 = immediately, 15 = in 15 minutes).
     *
     * @return array{0:bool,1:string,2:?int} [ok, message, broadcast id]
     */
    public static function broadcast(array $cfg, string $subject, string $html, string $preview = ''): array
    {
        if (!self::hasKey($cfg)) {
            return [false, 'No Kit API key configured.', null];
        }
        if (trim($subject) === '' || trim($html) === '') {
            return [false, 'Nothing to broadcast.', null];
        }

        // Kit refuses to SEND a broadcast with no unsubscribe link in the body.
        if (!str_contains($html, '{{ unsubscribe_url }}')) {
            $html .= '<p style="font:12px -apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#9aa4b2;'
                   . 'text-align:center;margin:28px 0 0"><a href="{{ unsubscribe_url }}" style="color:#9aa4b2">Unsubscribe</a><br>{{ address }}</p>';
        }

        $send  = (int) ($cfg['broadcast'] ?? 0) === 1;
        $delay = max(0, (int) ($cfg['send_after_minutes'] ?? 0));

        $payload = [
            'content'           => $html,
            'subject'           => trim($subject),
            'description'       => 'domainzs daily recap — ' . date('M j, Y'),
            'public'            => false,
            'published_at'      => date('c'),
            'subscriber_filter' => self::filter($cfg),
            // THE lever: null = draft, a timestamp = send/schedule.
            'send_at'           => $send ? date('c', time() + $delay * 60) : null,
        ];
        if (trim($preview) !== '') {
            $payload['preview_text'] = mb_substr(trim($preview), 0, 140);
        }
        if (trim((string) ($cfg['from_email'] ?? '')) !== '') {
            $payload['email_address'] = trim((string) $cfg['from_email']);
        }

        [$ok, $msg, $json] = self::call($cfg, 'POST', self::base($cfg) . '/broadcasts', $payload);
        if (!$ok) {
            return [false, $msg, null];
        }
        $id = isset($json['broadcast']['id']) ? (int) $json['broadcast']['id'] : null;
        $what = $send
            ? ($delay > 0 ? "Scheduled to send in {$delay} min" : 'Sending now')
            : 'Saved as a draft';
        return [true, $what . ' in Kit' . ($id ? " (#{$id})" : '') . '.', $id];
    }

    /** One filter group targeting the configured tag; null = whole list. */
    private static function filter(array $cfg): ?array
    {
        $tag = (int) ($cfg['tag_id'] ?? 0);
        if ($tag <= 0) {
            return null;
        }
        return [['all' => [['type' => 'tag', 'ids' => [$tag]]], 'any' => null, 'none' => null]];
    }

    // ------------------------------------------------------------------ guts

    /**
     * One Kit API call, returning the decoded body.
     * @return array{0:bool,1:string,2:array<string,mixed>}
     */
    private static function call(array $cfg, string $method, string $url, ?array $payload): array
    {
        // An empty PHP array encodes as [], which Kit rejects where it wants an
        // object. The tag endpoint is documented as taking exactly {}.
        $body = $payload === null
            ? null
            : json_encode($payload === [] ? new \stdClass() : $payload, JSON_UNESCAPED_SLASHES);

        [$code, $raw, $err] = self::http($method, $url, trim((string) ($cfg['api_key'] ?? '')), $body);
        if ($err !== '') {
            self::$lastError = 'Could not reach Kit: ' . $err;
            return [false, self::$lastError, []];
        }
        if ($code >= 400) {
            self::$lastError = 'Kit returned HTTP ' . $code . ': ' . self::errorText($raw);
            return [false, self::$lastError, []];
        }
        self::$lastError = '';
        $json = json_decode((string) $raw, true);
        return [true, 'OK', is_array($json) ? $json : []];
    }

    /** @return array{0:int,1:string,2:string} [http code, body, transport error] */
    private static function http(string $method, string $url, string $key, ?string $body): array
    {
        $ch = curl_init($url);
        $headers = ['X-Kit-Api-Key: ' . $key, 'Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        return [$code, $raw === false ? '' : (string) $raw, $raw === false ? ($err ?: 'unknown cURL error') : ''];
    }

    /** Pull something readable out of a Kit error body. */
    private static function errorText(string $raw): string
    {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            if (!empty($json['errors']) && is_array($json['errors'])) {
                return implode('; ', array_map('strval', $json['errors']));
            }
            foreach (['error', 'message'] as $k) {
                if (!empty($json[$k]) && is_string($json[$k])) {
                    return $json[$k];
                }
            }
        }
        $raw = trim($raw);
        return $raw === '' ? '(empty response)' : mb_substr($raw, 0, 300);
    }
}
