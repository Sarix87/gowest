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
 * Cards and maps as printed by the publisher (V05/26).
 * Exception: order cards are still a placeholder.
 */
final class GameData
{
    /**
     * Tile shapes, one string per row.
     */
    private const SHAPES = [
        'line2' => ['#', '#'],
        'line3' => ['#', '#', '#'],
        'corner' => ['##', '#.'],
        'square' => ['##', '##'],
        'field' => ['##', '##', '##'],
        'stairs' => ['#..', '##.', '###'],
        'cross' => ['.##', '###', '##.'],
        'tee' => ['#.', '##', '#.'],
        'skew' => ['.#', '##', '#.'],
        'ell' => ['#.', '#.', '##'],
        'bulk' => ['#.', '##', '##'],
        'hook' => ['.#.', '##.', '###'],
        'zigzag' => ['#..', '##.', '.##'],
    ];

    /** @var ?array<string, CardDef> */
    private static ?array $cards = null;
    /** @var array<string,int> */
    private static array $copies = [];

    /** @return array<string, CardDef> one definition per different card */
    public static function cards(): array
    {
        if (self::$cards === null) {
            self::$cards = [];
            self::$copies = [];
            self::town();
            self::production();
            self::farms();
            self::forestry();
            self::mines();
            self::define('kontor', 'Trading office', Building::CITY, 'square', GameMap::STEPPE, 0, wagon: true, keepDistance: 3);
            self::define('order_demo', 'Order (placeholder)', Building::ORDER, 'line2', GameMap::STEPPE, 0);
        }
        return self::$cards;
    }

    /** @return array<string,int> building deck: card key => copies (98 cards) */
    public static function buildingDeck(): array
    {
        self::cards();
        return array_filter(self::$copies);
    }

    /** @return array<string,int> order deck (24 cards) */
    public static function orderDeck(): array
    {
        return ['order_demo' => 24];
    }

    public static function map(int $size): GameMap
    {
        return new GameMap(self::MAPS[$size]);
    }

    private static function define(string $key, string $name, string $type, string $shape, string $terrain, int $copies, mixed ...$more): void
    {
        $cells = [];
        foreach (self::SHAPES[$shape] as $y => $row) {
            foreach (str_split($row) as $x => $char) {
                if ($char === '#') {
                    $cells[] = [$x, $y];
                }
            }
        }
        self::$cards[$key] = new CardDef($key, $type, $cells, $terrain, ...$more, name: $name);
        self::$copies[$key] = $copies;
    }

    private static function town(): void
    {
        $all = [Building::LUMBER, Building::MINE, Building::FARM, Building::PRODUCTION, Building::ORDER];
        $area = fn (array $types, int $value, int $max) => ['kind' => 'area_neighbours', 'types' => $types, 'value' => $value, 'max' => $max];
        foreach ([
            ['church', 'Church', [Building::CITY], $area($all, 2, 14)],
            ['bank', 'Bank', [Building::MINE, Building::FARM], $area([Building::MINE, Building::FARM], 3, 15)],
            ['sheriff', 'Sheriff', [Building::CITY], ['kind' => 'area_others', 'value' => 2, 'max' => 14]],
            ['market', 'Market', [Building::FARM, Building::LUMBER], $area([Building::FARM, Building::LUMBER], 3, 15)],
            ['store', 'General store', [Building::PRODUCTION, Building::MINE], $area([Building::PRODUCTION, Building::MINE], 3, 15)],
            ['saloon', 'Saloon', [Building::LUMBER, Building::PRODUCTION], $area([Building::LUMBER, Building::PRODUCTION], 3, 15)],
        ] as [$key, $name, $bonus, $scoring]) {
            self::define($key, $name, Building::CITY, 'line2', GameMap::STEPPE, 2, bonus: $bonus, scoring: $scoring);
        }

        // houses: shape and bonus differ from card to card
        foreach ([
            ['corner', Building::LUMBER, 2], ['corner', Building::MINE, 2], ['corner', Building::FARM, 2], ['corner', Building::PRODUCTION, 1],
            ['line3', Building::LUMBER, 2], ['line3', Building::MINE, 1], ['line3', Building::FARM, 2], ['line3', Building::PRODUCTION, 2],
        ] as [$shape, $bonus, $copies]) {
            self::define("house_{$shape}_{$bonus}", 'House', Building::CITY, $shape, GameMap::STEPPE, $copies,
                wagon: true, bonus: [$bonus], scoring: ['kind' => 'adjacent', 'value' => 2]);
        }
    }

