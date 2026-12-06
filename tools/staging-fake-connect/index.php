<?php
// STAND-IN for FPM Connect, for STAGING TESTS ONLY (2026-12-07). Fake meetings, invented names. Never deploy to production.
// Run on the staging box, bound to the loopback address only (nothing outside the box can reach it):
//   FAKE_KEY=<same value as FPM_CONNECT_GATEWAY_KEY> FAKE_MEMBER_ID=<test member id> php -S 127.0.0.1:8099 index.php
// It checks the request signature like the real gateway and signs its answers like the real gateway.
$key = (string) getenv('FAKE_KEY');
$member = (string) getenv('FAKE_MEMBER_ID');
if ($key === '' || $member === '') { http_response_code(500); exit('not configured'); }

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$query = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
$body = file_get_contents('php://input');

function out($data, int $status = 200, bool $sign = true, string $key = '') {
    $raw = json_encode($data, JSON_UNESCAPED_UNICODE);
    http_response_code($status);
    header('Content-Type: application/json');
    if ($sign) {
        $ts = (string) time();
        header('X-Gateway-Response-Timestamp: ' . $ts);
        header('X-Gateway-Response-Signature: ' . hash_hmac('sha256', $ts . "\n" . hash('sha256', $raw), $key));
    }
    echo $raw;
    exit;
}

$people = [['name' => 'عضو تجريبي ١', 'post' => 'رئيس'], ['name' => 'عضو تجريبي ٢', 'post' => null]];
$meetings = [
    ['id' => 1, 'title' => 'اجتماع تجريبي للجنة', 'location' => 'المركز - مكان تجريبي', 'meeting_date' => '2026-12-02', 'department' => ['id' => 1, 'name' => 'لجنة تجريبية'], 'local_department' => null, 'has_file' => true],
    ['id' => 2, 'title' => 'متابعة الخطة (تجريبي)', 'location' => 'عبر الإنترنت', 'meeting_date' => '2026-11-25', 'department' => ['id' => 2, 'name' => 'قطاع تجريبي'], 'local_department' => null, 'has_file' => false],
];

if (strpos($path, '/api/v1/gateway/') === 0) {
    $ts = $_SERVER['HTTP_X_GATEWAY_TIMESTAMP'] ?? '';
    $nonce = $_SERVER['HTTP_X_GATEWAY_NONCE'] ?? '';
    $sig = $_SERVER['HTTP_X_GATEWAY_SIGNATURE'] ?? '';
    $expect = hash_hmac('sha256', implode("\n", [$method, $path, $query, $ts, $nonce, hash('sha256', $body)]), $key);
    if (!ctype_digit($ts) || abs(time() - (int) $ts) > 60 || !hash_equals($expect, strtolower($sig))) {
        out(['error' => 'unauthorized'], 401, false);
    }
    if ($path === '/api/v1/gateway/staff-snapshot') {
        $user = ['user_id' => 900001, 'member_id' => $member, 'status' => 1, 'roles' => ['DepartmentAdmin'], 'department_id' => 1, 'local_department_id' => null, 'eligible' => true, 'reason' => null,
            'perms' => ['minutes' => ['show' => true, 'view' => true, 'create' => false, 'edit' => false, 'delete' => false, 'print' => true],
                        'referrals' => ['show' => false, 'view' => false, 'create' => false, 'transfer' => false, 'print' => false, 'my' => false]]];
        $checksum = hash('sha256', 'U|900001|' . $member . '|1');
        out(['generated_at' => gmdate('c'), 'users' => [$user], 'ambiguous' => [], 'total' => 1, 'ambiguous_total' => 0, 'checksum' => $checksum], 200, true, $key);
    }
    if ($path === '/api/v1/gateway/token' && $method === 'POST') {
        $j = json_decode($body, true);
        if (($j['member_id'] ?? '') !== $member) out(['error' => 'no_access', 'reason' => 'unknown'], 403, true, $key);
        // the pass is derived from the minute, so it is the same for a few minutes and dies by itself
        out(['token' => 'fake-' . hash_hmac('sha256', 'pass' . intdiv(time(), 600), $key), 'token_type' => 'Bearer', 'expires_in' => 900, 'user_id' => 900001], 200, true, $key);
    }
    out(['error' => 'not_found'], 404, false);
}

if (strpos($path, '/api/v1/mobile/') === 0) {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $okNow = 'Bearer fake-' . hash_hmac('sha256', 'pass' . intdiv(time(), 600), $key);
    $okPrev = 'Bearer fake-' . hash_hmac('sha256', 'pass' . (intdiv(time(), 600) - 1), $key);
    if (!hash_equals($okNow, $auth) && !hash_equals($okPrev, $auth)) out(['error' => 'unauthorized'], 401, false);

    if ($path === '/api/v1/mobile/minutes') {
        parse_str($query, $q);
        $rows = array_values(array_filter($meetings, fn($m) => empty($q['title']) || mb_strpos($m['title'], $q['title']) !== false));
        out(['requires_org_view' => false, 'current_page' => 1, 'per_page' => 20, 'total' => count($rows), 'last_page' => 1, 'data' => $rows], 200, false);
    }
    if (preg_match('#^/api/v1/mobile/minutes/(\d+)$#', $path, $m)) {
        foreach ($meetings as $r) if ($r['id'] === (int) $m[1]) {
            out($r + ['agenda_text' => "1. مراجعة المحضر السابق\n2. متابعة المهام (نص تجريبي)", 'content_text' => 'تمت مناقشة البنود (نص تجريبي، ليس اجتماعاً حقيقياً).', 'guests' => 'ضيف تجريبي',
                'present' => $people, 'excused' => [['name' => 'عضو تجريبي ٣', 'post' => null]], 'absent' => [], 'can_print' => true], 200, false);
        }
        out(['error' => 'not_found'], 404, false);
    }
    if (preg_match('#^/api/v1/mobile/minutes/(\d+)/(file|pdf)$#', $path, $m)) {
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 200]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n4 0 obj<</Length 44>>stream\nBT /F1 18 Tf 30 100 Td (Sample minutes) Tj ET\nendstream endobj\n5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="sample.pdf"');
        echo $pdf;
        exit;
    }
}
out(['error' => 'not_found'], 404, false);
