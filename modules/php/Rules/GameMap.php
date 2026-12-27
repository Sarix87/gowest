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
 * Square map given as rows of characters:
 * '.' steppe, 'F' forest, 'R' river, 'M' mountain, 'G' mountain with gold, 'S' mountain with silver.
 */
final class GameMap
{
    public const STEPPE = 'steppe';
    public const FOREST = 'forest';
    public const RIVER = 'river';
    public const MOUNTAIN = 'mountain';

    private const TERRAIN = [
        '.' => self::STEPPE,
        'F' => self::FOREST,
        'R' => self::RIVER,
        'M' => self::MOUNTAIN,
        'G' => self::MOUNTAIN,
        'S' => self::MOUNTAIN,
    ];

    public readonly int $size;

    /** @param list<string> $rows */
    public function __construct(private readonly array $rows)
    {
        $this->size = count($rows);
        foreach ($rows as $row) {
            if (strlen($row) !== $this->size || strspn($row, implode('', array_keys(self::TERRAIN))) !== $this->size) {
                throw new \InvalidArgumentException('Invalid map row: ' . $row);
            }
        }
    }

    public function contains(int $x, int $y): bool
    {
        return $x >= 0 && $y >= 0 && $x < $this->size && $y < $this->size;
    }

    public function terrain(int $x, int $y): ?string
    {
        return $this->contains($x, $y) ? self::TERRAIN[$this->rows[$y][$x]] : null;
    }

    public function isGold(int $x, int $y): bool
    {
        return $this->contains($x, $y) && $this->rows[$y][$x] === 'G';
    }

    public function isSilver(int $x, int $y): bool
    {
        return $this->contains($x, $y) && $this->rows[$y][$x] === 'S';
    }

    /**
     * The whole forest containing the cell. Buildings never shrink or split a forest (p. 7).
     *
     * @return array<string, array{int,int}>
     */
    public function forestRegion(int $x, int $y): array
    {
        $region = [];
        $open = [[$x, $y]];
        while ($open) {
            [$cx, $cy] = array_pop($open);
            $key = Geometry::key($cx, $cy);
            if (isset($region[$key]) || $this->terrain($cx, $cy) !== self::FOREST) {
                continue;
            }
            $region[$key] = [$cx, $cy];
            foreach (Geometry::EDGES as [$dx, $dy]) {
                $open[] = [$cx + $dx, $cy + $dy];
            }
        }
        return $region;
    }
}
