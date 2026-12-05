<?php

namespace App\V2;

use Illuminate\Database\Eloquent\Model;
use Storage;
class Notification extends Model
{
    protected $table='notifications';

    protected $fillable = ["title","text","image"];

    // public function getImageAttribute($attr)
    // {
    //     if(!$attr)
    //         return null;

    //     // return 'images/notifications/'.rawurlencode($attr);
    //     return Storage::disk('s3')->url(env('AWS_BUCKET_PROJECT_NAME') . '/' . 'storage/' . 'images/notifications_images/' . $attr);

    // }

    public function users()
    {
        return $this->belongsToMany(AppUser::class, 'users_notifications', 'notification_id', 'user_id')
            ->withPivot('viewed')->withTimestamps();
    }
}
