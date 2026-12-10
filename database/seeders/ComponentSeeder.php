<?php

namespace Database\Seeders;

use App\Models\Component;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Loads the TERAS + JALUR rubric (31 components) from database/data/teras_jalur_2026.json,
 * which is a copy of the Python prototype's config.json.
 *
 * Safe to run again: it updates components by (scheme, code) instead of duplicating them.
 * Note: in the JSON, every component's fields include "session" and "title". In this app those
 * two are real columns on `records`; the remaining fields are stored in records.data.
 */
class ComponentSeeder extends Seeder
{
    public const SCHEME = 'teras_jalur_2026';

    public function run(): void
    {
        $path = database_path('data/teras_jalur_2026.json');
        $config = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);

        $grades = $config['grades']; // ["DK41", "DK45", "DK52", "DK54", "JUSA"]

        foreach ($config['sections'] as $order => $section) {
            if (count($section['weights']) !== count($grades)) {
                throw new RuntimeException("Component {$section['id']}: expected one weight per grade.");
            }

            Component::updateOrCreate(
                ['scheme' => self::SCHEME, 'code' => $section['id']],
                [
                    'group_code' => $section['group'],
                    'title' => $section['title'],
                    'method' => $section['method'],
                    // [6, 6, 6, 6, 6] -> {"DK41": 6, "DK45": 6, ...}
                    'weights_by_grade' => array_combine($grades, $section['weights']),
                    'minimum_records' => $section['minimum'] ?? 0,
                    'shares_records_of' => $section['share'] ?: null,
                    'fields' => $section['fields'] ?: null,
                    'criteria' => $section['criteria'] ?: null,
                    'rubric' => $section['rubric'] ?: null,
                    'grade_indicators' => $section['grade_indicators'] ?? null,
                    'help' => $section['help'] ?: null,
                    'sort_order' => $order + 1,
                ],
            );
        }

        $this->command?->info(count($config['sections']).' components seeded for '.self::SCHEME.'.');
    }
}
