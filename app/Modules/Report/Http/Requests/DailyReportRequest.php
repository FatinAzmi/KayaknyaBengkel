<?php

namespace App\Modules\Report\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** E17: GET /reports/daily?date=YYYY-MM-DD (admin). */
class DailyReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return ['date' => ['required', 'date_format:Y-m-d']];
    }

    public function messages(): array
    {
        return ['date.date_format' => 'Tanggal harus berformat YYYY-MM-DD, misalnya 2026-11-12.'];
    }
}
