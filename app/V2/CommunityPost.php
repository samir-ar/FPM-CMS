<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;

class CommunityPost extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['approved_at' => 'datetime'];

    /** Optional contact links a member can add to a post (all stored as text, all optional). */
    const LINK_FIELDS = ['whatsapp', 'facebook', 'instagram', 'linkedin', 'twitter', 'tiktok', 'youtube', 'website'];

    /**
     * Clean the link fields of a request. WhatsApp is a phone number (digits, optional +);
     * every other link must be a web address and only http/https is kept (no javascript:, no file:).
     * Returns [cleanValues, errorMessages].
     */
    public static function cleanLinks(array $input): array
    {
        $clean = [];
        $errors = [];
        foreach (self::LINK_FIELDS as $f) {
            $v = isset($input[$f]) && is_string($input[$f]) ? trim($input[$f]) : '';
            if ($v === '') {
                $clean[$f] = null;
                continue;
            }
            if ($f === 'whatsapp') {
                $v = preg_replace('/[\s\-().]/', '', $v);
                if (!preg_match('/^\+?\d{6,16}$/', $v)) {
                    $errors[] = 'WhatsApp must be a phone number';
                    continue;
                }
            } else {
                if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $v)) {
                    $v = 'https://' . $v;
                }
                $ok = strlen($v) <= 255
                    && preg_match('#^https?://#i', $v)
                    && filter_var($v, FILTER_VALIDATE_URL) !== false;
                if (!$ok) {
                    $errors[] = ucfirst($f) . ' must be a valid web address';
                    continue;
                }
            }
            $clean[$f] = $v;
        }
        return [$clean, $errors];
    }

    public function businessType()
    {
        return $this->belongsTo(BusinessType::class, 'business_type_id');
    }

    public function user()
    {
        return $this->belongsTo(AppUser::class, 'user_id');
    }
}
