<?php

namespace App\Analytics;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** A time range for statistics (24 h, 7, 30, 90 days or chosen dates) and the same length just before it, to compare. */
final class Period
{
    public const RANGES = ['24h', '7d', '30d', '90d', 'custom'];

    public function __construct(public readonly Carbon $from, public readonly Carbon $to, public readonly string $range) {}

    public static function fromRequest(Request $request): self
    {
        $range = in_array($request->query('range'), self::RANGES, true) ? (string) $request->query('range') : '7d';
        if ($range === 'custom') {
            $from = self::date($request->query('from'));
            $to = self::date($request->query('to'));
            $to = $to?->copy()->endOfDay()->min(now());
            if ($from !== null && $to !== null && $from->lte($to)) {
                return new self($from->copy()->startOfDay()->max($to->copy()->subDays(730)), $to, 'custom');
            }
            $range = '7d';
        }

        return self::of($range);
    }

    public static function of(string $range): self
    {
        $to = now();

        return new self(match ($range) {
            '24h' => $to->copy()->subDay(), '30d' => $to->copy()->subDays(30), '90d' => $to->copy()->subDays(90), default => $to->copy()->subDays(7)
        }, $to, $range === 'custom' ? '7d' : $range);
    }

    public function previous(): self
    {
        $length = $this->to->getTimestamp() - $this->from->getTimestamp();

        return new self($this->from->copy()->subSeconds($length), $this->from->copy(), $this->range);
    }

    public function days(): int
    {
        return max(1, (int) ceil(($this->to->getTimestamp() - $this->from->getTimestamp()) / 86400));
    }

    /** Hours when the range is a day, else days. */
    public function hourly(): bool
    {
        return $this->days() <= 2;
    }

    public function key(): string
    {
        return $this->from->format('YmdHi').'-'.$this->to->format('YmdHi');
    }

    /** @return array{range: string, from: string, to: string, days: int} */
    public function toArray(): array
    {
        return ['range' => $this->range, 'from' => $this->from->toIso8601String(), 'to' => $this->to->toIso8601String(), 'days' => $this->days()];
    }

    private static function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) ? Carbon::createFromFormat('Y-m-d', $value)->startOfDay() : null;
    }
}
