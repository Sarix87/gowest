<?php

/** Plays whole games with random (zombie) moves against the stubs: php tests/playout.php [games] */

declare(strict_types=1);

use Bga\GameFramework\StateType;
use Bga\Games\GoWestSkellig\Game;
use Bga\Games\GoWestSkellig\Rules\GameData;
use Bga\Games\GoWestSkellig\States\StartDiscard;

require __DIR__ . '/stubs.php';
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'Bga\\Games\\GoWestSkellig\\')) {
        require __DIR__ . '/../modules/php/' . str_replace(['Bga\\Games\\GoWestSkellig\\', '\\'], ['', '/'], $class) . '.php';
    }
});

function ensure(bool $ok, string $what): void
{
    if (!$ok) {
        throw new \LogicException($what);
    }
}

function play(int $players, int $seed, int $scoreOption): array
{
    mt_srand($seed);
    $game = new Game();
    $game->options = [Game::OPTION_SCORES => $scoreOption];
    for ($i = 1; $i <= $players; $i++) {
        $game->players[$i * 11] = ['player_name' => "P$i"];
    }
    $game->preferences = [11 => 1]; // the first player confirms turns
    $undone = 0;
    $setup = new \ReflectionMethod($game, 'setupNewGame');
    $next = $setup->invoke($game, $game->players, []);
    $numbers = array_map(fn ($c) => $c->number, array_values(array_filter($game->cards->all(), fn ($c) => $c->cardKey === 'kontor')));
    ensure(in_array(1, $numbers, true) && count(array_unique($numbers)) === $players, 'Kontor numbers');
    $cardCount = count($game->cards->all());
    ensure($cardCount === 98 + 24 + $players, 'card count');

    $steps = 0;
    while ($next !== 99) {
        ensure(++$steps < 2000, 'game does not end');
        $state = new $next($game);
        $game->multi = [];
        $args = method_exists($state, 'onEnteringState') ? ['activePlayerId' => $game->active] : [];
        $result = null;
        if (method_exists($state, 'onEnteringState')) {
            $method = new \ReflectionMethod($state, 'onEnteringState');
            $result = $method->invoke($state, ...($method->getNumberOfParameters() ? $args : []));
        }
        $name = substr(strrchr($next, '\\'), 1);
        if ($name === 'RoundStart') {
            foreach (array_keys($game->players) as $pid) {
                ensure($game->cards->countItemsInLocation(['hand', $pid]) === 3, "3 hand cards at round start");
            }
        }
        $game->endRequest();
        if ($name === 'ConfirmTurn' && $undone < 5) {
            // take the turn back: everything must be as at the start of the turn
            $undone++;
            $before = serialize($game->savepoint);
            $next = $state->actUndo($game->active);
            ensure(serialize($game->snapshot()) === $before, 'undo does not restore the savepoint');
            continue;
        }
        switch ($state->type) {
            case StateType::GAME:
                $next = $result;
                break;
            case StateType::ACTIVE_PLAYER:
                $next = $state->zombie($game->active);
                break;
            case StateType::MULTIPLE_ACTIVE_PLAYER:
                $game->multiNext = null;
                while ($game->multi) {
                    $state->zombie($game->multi[0]);
                }
                $next = $game->multiNext;
                break;
        }
        ensure(count($game->cards->all()) === $cardCount, 'cards lost');
    }

    $cells = [];
    foreach ($game->board()->buildings() as $building) {
        foreach ($building->cells as [$x, $y]) {
            ensure(!isset($cells["$x,$y"]), 'overlapping buildings');
            $cells["$x,$y"] = true;
        }
    }
    ensure($undone === 5, 'undo was not exercised');
    $built = array_sum(array_column($game->bga->playerStats->data, 'buildings_built'));
    ensure($built === count($game->board()->buildings()), 'statistic buildings_built');
    $money = $game->bga->globals->get('money');
    ensure($game->bga->playerScore->data == $money, 'scores revealed at the end');
    // every built farm lies in exactly one farm set
    foreach ($game->publicView()['players'] as $id => $p) {
        $inSets = array_merge([], ...$p['farmSets']);
        sort($inSets);
        $farms = array_map(fn ($c) => (int) $c->id, array_filter($p['played'], fn ($c) => GameData::cards()[$c->cardKey]->farmSymbol !== null));
        sort($farms);
        if ($inSets !== $farms) {
            throw new RuntimeException("Farm sets of player $id do not match the built farms");
        }
    }
    foreach ($game->publicView()['final'] as $id => $p) {
        $orders = array_sum(array_column($p['orders'], 'amount'));
        ensure($p['total'] === $money[$id] && 10 * $p['tens'] + $p['track'] + $orders === $money[$id], 'final overview does not add up');
    }
    if ($scoreOption === Game::SCORES_HIDDEN) {
        foreach ($game->bga->notify->log as [$to, $type, $msg, $args]) {
            // order cards are counted openly at the end of the game
            ensure($to !== null || !str_contains($msg, ' earn') || str_contains($msg, ' with ${card_name}'), 'hidden amounts must not be public');
            if ($type === 'publicView') {
                foreach ($args['view']['players'] as $p) {
                    ensure($p['money'] === null && $p['track'] < 20, 'hidden totals must not be public');
                }
            }
        }
    }
    $orders = count(array_filter($game->board()->buildings(), fn ($b) => $b->type === 'order'));
    return ['buildings' => count($game->board()->buildings()), 'money' => array_values($money), 'orders' => $orders];
}

$games = (int) ($argv[1] ?? 3);
foreach ([2, 3, 4] as $players) {
    for ($seed = 1; $seed <= $games; $seed++) {
        $result = play($players, $seed, 1 + $seed % 2);
        echo "$players players, seed $seed: {$result['buildings']} buildings, money " . implode('/', $result['money']) . ", order cards {$result['orders']}" . PHP_EOL;
    }
}
