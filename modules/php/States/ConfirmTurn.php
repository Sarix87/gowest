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
use Bga\Games\GoWestSkellig\Game;

/**
 * Only for players who switched on the confirmation. Nothing hidden may be revealed before it:
 * stacks are passed and cards are drawn in later states.
 */
class ConfirmTurn extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 55, type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} must confirm the turn'),
            descriptionMyTurn: clienttranslate('${you} must confirm your turn'));
    }

    #[PossibleAction]
    public function actConfirm()
    {
        return $this->globals->get('afterConfirm');
    }

    #[PossibleAction]
    public function actUndo(int $activePlayerId)
    {
        // read before the restore
        $to = $this->globals->get('afterConfirm') === NextKontor::class ? PlaceKontor::class : Build::class;
        $this->game->undoRestorePoint();
        $this->notify->all('log', clienttranslate('${player_name} takes the turn back'), [
            'player_id' => $activePlayerId,
            'player_name' => $this->game->getPlayerNameById($activePlayerId),
        ]);
        $this->game->sync();
        return $to;
    }

    public function zombie(int $playerId)
    {
        return $this->actConfirm();
    }
}
