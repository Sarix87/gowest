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

class NextPlayer extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 60, type: StateType::GAME);
    }

    public function onEnteringState(int $activePlayerId)
    {
        $this->game->giveExtraTime($activePlayerId);
        $turns = (int) $this->globals->get('turns') + 1;
        $this->globals->set('turns', $turns);
        if ($turns < $this->game->getPlayersNumber()) {
            $this->gamestate->changeActivePlayer($this->game->getPlayerAfter($activePlayerId));
            return Build::class;
        }
        $playerIds = array_map('intval', array_keys($this->game->loadPlayersBasicInfos()));
        if ($this->game->cards->countItemsInLocation(['draft', $playerIds[0]]) > 1) {
            return Draft::class;
        }
        // the last card of every stack is discarded
        foreach ($playerIds as $playerId) {
            $this->game->cards->moveAllItemsInLocation(['draft', $playerId], 'discard');
        }
        return RoundEnd::class;
    }
}
