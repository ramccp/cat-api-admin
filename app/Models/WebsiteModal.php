<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebsiteModal extends Model
{
    protected $table = 'website_modals';

    protected $casts = [
        'is_enabled' => 'integer',
        'start_date' => 'date',
        'end_date'   => 'date',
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

    // Images are uploaded via ramcat admin into its public/storage/ directory.
    // Expose them to the public website via the ramcat public URL.
    public function imageUrl(): ?string
    {
        if (!$this->image_path) {
            return null;
        }
        $base = rtrim(config('services.ramcat_public_url'), '/');
        return $base . '/storage/' . ltrim($this->image_path, '/');
    }
}
