<?php

namespace App\Http\Controllers;

use App\Models\ReportVerification;
use App\Services\ProgressReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class TeacherReportController
{
    public function __construct(private readonly ProgressReportService $reports) {}

    public function options(Request $request)
    {
        return response()->json($this->reports->options($request->user()));
    }

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $data = $this->reports->build($request->user(),$filters);
        Log::info('teacher.progress_report.generated',['user_id'=>$request->user()->id,'classroom_id'=>$filters['classroom_id'] ?? null,
            'student_id'=>$filters['student_id'] ?? null,'student_count'=>count($data['students']),'endpoint'=>$request->path(),'status_code'=>200]);
        return response()->json($data)->header('Cache-Control','private, no-store');
    }

    public function verifyDownload(Request $request)
    {
        $filters = $this->filters($request);
        $snapshot = $this->reports->build($request->user(),$filters);
        $json = json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $record = ReportVerification::create(['issued_by'=>$request->user()->id,'classroom_id'=>$filters['classroom_id'] ?? null,
            'student_id'=>$filters['student_id'] ?? null,'scope'=>empty($filters['student_id'])?'class':'student','content_hash'=>hash('sha256',$json),
            'snapshot'=>$json,'issued_at'=>now('Asia/Jakarta')]);
        Log::info('teacher.progress_report.verified_pdf_issued',['user_id'=>$request->user()->id,'report_id'=>$record->id,'scope'=>$record->scope,'status_code'=>201]);
        return response()->json(['report'=>$snapshot,'verification_url'=>route('reports.verify',$record->id),'verification_id'=>$record->id,'content_hash'=>$record->content_hash],201)
            ->header('Cache-Control','private, no-store');
    }

    public function verify(string $id)
    {
        $record = ReportVerification::findOrFail($id);
        $valid = hash_equals($record->content_hash,hash('sha256',$record->snapshot));
        $report = $valid ? json_decode($record->snapshot,true,512,JSON_THROW_ON_ERROR) : null;
        return response()->view('reports.verify',['record'=>$record,'valid'=>$valid,'report'=>$report])->header('Cache-Control','no-store');
    }

    private function filters(Request $request): array
    {
        $filters = $request->validate(['school_year_id'=>'nullable|integer|exists:school_years,id','semester'=>'nullable|integer|in:1,2',
            'classroom_id'=>'nullable|integer','module_id'=>'nullable|uuid','student_id'=>'nullable|integer','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d']);
        abort_if(!empty($filters['from']) && !empty($filters['to']) && $filters['from'] > $filters['to'],422,'Rentang tanggal tidak valid.');
        return $filters;
    }
}
