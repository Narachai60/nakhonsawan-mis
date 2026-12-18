<?php

namespace App\Models;

use App\Services\WorkspaceDatabase;
use Illuminate\Database\Eloquent\Model;

class LifeExpectancyDataset extends Model
{
    protected $table = 'le_datasets';
    protected $fillable = [
        'year_ad',
        'source',
        'notes',
        'births_male',
        'births_female',
        'health_source',
        'health_year_ad',
        'health_scope',
        'status',
        'method',
        'revision',
        'created_by',
        'updated_by',
        'published_at',
    ];
    protected $casts = ['year_ad' => 'integer', 'health_year_ad' => 'integer', 'births_male' => 'integer', 'births_female' => 'integer', 'revision' => 'integer', 'published_at' => 'datetime'];

    public function getConnectionName() { return WorkspaceDatabase::name(); }
    public function ageRows() { return $this->hasMany(LifeExpectancyAgeRow::class, 'dataset_id')->orderBy('sex')->orderBy('age_start'); }
    public function monthRows() { return $this->hasMany(LifeExpectancyMonthRow::class, 'dataset_id')->orderBy('month'); }
}
