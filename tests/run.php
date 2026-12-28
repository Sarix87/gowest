<?php

/** Local tests of the rules core: php tests/run.php */

declare(strict_types=1);

use Bga\Games\GoWestSkellig\Rules\{OrderScoring, Board, Building, CardDef, FarmSets, GameMap, Geometry, Placement, GameData, Scoring, Shape};

spl_autoload_register(function (string $class): void {
    require __DIR__ . '/../modules/php/' . str_replace(['Bga\\Games\\GoWestSkellig\\', '\\'], ['', '/'], $class) . '.php';
});

$count = 0;
$failed = 0;
function check(string $name, mixed $expected, mixed $actual): void
{
    global $count, $failed;
    $count++;
    if ($expected !== $actual) {
        $failed++;
        echo "FAIL $name: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . PHP_EOL;
    }
}

function rect(int $x, int $y, int $w = 1, int $h = 1): array
{
    $cells = [];
    for ($j = 0; $j < $h; $j++) {
        for ($i = 0; $i < $w; $i++) {
            $cells[] = [$x + $i, $y + $j];
        }
    }
    return $cells;
}

function building(string $type, array $cells, int $owner = 1, string $card = ''): Building
{
    return new Building($owner, $type, $card ?: $type, $cells);
}

/** Map of the given size, steppe everywhere except the listed cells. */
function map(array $special = [], int $size = 12): GameMap
{
    $rows = array_fill(0, $size, str_repeat('.', $size));
    foreach ($special as $char => $cells) {
        foreach ($cells as [$x, $y]) {
            $rows[$y][$x] = $char;
        }
    }
    return new GameMap($rows);
}

// --- shapes ---
$l = [[0, 0], [0, 1], [0, 2], [1, 2]];
$distinct = [];
for ($o = 0; $o < 8; $o++) {
    $cells = Shape::orient($l, $o);
    sort($cells);
    $distinct[json_encode($cells)] = true;
}
check('L tile has 8 orientations', 8, count($distinct));
check('four rotations return to start', Shape::orient($l, 0), Shape::orient(Shape::orient(Shape::orient($l, 2), 2), 0));

// --- range, example p. 4 ---
$a = [[4, 0], [5, 0], [6, 0], [4, 1]];
$b = rect(2, 2, 2);
$c = rect(5, 4, 1, 2);
$d = rect(10, 2, 1, 2);
check('p4 distance A-B', 1, Geometry::distance($a, $b));
check('p4 distance A-C', 3, Geometry::distance($a, $c));
check('p4 distance A-D', 4, Geometry::distance($a, $d));

// --- adjacency, p. 6 ---
check('edge is adjacent', true, Geometry::touches(rect(0, 0), rect(1, 0)));
check('diagonal is not adjacent', false, Geometry::touches(rect(0, 0), rect(1, 1)));

// --- placement ---
$house = new CardDef('house', Building::CITY, rect(0, 0, 1, 2), GameMap::STEPPE);
$wagon = new CardDef('wagon', Building::FARM, rect(0, 0), GameMap::STEPPE, wagon: true);
$board = new Board(map(), [building(Building::CITY, rect(2, 2))]);
check('adjacent to own', Placement::OK, Placement::check($board, $house, 1, 3, 2, 0));
check('diagonal to own', Placement::NOT_ADJACENT, Placement::check($board, $house, 1, 3, 3, 0));
check('opponent building does not connect', Placement::OK, Placement::check($board, $house, 2, 6, 6, 0));
check('wagon needs no neighbour', Placement::OK, Placement::check($board, $wagon, 1, 8, 8, 0));
check('occupied', Placement::OCCUPIED, Placement::check($board, $house, 1, 2, 1, 0));
check('outside', Placement::OUTSIDE, Placement::check($board, $house, 1, 0, 11, 0));
check('wrong terrain', Placement::TERRAIN, Placement::check(new Board(map(['F' => [[0, 1]]])), $house, 1, 0, 0, 0));

