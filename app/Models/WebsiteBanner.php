<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebsiteBanner extends Model
{
    protected $table = 'website_banners';

    protected $casts = [
        'is_enabled'  => 'integer',
        'dismissible' => 'integer',
        'start_date'  => 'date',
        'end_date'    => 'date',
    ];

    public static function currentlyLive(): ?self
    {
        $today = now()->toDateString();
        return static::where('is_enabled', 1)
            ->where(fn($q) => $q->whereNull('start_date')->orWhere('start_date', '<=', $today))
            ->where(fn($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $today))
            ->orderByDesc('updated_at')
            ->first();
    }
}
