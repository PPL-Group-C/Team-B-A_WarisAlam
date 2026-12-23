<?php

namespace App\Http\Requests;

use App\Http\Controllers\AgencyReportController;
use Illuminate\Validation\Rule;

/** PBI-26: filter dasbor instansi (/instansi). */
class AgencyReportFilterRequest extends QueueFilterRequest
{
    protected function defaults(): array
    {
        return ['status' => 'active', 'sort' => 'priority'];
    }

    protected function dashboardRules(): array
    {
        return [
            'status' => ['nullable', Rule::in(array_keys(AgencyReportController::STATUSES))],
            'province' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(array_keys(AgencyReportController::SORTS))],
        ];
    }
}
