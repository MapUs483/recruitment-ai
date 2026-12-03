<?php
namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\LogsAdminActions;
use App\Models\Job;
use Illuminate\Http\Request;

class AdminJobController extends Controller
{
    use LogsAdminActions;

    /** UC18 - Toàn bộ tin của mọi nhà tuyển dụng (kể cả tin đóng và tin bị ẩn) */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:open,closed'],
            'hidden' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $query = Job::query()->with('company:id,name')->withCount('applications');

        if (! empty($filters['search'])) {
            $keyword = '%'.addcslashes($filters['search'], '%_\\').'%';
            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'like', $keyword)
                    ->orWhereHas('company', fn ($c) => $c->where('name', 'like', $keyword));
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['hidden'])) {
            $query->where('is_hidden', (bool) $filters['hidden']);
        }

        return response()->json($query->latest()->orderByDesc('id')->paginate($filters['per_page'] ?? 15));
    }

    /** UC18 - Ẩn hoặc hiện lại tin (có thể hoàn tác) */
    public function update(Request $request, int $id)
    {
        $request->validate([
            'hidden' => ['required', 'boolean'],
        ], [
            'hidden.required' => 'Vui lòng chọn ẩn hoặc hiện tin.',
            'hidden.boolean' => 'Giá trị không hợp lệ.',
        ]);

        $job = Job::findOrFail($id);
        $hidden = $request->boolean('hidden');

        if ($job->is_hidden !== $hidden) {
            $job->is_hidden = $hidden;
            $job->save();

            $this->logAdmin($request, $hidden ? 'job.hide' : 'job.unhide', 'job', $job->id, ['title' => $job->title]);
        }

        return response()->json([
            'message' => $hidden ? 'Đã ẩn tin tuyển dụng.' : 'Đã hiện lại tin tuyển dụng.',
            'job' => $job->load('company:id,name')->loadCount('applications'),
        ]);
    }

    /** UC18 - Xóa hẳn tin vi phạm (kèm các đơn ứng tuyển của tin) */
    public function destroy(Request $request, int $id)
    {
        $job = Job::findOrFail($id);

        $this->logAdmin($request, 'job.delete', 'job', $job->id, ['title' => $job->title]);

        $job->delete();

        return response()->json(['message' => 'Đã xóa tin tuyển dụng.']);
    }
}
