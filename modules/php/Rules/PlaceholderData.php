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
 * PLACEHOLDER DATA - to be replaced once the publisher's files are available.
 * Shapes, symbols, values and maps are invented or guessed from rulebook pictures
 * and must not be taken as the real game material.
 */
final class PlaceholderData
{
    /** @return array<string, CardDef> */
    public static function cards(): array
    {
        $line2 = [[0, 0], [0, 1]];
        $square = [[0, 0], [1, 0], [0, 1], [1, 1]];
        $corner = [[0, 0], [0, 1], [1, 1]];
        $tee = [[0, 0], [0, 1], [0, 2], [1, 1]];

        $cards = [
            new CardDef('kontor', Building::CITY, $square, GameMap::STEPPE, wagon: true, keepDistance: 3),
            new CardDef('saloon', Building::CITY, $line2, GameMap::STEPPE, bonus: [Building::LUMBER, Building::PRODUCTION],
                scoring: ['kind' => 'area_neighbours', 'types' => [Building::LUMBER, Building::PRODUCTION], 'value' => 3, 'max' => 15]),
            new CardDef('lumberjack', Building::LUMBER, $corner, GameMap::FOREST, wagon: true,
                scoring: ['kind' => 'fixed_plus_terrain', 'base' => 4, 'terrain' => GameMap::MOUNTAIN, 'extra' => 1]),
            new CardDef('goldmine', Building::MINE, $corner, GameMap::MOUNTAIN, wagon: true,
                scoring: ['kind' => 'ore', 'gold' => 4, 'silver' => 1]),
            new CardDef('smithy', Building::PRODUCTION, $tee, GameMap::STEPPE, bonus: [Building::FARM, Building::LUMBER],
                scoring: ['kind' => 'sets_in_range', 'range' => 3, 'types' => [Building::MINE, Building::CITY], 'value' => 5]),
            new CardDef('orchard', Building::FARM, $corner, GameMap::STEPPE, wagon: true,
                needsTerrain: [GameMap::FOREST => 1], farmSymbol: 'apple'),
        ];
        foreach (['ranch' => 'cow', 'fishery' => 'fish', 'vineyard' => 'grape', 'wheatfield' => 'wheat'] as $key => $symbol) {
            $cards[] = new CardDef($key, Building::FARM, $corner, GameMap::STEPPE, wagon: true, farmSymbol: $symbol);
        }
        $cards[] = new CardDef('order_demo', Building::ORDER, $line2, GameMap::STEPPE);
        return array_combine(array_map(fn (CardDef $c) => $c->key, $cards), $cards);
    }

    /** @return array<string,int> building deck: card key => copies (98 cards) */
    public static function buildingDeck(): array
    {
        return [
            'saloon' => 20, 'lumberjack' => 16, 'goldmine' => 14, 'smithy' => 16,
            'orchard' => 8, 'ranch' => 6, 'fishery' => 6, 'vineyard' => 6, 'wheatfield' => 6,
        ];
    }

    /** @return array<string,int> order deck (24 cards) */
    public static function orderDeck(): array
    {
        return ['order_demo' => 24];
    }

    /** An invented map: a diagonal river with patches of forest and mountains. */
    public static function map(int $size): GameMap
    {
        $rows = [];
        for ($y = 0; $y < $size; $y++) {
            $row = '';
            for ($x = 0; $x < $size; $x++) {
                $river = $size - 1 - $y;
                if ($x === $river || $x === $river + 1) {
                    $row .= 'R';
                } elseif (intdiv($x, 4) % 3 === 0 && intdiv($y, 4) % 3 === 0) {
                    $row .= 'F';
                } elseif (intdiv($x, 4) % 3 === 2 && intdiv($y, 4) % 3 === 2) {
                    $row .= ['M', 'G', 'S'][($x + 2 * $y) % 3];
                } else {
                    $row .= '.';
                }
            }
            $rows[] = $row;
        }
        return new GameMap($rows);
    }
}
