<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    protected $table = 'leads';

    protected $fillable = [
        'name', 'mobile', 'alt_mobile', 'email',
        'interested_course_id', 'source', 'referred_by',
        'inquiry_date', 'status', 'priority', 'next_follow_up_date',
        'notes', 'created_by_user_id', 'assigned_to_user_id',
    ];

    protected $casts = [
        'inquiry_date'        => 'date',
        'next_follow_up_date' => 'date',
    ];
}
