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

class NextKontor extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 25, type: StateType::GAME);
    }

    public function onEnteringState(int $activePlayerId)
    {
        $this->game->giveExtraTime($activePlayerId);
        $next = $this->game->getPlayerAfter($activePlayerId);
        if ($next === (int) $this->globals->get('startPlayer')) {
            return RoundStart::class;
        }
        $this->gamestate->changeActivePlayer($next);
        return PlaceKontor::class;
    }
}
