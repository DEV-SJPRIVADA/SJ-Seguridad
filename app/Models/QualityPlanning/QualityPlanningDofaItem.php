<?php

namespace App\Models\QualityPlanning;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QualityPlanningDofaItem extends Model
{
    public const QUADRANTS = [
        'fortaleza' => 'Fortalezas',
        'oportunidad' => 'Oportunidades',
        'debilidad' => 'Debilidades',
        'amenaza' => 'Amenazas',
    ];

    protected $table = 'quality_planning_dofa_items';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'dofa_id',
        'quadrant',
        'description',
        'sort',
        'created_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort' => 'integer',
        ];
    }

    public function dofa(): BelongsTo
    {
        return $this->belongsTo(QualityPlanningDofa::class, 'dofa_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function quadrantLabel(): string
    {
        return self::QUADRANTS[$this->quadrant] ?? $this->quadrant;
    }
}
