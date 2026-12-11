<?php

namespace App\Support;

use Psr\Http\Message\ResponseInterface;

// District bodies (caza) and central committees from FPM Connect for the app, READ ONLY (2026-12-11). Nothing is stored here.
// FPM Connect decides, per record and per role, what the member may see and which seat fields come with it (profiles
// basic / basic_rating / full / full_rating, chosen on ITS side, never by the app). This class forwards the question and hands
// the app only the keys the screens know: a key FPM Connect left out stays absent here too (it is never invented as null).
class ConnectCommittees extends ConnectReader
{
    const ABILITY = 'committees:read';
    const CACHE_PREFIX = 'connect_pass_com_';

    // every seat key the app screens may show; anything else FPM Connect sends is dropped
    const SEAT_TEXT_KEYS = ['post', 'name', 'member_id', 'rating', 'rating_notes', 'phone', 'registration_place', 'birth_date_age',
        'specialization', 'current_work', 'current_address', 'activity', 'first_membership_date', 'renewal_date'];

    /** @param string $kind 'judicial' or 'central' */
    public function list(string $memberId, string $kind): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees', ['kind' => $kind]);
        $this->refusals($res);
        $j = $this->decode($res);

        return [
            'kind' => $kind,
            'data' => collect($j['data'] ?? [])->map(fn($b) => [
                'id' => (int) ($b['id'] ?? 0),
                'name' => (string) ($b['name'] ?? ''),
                'order' => isset($b['order']) ? (int) $b['order'] : null,
                'seat_count' => (int) ($b['seat_count'] ?? 0),
                'pending_count' => (int) ($b['pending_count'] ?? 0),
                'status' => isset($b['status']) ? (string) $b['status'] : null,   // pending_follower | pending | approved_secretariat | published
                'circular_published' => (bool) ($b['circular_published'] ?? false),
                'circular_date' => $b['circular_date'] ?? null,
            ])->values()->all(),
        ];
    }

    /** Null when the body does not exist OR this member may not see it (FPM Connect answers the same for both). */
    public function detail(string $memberId, int $id): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/' . $id);

        return $this->body($res);
    }

    /** The member's own body ("my department"); null when there is none. */
    public function mine(string $memberId): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/my');

        return $this->body($res);
    }

    /** Null when the body is missing or out of scope (also for "my department" users: they have no history). */
    public function history(string $memberId, int $id, int $page): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/' . $id . '/history', ['page' => $page]);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $s = fn($v) => $v === null ? null : (string) $v;

        return [
            'data' => collect($j['data'] ?? [])->map(fn($v) => [
                'version' => (int) ($v['version'] ?? 0),
                'created_at' => $s($v['created_at'] ?? null),
                'changed_by' => $s($v['changed_by'] ?? null),
                'follower_status' => $s($v['follower_status'] ?? null),
                'secretariat_status' => $s($v['secretariat_status'] ?? null),
                'approved_at' => $s($v['approved_at'] ?? null),
                'rejection_reason' => $s($v['rejection_reason'] ?? null),
                'changes' => collect($v['changes'] ?? [])->map(fn($c) => [
                    'post' => $s($c['post'] ?? null),
                    'name' => $s($c['name'] ?? null),
                    'member_id' => $s($c['member_id'] ?? null),
                    'change' => (string) ($c['change'] ?? ''),
                ])->values()->all(),
            ])->values()->all(),
            'page' => (int) ($j['page'] ?? $page),
            'has_more' => (bool) ($j['has_more'] ?? false),
        ];
    }

    private function body(ResponseInterface $res): ?array
    {
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);

        $seats = collect($j['seats'] ?? [])->take(300)->map(function ($seat) {
            $seat = (array) $seat;
            $out = [
                'seat_id' => (int) ($seat['seat_id'] ?? 0),
                'order' => isset($seat['order']) ? (int) $seat['order'] : null,
                'units' => collect($seat['units'] ?? [])->map(fn($u) => [
                    'text' => (string) ($u['text'] ?? ''),
                    'current' => (bool) ($u['current'] ?? false),
                ])->values()->all(),
            ];
            foreach (self::SEAT_TEXT_KEYS as $k) {
                if (array_key_exists($k, $seat)) {   // a key the profile left out stays absent
                    $out[$k] = $seat[$k] === null ? null : (string) $seat[$k];
                }
            }

            return $out;
        })->values()->all();

        return [
            'id' => (int) ($j['id'] ?? 0),
            'kind' => (string) ($j['kind'] ?? ''),
            'name' => (string) ($j['name'] ?? ''),
            'fields' => array_values(array_filter(array_map('strval', (array) ($j['fields'] ?? [])))),
            'seats' => $seats,
            'seat_count' => (int) ($j['seat_count'] ?? count($seats)),
        ];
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
}
