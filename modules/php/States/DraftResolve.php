<?php

/**
 * Go West implementation : © Sarix
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 */

declare(strict_types=1);

namespace Bga\Games\GoWestSkellig\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\UserException;
use Bga\Games\GoWestSkellig\Game;

/** Adds the picks to the hands and passes the stacks on. */
class DraftResolve extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 45, type: StateType::GAME);
    }

    public function onEnteringState()
    {
        $playerIds = array_map('intval', array_keys($this->game->loadPlayersBasicInfos()));
        // rounds 1 and 3 clockwise, 2 and 4 counterclockwise
        $clockwise = (int) $this->globals->get('round') % 2 === 1;
        $stacks = [];
        foreach ($playerIds as $playerId) {
            $this->game->cards->moveAllItemsInLocation(['pick', $playerId], ['hand', $playerId]);
            $stacks[$playerId] = $this->game->cards->getItemsInLocation(['draft', $playerId])->values();
        }
        foreach ($stacks as $playerId => $stack) {
            $target = $clockwise ? $this->game->getPlayerAfter($playerId) : $this->game->getPlayerBefore($playerId);
            $this->game->cards->moveItems($stack, ['draft', $target]);
        }
        $this->globals->set('turns', 0);
        $this->game->sync();
        $this->gamestate->changeActivePlayer((int) $this->globals->get('startPlayer'));
        return Build::class;
    }
}
