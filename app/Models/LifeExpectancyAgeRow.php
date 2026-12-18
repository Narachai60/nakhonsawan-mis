<?php

namespace App\Models;

use App\Services\WorkspaceDatabase;
use Illuminate\Database\Eloquent\Model;

class LifeExpectancyAgeRow extends Model
{
    protected $table = 'le_age_rows';
    protected $fillable = [
        'dataset_id',
        'sex',
        'age_start',
        'age_label',
        'population',
        'deaths',
        'health_weight',
    ];
    protected $casts = ['age_start' => 'integer', 'population' => 'integer', 'deaths' => 'integer', 'health_weight' => 'float'];
    public function getConnectionName() { return WorkspaceDatabase::name(); }
}