// --- forest effect, p. 8 ---
$forest = map(['F' => array_merge(rect(0, 0, 3, 3), rect(5, 5))]);
$lumber = building(Building::LUMBER, rect(0, 0));
$board = new Board($forest, [$lumber]);
check('owner builds on cleared forest', Placement::OK, Placement::check($board, $house, 1, 1, 0, 0));
check('others do not', Placement::TERRAIN, Placement::check($board, $house, 2, 1, 0, 0));
check('separate forest stays forest', Placement::TERRAIN, Placement::check($board, new CardDef('w', Building::FARM, rect(0, 0), GameMap::STEPPE, wagon: true), 1, 5, 5, 0));
check('diagonal forest is another region', 1, count(map(['F' => [[0, 0], [1, 1]]])->forestRegion(0, 0)));

// --- extra requirements ---
$orchard = new CardDef('orchard', Building::FARM, rect(0, 0), GameMap::STEPPE, wagon: true, needsTerrain: [GameMap::FOREST => 1]);
$map = map(['F' => [[3, 3]]]);
check('next to forest', Placement::OK, Placement::check(new Board($map), $orchard, 1, 2, 3, 0));
check('forest only diagonal', Placement::NEEDS_TERRAIN, Placement::check(new Board($map), $orchard, 1, 2, 2, 0));
check('built-over forest does not count', Placement::NEEDS_TERRAIN, Placement::check(new Board($map, [building(Building::LUMBER, [[3, 3]], 2)]), $orchard, 1, 2, 3, 0));

$pier = new CardDef('pier', Building::CITY, rect(0, 0), GameMap::STEPPE, wagon: true, needsTerrain: [GameMap::RIVER => 1]);
$canal = new Building(2, Building::ORDER, 'canal', rect(3, 3, 1, 4), rect(3, 4, 1, 3));
$board = new Board(map(), [$canal]);
check('canal river cell counts as river', Placement::OK, Placement::check($board, $pier, 1, 4, 5, 0));
check('other canal cell is no river', Placement::NEEDS_TERRAIN, Placement::check($board, $pier, 1, 4, 3, 0));
check('canal cannot be built over', Placement::OCCUPIED, Placement::check($board, $pier, 1, 3, 5, 0));

$kontor = new CardDef('kontor', Building::CITY, rect(0, 0, 2, 2), GameMap::STEPPE, wagon: true, keepDistance: 3);
$board = new Board(map(), [building(Building::CITY, rect(0, 0, 2, 2), 2, 'kontor')]);
check('kontor within range 3', Placement::TOO_CLOSE, Placement::check($board, $kontor, 1, 4, 0, 0));
check('kontor at range 4', Placement::OK, Placement::check($board, $kontor, 1, 5, 0, 0));

$bridge = new CardDef('bridge', Building::ORDER, rect(0, 0, 1, 3), GameMap::STEPPE, wagon: true, cellTerrain: [1 => GameMap::RIVER]);
$board = new Board(map(['R' => rect(0, 5, 12)]));
check('bridge centre on river', Placement::OK, Placement::check($board, $bridge, 1, 3, 4, 0));
check('bridge end on river', Placement::TERRAIN, Placement::check($board, $bridge, 1, 3, 5, 0));
check('bridge only fits vertically across the river', 12, array_sum(array_map('count', Placement::legalPositions($board, $bridge, 1))));

$positions = Placement::legalPositions(new Board(map(size: 4)), new CardDef('k', Building::CITY, rect(0, 0, 2, 2), GameMap::STEPPE), 1);
check('square tile: one orientation, 9 positions', [0 => [0, 1, 2, 4, 5, 6, 8, 9, 10]], $positions);

// --- building areas, p. 7 ---
$start = building(Building::CITY, rect(0, 0));
$board = new Board(map(), [$start, building(Building::CITY, rect(1, 0), 2), building(Building::CITY, rect(2, 1)), building(Building::FARM, rect(0, 1))]);
check('type area includes all players', 2, count($board->area($start, fn (Building $b) => $b->type === Building::CITY)));
check('own area excludes others', 2, count($board->area($start, fn (Building $b) => $board->isOwn(1, $b))));

