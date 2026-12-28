<?php

/**
 * Go West implementation : © Sarix
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 */

declare(strict_types=1);

namespace Bga\Games\GoWestSkellig\Rules;

/** Building rules (p. 4, 6, 8, 10). */
final class Placement
{
    public const OK = null;
    public const OUTSIDE = 'outside';
    public const OCCUPIED = 'occupied';
    public const TERRAIN = 'terrain';
    public const NOT_ADJACENT = 'not_adjacent';
    public const NEEDS_TERRAIN = 'needs_terrain';
    public const FORBIDDEN_TERRAIN = 'forbidden_terrain';
    public const NEEDS_TYPE = 'needs_type';
    public const TOO_CLOSE = 'too_close';

    /** @return list<array{int,int}> board cells of the card with its top left corner at x,y */
    public static function cells(CardDef $card, int $x, int $y, int $orientation): array
    {
        return array_map(fn (array $c) => [$c[0] + $x, $c[1] + $y], Shape::orient($card->shape, $orientation));
    }

    /** @return ?string null if legal, otherwise the violated rule */
    public static function check(Board $board, CardDef $card, int $playerId, int $x, int $y, int $orientation): ?string
    {
        return self::checkCells($board, $card, $playerId, self::cells($card, $x, $y, $orientation), $board->clearedForest($playerId));
    }

    /**
     * For every orientation the first one that looks identical (same cells with the same
     * per-cell terrain). Legal positions are only listed for those.
     *
     * @return list<int>
     */
    public static function canonicalOrientations(CardDef $card): array
    {
        $first = [];
        $result = [];
        for ($orientation = 0; $orientation < Shape::ORIENTATIONS; $orientation++) {
            $signature = [];
            foreach (Shape::orient($card->shape, $orientation) as $i => [$x, $y]) {
                $signature[] = "$x,$y," . ($card->cellTerrain[$i] ?? $card->terrain)
                    . (in_array($i, $card->riverCells, true) ? ',river' : '');
            }
            sort($signature);
            $result[] = $first[implode(';', $signature)] ??= $orientation;
        }
        return $result;
    }

    /** @return array<int, list<int>> legal positions (y * size + x) per orientation */
    public static function legalPositions(Board $board, CardDef $card, int $playerId): array
    {
        $size = $board->map->size;
        $cleared = $board->clearedForest($playerId);
        $result = [];
        foreach (array_unique(self::canonicalOrientations($card)) as $orientation) {
            $shape = Shape::orient($card->shape, $orientation);
            for ($y = 0; $y < $size; $y++) {
                for ($x = 0; $x < $size; $x++) {
                    $cells = array_map(fn (array $c) => [$c[0] + $x, $c[1] + $y], $shape);
                    if (self::checkCells($board, $card, $playerId, $cells, $cleared) === self::OK) {
                        $result[$orientation][] = $y * $size + $x;
                    }
                }
            }
        }
        return $result;
    }

    private static function checkCells(Board $board, CardDef $card, int $playerId, array $cells, array $cleared): ?string
    {
        $map = $board->map;
        foreach ($cells as $i => [$x, $y]) {
            if (!$map->contains($x, $y)) {
                return self::OUTSIDE;
            }
            if ($board->isOccupied($x, $y)) {
                return self::OCCUPIED;
            }
            $required = $card->cellTerrain[$i] ?? $card->terrain;
            $matches = $map->terrain($x, $y) === $required
                || ($required === GameMap::STEPPE && isset($cleared[Geometry::key($x, $y)]));
            if (!$matches) {
                return self::TERRAIN;
            }
        }

        $own = array_filter($board->buildings(), fn (Building $b) => $board->isOwn($playerId, $b));
        // The first building of a player (the Kontor) has nothing to be adjacent to.
        if (!$card->wagon && $own && !self::touchesAny($cells, $own)) {
            return self::NOT_ADJACENT;
        }

        $neighbours = Geometry::neighbours($cells);
        foreach ($card->needsTerrain as $terrain => $minimum) {
            // built-over cells no longer count (p. 6); cleared forest does not count as steppe (p. 8)
            $found = array_filter(
                $neighbours,
                fn (array $c) => $board->offersTerrain($c[0], $c[1], $terrain),
            );
            if (count($found) < $minimum) {
                return self::NEEDS_TERRAIN;
            }
        }
        foreach ($card->forbidsTerrain as $terrain) {
            foreach ($neighbours as [$x, $y]) {
                if ($board->offersTerrain($x, $y, $terrain)) {
                    return self::FORBIDDEN_TERRAIN;
                }
            }
        }
        if (($card->needsType || $card->requires) && !self::meetsRequirements($board, $card, $playerId, $cells)) {
            return self::NEEDS_TYPE;
        }
        if ($card->keepDistance !== null) {
            foreach ($board->buildings() as $other) {
                if ($other->card === $card->key && Geometry::distance($cells, $other->cells) <= $card->keepDistance) {
                    return self::TOO_CLOSE;
                }
            }
        }
        return self::OK;
    }

    /** Conditions of the order cards on the surroundings. */
    private static function meetsRequirements(Board $board, CardDef $card, int $playerId, array $cells): bool
    {
        $adjacent = array_filter($board->buildings(), fn (Building $b) => Geometry::touches($cells, $b->cells));
        $types = array_count_values(array_map(fn (Building $b) => $b->type, $adjacent));
        foreach ($card->needsType as $type => $minimum) {
            if (($types[$type] ?? 0) < $minimum) {
                return false;
            }
        }
        $requires = $card->requires;
        if (count($adjacent) < ($requires['buildings'] ?? 0) || count($types) < ($requires['types'] ?? 0)
            || count(array_filter($adjacent, fn (Building $b) => !$board->isOwn($playerId, $b))) < ($requires['opponents'] ?? 0)) {
            return false;
        }
        if (isset($requires['cityArea'])) {
            $city = fn (Building $b) => $b->type === Building::CITY;
            $large = array_filter($adjacent, fn (Building $b) => $city($b) && count($board->area($b, $city)) >= $requires['cityArea']);
            if (!$large) {
                return false;
            }
        }
        if (isset($requires['edge'])) {
            $last = $board->map->size - 1;
            if (!array_filter($cells, fn (array $c) => $c[0] === 0 || $c[1] === 0 || $c[0] === $last || $c[1] === $last)) {
                return false;
            }
        }
        return !isset($requires['surrounded']) || OrderScoring::isSurrounded($board, $cells);
    }

    /** @param array<Building> $buildings */
    private static function touchesAny(array $cells, array $buildings): bool
    {
        foreach ($buildings as $building) {
            if (Geometry::touches($cells, $building->cells)) {
                return true;
            }
        }
        return false;
    }
}
