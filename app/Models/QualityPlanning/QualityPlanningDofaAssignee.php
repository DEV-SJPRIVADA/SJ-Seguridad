<?php

namespace App\Models\QualityPlanning;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QualityPlanningDofaAssignee extends Model
{
    protected $table = 'quality_planning_dofa_assignees';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'dofa_id',
        'user_id',
    ];

    public function dofa(): BelongsTo
    {
        return $this->belongsTo(QualityPlanningDofa::class, 'dofa_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
