<?php

declare(strict_types=1);

namespace App\Infrastructure\Media\Http\Request;

use Illuminate\Foundation\Http\FormRequest;

class UploadMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file'],
        ];
    }
}
