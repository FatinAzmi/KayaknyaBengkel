<?php

namespace App\Modules\Report\Http\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Report\Http\Requests\DailyReportRequest;
use App\Modules\Report\Services\DailyReportService;
use Illuminate\Http\JsonResponse;

class ReportController extends ApiController
{
    public function __construct(private readonly DailyReportService $reports)
    {
    }

    /** E17: rekap servis harian untuk admin. */
    public function daily(DailyReportRequest $request): JsonResponse
    {
        return $this->success($this->reports->forDate($request->validated('date')));
    }
}
