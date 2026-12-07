<?php

namespace App\Automation;

/**
 * A kind of node in a workflow: a trigger, a condition, an action or a flow
 * step (delay, stop). Its fields describe the configuration the builder
 * shows and the server checks; nothing secret is ever a field.
 *
 * A field: name, label, type (text, textarea, number, select, boolean, time,
 * server, group, event, weekdays), required, options (select: value => label),
 * min/max (number), default, help, needs (server: capabilities the chosen
 * server must have).
 */
abstract class Node
{
    public const TRIGGER = 'trigger';

    public const CONDITION = 'condition';

    public const ACTION = 'action';

    public const FLOW = 'flow';

    abstract public function key(): string;

    abstract public function kind(): string;

    abstract public function label(): string;

    public function description(): string
    {
        return '';
    }

    /** Group in the builder's palette. */
    public function category(): string
    {
        return $this->kind();
    }

    /** @return list<array<string, mixed>> */
    public function fields(): array
    {
        return [];
    }

    /** Takes away access or data: may need approval and counts for the sweep limit. */
    public function destructive(): bool
    {
        return false;
    }

    /**
     * The staff permissions an admin needs to put this step in a workflow
     * (save, enable, run, approve): a workflow never does more than its
     * editor may do by hand.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return [];
    }

    /** What the run's subject must be ('user', 'server', null for any). */
    public function subject(): ?string
    {
        return null;
    }

    /**
     * Problems with a configuration, as sentences for the admin.
     *
     * @param  array<string, mixed>  $config
     * @return list<string>
     */
    public function validate(array $config): array
    {
        $errors = [];
        foreach ($this->fields() as $field) {
            $name = $field['name'];
            $value = $config[$name] ?? null;
            $empty = $value === null || $value === '' || $value === [];
            if ($empty) {
                if ($field['required'] ?? false) {
                    $errors[] = __(':field is required.', ['field' => $field['label']]);
                }

                continue;
            }
            $errors = [...$errors, ...$this->checkField($field, $value)];
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<string>
     */
    private function checkField(array $field, mixed $value): array
    {
        $label = $field['label'];

        if (! in_array($field['type'], ['weekdays', 'libraries'], true) && ! is_scalar($value)) {
            return [__('Choose a value for :field.', ['field' => $label])];
        }

        return match ($field['type']) {
            'number' => ! is_numeric($value) || (int) $value != $value ? [__(':field must be a whole number.', ['field' => $label])]
                : (isset($field['min']) && $value < $field['min'] ? [__(':field must be at least :min.', ['field' => $label, 'min' => $field['min']])]
                : (isset($field['max']) && $value > $field['max'] ? [__(':field must be at most :max.', ['field' => $label, 'max' => $field['max']])] : [])),
            'select', 'event' => is_string($value) && array_key_exists($value, $field['options'] ?? []) ? [] : [__('Choose a value for :field.', ['field' => $label])],
            'time' => is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? [] : [__(':field must be a time like 18:30.', ['field' => $label])],
            'boolean' => is_bool($value) ? [] : [__(':field must be on or off.', ['field' => $label])],
            'weekdays' => is_array($value) && $value !== [] && array_filter($value, fn ($day) => ! is_int($day) || $day < 0 || $day > 6) === [] ? [] : [__('Choose at least one day for :field.', ['field' => $label])],
            'server', 'group', 'template' => is_int($value) || ctype_digit((string) $value) ? [] : [__('Choose a value for :field.', ['field' => $label])],
            'libraries' => is_array($value) && count($value) <= 200 && array_filter($value, fn ($id) => ! is_string($id) || mb_strlen($id) > 100) === [] ? [] : [__('Choose libraries for :field.', ['field' => $label])],
            'text', 'textarea' => is_string($value) && mb_strlen($value) <= ($field['max'] ?? 1000) ? [] : [__(':field is too long.', ['field' => $label])],
            default => [],
        };
    }

    /** @return array<string, mixed> for the builder */
    public function describe(): array
    {
        return [
            'type' => $this->key(), 'kind' => $this->kind(), 'category' => $this->category(), 'label' => $this->label(),
            'description' => $this->description(), 'fields' => $this->fields(), 'destructive' => $this->destructive(), 'subject' => $this->subject(),
        ];
    }
}
