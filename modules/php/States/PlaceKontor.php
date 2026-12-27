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

class PlaceKontor extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 20, type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} must place their Kontor'),
            descriptionMyTurn: clienttranslate('${you} must place your Kontor'));
    }

    public function onEnteringState(int $activePlayerId)
    {
        $this->game->prepareUndo($activePlayerId);
    }

    public function getArgs(int $activePlayerId): array
    {
        $cards = $this->game->cards->getItemsInLocation(['offer', $activePlayerId])->values();
        return ['cards' => $cards, 'legal' => $this->game->legalPositions($activePlayerId, $cards)];
    }

    #[PossibleAction]
    public function actPlaceKontor(int $x, int $y, int $orientation, int $activePlayerId)
    {
        $card = $this->game->cards->getItemsInLocation(['offer', $activePlayerId])->first();
        $this->game->build($activePlayerId, $card, $x, $y, $orientation);
        $this->game->sync();
        return $this->game->afterTurnAction(NextKontor::class);
    }

    public function zombie(int $playerId)
    {
        $args = $this->getArgs($playerId);
        $positions = reset($args['legal']);
        $orientation = $this->getRandomZombieChoice(array_keys($positions));
        $position = $this->getRandomZombieChoice($positions[$orientation]);
        $size = $this->game->mapSize();
        return $this->actPlaceKontor($position % $size, intdiv($position, $size), $orientation, $playerId);
    }
}
