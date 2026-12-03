<?php
namespace App\Services;

use App\Exceptions\CvParseException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

/** PB14a: trích xuất văn bản thô từ file CV (PDF hoặc DOCX). */
class CvTextExtractor
{
    public const MIN_LENGTH = 50;
    public const MAX_LENGTH = 50000;
    private const MAX_DOCX_XML_BYTES = 20 * 1024 * 1024;

    /** Nhận dạng theo nội dung file (không tin đuôi file): 'pdf' | 'docx' | 'jpg' | 'png' | 'webp' | null */
    public static function detectType(string $absolutePath): ?string
    {
        $head = @file_get_contents($absolutePath, false, null, 0, 12);

        if ($head === false) {
            return null;
        }

        if (str_starts_with($head, '%PDF')) {
            return 'pdf';
        }

        if (str_starts_with($head, "\xFF\xD8\xFF")) {
            return 'jpg';
        }

        if (str_starts_with($head, "\x89PNG\r\n\x1A\n")) {
            return 'png';
        }

        if (strlen($head) >= 12 && substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP') {
            return 'webp';
        }

        if (str_starts_with($head, "PK\x03\x04")) {
            $zip = new ZipArchive();

            if ($zip->open($absolutePath) === true) {
                $isDocx = $zip->locateName('word/document.xml') !== false;
                $zip->close();

                return $isDocx ? 'docx' : null;
            }
        }

        return null;
    }

    public static function isImageType(?string $type): bool
    {
        return in_array($type, ['jpg', 'png', 'webp'], true);
    }

    public static function mimeForType(string $type): ?string
    {
        return match ($type) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => null,
        };
    }

    /** @throws CvParseException */
    public function extract(string $relativePath): string
    {
        $disk = Storage::disk('local');

        if (! $disk->exists($relativePath)) {
            throw new CvParseException('Không tìm thấy file CV trên máy chủ.', 404);
        }

        $path = $disk->path($relativePath);

        $text = match (self::detectType($path)) {
            'pdf' => $this->fromPdf($path),
            'docx' => $this->fromDocx($path),
            default => throw new CvParseException('Định dạng file không được hỗ trợ. Chỉ đọc được PDF hoặc DOCX.', 422),
        };

        $text = $this->clean($text);

        if (mb_strlen($text) < self::MIN_LENGTH) {
            throw new CvParseException(
                'Không đọc được nội dung văn bản trong CV. File có thể là ảnh quét hoặc bị hỏng (hệ thống chưa hỗ trợ nhận dạng ký tự OCR).',
                422
            );
        }

        return $text;
    }

    private function fromPdf(string $path): string
    {
        try {
            return (new Parser())->parseFile($path)->getText();
        } catch (Throwable $e) {
            Log::warning('PDF extract failed', ['error' => $e->getMessage()]);

            throw new CvParseException('Không đọc được file PDF (file có thể bị hỏng hoặc đặt mật khẩu).', 422, $e);
        }
    }

    private function fromDocx(string $path): string
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            throw new CvParseException('Không đọc được file DOCX (file có thể bị hỏng).', 422);
        }

        $stat = $zip->statName('word/document.xml');

        if (! $stat || $stat['size'] > self::MAX_DOCX_XML_BYTES) {
            $zip->close();

            throw new CvParseException('File DOCX không hợp lệ hoặc quá lớn khi giải nén.', 422);
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xml === false) {
            throw new CvParseException('Không đọc được nội dung file DOCX.', 422);
        }

        // Giữ ngắt đoạn, ngắt dòng và ô bảng trước khi bỏ thẻ.
        $xml = preg_replace(
            ['/<\/w:p>/', '/<w:br\s*\/>/', '/<\/w:tc>/', '/<w:tab\s*\/>/'],
            ["\n", "\n", "\t", "\t"],
            $xml
        ) ?? $xml;

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function clean(string $text): string
    {
        $text = str_replace("\0", '', mb_scrub($text));
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s*\n\s*/u', "\n", $text) ?? $text;

        return mb_substr(trim($text), 0, self::MAX_LENGTH);
    }
}
