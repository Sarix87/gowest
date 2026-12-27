<?php

/**
 * Go West implementation : © Sarix
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 */

declare(strict_types=1);

namespace Bga\Games\GoWestSkellig\Rules;

/** Grid helpers. A cell is a list [x, y]. */
final class Geometry
{
    /** Adjacency means a shared edge only (rulebook p. 6; applies to terrain as well). */
    public const EDGES = [[1, 0], [-1, 0], [0, 1], [0, -1]];

    public static function key(int $x, int $y): string
    {
        return "$x,$y";
    }

    /** @return array<string, array{int,int}> */
    public static function index(array $cells): array
    {
        $result = [];
        foreach ($cells as [$x, $y]) {
            $result[self::key($x, $y)] = [$x, $y];
        }
        return $result;
    }

    /** Cells sharing an edge with the given cells, without the cells themselves. */
    public static function neighbours(array $cells): array
    {
        $own = self::index($cells);
        $result = [];
        foreach ($cells as [$x, $y]) {
            foreach (self::EDGES as [$dx, $dy]) {
                $key = self::key($x + $dx, $y + $dy);
                if (!isset($own[$key])) {
                    $result[$key] = [$x + $dx, $y + $dy];
                }
            }
        }
        return array_values($result);
    }

    public static function touches(array $a, array $b): bool
    {
        $other = self::index($b);
        foreach (self::neighbours($a) as [$x, $y]) {
            if (isset($other[self::key($x, $y)])) {
                return true;
            }
        }
        return false;
    }

    /** "Umkreis" distance (rulebook p. 4): diagonal steps count as one. */
    public static function distance(array $a, array $b): int
    {
        $best = PHP_INT_MAX;
        foreach ($a as [$ax, $ay]) {
            foreach ($b as [$bx, $by]) {
                $best = min($best, max(abs($ax - $bx), abs($ay - $by)));
            }
        }
        return $best;
    }
}
