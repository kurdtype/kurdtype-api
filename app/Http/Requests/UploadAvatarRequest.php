<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UploadAvatarRequest extends FormRequest
{
    /**
     * The largest upload in kilobytes: 2 MB.
     */
    public const int MAX_KILOBYTES = 2048;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request. `mimes` reads the
     * file's content, so renaming a file does not get it through.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'avatar' => ['bail', 'required', 'file', 'max:'.self::MAX_KILOBYTES, 'mimes:jpg,jpeg,png,webp'],
        ];
    }
}