// --- farm sets, p. 8/9 ---
$sets = [];
foreach (['cow', 'fish', 'fur', 'grape'] as $symbol) {
    $result = FarmSets::add($sets, $symbol);
    $sets = $result['sets'];
}
check('p9 example 1: four symbols', 8, $result['money']);
check('p9 example 2: third symbol of a second set', 7, FarmSets::add([['cow', 'fish', 'fur', 'grape'], ['cow', 'fish']], 'fur')['money']);
check('larger set preferred', 8, FarmSets::add([['cow'], ['fish', 'fur', 'grape']], 'salt')['money']);
check('full set starts a new one', 5, FarmSets::add([['a', 'b', 'c', 'd', 'e', 'f', 'g']], 'h')['money']);

// --- scoring ---
$lumberjack = new CardDef('lumberjack', Building::LUMBER, rect(0, 0), GameMap::FOREST, scoring: ['kind' => 'fixed_plus_terrain', 'base' => 4, 'terrain' => GameMap::MOUNTAIN, 'extra' => 1]);
$own = building(Building::LUMBER, rect(3, 3));
check('lumberjack alone', 4, Scoring::card(new Board(map(), [$own]), $lumberjack, $own));
check('lumberjack next to mountain', 5, Scoring::card(new Board(map(['M' => [[4, 3]]]), [$own]), $lumberjack, $own));

$goldmine = new CardDef('goldmine', Building::MINE, rect(0, 0, 3), GameMap::MOUNTAIN, scoring: ['kind' => 'ore', 'gold' => 4, 'silver' => 1]);
$mine = building(Building::MINE, rect(0, 0, 3));
check('gold and silver', 5, Scoring::card(new Board(map(['G' => [[0, 0]], 'S' => [[1, 0]], 'M' => [[2, 0]]]), [$mine]), $goldmine, $mine));

$smithy = new CardDef('smithy', Building::PRODUCTION, rect(0, 0), GameMap::STEPPE, scoring: ['kind' => 'sets_in_range', 'range' => 3, 'types' => [Building::MINE, Building::CITY], 'value' => 5]);
$forge = building(Building::PRODUCTION, rect(5, 5));
$mines = [building(Building::MINE, rect(6, 5), 2), building(Building::MINE, rect(7, 5)), building(Building::MINE, rect(8, 8))];
$board = new Board(map(), [$forge, ...$mines, building(Building::CITY, rect(4, 5), 2)]);
check('p9 smithy example 1', 5, Scoring::card($board, $smithy, $forge));
$board->add(building(Building::CITY, rect(5, 4)));
check('p9 smithy example 2', 10, Scoring::card($board, $smithy, $forge));

$saloon = new CardDef('saloon', Building::CITY, rect(0, 0), GameMap::STEPPE, scoring: ['kind' => 'area_neighbours', 'types' => [Building::LUMBER, Building::PRODUCTION], 'value' => 3, 'max' => 15]);
$bar = building(Building::CITY, rect(2, 2));
$board = new Board(map(), [$bar, building(Building::CITY, rect(3, 2), 2), building(Building::LUMBER, rect(4, 2)), building(Building::PRODUCTION, rect(2, 3)), building(Building::PRODUCTION, rect(8, 8))]);
check('saloon counts neighbours of the whole city area', 6, Scoring::card($board, $saloon, $bar));

$bank = new CardDef('bank', Building::CITY, rect(0, 0), GameMap::STEPPE, bonus: [Building::MINE, Building::FARM]);
$tools = new CardDef('tools', Building::PRODUCTION, rect(0, 0), GameMap::STEPPE, bonus: [Building::FARM, Building::MINE]);
$bakery = new CardDef('bakery', Building::PRODUCTION, rect(0, 0), GameMap::STEPPE, bonus: [Building::CITY, Building::MINE]);
check('p10 bonus for a mine', 3, Scoring::buildBonus([$bank, $tools, $bakery], Building::MINE));
check('p10 bonus for a farm', 2, Scoring::buildBonus([$bank, $tools, $bakery], Building::FARM));

