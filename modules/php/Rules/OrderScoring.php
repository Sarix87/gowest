<?php

/**
 * Go West implementation : © Sarix
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 */

declare(strict_types=1);

namespace Bga\Games\GoWestSkellig\Rules;

/**
 * Money of the order cards, counted at the end of the game on the final map.
 * The order building itself counts if it fits the wording. Built-over river no longer counts.
 * Of several equally large "largest" areas the one paying most counts.
 */
final class OrderScoring
{
    public static function score(Board $board, CardDef $card, Building $order): int
    {
        $player = $order->owner;
        $own = array_values(array_filter($board->buildings(), fn (Building $b) => $board->isOwn($player, $b)));
        $ofType = fn (string $type) => array_values(array_filter($own, fn (Building $b) => $b->type === $type));
        $opponent = fn (Building $b) => !$board->isOwn($player, $b);
        $largest = fn (?string $type = null) => self::largest(self::areas($board, $type === null ? $own : $ofType($type)));
        $atRiver = fn (array $buildings) => self::count($buildings, fn (Building $b) => self::touchesRiver($board, $b));
        $names = fn (string $type) => count(array_unique(array_map(fn (Building $b) => self::name($b), $ofType($type))));

        switch ($card->scoring['kind']) {
            case 'sawmill':
                return self::hasMost($board, $player, Building::LUMBER) ? 15 : 0;

            case 'military_fort':
                return self::hasMost($board, $player, Building::MINE) ? 15 : 0;

            case 'water_mill':
                return 3 * count($largest(Building::FARM)[0] ?? []);

            case 'barbed_wire':
                return 3 * self::count($ofType(Building::FARM), fn (Building $farm) => self::touching(
                    $board, [$farm], fn (Building $b) => $b->type === Building::FARM && $opponent($b),
                ) !== []);

            case 'canals':
                return 2 * $atRiver($ofType(Building::FARM));

            case 'trading_post':
                $symbols = [];
                foreach ($ofType(Building::FARM) as $farm) {
                    $symbols[] = GameData::cards()[$farm->card]->farmSymbol;
                }
                return 5 * count(array_filter(array_count_values($symbols), fn (int $n) => $n > 1));

            case 'bridge':
                return 3 * self::count(self::areas($board, $own), fn (array $area) => self::count(
                    $area, fn (Building $b) => $b->type === Building::LUMBER,
                ) > 0);

            case 'construction_company':
                return 3 * intdiv(count(self::touching($board, $ofType(Building::LUMBER), fn () => true)), 2);

            case 'oil_fields':
                return 4 * self::count($ofType(Building::PRODUCTION), fn (Building $p) => self::touching($board, [$p], $opponent) !== []);

            case 'doctor':
                $counts = array_map(
                    fn (array $area) => count(self::touching($board, $area, fn (Building $b) => !in_array($b, $area, true))),
                    $largest(Building::CITY),
                );
                return 3 * intdiv(max([0, ...$counts]), 2);

            case 'harbor':
                return 5 * intdiv($atRiver($ofType(Building::CITY)), 2);

            case 'town_center':
                return 3 * $names(Building::CITY);

            case 'capitol':
                return 5 * intdiv(count($largest(Building::CITY)[0] ?? []), 2);

            case 'mine_cart':
                $mines = $ofType(Building::MINE);
                return 3 * self::count($mines, fn (Building $mine) => self::touching(
                    $board, [$mine], fn (Building $b) => in_array($b, $mines, true),
                ) !== []);

            case 'dynamite':
                return 3 * count(self::areas($board, $ofType(Building::MINE)));

            case 'steamboat':
                return 3 * intdiv($atRiver($own), 2);

            case 'telegraph': // two equally large areas: the second one has the same size
                $sizes = array_map('count', self::areas($board, $own));
                rsort($sizes);
                return 2 * ($sizes[1] ?? 0);

            case 'movie_theater':
                return 3 * self::count($own, fn (Building $b) => self::isSurrounded($board, $b->cells));

            case 'postal_service':
                return 4 * self::count(self::areas($board, $own), fn (array $area) => count($area) >= 3);

            case 'airfield':
                return 3 * $names(Building::PRODUCTION);

            case 'railroad':
                return count($largest()[0] ?? []);

            case 'newspaper':
                return 3 * count(self::touching($board, $own, fn (Building $b) => $b->type === Building::ORDER));

            case 'bandit_camp':
                return self::count($own, fn (Building $b) => self::touching($board, [$b], $opponent) !== []);

            case 'power_plant':
                $counts = array_map(
                    fn (array $area) => self::count($area, fn (Building $b) => $b->type === Building::PRODUCTION),
                    $largest(),
                );
                return 3 * max([0, ...$counts]);

            default:
                throw new \LogicException('Unknown order card ' . $card->scoring['kind']);
        }
    }

    /** Whether every field next to the cells is built on; a building at the edge of the map never is. */
    public static function isSurrounded(Board $board, array $cells): bool
    {
        foreach (Geometry::neighbours($cells) as [$x, $y]) {
            if (!$board->isOccupied($x, $y)) {
                return false;
            }
        }
        return true;
    }

    /** Strictly more buildings of this type than every other player: a tie pays nothing. */
    private static function hasMost(Board $board, int $player, string $type): bool
    {
        $own = 0;
        $others = [];
        foreach ($board->buildings() as $building) {
            if ($building->type !== $type) {
                continue;
            }
            if ($board->isOwn($player, $building)) {
                $own++;
            } else {
                $others[$building->owner] = ($others[$building->owner] ?? 0) + 1;
            }
        }
        return $own > max([0, ...array_values($others)]);
    }

    private static function count(array $items, callable $filter): int
    {
        return count(array_filter($items, $filter));
    }

    private static function name(Building $building): string
    {
        return GameData::cards()[$building->card]->name;
    }

    private static function touchesRiver(Board $board, Building $building): bool
    {
        foreach (Geometry::neighbours($building->cells) as [$x, $y]) {
            if ($board->offersTerrain($x, $y, GameMap::RIVER)) {
                return true;
            }
        }
        return false;
    }

    /** @return list<Building> buildings accepted by $filter that share an edge with one of $members, each once */
    private static function touching(Board $board, array $members, callable $filter): array
    {
        $result = [];
        foreach ($board->buildings() as $other) {
            if (!$filter($other)) {
                continue;
            }
            foreach ($members as $member) {
                if ($member !== $other && Geometry::touches($member->cells, $other->cells)) {
                    $result[] = $other;
                    break;
                }
            }
        }
        return $result;
    }

    /** @return list<list<Building>> the building areas formed by these buildings */
    private static function areas(Board $board, array $buildings): array
    {
        $areas = [];
        while ($buildings) {
            $area = $board->area(reset($buildings), fn (Building $b) => in_array($b, $buildings, true));
            $areas[] = $area;
            $buildings = array_filter($buildings, fn (Building $b) => !in_array($b, $area, true));
        }
        return $areas;
    }

    /** @return list<list<Building>> all areas of the largest size */
    private static function largest(array $areas): array
    {
        $size = max([0, ...array_map('count', $areas)]);
        return array_values(array_filter($areas, fn (array $area) => count($area) === $size));
    }
}
