<?php

namespace App\Http\Requests;

use App\Enums\LeaderboardPeriod;
use App\Models\Test;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListLeaderboardRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'duration' => ['required', 'integer', Rule::in(Test::DURATIONS)],
            'period' => ['required', 'string', Rule::enum(LeaderboardPeriod::class)],
        ];
    }
}
