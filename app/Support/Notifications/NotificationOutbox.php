<?php

namespace App\Support\Notifications;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class NotificationOutbox extends Model
{
    use BelongsToSchool;

    protected $table = 'notification_outbox';

    protected $fillable = [
        'school_id', 'channel', 'recipient_type', 'recipient_id', 'recipient_name', 'recipient_mobile',
        'subject', 'body', 'status', 'topic', 'dedupe_key', 'available_at', 'recipient_email',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'available_at' => 'datetime'];
    }
}
