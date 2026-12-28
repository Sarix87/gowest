<?php

/**
 * Go West implementation : © Sarix
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 */

declare(strict_types=1);

namespace Bga\Games\GoWestSkellig\Rules;

/** Static description of a card and its tile. */
final class CardDef
{
    /**
     * @param list<array{int,int}> $shape
     * @param array<int,string> $cellTerrain terrain override per shape cell index (e.g. bridge)
     * @param array<string,int> $needsTerrain minimum adjacent unbuilt cells per terrain
     * @param list<string> $forbidsTerrain terrain the tile must not border on
     * @param array<string,int> $needsType minimum adjacent buildings per building type
     * @param list<string> $bonus build bonus symbols (building types)
     * @param ?int $keepDistance no card of the same key within this "Umkreis"
     * @param array<string,mixed> $scoring
     * @param list<int> $riverCells shape cell indexes that count as river once built (canals)
     * @param array<string,mixed> $requires further placement conditions of order cards:
     *        buildings, opponents, types (adjacent minimum), cityArea (size), edge, surrounded
     */
    public function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly array $shape,
        public readonly string $terrain,
        public readonly bool $wagon = false,
        public readonly array $cellTerrain = [],
        public readonly array $needsTerrain = [],
        public readonly array $needsType = [],
        public readonly array $bonus = [],
        public readonly ?string $farmSymbol = null,
        public readonly ?int $keepDistance = null,
        public readonly array $scoring = [],
        public readonly array $forbidsTerrain = [],
        public readonly string $name = '',
        public readonly array $riverCells = [],
        public readonly array $requires = [],
    ) {
    }
}
