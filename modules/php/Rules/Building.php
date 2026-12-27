<?php

/**
 * Go West implementation : © Sarix
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 */

declare(strict_types=1);

namespace Bga\Games\GoWestSkellig\Rules;

/** A building placed on the map. */
final class Building
{
    public const LUMBER = 'lumber';
    public const MINE = 'mine';
    public const FARM = 'farm';
    public const PRODUCTION = 'production';
    public const CITY = 'city';
    public const ORDER = 'order';

    /** @param list<array{int,int}> $cells */
    public function __construct(
        public readonly int $owner,
        public readonly string $type,
        public readonly string $card,
        public readonly array $cells,
        /** @var list<array{int,int}> cells of this building that count as river (canals, p. 10) */
        public readonly array $riverCells = [],
    ) {
    }
}
