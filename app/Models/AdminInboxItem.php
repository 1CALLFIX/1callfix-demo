<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One Inbox entry for one admin (see App\Services\AdminInbox). */
class AdminInboxItem extends Model
{
    protected $table = 'admin_inbox';

    protected $fillable = ['user_id', 'kind', 'title', 'body', 'route', 'url', 'city', 'subject_type', 'subject_id', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }
}
