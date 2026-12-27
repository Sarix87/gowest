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

/** The active player plays one hand card and builds it (p. 5, 6). */
class Build extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 50, type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} must play a card and build'),
            descriptionMyTurn: clienttranslate('${you} must play a card and build'));
    }

    public function onEnteringState(int $activePlayerId)
    {
        $this->game->prepareUndo($activePlayerId);
    }

    public function getArgs(int $activePlayerId): array
    {
        $hand = $this->game->cards->getItemsInLocation(['hand', $activePlayerId])->values();
        // reveals the hand, therefore private to the active player
        return ['_private' => [$activePlayerId => ['legal' => $this->game->legalPositions($activePlayerId, $hand)]]];
    }

    private function legal(int $playerId): array
    {
        $legal = $this->getArgs($playerId)['_private'][$playerId]['legal'];
        return array_filter($legal);
    }

    #[PossibleAction]
    public function actBuild(int $cardId, int $x, int $y, int $orientation, int $activePlayerId)
    {
        $card = $this->game->ownCard($cardId, 'hand', $activePlayerId);
        $this->game->build($activePlayerId, $card, $x, $y, $orientation);
        $this->game->sync();
        return $this->game->afterTurnAction(NextPlayer::class);
    }

    /** Only if no hand card can be built (p. 5). */
    #[PossibleAction]
    public function actDiscard(int $cardId, int $activePlayerId)
    {
        if ($this->legal($activePlayerId)) {
            throw new UserException(clienttranslate('You can still build'));
        }
        $this->game->discardCard($this->game->ownCard($cardId, 'hand', $activePlayerId));
        $this->bga->playerStats->inc('cards_discarded', 1, $activePlayerId);
        $this->notify->all('log', clienttranslate('${player_name} cannot build and discards a card'), [
            'player_id' => $activePlayerId,
            'player_name' => $this->game->getPlayerNameById($activePlayerId),
        ]);
        $this->game->sync();
        return $this->game->afterTurnAction(NextPlayer::class);
    }

    public function zombie(int $playerId)
    {
        $legal = $this->legal($playerId);
        if (!$legal) {
            $hand = $this->game->cards->getItemsInLocation(['hand', $playerId])->values();
            return $this->actDiscard($this->getRandomZombieChoice($hand)->id, $playerId);
        }
        $cardId = $this->getRandomZombieChoice(array_keys($legal));
        $orientation = $this->getRandomZombieChoice(array_keys($legal[$cardId]));
        $position = $this->getRandomZombieChoice($legal[$cardId][$orientation]);
        $size = $this->game->mapSize();
        return $this->actBuild($cardId, $position % $size, intdiv($position, $size), $orientation, $playerId);
    }
}
