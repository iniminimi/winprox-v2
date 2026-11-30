<?php

namespace App\Support;

use App\Models\ClockPoint;
use App\Models\Issue;
use App\Models\Location;
use App\Models\Task;
use App\Models\Unit;
use App\Models\User;

class EntityDetailNavigation
{
    /**
     * @return array{firstId: ?int, prevId: ?int, nextId: ?int, lastId: ?int}
     */
    public static function forLocation(Location $location): array
    {
        $ids = Location::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->pluck('id')
            ->all();

        return self::resolve($ids, $location->id);
    }

    public static function forIssue(Issue $issue): array
    {
        $ids = Issue::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->pluck('id')
            ->all();

        return self::resolve($ids, $issue->id);
    }

    /**
     * Clock Points in de volgorde van de lijst, alleen de locaties van de kijker.
     *
     * @return array{firstId: ?int, prevId: ?int, nextId: ?int, lastId: ?int}
     */
    public static function forClockPoint(ClockPoint $clockPoint, User $user): array
    {
        $ids = ClockPoint::query()
            ->visibleTo($user)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return self::resolve($ids, (int) $clockPoint->id);
    }

    /**
     * Lokalen op naam, alleen de locaties van de kijker.
     *
     * @return array{firstId: ?int, prevId: ?int, nextId: ?int, lastId: ?int}
     */
    public static function forUnit(Unit $unit, User $user): array
    {
        $ids = Unit::query()
            ->accessibleTo($user)
            ->orderBy('name')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return self::resolve($ids, (int) $unit->id);
    }

    /**
     * @return array{firstId: ?int, prevId: ?int, nextId: ?int, lastId: ?int}
     */
    public static function forTask(Task $task): array
    {
        $ids = Task::query()
            ->forApprovedIssue()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->pluck('id')
            ->all();

        return self::resolve($ids, $task->id);
    }

    /**
     * @param  list<int>  $ids
     * @return array{firstId: ?int, prevId: ?int, nextId: ?int, lastId: ?int}
     */
    private static function resolve(array $ids, int $currentId): array
    {
        $index = array_search($currentId, $ids, true);
        $count = count($ids);

        return [
            'firstId' => $count > 0 ? $ids[0] : null,
            'prevId' => ($index !== false && $index > 0) ? $ids[$index - 1] : null,
            'nextId' => ($index !== false && $index < $count - 1) ? $ids[$index + 1] : null,
            'lastId' => $count > 0 ? $ids[$count - 1] : null,
        ];
    }
}
