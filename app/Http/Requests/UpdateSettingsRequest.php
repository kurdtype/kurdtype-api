<?php

namespace App\Http\Requests;

use App\Models\Test;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request. The contract asks
     * for the whole object, so every setting is required.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'language' => ['required', 'string', Rule::in(['ckb', 'en'])],
            'duration' => ['required', 'integer:strict', Rule::in(Test::DURATIONS)],
            'theme' => ['required', 'string', Rule::in(['dark', 'light', 'sunset', 'mountain'])],
            'font_size' => ['required', 'integer:strict', 'between:16,48'],
            'sound' => ['required', 'boolean:strict'],
            'caret' => ['required', 'string', Rule::in(['line', 'block', 'underline'])],
        ];
    }
}
