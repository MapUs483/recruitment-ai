<?php
namespace App\Services;

use App\Exceptions\CvParseException;
use App\Models\Cv;
use App\Models\Skill;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** UC06: trích văn bản → gọi AI Service → kiểm tra, chuẩn hóa → lưu dữ liệu có cấu trúc. */
class CvParseService
{
    private const MAX_TEXT_TO_AI = 15000;

    public function __construct(
        private CvTextExtractor $extractor,
        private SkillNormalizer $normalizer,
    ) {
    }

    /**
     * @return array{unmatched_skills: array<int, string>}
     *
     * @throws CvParseException
     */
    public function parse(Cv $cv): array
    {
        set_time_limit(120); // PHP-FPM mặc định 30 giây, cuộc gọi AI có thể lâu hơn

        try {
            $disk = Storage::disk('local');
            if (! $cv->file_path || ! $disk->exists($cv->file_path)) {
                throw new CvParseException('Không tìm thấy file CV trên máy chủ.', 404);
            }

            $type = CvTextExtractor::detectType($disk->path($cv->file_path));

            if (CvTextExtractor::isImageType($type)) {
                $mime = CvTextExtractor::mimeForType($type);
                $bytes = $disk->get($cv->file_path);

                if (! $mime || $bytes === null) {
                    throw new CvParseException('Không đọc được tệp ảnh CV.', 422);
                }

                $rawAi = $this->postAiService('/parse-image', [
                    'image_base64' => base64_encode($bytes),
                    'mime_type' => $mime,
                    'skills' => Skill::orderBy('name')->pluck('name')->all(),
                ]);

                $transcribed = $this->text($rawAi['raw_text'] ?? null, CvTextExtractor::MAX_LENGTH);
                if ($transcribed !== null) {
                    $cv->update(['raw_text' => $transcribed]);
                }
            } else {
                // PB14a: trích xuất văn bản từ PDF/DOCX
                $text = $this->extractor->extract($cv->file_path);
                $cv->update(['raw_text' => $text]);

                // PB14b: AI nhận diện thông tin
                $rawAi = $this->postAiService('/parse', [
                    'text' => mb_substr($text, 0, self::MAX_TEXT_TO_AI),
                    'skills' => Skill::orderBy('name')->pluck('name')->all(),
                ]);
            }

            $clean = $this->sanitize($rawAi);

            if (! $clean['skills'] && ! $clean['experiences'] && ! $clean['educations']) {
                throw new CvParseException('AI không nhận diện được thông tin nào trong CV này.', 422);
            }

            $normalized = $this->normalizer->normalize($clean['skills']);

            // Dữ liệu cũ chỉ bị thay khi mọi bước trên đã thành công.
            DB::transaction(function () use ($cv, $clean, $normalized) {
                $cv->skills()->sync(array_keys($normalized['skills']));
                $cv->experiences()->delete();
                $cv->educations()->delete();

                foreach ($clean['experiences'] as $experience) {
                    $cv->experiences()->create($experience);
                }

                foreach ($clean['educations'] as $education) {
                    $cv->educations()->create($education);
                }

                $cv->update(['parse_status' => 'success']);
            });

            return ['unmatched_skills' => $normalized['unmatched']];
        } catch (CvParseException $e) {
            $this->markFailed($cv);

            throw $e;
        } catch (Throwable $e) {
            Log::error('CV parse failed unexpectedly', ['cv_id' => $cv->id, 'error' => $e->getMessage()]);
            $this->markFailed($cv);

            throw new CvParseException('Có lỗi khi phân tích CV. Vui lòng thử lại sau.', 500, $e);
        }
    }

    /** @return array<string, mixed> */
    private function postAiService(string $endpoint, array $payload): array
    {
        $request = Http::acceptJson()
            ->connectTimeout(5)
            ->timeout((int) config('services.ai.timeout', 60));

        if ($token = config('services.ai.token')) {
            $request = $request->withHeaders(['X-Internal-Token' => $token]);
        }

        try {
            $response = $request->post(rtrim(config('services.ai.url'), '/').$endpoint, $payload);
        } catch (ConnectionException $e) {
            throw new CvParseException('Dịch vụ AI tạm thời không phản hồi. Vui lòng thử lại sau.', 503, $e);
        }

        if ($response->failed()) {
            // Không ghi nội dung CV vào log.
            Log::warning('AI service returned an error', ['status' => $response->status()]);

            throw new CvParseException(
                'Dịch vụ AI không xử lý được CV này. Vui lòng thử lại sau.',
                $response->status() === 503 ? 503 : 502
            );
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new CvParseException('Dịch vụ AI trả về dữ liệu không hợp lệ.', 502);
        }

        return $json;
    }

    /** Kiểm tra và ép kiểu kết quả AI; mục không dùng được bị bỏ qua. */
    private function sanitize(array $json): array
    {
        $skills = collect($this->list($json['skills'] ?? null))
            ->filter(fn ($s) => is_string($s))
            ->map(fn ($s) => mb_substr(trim($s), 0, 100))
            ->filter()
            ->unique()
            ->take(100)
            ->values()
            ->all();

        $experiences = collect($this->list($json['experiences'] ?? null))
            ->filter(fn ($e) => is_array($e))
            ->map(function (array $e) {
                $company = $this->text($e['company'] ?? null, 255);
                $position = $this->text($e['position'] ?? null, 255);

                if (! $company && ! $position) {
                    return null;
                }

                return [
                    'company' => $company ?? 'Không rõ',
                    'position' => $position ?? 'Không rõ',
                    'years' => is_numeric($e['years'] ?? null) ? max(0, min(60, round((float) $e['years'], 1))) : 0,
                    'description' => $this->text($e['description'] ?? null, 5000),
                ];
            })
            ->filter()
            ->take(30)
            ->values()
            ->all();

        $educations = collect($this->list($json['educations'] ?? null))
            ->filter(fn ($e) => is_array($e))
            ->map(function (array $e) {
                $school = $this->text($e['school'] ?? null, 255);
                $major = $this->text($e['major'] ?? null, 255);

                if (! $school && ! $major) {
                    return null;
                }

                $start = $this->year($e['start_year'] ?? null);
                $end = $this->year($e['end_year'] ?? null);

                if ($start !== null && $end !== null && $end < $start) {
                    $end = null;
                }

                return [
                    'school' => $school ?? 'Không rõ',
                    'major' => $major ?? 'Không rõ',
                    'degree' => $this->text($e['degree'] ?? null, 255),
                    'start_year' => $start,
                    'end_year' => $end,
                ];
            })
            ->filter()
            ->take(20)
            ->values()
            ->all();

        return compact('skills', 'experiences', 'educations');
    }

    private function list(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private function text(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = mb_substr(trim($value), 0, $max);

        return $value === '' ? null : $value;
    }

    private function year(mixed $value): ?int
    {
        $year = is_numeric($value) ? (int) $value : null;

        return $year !== null && $year >= 1950 && $year <= 2100 ? $year : null;
    }

    private function markFailed(Cv $cv): void
    {
        try {
            $cv->update(['parse_status' => 'failed']);
        } catch (Throwable) {
            // Không để lỗi phụ che mất lỗi gốc.
        }
    }
}
