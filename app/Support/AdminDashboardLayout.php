<?php

namespace App\Support;

final class AdminDashboardLayout
{
    public const IDS = ['metrics', 'operations', 'trends', 'plugins', 'media', 'members'];

    public const SIZES = ['half', 'wide'];

    /** @return list<array{id: string, size: string, hidden: bool}> */
    public static function normalize(?array $layout): array
    {
        $items = [];
        foreach ($layout ?? [] as $item) {
            if (! is_array($item) || ! is_string($item['id'] ?? null) || ! in_array($item['id'], self::IDS, true) || isset($items[$item['id']])) {
                continue;
            }

            $id = $item['id'];
            $items[$id] = [
                'id' => $id,
                'size' => in_array($item['size'] ?? null, self::SIZES, true) ? $item['size'] : 'wide',
                'hidden' => $id !== 'operations' && ($item['hidden'] ?? false) === true,
            ];
        }
        foreach (self::IDS as $id) {
            $items[$id] ??= ['id' => $id, 'size' => 'wide', 'hidden' => false];
        }

        return array_values($items);
    }
}
