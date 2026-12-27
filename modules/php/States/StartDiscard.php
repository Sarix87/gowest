<?php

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
        usort($hand, fn ($a, $b) => ($this->game->def($b->cardKey)->type === Building::ORDER) <=> ($this->game->def($a->cardKey)->type === Building::ORDER));
        return $this->actStartDiscard(array_map(fn ($c) => $c->id, array_slice($hand, 0, 3)), $playerId);
    }
}
