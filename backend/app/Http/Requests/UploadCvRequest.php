<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadCvRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:pdf,docx,jpg,jpeg,png,webp', 'max:5120'], // tối đa 5 MB
            'title' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Vui lòng chọn file CV.',
            'file.file' => 'File tải lên không hợp lệ.',
            'file.mimes' => 'Chỉ chấp nhận file PDF, DOCX hoặc ảnh JPG, PNG, WebP.',
            'file.max' => 'File CV không được vượt quá 5 MB.',
        ];
    }
}
