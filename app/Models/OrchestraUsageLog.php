<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrchestraUsageLog extends Model
{
    use HasFactory;

    protected $table = 'orchestra_usage_logs';

    protected $fillable = [
        'run_id',
        'user_id',
        'region_id',
        'period_id',
        'type',
        'mode',
        'items_count',
        'ai_items_count',
    ];

    protected function casts(): array
    {
        return [
            'region_id' => 'integer',
            'period_id' => 'integer',
            'items_count' => 'integer',
            'ai_items_count' => 'integer',
        ];
    }
}
