<?php

/**
 * Go West implementation : © Sarix
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 */

declare(strict_types=1);

namespace Bga\Games\GoWestSkellig\Rules;

/** Money earned when a building is built. */
final class Scoring
{
    /** 1 $ per bonus symbol of the same type on the player's earlier cards (p. 10). */
    public static function buildBonus(array $earlierCards, string $type): int
    {
        $bonus = 0;
        foreach ($earlierCards as $card) {
            $bonus += count(array_keys($card->bonus, $type, true));
        }
        return $bonus;
    }

    /**
     * Value of the card's own condition. $building must already be on the board.
     * Farm sets are handled by FarmSets, order cards are scored at game end.
     */
    public static function card(Board $board, CardDef $card, Building $building): int
    {
        if ($card->type === Building::ORDER) {
            return 0;
        }
        $rule = $card->scoring;
        switch ($rule['kind'] ?? null) {
            case null:
                return 0;

            case 'fixed_plus_terrain': // e.g. lumberjack
                foreach (Geometry::neighbours($building->cells) as [$x, $y]) {
                    if ($board->offersTerrain($x, $y, $rule['terrain'])) {
                        return $rule['base'] + $rule['extra'];
                    }
                }
                return $rule['base'];

            case 'ore': // mines
                $money = 0;
                foreach ($building->cells as [$x, $y]) {
                    $money += ($board->map->isGold($x, $y) ? $rule['gold'] : 0)
                        + ($board->map->isSilver($x, $y) ? $rule['silver'] : 0);
                }
                if (isset($rule['river'])) { // gold panner: every adjacent river cell
                    foreach (Geometry::neighbours($building->cells) as [$x, $y]) {
                        $money += $board->offersTerrain($x, $y, GameMap::RIVER) ? $rule['river'] : 0;
                    }
                }
                return $money;

            case 'sets_in_range': // production buildings, all players count (p. 9)
                $near = array_count_values(array_map(fn (Building $b) => $b->type, $board->within($building, $rule['range'])));
                return $rule['value'] * min(array_map(fn (string $t) => $near[$t] ?? 0, $rule['types']));

            case 'adjacent': // houses: every building touching this one
                return $rule['value'] * count(array_filter(
                    $board->buildings(),
                    fn (Building $b) => $b !== $building && Geometry::touches($building->cells, $b->cells),
                ));

            case 'area_others': // sheriff: the other buildings of the city area
                $area = $board->area($building, fn (Building $b) => $b->type === $building->type);
                return min($rule['max'], $rule['value'] * (count($area) - 1));

            case 'area_neighbours': // city buildings: buildings touching the city area (p. 9)
                $area = $board->area($building, fn (Building $b) => $b->type === $building->type);
                $count = 0;
                foreach ($board->buildings() as $other) {
                    if (!in_array($other->type, $rule['types'], true)) {
                        continue;
                    }
                    foreach ($area as $member) {
                        if (Geometry::touches($member->cells, $other->cells)) {
                            $count++;
                            break;
                        }
                    }
                }
                return min($rule['max'], $rule['value'] * $count);

            default:
                throw new \LogicException('Unknown scoring rule ' . $rule['kind']);
        }
    }
}
