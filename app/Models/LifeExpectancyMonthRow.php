<?php

namespace App\Models;

use App\Services\WorkspaceDatabase;
use Illuminate\Database\Eloquent\Model;

class LifeExpectancyMonthRow extends Model
{
    protected $table = 'le_month_rows';
    protected $fillable = [
        'dataset_id',
        'month',
        'births_male',
        'births_female',
        'deaths_male',
        'deaths_female',
    ];
    protected $casts = ['month' => 'integer', 'births_male' => 'integer', 'births_female' => 'integer', 'deaths_male' => 'integer', 'deaths_female' => 'integer'];
    public function getConnectionName() { return WorkspaceDatabase::name(); }
}
