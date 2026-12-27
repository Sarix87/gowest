<?php

declare(strict_types=1);

namespace Bga\Games\GoWestSkellig\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\UserException;
use Bga\Games\GoWestSkellig\Game;
use Bga\GameFramework\Actions\Types\IntArrayParam;

/** After rounds 1-3: swap any number of hand cards for new building cards (p. 5). */
class Mulligan extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 80, type: StateType::MULTIPLE_ACTIVE_PLAYER,
            description: clienttranslate('Waiting for other players to swap cards'),
            descriptionMyTurn: clienttranslate('${you} may swap hand cards for new building cards'));
    }

    public function onEnteringState()
    {
        $this->gamestate->setAllPlayersMultiactive();
    }

    #[PossibleAction]
    public function actMulligan(#[IntArrayParam] array $cardIds, int $currentPlayerId)
    {
        $cards = array_map(fn (int $id) => $this->game->ownCard($id, 'hand', $currentPlayerId), array_unique($cardIds));
        foreach ($cards as $card) {
            $this->game->discardCard($card);
        }
        if ($cards) {
            $this->game->cards->pickItems(count($cards), 'deck', ['hand', $currentPlayerId]);
        }
        $this->bga->playerStats->inc('cards_swapped', count($cards), $currentPlayerId);
        $this->notify->all('log', clienttranslate('${player_name} swaps ${count} card(s)'), [
            'player_id' => $currentPlayerId,
            'player_name' => $this->game->getPlayerNameById($currentPlayerId),
            'count' => count($cards),
        ]);
        $this->game->sync();
        $this->gamestate->setPlayerNonMultiactive($currentPlayerId, RoundStart::class);
    }

    public function zombie(int $playerId)
    {
        return $this->actMulligan([], $playerId);
    }
}
