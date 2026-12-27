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
use Bga\GameFramework\Actions\Types\IntArrayParam;
use Bga\Games\GoWestSkellig\Rules\Building;

/** Everybody discards 3 of 3 order + 3 building cards, at least one order (p. 4). */
class StartDiscard extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 10, type: StateType::MULTIPLE_ACTIVE_PLAYER,
            description: clienttranslate('Waiting for other players to choose their cards'),
            descriptionMyTurn: clienttranslate('${you} must discard 3 cards, at least one of them an order card'));
    }

    public function onEnteringState()
    {
        foreach (array_keys($this->game->loadPlayersBasicInfos()) as $playerId) {
            $this->game->giveExtraTime((int) $playerId);
        }
        $this->gamestate->setAllPlayersMultiactive();
    }

    #[PossibleAction]
    public function actStartDiscard(#[IntArrayParam] array $cardIds, int $currentPlayerId)
    {
        $cardIds = array_unique($cardIds);
        if (count($cardIds) !== 3) {
            throw new UserException(clienttranslate('You must discard exactly 3 cards'));
        }
        $cards = array_map(fn (int $id) => $this->game->ownCard($id, 'hand', $currentPlayerId), $cardIds);
        if (!array_filter($cards, fn ($c) => $this->game->def($c->cardKey)->type === Building::ORDER)) {
            throw new UserException(clienttranslate('At least one discarded card must be an order card'));
        }
        foreach ($cards as $card) {
            $this->game->discardCard($card);
        }
        $this->game->sync();
        $this->gamestate->setPlayerNonMultiactive($currentPlayerId, KontorStart::class);
    }

    public function zombie(int $playerId)
    {
        $hand = $this->game->cards->getItemsInLocation(['hand', $playerId])->values();
        // a random legal choice: one order card and two other cards
        $orders = array_filter($hand, fn ($c) => $this->game->def($c->cardKey)->type === Building::ORDER);
        $first = $this->getRandomZombieChoice(array_values($orders));
        $rest = array_values(array_filter($hand, fn ($c) => $c->id !== $first->id));
        $ids = [$first->id];
        while (count($ids) < 3) {
            $card = $this->getRandomZombieChoice($rest);
            $rest = array_values(array_filter($rest, fn ($c) => $c->id !== $card->id));
            $ids[] = $card->id;
        }
        return $this->actStartDiscard($ids, $playerId);
    }
}
