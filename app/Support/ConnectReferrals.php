<?php

namespace App\Support;

use Carbon\Carbon;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

// Referrals from FPM Connect for the app: view, comment, transfer, status, create/edit/files (2026-12-07). Nothing is stored here. FPM Connect applies
// the real permission and department rules; this class forwards and hands the app only the fields the screens show.
// Times FPM Connect sends in UTC are turned into Beirut time here, so every phone shows the same clock.
class ConnectReferrals extends ConnectReader
{
    const ABILITY = 'referrals:read';
    const CACHE_PREFIX = 'connect_pass_ref_';

    /** @param string $scope 'all' or 'my' */
    public function list(string $memberId, string $scope, array $query): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/referrals' . ($scope === 'my' ? '/my' : ''), $query);
        $this->refusals($res);
        $j = $this->decode($res);
        $f = (array) ($j['filters'] ?? []);
        $scopeFilter = is_array($f['scope'] ?? null) ? [
            'param' => (string) ($f['scope']['param'] ?? ''),
            'items' => collect($f['scope']['items'] ?? [])->map(fn($i) => ['value' => (string) ($i['value'] ?? ''), 'name' => (string) ($i['name'] ?? ''), 'group' => $i['group'] ?? null, 'parent_name' => $i['parent_name'] ?? null])->values()->all(),
        ] : null;

