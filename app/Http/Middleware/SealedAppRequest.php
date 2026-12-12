<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

// For requests that CHANGE something (FPM Connect writes, 2026-12-08). Runs after 'app-signature'. The app puts the whole
// content, lists included, in ONE text field "payload", which the signature covers; an attached file is covered by its
// sha256 inside it. From here on the request holds the payload and nothing else, so nothing unsigned reaches the controller.
class SealedAppRequest
{
    // put on the request by our own sign-in and language middleware, never taken from the app
    private const SERVER_KEYS = ['user', 'loggedInUser', 'groups', 'groups_info', 'language'];

    public function handle(Request $request, Closure $next)
    {
        $payload = $request->input('payload');
        $data = is_string($payload) ? json_decode($payload, true) : null;
        if (!is_array($data)) {
            return $this->refuse();
        }

        $files = $request->allFiles();
        $file = $files['file'] ?? null;
        $many = $files['files'] ?? null;
        if (array_diff(array_keys($files), ['file', 'files']) || ($file !== null && $many !== null)) {
            return $this->refuse();
        }
        if ($many !== null) {
            // several files (referrals, Round 3 part 3): a plain list, each covered by its sha256 + name in "file_list", in the same order
            $list = $data['file_list'] ?? null;
            if (!is_array($many) || array_keys($many) !== range(0, count($many) - 1) || !is_array($list) || array_keys($list) !== range(0, count($list) - 1) || count($list) !== count($many)) {
                return $this->refuse();
            }
            $bad = [];
            foreach ($many as $i => $f) {
                if (!$f instanceof UploadedFile || !is_string($list[$i]['sha256'] ?? null) || !is_string($list[$i]['name'] ?? null)) {
                    return $this->refuse();
                }
                if (!$f->isValid()) {
                    $bad[] = 'files.' . $i;
                } elseif (!hash_equals((string) hash_file('sha256', $f->getRealPath()), $list[$i]['sha256'])) {
                    return $this->refuse();
                }
            }
            if ($bad) {
                return response()->json(['error' => 'invalid_input', 'fields' => $bad], 422);
            }
            unset($data['file_sha256'], $data['file_name']);
        } elseif ($file === null) {
            if (isset($data['file_sha256'])) {
                return $this->refuse();
            }
            unset($data['file_name'], $data['file_list']);
        } else {
            unset($data['file_list']);
            if (!$file instanceof UploadedFile) {
                return $this->refuse();
            }
            if (!$file->isValid()) {   // the upload itself failed (too big, cut off)
                return response()->json(['error' => 'invalid_input', 'fields' => ['file']], 422);
            }
            if (!is_string($data['file_sha256'] ?? null) || !is_string($data['file_name'] ?? null)
                || !hash_equals((string) hash_file('sha256', $file->getRealPath()), $data['file_sha256'])) {
                return $this->refuse();
            }
        }

        $clean = $this->clean(array_diff_key($data, array_flip(self::SERVER_KEYS), ['file' => 0]));
        $clean += array_intersect_key($request->input(), array_flip(self::SERVER_KEYS));

        $request->query->replace([]);
        $request->request->replace($clean);
        if ($request->isJson()) {
            $request->json()->replace($clean);
        }

        return $next($request);
    }

    // what TrimStrings + ConvertEmptyStringsToNull do to ordinary fields
    private function clean(array $data): array
    {
        return array_map(function ($v) {
            if (is_array($v)) {
                return $this->clean($v);
            }
            if (!is_string($v)) {
                return $v;
            }
            $v = preg_replace('~^[\s\x{FEFF}\x{200B}]+|[\s\x{FEFF}\x{200B}]+$~u', '', $v) ?? trim($v);

            return $v === '' ? null : $v;
        }, $data);
    }

    // 403, never 401: the app signs the member out on any 401
    private function refuse()
    {
        return response()->json(['error' => ['message' => 'Invalid request signature']], 403);
    }
}
