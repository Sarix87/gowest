<?php

/**
 * Go West implementation : © Sarix
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 */

declare(strict_types=1);

namespace Bga\Games\GoWestSkellig\Rules;

/** Farm symbol sets (p. 8, 9). */
final class FarmSets
{
    private const VALUES = [1 => 5, 6, 7, 8, 10, 12, 15];
    private const MAX_SIZE = 7;

    /**
     * A new symbol goes into the largest set still lacking it; among equal sizes the oldest.
     *
     * @param list<list<string>> $sets ordered by creation
     * @return array{sets: list<list<string>>, money: int}
     */
    public static function add(array $sets, string $symbol): array
    {
        $target = null;
        foreach ($sets as $i => $set) {
            if (count($set) >= self::MAX_SIZE || in_array($symbol, $set, true)) {
                continue;
            }
            if ($target === null || count($set) > count($sets[$target])) {
                $target = $i;
            }
        }
        $target ??= count($sets);
        $sets[$target][] = $symbol;
        return ['sets' => $sets, 'money' => self::VALUES[count($sets[$target])]];
    }
}
