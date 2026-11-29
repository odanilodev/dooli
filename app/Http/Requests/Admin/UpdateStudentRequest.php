<?php

namespace App\Http\Requests\Admin;

use App\Enums\GeneralStatus;
use App\Http\Requests\Admin\Concerns\ExpiresAtEndOfDay;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStudentRequest extends FormRequest
{
    use ExpiresAtEndOfDay;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::in(GeneralStatus::values())],
            'expired_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
