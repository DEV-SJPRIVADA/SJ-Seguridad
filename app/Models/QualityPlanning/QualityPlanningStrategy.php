<?php

namespace App\Models\QualityPlanning;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QualityPlanningStrategy extends Model
{
    protected $table = 'quality_planning_strategies';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'objective_id',
        'title',
        'description',
        'responsible',
        'starts_on',
        'ends_on',
        'progress',
        'sort',
        'created_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'progress' => 'integer',
            'sort' => 'integer',
        ];
    }

    public function objective(): BelongsTo
    {
        return $this->belongsTo(QualityPlanningObjective::class, 'objective_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