// --- new kinds of scoring ---
$cards = GameData::cards();
$me = building(Building::CITY, rect(5, 5, 1, 2));
$around = [building(Building::CITY, rect(6, 5), 2), building(Building::FARM, rect(7, 5)), building(Building::MINE, rect(4, 5)), building(Building::LUMBER, rect(4, 4))];
$board = new Board(map(), [$me, ...$around]);
check('house: adjacent buildings, no diagonals', 4, Scoring::card($board, $cards['house_corner_mine'], $me));
check('sheriff: other town buildings of the area', 2, Scoring::card($board, $cards['sheriff'], $me));
check('church: non-town buildings at the town area', 4, Scoring::card($board, $cards['church'], $me));

$panner = building(Building::MINE, rect(2, 2));
$board = new Board(map(['G' => [[2, 2]], 'R' => [[3, 2], [3, 3], [2, 3]]]), [$panner]);
check('gold panner: gold plus every adjacent river cell', 6, Scoring::card($board, $cards['panner_ell'], $panner));
$mine = building(Building::MINE, rect(0, 0, 2));
check('silver mine values', 4, Scoring::card(new Board(map(['G' => [[0, 0]], 'S' => [[1, 0]]]), [$mine]), $cards['silvermine_tee'], $mine));

$spice = new CardDef('s', Building::FARM, rect(0, 0), GameMap::STEPPE, wagon: true, forbidsTerrain: [GameMap::FOREST]);
$map = map(['F' => [[3, 3]]]);
check('spices must not border on forest', Placement::FORBIDDEN_TERRAIN, Placement::check(new Board($map), $spice, 1, 2, 3, 0));
check('diagonal forest is fine', Placement::OK, Placement::check(new Board($map), $spice, 1, 2, 2, 0));
check('built-over forest is fine', Placement::OK, Placement::check(new Board($map, [building(Building::LUMBER, [[3, 3]], 2)]), $spice, 1, 2, 3, 0));

// --- game data ---
check('98 building cards', 98, array_sum(GameData::buildingDeck()));
$byType = [];
$fields = 0;
foreach (GameData::buildingDeck() as $key => $copies) {
    $byType[$cards[$key]->type] = ($byType[$cards[$key]->type] ?? 0) + $copies;
    $fields += $copies * count($cards[$key]->shape);
}
ksort($byType);
check('cards per type', ['city' => 26, 'farm' => 26, 'lumber' => 14, 'mine' => 14, 'production' => 18], $byType);
check('fields of all tiles', 420, $fields);
foreach ([20, 21, 23, 25] as $size) {
    $map = GameData::map($size);
    check("map size $size", $size, $map->size);
    foreach ($cards as $key => $card) {
        // order cards need neighbours
        if ($card->type !== Building::ORDER && Placement::legalPositions(new Board($map), $card, 1) === []) {
            check("$key fits on the empty map $size", true, false);
        }
    }
}

// --- order cards ---
check('24 order cards', 24, array_sum(GameData::orderDeck()));
function order(string $key, array $cells, int $owner = 1): Building
{
    $river = array_map(fn (int $i) => $cells[$i], GameData::cards()[$key]->riverCells);
    return new Building($owner, Building::ORDER, $key, $cells, $river);
}
function orderMoney(string $key, array $others, array $cells = [[10, 10], [10, 11]], array $special = []): ?int
{
    $order = order($key, $cells);
    return OrderScoring::score(new Board(map($special), [...$others, $order]), GameData::cards()[$key], $order);
}
function row(string $type, int $y, int $from, int $n, int $owner = 1, string $card = ''): array
{
    return array_map(fn (int $i) => building($type, rect($from + $i, $y), $owner, $card), range(0, $n - 1));
}
$C = Building::CITY;
$F = Building::FARM;
$M = Building::MINE;
$P = Building::PRODUCTION;
$L = Building::LUMBER;

