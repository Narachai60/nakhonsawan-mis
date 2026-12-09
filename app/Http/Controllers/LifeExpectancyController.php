<?php

namespace App\Http\Controllers;

use App\Models\LifeExpectancyDataset;
use App\Services\LifeExpectancyInput;
use App\Services\LifeExpectancyWorkbook;
use App\Services\LifeTableCalculator;
use App\Services\LifeExpectancyReport;
use App\Services\WorkspaceDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class LifeExpectancyController extends Controller
{
    public function dashboard(Request $request, LifeExpectancyReport $calculator)
    {
        $request->validate(['year' => 'nullable|integer|min:2500|max:'.(now()->year + 543), 'span' => 'nullable|in:3,5']);
        $unavailable = false; $dataset = null; $report = null; $trend = []; $years = []; $pooled = null; $span = (int) $request->input('span', 3);
        try {
            $datasets = LifeExpectancyDataset::where('status', 'published')->with('ageRows')->orderByDesc('year_ad')->get();
            $years = $datasets->pluck('year_ad')->all();
            $year = $request->filled('year') ? ((int) $request->year - 543) : ($years[0] ?? null);
            $dataset = $datasets->firstWhere('year_ad', $year);
            if ($dataset) {
                $dataset->load('monthRows'); $report = $calculator->summarize($dataset->ageRows->toArray(), $dataset->births_male, $dataset->births_female, $dataset->toArray());
                $pooled = $calculator->pooled($datasets->toArray(), $dataset->year_ad, $span);
            }
            foreach ($datasets->take(20)->reverse() as $item) {
                $summary = $calculator->summarize($item->ageRows->toArray(), $item->births_male, $item->births_female, $item->toArray());
                $trend[] = ['year' => $item->year_ad + 543, 'male' => $summary['male']['e0'], 'female' => $summary['female']['e0'], 'all' => $summary['all']['e0'],
                    'e60' => ['male' => $summary['male']['e60'], 'female' => $summary['female']['e60'], 'all' => $summary['all']['e60']]];
            }
        } catch (\Throwable $e) { report($e); $unavailable = true; }
        return response()->view('le.dashboard', compact('dataset', 'report', 'trend', 'years', 'unavailable', 'pooled', 'span'))->setStatusCode($unavailable ? 503 : 200);
    }

    public function index()
    {
        $datasets = LifeExpectancyDataset::orderByDesc('year_ad')->paginate(20);
        return view('workspace.le.index', compact('datasets'));
    }

    public function create()
    {
        return $this->form(new LifeExpectancyDataset(['year_ad' => now()->year - 1, 'status' => 'draft', 'revision' => 0]));
    }

    public function edit(LifeExpectancyDataset $dataset)
    {
        $dataset->load(['ageRows', 'monthRows']); return $this->form($dataset);
    }

    private function form(LifeExpectancyDataset $dataset)
    {
        $ages = []; $months = [];
        if ($dataset->exists) {
            foreach ($dataset->ageRows as $row) $ages[$row->sex][$row->age_start] = $row->toArray();
            foreach ($dataset->monthRows as $row) $months[$row->month] = $row->toArray();
        }
        return view('workspace.le.form', ['dataset' => $dataset, 'ages' => $ages, 'months' => $months, 'bands' => LifeTableCalculator::bands()]);
    }

    public function store(Request $request, LifeExpectancyInput $input, LifeTableCalculator $calculator)
    {
        $data = $input->validate($request->all()); return $this->save($request, $data, null, $input, $calculator);
    }

    public function update(Request $request, LifeExpectancyDataset $dataset, LifeExpectancyInput $input, LifeTableCalculator $calculator)
    {
        $data = $input->validate($request->all()); return $this->save($request, $data, $dataset->id, $input, $calculator);
    }

    public function import(Request $request, LifeExpectancyWorkbook $workbook, LifeExpectancyInput $input, LifeTableCalculator $calculator)
    {
        $request->validate(['workbook' => 'required|file|mimes:xlsx|max:2048']);
        $data = $input->validate($workbook->read($request->file('workbook')->getRealPath()));
        // Import is always a new draft. Existing years can only be changed in their edit form.
        return $this->save($request, $data, null, $input, $calculator, true);
    }

    private function save(Request $request, array $data, ?int $id, LifeExpectancyInput $input, LifeTableCalculator $calculator, bool $import = false)
    {
        $publish = !$import && $request->input('intent') === 'publish';
        if (!$import) $request->validate(['intent' => 'required|in:draft,publish', 'revision' => 'required|integer|min:0']);
        if ($publish) {
            $request->validate(['resident_confirm' => 'accepted', 'complete_confirm' => 'accepted']);
            $errors = $input->publishErrors($data, $calculator);
            if ($data['year_ad'] >= now()->year) $errors[] = 'เผยแพร่ได้เฉพาะปีปฏิทินที่สิ้นสุดแล้ว ปีปัจจุบันบันทึกเป็นฉบับร่างได้';
            if ($errors) throw ValidationException::withMessages(['publish' => $errors]);
        }
        try {
            $saved = WorkspaceDatabase::connection()->transaction(function () use ($request, $data, $id, $publish) {
                $dataset = $id ? LifeExpectancyDataset::whereKey($id)->lockForUpdate()->firstOrFail() : new LifeExpectancyDataset;
                if ($id && $dataset->revision !== (int) $request->revision) throw ValidationException::withMessages(['revision' => 'มีการแก้ข้อมูลจากหน้าต่างอื่น กรุณาโหลดข้อมูลล่าสุดก่อนบันทึก']);
                if (LifeExpectancyDataset::where('year_ad', $data['year_ad'])->when($id, fn ($q) => $q->where('id', '<>', $id))->exists()) {
                    throw ValidationException::withMessages(['year_be' => 'ปีนี้มีข้อมูลแล้ว กรุณาเปิดแก้ไขรายการเดิม ไม่นำเข้าซ้ำ']);
                }
                $userId = $request->user('workspace')->id;
                if (!$dataset->exists) $dataset->created_by = $userId;
                $dataset->fill(array_intersect_key($data, array_flip(['year_ad', 'source', 'notes', 'births_male', 'births_female', 'health_source', 'health_year_ad', 'health_scope'])));
                $dataset->status = $publish ? 'published' : 'draft'; $dataset->method = LifeExpectancyReport::METHOD;
                $dataset->updated_by = $userId; $dataset->revision = ($dataset->revision ?? 0) + 1;
                $dataset->published_at = $publish ? now() : null; $dataset->save();
                $dataset->ageRows()->delete(); $dataset->ageRows()->createMany($data['rows']);
                $dataset->monthRows()->delete(); $dataset->monthRows()->createMany($data['months']);
                return $dataset;
            });
        } catch (\Illuminate\Database\QueryException $e) {
            if (in_array((string) $e->getCode(), ['23000', '23505'], true)) throw ValidationException::withMessages(['year_be' => 'ปีนี้ถูกบันทึกแล้ว กรุณาเปิดข้อมูลล่าสุด']);
            throw $e;
        }
        return redirect()->route('workspace.le.edit', $saved)->with('success', $publish ? 'ตรวจสอบและเผยแพร่สถิติแล้ว' : 'บันทึกฉบับร่างแล้ว ข้อมูลนี้ยังไม่ปรากฏบนแดชบอร์ดสาธารณะ');
    }

    public function preview(LifeExpectancyDataset $dataset, LifeExpectancyReport $calculator)
    {
        $dataset->load(['ageRows', 'monthRows']);
        $report = $calculator->summarize($dataset->ageRows->toArray(), $dataset->births_male, $dataset->births_female, $dataset->toArray());
        return view('le.dashboard', ['dataset' => $dataset, 'report' => $report, 'trend' => [], 'years' => [$dataset->year_ad], 'unavailable' => false, 'preview' => true]);
    }

    public function template()
    {
        return response()->download(resource_path('templates/le-maewong-v2.xlsx'), 'LE-Maewong-template.xlsx', ['Cache-Control' => 'no-store']);
    }
}