    private static function production(): void
    {
        $f = Building::FARM;
        $c = Building::CITY;
        $l = Building::LUMBER;
        $m = Building::MINE;
        $p = Building::PRODUCTION;
        // key, name, bonus, shapes of the two cards, range, value, counted types
        foreach ([
            ['tailor', 'Tailor', [$c, $p], ['tee', 'skew'], 2, 5, [$f, $c]],
            ['carpenter', 'Carpenter', [$l, $p], ['skew', 'ell'], 3, 4, [$l]],
            ['toolmaker', 'Toolmaker', [$f, $m], ['ell', 'skew'], 3, 5, [$m, $l]],
            ['joinery', 'Joinery', [$c, $f], ['ell', 'skew'], 2, 5, [$l, $c]],
            ['smelter', 'Smelter', [$m, $p], ['skew', 'tee'], 3, 4, [$m]],
            ['blacksmith', 'Blacksmith', [$f, $l], ['tee', 'ell'], 3, 5, [$m, $c]],
            ['bakery', 'Bakery', [$c, $m], ['ell', 'tee'], 2, 5, [$l, $f]],
            ['silos', 'Silos', [$f, $p], ['ell', 'tee'], 3, 3, [$f]],
            ['butcher', 'Butcher', [$c, $l], ['tee', 'skew'], 3, 5, [$m, $f]],
        ] as [$key, $name, $bonus, $shapes, $range, $value, $types]) {
            foreach ($shapes as $shape) {
                self::define("{$key}_{$shape}", $name, $p, $shape, GameMap::STEPPE, 1, bonus: $bonus,
                    scoring: ['kind' => 'sets_in_range', 'range' => $range, 'types' => $types, 'value' => $value]);
            }
        }
    }

    private static function farms(): void
    {
        $river = GameMap::RIVER;
        $forest = GameMap::FOREST;
        $mountain = GameMap::MOUNTAIN;
        // key, name, symbol, shape, copies, further properties
        foreach ([
            ['hunter', 'Hunter', 'fur', 'square', 3, ['wagon' => true]],
            ['fisherman', 'Fisherman', 'fish', 'square', 3, ['wagon' => true, 'needsTerrain' => [$river => 1]]],
            ['potatoes', 'Potato field', 'potato', 'field', 5, []],
            ['orchard', 'Apple orchard', 'apple', 'stairs', 2, ['needsTerrain' => [$forest => 1]]],
            ['vineyard', 'Vineyard', 'grape', 'stairs', 2, ['needsTerrain' => [$mountain => 1]]],
            ['ranch', 'Ranch', 'cow', 'cross', 4, ['wagon' => true]],
            ['spices', 'Spice farm', 'spice', 'stairs', 1, ['forbidsTerrain' => [$forest]]],
            ['sugar', 'Sugar plantation', 'sugar', 'field', 1, ['needsTerrain' => [$river => 1, $forest => 1]]],
            ['coffee', 'Coffee plantation', 'coffee', 'field', 1, ['needsTerrain' => [$mountain => 1, $forest => 1]]],
            ['wheat', 'Wheat field', 'wheat', 'cross', 4, ['wagon' => true, 'needsTerrain' => [GameMap::STEPPE => 5]]],
        ] as [$key, $name, $symbol, $shape, $copies, $more]) {
            self::define($key, $name, Building::FARM, $shape, $key === 'hunter' ? $forest : GameMap::STEPPE, $copies,
                ...$more, farmSymbol: $symbol);
        }
    }

    private static function forestry(): void
    {
        $names = [
            GameMap::STEPPE => ['forester', 'Forester'],
            GameMap::MOUNTAIN => ['lumberjack', 'Lumberjack'],
            GameMap::RIVER => ['logdriver', 'Log driver'],
        ];
        // shape, neighbour that pays extra, base, extra, copies
        foreach ([
            ['bulk', GameMap::STEPPE, 4, 2, 2], ['bulk', GameMap::MOUNTAIN, 4, 2, 2], ['bulk', GameMap::RIVER, 4, 3, 1],
            ['hook', GameMap::STEPPE, 5, 2, 2], ['hook', GameMap::MOUNTAIN, 5, 2, 1], ['hook', GameMap::RIVER, 5, 3, 1],
            ['zigzag', GameMap::STEPPE, 4, 2, 2], ['zigzag', GameMap::MOUNTAIN, 4, 2, 2], ['zigzag', GameMap::RIVER, 4, 3, 1],
        ] as [$shape, $terrain, $base, $extra, $copies]) {
            [$key, $name] = $names[$terrain];
            self::define("{$key}_{$shape}", $name, Building::LUMBER, $shape, GameMap::FOREST, $copies, wagon: true,
                scoring: ['kind' => 'fixed_plus_terrain', 'base' => $base, 'terrain' => $terrain, 'extra' => $extra]);
        }
    }

    private static function mines(): void
    {
        $gold = ['kind' => 'ore', 'gold' => 4, 'silver' => 1];
        $silver = ['kind' => 'ore', 'gold' => 1, 'silver' => 3];
        $washer = ['kind' => 'ore', 'gold' => 2, 'silver' => 0, 'river' => 2];
        foreach ([
            ['goldmine', 'Gold mine', $gold, ['tee' => 2, 'skew' => 1, 'ell' => 2]],
            ['silvermine', 'Silver mine', $silver, ['tee' => 2, 'ell' => 2, 'skew' => 2]],
            ['panner', 'Gold panner', $washer, ['ell' => 1, 'skew' => 2]],
        ] as [$key, $name, $scoring, $shapes]) {
            foreach ($shapes as $shape => $copies) {
                self::define("{$key}_{$shape}", $name, Building::MINE, $shape, GameMap::MOUNTAIN, $copies, scoring: $scoring);
            }
        }
    }