check('water mill: largest own farm area', 9, orderMoney('water_mill', [...row($F, 0, 0, 3), ...row($F, 0, 3, 2, 2), ...row($F, 5, 0, 2)]));
check('barbed wire: own farms at foreign farms', 3, orderMoney('barbed_wire', [...row($F, 0, 0, 3), ...row($F, 1, 0, 1, 2), ...row($C, 1, 2, 1, 2)]));
check('canals: own farms at river, canal included', 4, orderMoney('canals', [...row($F, 0, 0, 1), ...row($F, 4, 2, 1)], rect(3, 3, 1, 4), ['R' => [[0, 1]]]));
check('built-over river does not count', 0, orderMoney('canals', [...row($F, 0, 0, 1), building(Building::ORDER, rect(0, 1), 2)], rect(10, 6, 1, 4), special: ['R' => [[0, 1]]]));
check('trading post: symbols owned twice', 5, orderMoney('trading_post', [
    ...row($F, 0, 0, 2, 1, 'hunter'), ...row($F, 2, 0, 1, 1, 'ranch'), ...row($F, 4, 0, 2, 2, 'ranch'),
]));
check('bridge: own areas with forestry', 6, orderMoney('bridge', [...row($L, 0, 0, 2), building($C, rect(2, 0)), ...row($L, 5, 0, 1), ...row($C, 8, 0, 1)]));
check('construction company: per two buildings', 3, orderMoney('construction_company', [...row($L, 0, 0, 1), ...row($C, 0, 1, 1, 2), ...row($C, 1, 0, 1), ...row($F, 2, 0, 1)]));
check('sawmill: alone in front', 15, orderMoney('sawmill', [...row($L, 0, 0, 2), ...row($L, 5, 0, 1, 2)]));
check('sawmill: tie pays nothing', 0, orderMoney('sawmill', [...row($L, 0, 0, 2), ...row($L, 5, 0, 2, 2)]));
check('sawmill: no forestry at all', 0, orderMoney('sawmill', []));
check('military fort: each opponent counts alone', 15, orderMoney('military_fort', [...row($M, 0, 0, 2), ...row($M, 5, 0, 1, 2), ...row($M, 8, 0, 1, 3)]));
check('military fort: behind', 0, orderMoney('military_fort', [...row($M, 0, 0, 1), ...row($M, 5, 0, 2, 2)]));
check('oil fields', 4, orderMoney('oil_fields', [...row($P, 0, 0, 2), ...row($C, 1, 0, 1, 2)]));
check('doctor: the better of two largest areas', 3, orderMoney('doctor', [
    ...row($C, 0, 0, 2), ...row($C, 5, 0, 2), ...row($F, 1, 0, 1, 2), ...row($F, 6, 0, 2, 2),
]));
check('harbor: per two town buildings at river', 5, orderMoney('harbor', row($C, 0, 0, 3), special: ['R' => rect(0, 1, 3)]));
check('town center: different names', 6, orderMoney('town_center', [...row($C, 0, 0, 2, 1, 'bank'), ...row($C, 2, 0, 1, 1, 'church'), ...row($C, 4, 0, 1, 2, 'saloon')]));
check('capitol: per two in the largest town area', 10, orderMoney('capitol', [...row($C, 0, 0, 5), ...row($C, 5, 0, 1)]));
check('mine cart: own mines at own mines', 6, orderMoney('mine_cart', [...row($M, 0, 0, 2), ...row($M, 5, 0, 1), ...row($M, 5, 1, 1, 2)]));
check('dynamite: own mine areas', 6, orderMoney('dynamite', [...row($M, 0, 0, 2), ...row($M, 5, 0, 1)]));
check('steamboat: per two buildings at river', 3, orderMoney('steamboat', row($F, 0, 0, 3), special: ['R' => rect(0, 1, 3)]));
check('telegraph: two equal largest areas', 8, orderMoney('telegraph', [...row($C, 0, 0, 4), ...row($C, 3, 0, 4)]));
check('telegraph: only one area', 0, orderMoney('telegraph', [], rect(0, 0, 5)));
// a building at (5,5) with all four edges built on, and one in the corner that borders buildings on the map only
$ring = [building($F, rect(5, 4), 2), building($F, rect(5, 6), 2), building($F, rect(4, 5), 2), building($F, rect(6, 5), 2)];
check('movie theater: edges only, diagonals not needed', 3, orderMoney('movie_theater', [building($C, rect(5, 5)), ...$ring]));
check('movie theater: a building at the map edge never counts', 0, orderMoney('movie_theater', [...row($C, 0, 0, 1), ...row($F, 0, 1, 1, 2), ...row($F, 1, 0, 1, 2)]));
check('postal service: areas of 3+', 4, orderMoney('postal_service', [...row($C, 0, 0, 3), ...row($C, 3, 0, 2)]));
check('airfield: different productions', 3, orderMoney('airfield', row($P, 0, 0, 2, 1, 'silos_ell')));
check('railroad counts itself', 3, orderMoney('railroad', row($C, 9, 10, 2), rect(10, 10, 1, 2)));
check('newspaper counts itself at own building', 3, orderMoney('newspaper', row($C, 9, 10, 1)));
check('newspaper alone', 0, orderMoney('newspaper', row($C, 0, 0, 1)));
check('bandit camp', 1, orderMoney('bandit_camp', [...row($C, 0, 0, 3), ...row($C, 1, 0, 1, 2)]));
check('power plant: productions in the largest area', 6, orderMoney('power_plant', [...row($P, 0, 0, 2), ...row($C, 0, 2, 1), ...row($P, 5, 0, 1)]));

