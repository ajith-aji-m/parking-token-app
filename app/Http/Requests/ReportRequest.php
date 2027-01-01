<?php

namespace App\Http\Requests;

use App\Services\ReportRange;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What a report covers, on the page and in an export. */
class ReportRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'branch' => ['nullable', 'integer'],
            'by' => ['nullable', Rule::in(array_keys(ReportRange::LIMITS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['to.after_or_equal' => 'The end date must be on or after the start date.'];
    }
}
