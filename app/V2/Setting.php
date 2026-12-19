<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $guarded=['id'];

    // The phone picture of the public landing page: the one uploaded in the CMS, or the built-in default.
    public static function landingPhoneUrl(): string
    {
        try {
            $name = static::query()->value('landing_phone_image');
        } catch (\Throwable $e) {
            $name = null; // column not migrated yet
        }

        if (!$name) {
            return url('landing/img/app.svg');
        }

        $forceS3 = config('app.force_s3_storage') ?? (config('app.env') != 'local');

        return $forceS3
            ? \Illuminate\Support\Facades\Storage::disk('s3')->url(config('app.aws_bucket_project_name') . '/storage/landing/' . rawurlencode($name))
            : url('landing/' . rawurlencode($name));
    }

    // "Block screenshots in the app" switch. ON unless someone turned it off in the CMS; if the column is not
    // migrated yet, or anything fails, the answer is ON (fail closed).
    public static function blockScreenshots(): bool
    {
        try {
            $value = static::query()->value('block_screenshots');
        } catch (\Throwable $e) {
            return true;
        }

        return $value === null ? true : (bool) $value;
    }

    // Member numbers (normalised, no duplicates) allowed to take screenshots while the block is ON.
    public static function screenshotAllowedIds(): array
    {
        try {
            $raw = (string) static::query()->value('screenshot_allowed_members');
        } catch (\Throwable $e) {
            return [];
        }

        $ids = [];
        foreach (preg_split('/[\s,;]+/u', $raw) ?: [] as $part) {
            $id = \App\Support\MemberId::normalize($part);
            if ($id !== '') {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    // Must this member's app block screenshots? Blocked unless the switch is OFF for everyone or the member is on the list.
    public static function screenshotsBlockedFor($memberId): bool
    {
        if (!static::blockScreenshots()) {
            return false;
        }

        $id = \App\Support\MemberId::normalize($memberId);

        return !($id !== '' && in_array($id, static::screenshotAllowedIds(), true));
    }

    protected $casts = [
        'bool_flag' => 'boolean',
        'force_update_ios' => 'boolean',
        'force_update_android' => 'boolean'
     ];
}