// placement conditions
$steppe = fn (array $buildings, array $special = []) => new Board(map($special), $buildings);
$mill = $steppe([...row($F, 0, 0, 1), ...row($F, 2, 1, 1, 2)]);
check('water mill needs forestry too', Placement::NEEDS_TYPE, Placement::check($mill, $cards['water_mill'], 1, 0, 1, 0));
$mill->add(building($L, rect(1, 1)));
check('water mill placed', Placement::OK, Placement::check($mill, $cards['water_mill'], 1, 0, 1, 0));
$town = $steppe(row($C, 0, 0, 4));
check('capitol: area of 4 is too small', Placement::NEEDS_TYPE, Placement::check($town, $cards['capitol'], 1, 0, 1, 0));
$town->add(building($C, rect(4, 0), 2));
check('capitol: area of 5', Placement::OK, Placement::check($town, $cards['capitol'], 1, 0, 1, 0));
check('railroad needs the edge', Placement::NEEDS_TYPE, Placement::check($steppe(row($C, 2, 1, 3)), $cards['railroad'], 1, 1, 1, 1));
check('railroad at the edge', Placement::OK, Placement::check($steppe(row($C, 1, 1, 3)), $cards['railroad'], 1, 1, 0, 1));
$frame = [building($C, rect(5, 4)), building($C, rect(5, 7)), building($C, rect(4, 5, 1, 2)), building($C, rect(6, 5, 1, 2))];
check('movie theater surrounded', Placement::OK, Placement::check($steppe($frame), $cards['movie_theater'], 1, 5, 5, 0));
check('movie theater at the map edge', Placement::NEEDS_TYPE, Placement::check($steppe([building($C, rect(1, 0, 1, 2)), building($C, rect(0, 2))]), $cards['movie_theater'], 1, 0, 0, 0));
check('movie theater with a gap', Placement::NEEDS_TYPE, Placement::check($steppe(row($C, 0, 1, 1)), $cards['movie_theater'], 1, 0, 0, 0));
check('canal ends differ: 4 orientations', 4, count(array_unique(Placement::canonicalOrientations($cards['canals']))));

echo "$count checks, $failed failed" . PHP_EOL;
exit($failed ? 1 : 0);
