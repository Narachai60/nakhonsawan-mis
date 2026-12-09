<?php
require __DIR__.'/../app/Services/LifeTableCalculator.php';
$calculator = new App\Services\LifeTableCalculator;
$rows = [];
foreach (App\Services\LifeTableCalculator::bands() as $age => $band) $rows[] = ['age_start' => $age, 'population' => 1000, 'deaths' => $age === 85 ? 100 : 10];
$result = $calculator->calculate($rows);
if (!$result['valid'] || abs($result['e0'] - 61.531612926) > 0.000001 || abs($result['rows'][18]['ex'] - 10) > 0.000001) throw new RuntimeException('Life table failed');
$rows[0]['population'] = null;
if ($calculator->calculate($rows)['valid']) throw new RuntimeException('Missing population treated as valid');
echo "PASS: life table and missing-data guard\n";