        return [
            'requires_org_view' => (bool) ($j['requires_org_view'] ?? false),
            'org_view' => $j['org_view'] ?? null,
            'org_view_options' => collect($j['org_view_options'] ?? [])->map(fn($o) => ['value' => (string) ($o['value'] ?? ''), 'label' => (string) ($o['label'] ?? '')])->values()->all(),
            'display_status' => (string) ($j['display_status'] ?? 'all'),
            'statuses' => collect($f['display_statuses'] ?? [])->map(fn($s) => ['value' => (string) ($s['value'] ?? ''), 'label' => (string) ($s['label'] ?? ''), 'count' => (int) ($s['count'] ?? 0)])->values()->all(),
            'types' => collect($f['types'] ?? [])->map(fn($t) => ['id' => (int) ($t['id'] ?? 0), 'name' => (string) ($t['name'] ?? '')])->values()->all(),
            'years' => array_values(array_map('intval', (array) ($f['years'] ?? []))),
            'months' => collect($f['months'] ?? [])->map(fn($m) => ['value' => (int) ($m['value'] ?? 0), 'label' => (string) ($m['label'] ?? '')])->values()->all(),
            'scope' => $scopeFilter,
            'items' => collect($j['data'] ?? [])->map(fn($r) => $this->row((array) $r))->values()->all(),
            'page' => (int) ($j['current_page'] ?? 1),
            'last_page' => (int) ($j['last_page'] ?? 1),
            'total' => (int) ($j['total'] ?? 0),
        ];
    }

    /** Null when the referral does not exist OR this member may not see it (FPM Connect answers the same for both). */
    public function detail(string $memberId, int $id): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/referrals/' . $id);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $names = fn($v) => array_values(array_filter(array_map('strval', (array) $v)));
        $approval = fn($a) => is_array($a) ? ['status' => (string) ($a['status'] ?? 'pending'), 'by_name' => $a['by_name'] ?? null, 'at' => $this->beirut($a['at'] ?? null), 'comment' => $a['comment'] ?? null] : null;
        $last = is_array($j['last_transfer'] ?? null) ? $j['last_transfer'] : null;

        return $this->row($j) + [
            // the edit form needs the ids
            'type_id' => (int) ($j['type']['id'] ?? 0),
            'local_department_id' => isset($j['local_department']['id']) ? (int) $j['local_department']['id'] : null,
            'options' => collect(['needs_funding', 'political_event', 'needs_president_attendance', 'needs_logistics'])->mapWithKeys(fn($k) => [$k => (bool) ($j['options'][$k] ?? false)])->all(),
            'logistics_details' => $j['logistics_details'] ?? null,
            'event_location' => $j['event_location'] ?? null,
            'contact_phone' => $j['contact_phone'] ?? null,
            'last_transfer' => $last ? ['from_name' => $last['from_name'] ?? null, 'to_name' => $last['to_name'] ?? null, 'at' => $this->beirut($last['at'] ?? null)] : null,
            'transfers' => collect($j['transfers'] ?? [])->map(fn($t) => ['comment' => $t['comment'] ?? null, 'from_name' => $t['from_name'] ?? null, 'to_name' => $t['to_name'] ?? null, 'at' => $this->beirut($t['at'] ?? null)])->values()->all(),
            'comments' => collect($j['comments'] ?? [])->map(fn($c) => ['body' => (string) ($c['body'] ?? ''), 'by_name' => $c['by_name'] ?? null, 'mentioned_names' => $names($c['mentioned_names'] ?? []), 'at' => $this->beirut($c['at'] ?? null)])->values()->all(),
            'approvals' => [
                'department' => $approval($j['approvals']['department'] ?? null),
                'parent_ep' => $approval($j['approvals']['parent_ep'] ?? null),
                'parent_da' => $approval($j['approvals']['parent_da'] ?? null),
            ],
            'attachments' => collect($j['attachments'] ?? [])->map(fn($a) => ['id' => (int) ($a['id'] ?? 0), 'name' => (string) ($a['name'] ?? '')])->values()->all(),
            'can_print' => (bool) ($j['can_print'] ?? false),
            'actions' => $this->actions($j['actions'] ?? null),
        ];
    }

    /**
     * One comment, comment + transfer, or status change. A NEW single-use write pass for every attempt (never cached, never retried by us:
     * the app retries with the same idempotency key, so nothing is posted twice).
     * @param string $action 'comment', 'transfer', 'status' or 'email'
     */
    public function act(string $memberId, int $id, string $action, string $idempotencyKey, array $data): array
    {
        $token = $this->gateway->mintToken($memberId, 'referrals:write')['token'];
        $path = '/api/v1/mobile/referrals/' . $id . '/' . (in_array($action, ['transfer', 'status', 'email'], true) ? $action : 'comment');
        $res = $this->gateway->write($path, $token, $idempotencyKey, json_encode($data, JSON_UNESCAPED_UNICODE));
        $status = $res->getStatusCode();
        $j = json_decode((string) $res->getBody(), true);

        if ($status === 201) {
            // a status change also brings the website's own Arabic confirmation (none on a replay)
            return ['referral_id' => $id, 'replayed' => (bool) ($j['replayed'] ?? false)]
                + (in_array($action, ['status', 'email'], true) ? ['message' => is_string($j['message'] ?? null) ? mb_substr(strip_tags($j['message']), 0, 300) : null] : []);
        }
        $this->writeRefused($status, $j);
        throw new RuntimeException('FPM Connect answered ' . $status);
    }

    // a known refusal of a write, with its short code (and FPM Connect's own Arabic reason when it gives one)
    private function writeRefused(int $status, $j): void
    {
        if (in_array($status, [403, 404, 409, 413, 415, 422, 429, 502, 503], true)) {
            $error = preg_match('/^[a-z_]{1,40}$/', (string) ($j['error'] ?? '')) ? $j['error'] : ($status === 403 ? 'no_access' : 'refused');
            $fields = array_values(array_filter((array) ($j['fields'] ?? []), fn($f) => is_string($f) && preg_match('/^[A-Za-z0-9_.]{1,40}$/', $f)));
            $note = in_array($error, ['not_allowed', 'mail_failed'], true) && is_string($j['message'] ?? null) ? mb_substr(strip_tags($j['message']), 0, 300) : null;
            throw new ConnectRefused($status, $error, $fields, $note);
        }
    }

    /** What the "new referral" form needs, exactly as FPM Connect offers it to this member. */
    public function formOptions(string $memberId): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/referrals/form-options');
        $this->refusals($res);
        $j = $this->decode($res);
        $units = fn($list) => collect($list ?? [])->map(fn($u) => ['id' => (int) ($u['id'] ?? 0), 'name' => (string) ($u['name'] ?? '')])->values()->all();
        $ref = (array) ($j['reference'] ?? []);
        $to = (array) ($j['recipient'] ?? []);

        return [
            'can_create' => (bool) ($j['can_create'] ?? false),
            'types' => $units($j['types'] ?? []),
            'activity_type_id' => (int) ($j['activity_type_id'] ?? 3),
            'reference' => [
                'mode' => (string) ($ref['mode'] ?? 'fixed'),
                'name' => $ref['name'] ?? ($ref['parent_name'] ?? null),
                'local_departments' => $units($ref['local_departments'] ?? []),
                'departments' => array_values(array_map('strval', (array) ($ref['departments'] ?? []))),
            ],
            'recipient' => ['mode' => (string) ($to['mode'] ?? 'auto'), 'users' => $units($to['users'] ?? [])],
            'referral_date' => $j['referral_date'] ?? null,
            'limits' => $this->fileLimits($j['limits'] ?? []),
        ];
    }

    /**
     * Create ($id null), edit, or add a file. Like act(): a new single-use write pass each time, no retry by us.
     * @param string $what 'create', 'edit' or 'attachments'
     */
    public function save(string $memberId, string $what, ?int $id, string $idempotencyKey, array $data, $filePath = null, ?string $fileName = null): array
    {
        $token = $this->gateway->mintToken($memberId, 'referrals:write')['token'];
        $path = '/api/v1/mobile/referrals' . ($what === 'create' ? '' : '/' . $id . '/' . ($what === 'edit' ? 'edit' : 'attachments'));
        $res = $this->gateway->write($path, $token, $idempotencyKey, json_encode((object) $data, JSON_UNESCAPED_UNICODE), $filePath, $fileName);
        $status = $res->getStatusCode();
        $j = json_decode((string) $res->getBody(), true);

        if ($status === 201) {
            return [
                'referral_id' => (int) ($j['referral_id'] ?? $id),
                'replayed' => (bool) ($j['replayed'] ?? false),
                'referral_number' => isset($j['referral_number']) ? (string) $j['referral_number'] : null,
                'message' => is_string($j['message'] ?? null) ? mb_substr(strip_tags($j['message']), 0, 300) : null,
            ];
        }
        $this->writeRefused($status, $j);
        throw new RuntimeException('FPM Connect answered ' . $status);
    }

    private function fileLimits($l): array
    {
        return [
            'file_kb' => (int) ($l['file_kb'] ?? 0) ?: 20480,
            'file_types' => array_values(array_map('strval', (array) ($l['file_types'] ?? []))),
            // several files at once (Round 3 part 3): only true when FPM Connect has the switch on; while off the app sends one file
            'multi_file' => (bool) ($l['multi_file'] ?? false),
            'files_per_request' => max(1, (int) ($l['files_per_request'] ?? 1)),
            'files_total_kb' => (int) ($l['files_total_kb'] ?? 0) ?: 40960,
            'max_attachments' => (int) ($l['max_attachments'] ?? 0) ?: 20,
            'add_window_minutes' => (int) ($l['add_window_minutes'] ?? 0),
        ];
    }

    // what this member may do on this referral, and the only people FPM Connect lets them pick
    private function actions($a): array
    {
        $people = fn($list) => collect($list ?? [])->map(fn($p) => ['id' => (int) ($p['id'] ?? 0), 'name' => (string) ($p['name'] ?? ''), 'preferred' => (bool) ($p['preferred'] ?? false)])->values()->all();

        return [
            'can_comment' => (bool) ($a['can_comment'] ?? false),
            'can_transfer' => (bool) ($a['can_transfer'] ?? false),
            'comment_max' => (int) ($a['comment_max'] ?? 5000),
            'transfer_targets' => $people($a['transfer_targets'] ?? []),
            'tag_targets' => $people($a['tag_targets'] ?? []),
            // the status buttons exactly as FPM Connect offers them, in its order
            'status_actions' => collect($a['status_actions'] ?? [])->map(fn($s) => [
                'key' => (string) ($s['key'] ?? ''),
                'label' => (string) ($s['label'] ?? ''),
                'needs_reason' => (bool) ($s['needs_reason'] ?? false),
                'asks_calendar' => (bool) ($s['asks_calendar'] ?? false),
                'calendar_question' => $s['calendar_question'] ?? null,
                'confirm' => $s['confirm'] ?? null,
            ])->values()->all(),
            'decline_reason_max' => (int) ($a['decline_reason_max'] ?? 1000),
            // the draft FPM Connect offers for e-mailing the PDF; nothing when this member may not
            'can_email' => (bool) ($a['can_email'] ?? false),
            'email' => !empty($a['can_email']) && is_array($a['email'] ?? null) ? [
                'subject' => (string) ($a['email']['subject'] ?? ''),
                'body' => (string) ($a['email']['body'] ?? ''),
                'sent_as' => is_string($a['email']['sent_as'] ?? null) ? $a['email']['sent_as'] : null,
                'max_recipients' => (int) ($a['email']['max_recipients'] ?? 10),
                'subject_max' => (int) ($a['email']['subject_max'] ?? 255),
                'body_max' => (int) ($a['email']['body_max'] ?? 10000),
            ] : null,
            'can_edit' => (bool) ($a['can_edit'] ?? false),
            'can_add_attachment' => (bool) ($a['can_add_attachment'] ?? false),
            'attachment_limits' => $this->fileLimits($a['attachment_limits'] ?? []),
        ];
    }

    /** An attachment ($attachmentId) or the PDF (null) as a stream, or null when it does not exist / is hidden. */
    public function download(string $memberId, int $id, ?int $attachmentId): ?ResponseInterface
    {
        $path = '/api/v1/mobile/referrals/' . $id . ($attachmentId === null ? '/pdf' : '/attachments/' . $attachmentId);
        $res = $this->call($memberId, $path, [], true);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        if ($res->getStatusCode() !== 200) {
            throw new RuntimeException('FPM Connect answered ' . $res->getStatusCode());
        }

        return $res;
    }

    private function refusals(ResponseInterface $res): void
    {
        if ($res->getStatusCode() === 403) {
            throw new ConnectNoAccess('permission refused');
        }
        if ($res->getStatusCode() === 422) {
            throw new ConnectRefused(422, 'invalid_input');
        }
    }

    private function row(array $r): array
    {
        return [
            'id' => (int) ($r['id'] ?? 0),
            'number' => (string) ($r['referral_number'] ?? ''),
            'subject' => (string) ($r['subject'] ?? ''),
            'reference' => $r['reference'] ?? null,
            'type' => $r['type']['name'] ?? null,
            'display_status' => (string) ($r['display_status'] ?? ''),
            'status_label' => (string) ($r['display_status_label'] ?? ''),
            'status_lines' => array_values(array_map('strval', (array) ($r['status_lines'] ?? []))),
            // the website's own badges (text includes the concerned person); null = FPM Connect does not send them
            'status_badges' => is_array($r['status_badges'] ?? null)
                ? collect($r['status_badges'])->map(fn($b) => ['state' => (string) ($b['state'] ?? 'other'), 'label' => (string) ($b['label'] ?? '')])->values()->all()
                : null,
            'created_by' => $r['created_by_name'] ?? null,
            'department' => $r['creator_department_name'] ?? null,
            'local_department' => $r['local_department']['name'] ?? null,
            'committee' => $r['committee_name'] ?? null,
            'committee_parent' => $r['committee_parent_name'] ?? null,
            'referral_date' => $r['referral_date'] ?? null,
            'event_datetime' => $r['event_datetime'] ?? null,
            'last_transfer_date' => $r['last_transfer_date'] ?? null,
            'days_since_last_transfer' => isset($r['days_since_last_transfer']) ? (int) $r['days_since_last_transfer'] : null,
            'attachments_count' => (int) ($r['attachments_count'] ?? 0),
        ];
    }

    private function beirut($utc): ?string
    {
        if (!is_string($utc) || $utc === '') {
            return null;
        }
        try {
            return Carbon::parse($utc)->setTimezone('Asia/Beirut')->format('Y-m-d H:i');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
