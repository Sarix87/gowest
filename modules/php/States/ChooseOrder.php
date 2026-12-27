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

/** After round 2: keep 1 of 3 new orders, then discard 1 hand card (p. 5). */
class ChooseOrder extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 75, type: StateType::MULTIPLE_ACTIVE_PLAYER,
            description: clienttranslate('Waiting for other players to choose an order card'),
            descriptionMyTurn: clienttranslate('${you} must keep 1 new order card and discard 1 card'));
    }

    public function onEnteringState()
    {
        foreach (array_keys($this->game->loadPlayersBasicInfos()) as $playerId) {
            $this->game->giveExtraTime((int) $playerId);
        }
        $this->gamestate->setAllPlayersMultiactive();
    }

    #[PossibleAction]
    public function actChooseOrder(int $orderId, int $discardId, int $currentPlayerId)
    {
        $order = $this->game->ownCard($orderId, 'offer', $currentPlayerId);
        // the card to discard may be the new order itself
        $discard = $discardId === $orderId ? $order : $this->game->ownCard($discardId, 'hand', $currentPlayerId);
        $this->game->cards->moveItem($order, ['hand', $currentPlayerId]);
        $this->game->discardCard($discard);
        foreach ($this->game->cards->getItemsInLocation(['offer', $currentPlayerId]) as $rest) {
            $this->game->discardCard($rest);
        }
        $this->game->sync();
        $this->gamestate->setPlayerNonMultiactive($currentPlayerId, Mulligan::class);
    }

    public function zombie(int $playerId)
    {
        $order = $this->getRandomZombieChoice($this->game->cards->getItemsInLocation(['offer', $playerId])->values());
        $hand = $this->game->cards->getItemsInLocation(['hand', $playerId])->values();
        $discard = $this->getRandomZombieChoice([...$hand, $order]);
        return $this->actChooseOrder($order->id, $discard->id, $playerId);
    }
}
