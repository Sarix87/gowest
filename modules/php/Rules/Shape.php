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
 * Tiles may be rotated and flipped (rulebook p. 6). Orientation 0-3 = rotations,
 * 4-7 = mirrored then rotated. Cell order is preserved, so per-cell rules stay attached.
 */
final class Shape
{
    public const ORIENTATIONS = 8;

    /** @return list<array{int,int}> cells normalised to start at 0,0 */
    public static function orient(array $cells, int $orientation): array
    {
        if ($orientation < 0 || $orientation >= self::ORIENTATIONS) {
            throw new \InvalidArgumentException("Unknown orientation $orientation");
        }
        $result = [];
        foreach ($cells as [$x, $y]) {
            if ($orientation >= 4) {
                $x = -$x;
            }
            for ($i = 0; $i < $orientation % 4; $i++) {
                [$x, $y] = [-$y, $x];
            }
            $result[] = [$x, $y];
        }
        $minX = min(array_column($result, 0));
        $minY = min(array_column($result, 1));
        return array_map(fn (array $c) => [$c[0] - $minX, $c[1] - $minY], $result);
    }
}
