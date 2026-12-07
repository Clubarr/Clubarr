<?php

namespace App\Automation\Nodes\Conditions;

use App\Automation\Condition;
use App\Automation\RunContext;

/** Compares a detail of the event that started the run (e.g. the server's name). */
final class EventField extends Condition
{
    public function key(): string
    {
        return 'condition.event_field';
    }

    public function label(): string
    {
        return 'Event detail';
    }

    public function description(): string
    {
        return 'Compare a detail of the event that started the run, such as a server name or a reason.';
    }

    public function category(): string
    {
        return 'logic';
    }

    public function fields(): array
    {
        return [
            ['name' => 'field', 'label' => 'Detail', 'type' => 'text', 'required' => true, 'max' => 60, 'help' => 'The name of the detail, e.g. server, reason, title.'],
            ['name' => 'operator', 'label' => 'Comparison', 'type' => 'select', 'required' => true, 'default' => 'equals',
                'options' => ['equals' => 'Is', 'not_equals' => 'Is not', 'contains' => 'Contains', 'greater' => 'Is more than', 'less' => 'Is less than', 'present' => 'Is there']],
            ['name' => 'value', 'label' => 'Value', 'type' => 'text', 'max' => 200],
        ];
    }

    public function test(RunContext $context, array $config): bool
    {
        $meta = (array) ($context->event()['meta'] ?? []);
        $actual = data_get($meta, (string) ($config['field'] ?? ''));
        $expected = (string) ($config['value'] ?? '');
        $text = is_scalar($actual) ? (string) $actual : (is_array($actual) ? implode(', ', array_map('strval', array_filter($actual, 'is_scalar'))) : '');

        return match ($config['operator'] ?? 'equals') {
            'equals' => $actual !== null && mb_strtolower($text) === mb_strtolower($expected),
            'not_equals' => mb_strtolower($text) !== mb_strtolower($expected),
            'contains' => $expected !== '' && str_contains(mb_strtolower($text), mb_strtolower($expected)),
            'greater' => is_numeric($actual) && is_numeric($expected) && $actual > $expected,
            'less' => is_numeric($actual) && is_numeric($expected) && $actual < $expected,
            'present' => $actual !== null && $actual !== '',
            default => false,
        };
    }
}
