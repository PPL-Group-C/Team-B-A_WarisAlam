<?php

namespace App\Http\Requests;

use App\Enums\ReportStatus;
use App\Http\Controllers\ModerationController;
use Illuminate\Validation\Rule;

/** PBI-22: filter antrean moderasi (/moderasi). */
class ModerationFilterRequest extends QueueFilterRequest
{
    protected function defaults(): array
    {
        return ['status' => ReportStatus::Pending->value, 'sort' => 'priority'];
    }

    protected function dashboardRules(): array
    {
        return [
            'status' => ['nullable', Rule::in([...ReportStatus::values(), 'all'])],
            'sort' => ['nullable', Rule::in(array_keys(ModerationController::SORTS))],
        ];
    }
}
