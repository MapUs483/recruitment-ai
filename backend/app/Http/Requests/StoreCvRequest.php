<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCvRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:5000'],

            'skill_ids' => ['nullable', 'array'],
            'skill_ids.*' => ['integer', 'distinct', 'exists:skills,id'],

            'experiences' => ['nullable', 'array'],
            'experiences.*.company' => ['required', 'string', 'max:255'],
            'experiences.*.position' => ['required', 'string', 'max:255'],
            'experiences.*.years' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'experiences.*.description' => ['nullable', 'string', 'max:5000'],

            'educations' => ['nullable', 'array'],
            'educations.*.school' => ['required', 'string', 'max:255'],
            'educations.*.major' => ['required', 'string', 'max:255'],
            'educations.*.degree' => ['nullable', 'string', 'max:255'],
            'educations.*.start_year' => ['nullable', 'integer', 'between:1950,2100'],
            'educations.*.end_year' => ['nullable', 'integer', 'between:1950,2100', 'gte:educations.*.start_year'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Vui lòng nhập tiêu đề CV.',
            'skill_ids.*.exists' => 'Có kỹ năng không tồn tại trong danh mục.',
            'experiences.*.company.required' => 'Vui lòng nhập tên công ty trong mục kinh nghiệm.',
            'experiences.*.position.required' => 'Vui lòng nhập vị trí trong mục kinh nghiệm.',
            'educations.*.school.required' => 'Vui lòng nhập tên trường trong mục học vấn.',
            'educations.*.major.required' => 'Vui lòng nhập chuyên ngành trong mục học vấn.',
            'educations.*.end_year.gte' => 'Năm kết thúc phải lớn hơn hoặc bằng năm bắt đầu.',
        ];
    }
}
