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
use Bga\GameFramework\Actions\CheckAction;

/** Everybody takes one card of their draft stack at the same time (p. 5). */
class Draft extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 40, type: StateType::MULTIPLE_ACTIVE_PLAYER,
            description: clienttranslate('Waiting for other players to draft a card'),
            descriptionMyTurn: clienttranslate('${you} must choose a building card'));
    }

    public function onEnteringState()
    {
        foreach (array_keys($this->game->loadPlayersBasicInfos()) as $playerId) {
            $this->game->giveExtraTime((int) $playerId);
        }
        $this->gamestate->setAllPlayersMultiactive();
    }

    /** Also allowed after choosing, to swap the choice while others are still choosing. */
    #[PossibleAction]
    #[CheckAction(false)]
    public function actPick(int $cardId, int $currentPlayerId)
    {
        $this->gamestate->checkPossibleAction('actPick');
        $card = $this->game->ownCard($cardId, 'draft', $currentPlayerId);
        $this->game->cards->moveAllItemsInLocation(['pick', $currentPlayerId], ['draft', $currentPlayerId]);
        $this->game->cards->moveItem($card, ['pick', $currentPlayerId]);
        $this->notify->player($currentPlayerId, 'privateView', '', ['view' => $this->game->privateView($currentPlayerId)]);
        $this->gamestate->setPlayerNonMultiactive($currentPlayerId, DraftResolve::class);
    }

    /** Take the choice back while others are still choosing. */
    #[PossibleAction]
    #[CheckAction(false)]
    public function actUnpick(int $currentPlayerId)
    {
        $this->gamestate->checkPossibleAction('actUnpick');
        $card = $this->game->cards->getItemsInLocation(['pick', $currentPlayerId])->first();
        if ($card === null) {
            return;
        }
        $this->game->cards->moveItem($card, ['draft', $currentPlayerId]);
        $this->notify->player($currentPlayerId, 'privateView', '', ['view' => $this->game->privateView($currentPlayerId)]);
        $this->gamestate->setPlayersMultiactive([$currentPlayerId], DraftResolve::class, false);
    }

    public function zombie(int $playerId)
    {
        $stack = $this->game->cards->getItemsInLocation(['draft', $playerId])->values();
        return $this->actPick($this->getRandomZombieChoice($stack)->id, $playerId);
    }
}
