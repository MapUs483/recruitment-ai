<?php
namespace App\Services;

use App\Models\Skill;

/** Chuẩn hóa tên kỹ năng AI trả về theo danh mục `skills`. */
class SkillNormalizer
{
    // Khóa đã ở dạng key(): chữ thường, bỏ khoảng trắng và dấu câu (trừ + và #).
    private const ALIASES = [
        'reactjs' => 'React',
        'vue' => 'Vue.js',
        'vuejs' => 'Vue.js',
        'vue3' => 'Vue.js',
        'node' => 'Node.js',
        'nodejs' => 'Node.js',
        'js' => 'JavaScript',
        'ecmascript' => 'JavaScript',
        'ts' => 'TypeScript',
        'html5' => 'HTML',
        'css3' => 'CSS',
        'tailwind' => 'Tailwind CSS',
        'postgres' => 'PostgreSQL',
        'mongo' => 'MongoDB',
        'ml' => 'Machine Learning',
        'naturallanguageprocessing' => 'NLP',
        'restful' => 'REST API',
        'restfulapi' => 'REST API',
        'csharp' => 'C#',
        'amazonwebservices' => 'AWS',
        'english' => 'Tiếng Anh',
    ];

    /**
     * @param  array<int, mixed>  $rawNames
     * @return array{skills: array<int, string>, unmatched: array<int, string>}  skills: [skill_id => tên chuẩn]
     */
    public function normalize(array $rawNames): array
    {
        $byKey = [];

        foreach (Skill::all(['id', 'name']) as $skill) {
            $byKey[$this->key($skill->name)] = $skill;
        }

        $matched = [];
        $unmatched = [];

        foreach (array_slice($rawNames, 0, 100) as $raw) {
            if (! is_string($raw)) {
                continue;
            }

            $raw = mb_substr(trim($raw), 0, 100);

            if ($raw === '') {
                continue;
            }

            $key = $this->key($raw);
            $skill = $byKey[$key] ?? null;

            if (! $skill && isset(self::ALIASES[$key])) {
                $skill = $byKey[$this->key(self::ALIASES[$key])] ?? null;
            }

            if ($skill) {
                $matched[$skill->id] = $skill->name;
            } else {
                $unmatched[mb_strtolower($raw)] = $raw;
            }
        }

        return ['skills' => $matched, 'unmatched' => array_values($unmatched)];
    }

    private function key(string $name): string
    {
        return preg_replace('/[^\p{L}\p{N}+#]+/u', '', mb_strtolower($name)) ?? '';
    }
}
