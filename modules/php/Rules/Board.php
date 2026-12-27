<?php

/**
 * Go West implementation : © Sarix
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 */

declare(strict_types=1);

namespace Bga\Games\GoWestSkellig\Rules;

final class Board
{
    /** @var list<Building> */
    private array $buildings = [];
    /** @var array<string, Building> */
    private array $occupied = [];

    /** @param list<Building> $buildings */
    public function __construct(public readonly GameMap $map, array $buildings = [])
    {
        foreach ($buildings as $building) {
            $this->add($building);
        }
    }

    public function add(Building $building): void
    {
        $this->buildings[] = $building;
        foreach ($building->cells as [$x, $y]) {
            $this->occupied[Geometry::key($x, $y)] = $building;
        }
    }

    public function isOccupied(int $x, int $y): bool
    {
        return isset($this->occupied[Geometry::key($x, $y)]);
    }

    /**
     * Whether an adjacent cell counts as the given terrain. Built-over terrain no longer
     * counts (p. 6); the river cells of canals count as river in every respect.
     */
    public function offersTerrain(int $x, int $y, string $terrain): bool
    {
        $building = $this->occupied[Geometry::key($x, $y)] ?? null;
        if ($building === null) {
            return $this->map->terrain($x, $y) === $terrain;
        }
        return $terrain === GameMap::RIVER && in_array([$x, $y], $building->riverCells, true);
    }

    /** @return list<Building> */
    public function buildings(): array
    {
        return $this->buildings;
    }

    /**
     * Single place deciding what counts as "own" (prepares the team variant).
     */
    public function isOwn(int $playerId, Building $building): bool
    {
        return $building->owner === $playerId;
    }

    /**
     * Forest cells the player may build on as if they were steppe (p. 8).
     *
     * @return array<string, array{int,int}>
     */
    public function clearedForest(int $playerId): array
    {
        $result = [];
        foreach ($this->buildings as $building) {
            if ($building->type !== Building::LUMBER || !$this->isOwn($playerId, $building)) {
                continue;
            }
            foreach ($building->cells as [$x, $y]) {
                if (!isset($result[Geometry::key($x, $y)])) {
                    $result += $this->map->forestRegion($x, $y);
                }
            }
        }
        return $result;
    }

    /**
     * The building area containing $start: connected buildings accepted by $filter (p. 7).
     *
     * @param callable(Building): bool $filter
     * @return list<Building>
     */
    public function area(Building $start, callable $filter): array
    {
        $area = [$start];
        $rest = array_filter($this->buildings, fn (Building $b) => $b !== $start && $filter($b));
        for ($i = 0; $i < count($area); $i++) {
            foreach ($rest as $key => $candidate) {
                if (Geometry::touches($area[$i]->cells, $candidate->cells)) {
                    $area[] = $candidate;
                    unset($rest[$key]);
                }
            }
        }
        return $area;
    }

    /** @return list<Building> other buildings within "Umkreis" $range of $building */
    public function within(Building $building, int $range): array
    {
        return array_values(array_filter(
            $this->buildings,
            fn (Building $b) => $b !== $building && Geometry::distance($building->cells, $b->cells) <= $range,
        ));
    }
}
