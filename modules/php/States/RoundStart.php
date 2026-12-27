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

class RoundStart extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 30, type: StateType::GAME, updateGameProgression: true);
    }

    public function onEnteringState()
    {
        $round = (int) $this->globals->get('round') + 1;
        $this->globals->set('round', $round);
        $count = Game::DRAFT_SIZE[$this->game->getPlayersNumber()];
        foreach (array_keys($this->game->loadPlayersBasicInfos()) as $playerId) {
            $this->game->cards->pickItems($count, 'deck', ['draft', (int) $playerId]);
        }
        $this->notify->all('log', clienttranslate('Round ${round} starts'), ['round' => $round]);
        $this->game->sync();
        return Draft::class;
    }
}
