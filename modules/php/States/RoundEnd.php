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

class RoundEnd extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 70, type: StateType::GAME);
    }

    public function onEnteringState()
    {
        $round = (int) $this->globals->get('round');
        if ($round >= Game::ROUNDS) {
            return EndScore::class;
        }
        $this->globals->set('startPlayer', $this->game->getPlayerAfter((int) $this->globals->get('startPlayer')));
        if ($round === 2) {
            foreach (array_keys($this->game->loadPlayersBasicInfos()) as $playerId) {
                $this->game->cards->pickItems(3, 'orderDeck', ['offer', (int) $playerId]);
            }
            $this->game->sync();
            return ChooseOrder::class;
        }
        $this->game->sync();
        return Mulligan::class;
    }
}