    /** see GameMap for the characters */
    private const MAPS = [
        // Black Hills, South Dakota (solo)
        20 => [
            'FFFFFFRSSGMFFFFFF...',
            'FFFFFFRGSMSFFFFFF...',
            'FFFFF.RRGSSGFFFF....',
            'FFFF...RRGMS........',
            'FFF.....RSSG........',
            'F.......RGS........F',
            '........R.......FFFF',
            '........R......FFFFF',
            '....FFFFR......FFFFF',
            '...FFFFFRRRRRRRRFFFF',
            '..FFFFFFR......RRFFF',
            '..FFGSGRR.......RRRR',
            '..FSSMSR........GSGR',
            '..SGMSGR....FFFGSSMG',
            '..GSSGRR...FFFFSMGSS',
            '...SGMR...FFFFFFSSGS',
            '....SRR...FFFFF..SMG',
            '.....R.....FFFF.....',
            '.....R..............',
            '.....R..............',
        ],
        // Pine Ridge, Nebraska (2 players)
        21 => [
            '...FFFFFF......RFFFFF',
            '....FFFFF......RFFFFF',
            '.....FFFFF.....R.FFFF',
            '......FFFFF.SGSR..FF.',
            '.......FFFSGMSGR.....',
            'FF.......GSMGSRR.....',
            'FFF......SGSSRR......',
            'FFFF......MSGR.......',
            'FFFFF.......RR.....FF',
            'FFFFF.......R.....FFF',
            'FFF.........R....FFFF',
            'FF.........RR....FFFF',
            'RRRR...RRRR......SGSF',
            'SGSRRRRR.........GMSS',
            'SMGSGFFF.........SSGM',
            'GSSMSFFF.........GSMG',
            'SMSGFFFF.....FF...GSS',
            'GSGFFFF.....FFF....SG',
            '....FF.....FFFF......',
            '..........FFFFFF.....',
            '..........FFFFFFF....',
        ],
        // Red River, Oklahoma (3 players)
        23 => [
            'FFFFFF..........FFFFFFF',
            'FFFFF.............FFFFF',
            'FFF........FFF.....FFFF',
            'FFF.....SGSSFFFF.......',
            'RRRR...GSSMGSFFF.......',
            '...RRRRRGMSSGFFF......F',
            '.......RRSGFFFF.....FFF',
            'F.......RRFFFF.....FFFF',
            'FF.......RFFF....SSSGFF',
            'FFFSG....RR.....SGMGSFF',
            'FFGSSG....R....SGMSSFFF',
            'FFSGMS....RR...SMSGFFFF',
            'FFFSSMG....R....GSFFFFF',
            'FFFGMGS....R.........FF',
            '....SS.....RR..........',
            '.........FFFRRRRR......',
            '........FFFSMGSGRRRRR..',
            'FF.....FFFSSGSMSM...RRR',
            'FFF....FFFFGSFGSS....FF',
            'FFFF....FFFFFFF......FF',
            'FFFFF....FFFFF.....FFFF',
            'FFFFF.............FFFFF',
            'FFFFFF...........FFFFFF',
        ],
        // High Plains, Kansas (4 players)
        25 => [
            'R........FFFFFFF.........',
            'R........FFFFFF..........',
            'RRR.......FFFF.......FF..',
            'SGRRR......FFF.....SGFFFF',
            'GMSGRRRRRRRRR.....SGMSFFF',
            'SSGM......FFRRRRRRRSSMGFF',
            'SGSS......FFFFF..RRSGSSFF',
            'GSFFFF.....FFFF....GSMFFF',
            'FFFFFF.....FFFFF....SG.FF',
            'FFFFF......SGSFFF........',
            'FFFFF.....GSMGSFFF.......',
            'FFFF.....SSGSMSFFF......F',
            'FFF.....FGMSGSMGFF.....FF',
            'F.....FFFFSSMSGS......FFF',
            '......FFFFFGSG.......FFFF',
            'GS.....FFFFFF.......FFFFF',
            'SGSS....FFFF.......FFFFFF',
            'SMGM...........RRRRRRRRRR',
            'GSSS..........RR.FFFFSGSG',
            'SMG........RRRR..FFFFGSMS',
            'SG.......RRR......FFFFSGS',
            'FFF......RFFF.....FFFFGMS',
            'FFFFF...RRFFFF......FFFSG',
            'FFFFF...RFFFFFF..........',
            'FFFFFF..RFFFFFF..........',
        ],
    ];
}
