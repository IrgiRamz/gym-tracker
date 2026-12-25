<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportLog extends Model
{
    protected $fillable = ['period', 'phone', 'success', 'message'];
    protected $casts = ['success' => 'boolean'];
}
