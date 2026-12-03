<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Dùng chung cho đăng tin (POST) và sửa tin (PUT). */
class JobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:10000'],
            'location' => ['nullable', 'string', 'max:255'],
            'salary' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:open,closed'],
            'openings' => ['sometimes', 'required', 'integer', 'between:1,1000'],
            'min_score' => ['sometimes', 'required', 'numeric', 'between:0,100'],
            'shortlist_ratio' => ['sometimes', 'required', 'integer', 'between:1,10'],

            'skills' => ['required', 'array', 'min:1'],
            'skills.*.skill_id' => ['required', 'integer', 'distinct', 'exists:skills,id'],
            'skills.*.importance' => ['nullable', 'integer', 'between:1,3'],
            'skills.*.required' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Vui lòng nhập tiêu đề tin tuyển dụng.',
            'description.required' => 'Vui lòng nhập mô tả công việc.',
            'status.in' => 'Trạng thái không hợp lệ.',
            'skills.required' => 'Vui lòng chọn ít nhất một kỹ năng yêu cầu.',
            'skills.min' => 'Vui lòng chọn ít nhất một kỹ năng yêu cầu.',
            'skills.*.skill_id.exists' => 'Có kỹ năng không tồn tại trong danh mục.',
            'skills.*.skill_id.distinct' => 'Mỗi kỹ năng chỉ được chọn một lần.',
            'skills.*.importance.between' => 'Mức độ quan trọng phải từ 1 đến 3.',
        ];
    }
}
