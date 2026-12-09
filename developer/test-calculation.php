<?php
$root = dirname(__DIR__);
require_once $root.'/app/Services/LifeTableCalculator.php';
require_once $root.'/app/Services/LifeExpectancyReport.php';
$calc = new App\Services\LifeTableCalculator;
$analysis = new App\Services\LifeExpectancyReport($calc);
$datasets = []; $summed = []; $annual = [];
for ($year = 2020; $year <= 2024; $year++) {
    $rows = []; $index = $year - 2019;
    foreach (['male', 'female'] as $sex) foreach (array_keys($calc::bands()) as $age) {
        $p = 1000 * $index; $d = ($age === 85 ? 50 : 5) * (6 - $index);
        $rows[] = ['sex' => $sex, 'age_start' => $age, 'population' => $p, 'deaths' => $d];
        $key = $sex.':'.$age;
        if (!isset($summed[$key])) $summed[$key] = ['sex' => $sex, 'age_start' => $age, 'population' => 0, 'deaths' => 0];
        $summed[$key]['population'] += $p; $summed[$key]['deaths'] += $d;
    }
    $datasets[] = ['year_ad' => $year, 'age_rows' => $rows];
    $annual[] = $calc->summarize($rows, null, null)['all']['e0'];
}
$pooled = $analysis->pooled($datasets, 2024, 5); $expected = $calc->summarize(array_values($summed), null, null);
if (!$pooled['valid'] || abs($pooled['report']['all']['e0'] - $expected['all']['e0']) > 1e-10) throw new RuntimeException('Pooled rates do not reconcile');
if (abs($pooled['report']['all']['e0'] - array_sum($annual) / 5) < .01) throw new RuntimeException('Pooled LE incorrectly equals average annual LE');
$healthyRows = $datasets[0]['age_rows']; foreach ($healthyRows as &$r) $r['health_weight'] = .8; unset($r);
$meta = ['year_ad' => 2020, 'health_year_ad' => 2020, 'health_scope' => 'district', 'health_source' => 'Synthetic test only'];
$h = $analysis->summarize($healthyRows, null, null, $meta);
if (!$h['health']['available'] || $h['all']['hale0'] > $h['all']['e0']) throw new RuntimeException('HALE invalid');
echo json_encode(['pass' => true, 'five_year_LE' => $pooled['report']['all']['e0'], 'average_annual_LE_should_differ' => array_sum($annual) / 5]).PHP_EOL;
