<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FenomenaAiAnalysis extends Model
{
    use HasFactory;

    protected $table = 'fenomena_ai_analyses';

    protected $fillable = [
        'kbli',
        'type',
        'year',
        'quarter',
        'period_id',
        'period_before_id',
        'region_id',
        'row_key',
        'category_id',
        'sector_id',
        'subsector_id',
        'metric',
        'growth_value',
        'fenomena_hash',
        'analysis_mode',
        'status',
        'direction',
        'result_label',
        'context_match',
        'recommendation',
        'model_used',
        'analyzed_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'quarter' => 'integer',
            'period_id' => 'integer',
            'period_before_id' => 'integer',
            'region_id' => 'integer',
            'category_id' => 'integer',
            'sector_id' => 'integer',
            'subsector_id' => 'integer',
            'growth_value' => 'float',
            'context_match' => 'boolean',
        ];
    }
}
