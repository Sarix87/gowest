<?php

declare(strict_types=1);

namespace Bga\Games\GoWestSkellig\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\UserException;
use Bga\Games\GoWestSkellig\Game;

class KontorStart extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 15, type: StateType::GAME);
    }

    public function onEnteringState()
    {
        $this->gamestate->changeActivePlayer((int) $this->globals->get('startPlayer'));
        return PlaceKontor::class;
    }
}
