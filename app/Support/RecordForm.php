<?php

namespace App\Support;

use App\Models\AcademicSession;
use App\Models\Component;
use App\Models\Course;
use App\Models\Evaluation;
use App\Models\Record;
use Illuminate\Validation\Rule;

/**
 * Turns a component's field list (from the rubric JSON) into form rules and record attributes.
 *
 * Field kinds: text, textarea, number, score (1..5), select (with options).
 * "title" and "session" are real columns on `records`; every other field lives in records.data.
 *
 * Given the evaluation, two fields use the academic reference data (copied from SP3):
 *  - "session": the sessions that overlap the cycle (stored as the code, e.g. "261"),
 *    instead of the rubric's I / II / III; falls back to those when no sessions are loaded.
 *  - the course title of I-A and I-B: suggestions from the course list. Still free text, so a
 *    course missing from the list (or taught in another faculty) can be typed in.
 */
final class RecordForm
{
    private const COLUMN_FIELDS = ['title', 'session'];

    /** Components whose title is a course. */
    private const COURSE_COMPONENTS = ['I-A', 'I-B'];

    /**
     * Each field may also carry "labels" (option value => display text) and "suggestions"
     * (list of strings for a text field).
     *
     * @return list<array{key: string, label: string, kind: string, options: list<string>, labels?: array<string, string>, suggestions?: list<string>}>
     */
    public static function fields(Component $component, ?Evaluation $evaluation = null): array
    {
        $fields = array_values($component->fields ?? []);

        if ($evaluation === null) {
            return $fields;
        }

        return array_map(function (array $field) use ($component, $evaluation): array {
            if ($field['key'] === 'session' && $field['kind'] === 'select') {
                $sessions = AcademicSession::optionsFor($evaluation->cycle);

                if ($sessions !== []) {
                    $field['options'] = array_map('strval', array_keys($sessions));
                    $field['labels'] = $sessions;
                }
            }

            if ($field['key'] === 'title' && in_array($component->code, self::COURSE_COMPONENTS, true)) {
                $field['suggestions'] = Course::suggestionsFor($evaluation->pyd);
            }

            return $field;
        }, $fields);
    }

    /**
     * Validation rules for the form state, keyed as "form.<field>".
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(Component $component, ?Evaluation $evaluation = null): array
    {
        $rules = [];

        foreach (self::fields($component, $evaluation) as $field) {
            $rule = match ($field['kind']) {
                'number' => ['numeric', 'min:0', 'max:100000'],
                'score' => ['integer', 'between:1,5'],
                'select' => [Rule::in($field['options'] ?? [])],
                'textarea' => ['string', 'max:10000'],
                default => ['string', 'max:255'],
            };

            // A record needs a title, except fixed-criteria rows whose title is the criterion itself.
            $required = $field['key'] === 'title' && ! $component->criteria;

            $rules["form.{$field['key']}"] = [$required ? 'required' : 'nullable', ...$rule];
        }

        return $rules;
    }

    /** @return array<string, string> human labels for validation messages */
    public static function attributeNames(Component $component): array
    {
        $names = [];
        foreach (self::fields($component) as $field) {
            $names["form.{$field['key']}"] = $field['label'];
        }

        return $names;
    }

    /**
     * Current values of a record, as form state (empty strings for missing values).
     *
     * @return array<string, mixed>
     */
    public static function fill(Component $component, ?Record $record): array
    {
        $form = [];

        foreach (self::fields($component) as $field) {
            $key = $field['key'];
            $value = in_array($key, self::COLUMN_FIELDS, true) ? $record?->{$key} : $record?->field($key);
            $form[$key] = $value ?? '';
        }

        return $form;
    }

    /**
     * Validated form state -> record attributes (title, session, data).
     *
     * @param  array<string, mixed>  $form
     * @return array{title: ?string, session: ?string, data: array<string, mixed>}
     */
    public static function attributes(Component $component, array $form): array
    {
        $attributes = ['title' => null, 'session' => null, 'data' => []];

        foreach (self::fields($component) as $field) {
            $key = $field['key'];
            $value = $form[$key] ?? null;
            $value = is_string($value) ? trim($value) : $value;

            if ($value === '' || $value === null) {
                $value = null;
            } elseif ($field['kind'] === 'number') {
                $value = (float) $value;
            } elseif ($field['kind'] === 'score') {
                $value = (int) $value;
            }

            if (in_array($key, self::COLUMN_FIELDS, true)) {
                $attributes[$key] = $value === null ? null : (string) $value;
            } elseif ($value !== null) {
                $attributes['data'][$key] = $value;
            }
        }

        return $attributes;
    }

    /**
     * Fields a record still lacks before submission (same rule as the prototype: numbers, scores
     * and choices that feed the calculation must be filled; session and optional values excepted).
     *
     * @return list<string> labels of missing fields
     */
    public static function missingForSubmission(Component $component, Record $record): array
    {
        $missing = [];

        foreach (self::fields($component) as $field) {
            $needed = $field['kind'] === 'score'
                || (in_array($field['kind'], ['number', 'select'], true) && ! in_array($field['key'], ['session', 'value'], true));

            if (! $needed) {
                continue;
            }

            $value = in_array($field['key'], self::COLUMN_FIELDS, true) ? $record->{$field['key']} : $record->field($field['key']);

            if ($value === null || $value === '') {
                $missing[] = $field['label'];
            }
        }

        return $missing;
    }
}
