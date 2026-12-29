<?php

/**
 * Go West implementation : © Sarix
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 */

declare(strict_types=1);

namespace Bga\Games\GoWestSkellig;

use Bga\GameFramework\Components\ItemManager\ItemLocation;
use Bga\GameFramework\Components\ItemManager\ItemManager;
use Bga\GameFramework\UserException;
use Bga\Games\GoWestSkellig\Rules\Board;
use Bga\Games\GoWestSkellig\Rules\Building;
use Bga\Games\GoWestSkellig\Rules\CardDef;
use Bga\Games\GoWestSkellig\Rules\FarmSets;
use Bga\Games\GoWestSkellig\Rules\GameMap;
use Bga\Games\GoWestSkellig\Rules\Placement;
use Bga\Games\GoWestSkellig\Rules\GameData;
use Bga\Games\GoWestSkellig\Rules\OrderScoring;
use Bga\Games\GoWestSkellig\Rules\Scoring;
use Bga\Games\GoWestSkellig\Rules\Shape;
use Bga\Games\GoWestSkellig\States\StartDiscard;

class Game extends \Bga\GameFramework\Table
{
    public const OPTION_SCORES = 100;
    public const OPTION_MAP = 101;
    public const SCORES_HIDDEN = 1;
    public const SCORES_OPEN = 2;
    public const MAP_BY_PLAYERS = 1;

    /** user preference: ask for a confirmation after building, with the possibility to take it back */
    public const PREFERENCE_CONFIRM = 100;

    public const ROUNDS = 4;
    public const DRAFT_SIZE = [2 => 7, 3 => 6, 4 => 5];
    private const MAP_SIZE_BY_PLAYERS = [2 => 21, 3 => 23, 4 => 25];
    /** option value => size; value 1 means "by number of players" */
    private const MAP_SIZE_BY_OPTION = [2 => 21, 3 => 23, 4 => 25];

    public ItemManager $cards;

    public function __construct()
    {
        parent::__construct();
        $this->cards = $this->bga->itemManagerFactory->createItemManager(
            Card::class,
            locations: [
                new ItemLocation('deck', autoReshuffleFrom: 'discard'),
                new ItemLocation('discard'),
                new ItemLocation('orderDeck', autoReshuffleFrom: 'orderDiscard'),
                new ItemLocation('orderDiscard'),
                new ItemLocation('kontorDeck'),
                new ItemLocation('hand'),
                new ItemLocation('draft'),
                new ItemLocation('pick'),
                new ItemLocation('offer'),
                new ItemLocation('played'),
            ],
        );
    }

    protected function setupNewGame($players, $options = [])
    {
        $gameinfos = $this->getGameinfos();
        $colors = $gameinfos['player_colors'];
        $values = [];
        foreach ($players as $playerId => $player) {
            $values[] = vsprintf("(%s, '%s', '%s')", [$playerId, array_shift($colors), addslashes($player['player_name'])]);
        }
        $this->DbQuery('INSERT INTO `player` (`player_id`, `player_color`, `player_name`) VALUES ' . implode(',', $values));
        $this->reattributeColorsBasedOnPreferences($players, $gameinfos['player_colors']);
        $this->reloadPlayersBasicInfos();

        $this->cards->initDb();
        $rows = [];
        foreach (['deck' => GameData::buildingDeck(), 'orderDeck' => GameData::orderDeck()] as $location => $deck) {
            foreach ($deck as $key => $copies) {
                for ($i = 0; $i < $copies; $i++) {
                    $rows[] = ['location' => $location, 'cardKey' => $key];
                }
            }
        }
        $this->cards->createItems($rows);
        $this->cards->shuffle('deck');
        $this->cards->shuffle('orderDeck');

        $playerIds = array_map('intval', array_keys($players));

        // Kontor card 1 is always dealt, the others are drawn from 2-4.
        $others = [2, 3, 4];
        for ($i = count($others) - 1; $i > 0; $i--) {
            $j = bga_rand(0, $i);
            [$others[$i], $others[$j]] = [$others[$j], $others[$i]];
        }
        $numbers = [1, ...array_slice($others, 0, count($playerIds) - 1)];
        for ($i = count($numbers) - 1; $i > 0; $i--) {
            $j = bga_rand(0, $i);
            [$numbers[$i], $numbers[$j]] = [$numbers[$j], $numbers[$i]];
        }

        $this->cards->createItems(array_map(
            fn (int $number) => ['location' => 'kontorDeck', 'cardKey' => 'kontor', 'number' => $number],
            $numbers,
        ));
        $startPlayer = 0;
        foreach ($playerIds as $i => $playerId) {
            $kontor = $this->cards->getItemsByFieldName('number', $numbers[$i])->first();
            // parked face up next to the player until it is built
            $this->cards->moveItem($kontor, ['offer', $playerId]);
            if ($numbers[$i] === 1) {
                $startPlayer = $playerId;
            }
            $this->cards->pickItems(3, 'orderDeck', ['hand', $playerId]);
            $this->cards->pickItems(3, 'deck', ['hand', $playerId]);
        }

        $this->bga->globals->set('round', 0);
        $this->bga->globals->set('startPlayer', $startPlayer);
        $this->bga->globals->set('turns', 0);
        $this->bga->globals->set('money', array_fill_keys($playerIds, 0));

        $this->bga->globals->set('savepoint', false);
        $this->bga->playerStats->init(
            ['buildings_built', 'money_from_cards', 'money_from_bonus', 'money_from_farms', 'money_from_orders', 'cards_swapped', 'cards_discarded'],
            0,
        );

        $this->activeNextPlayer();

        return StartDiscard::class;
    }

    public function getGameProgression()
    {
        $round = (int) $this->bga->globals->get('round');
        return min(100, max(0, ($round - 1) * 25));
    }

    public function getAllDatas(int $currentPlayerId): array
    {
        $result = [
            'players' => $this->getCollectionFromDb('SELECT `player_id` `id`, `player_no` `no`, `player_score` `score`, `player_color` `color`, `player_name` `name` FROM `player`'),
            'defs' => array_map(fn (CardDef $d) => [
                'key' => $d->key,
                'name' => $this->cardName($d->key),
                'terrain' => $d->terrain,
                'wagon' => $d->wagon,
                'needsTerrain' => $d->needsTerrain,
                'forbidsTerrain' => $d->forbidsTerrain,
                'needsType' => $d->needsType,
                'requires' => $d->requires,
                'cellTerrain' => $d->cellTerrain,
                'riverCells' => $d->riverCells,
                'keepDistance' => $d->keepDistance,
                'scoring' => $d->scoring,
                'type' => $d->type,
                'shapes' => array_map(fn (int $o) => Shape::orient($d->shape, $o), range(0, Shape::ORIENTATIONS - 1)),
                'canon' => Placement::canonicalOrientations($d),
                'bonus' => $d->bonus,
                'farmSymbol' => $d->farmSymbol,
            ], GameData::cards()),
            'map' => $this->mapRows(),
            'public' => $this->publicView(),
        ];
        // spectators get no private data
        $result['private'] = array_key_exists($currentPlayerId, $this->loadPlayersBasicInfos()) ? $this->privateView($currentPlayerId) : null;
        return $result;
    }

    // --- map and board ---

    public function mapSize(): int
    {
        $option = $this->bga->tableOptions->get(self::OPTION_MAP) ?? self::MAP_BY_PLAYERS;
        return self::MAP_SIZE_BY_OPTION[$option] ?? self::MAP_SIZE_BY_PLAYERS[$this->getPlayersNumber()];
    }

    /** @return list<string> */
    private function mapRows(): array
    {
        $map = GameData::map($this->mapSize());
        $rows = [];
        for ($y = 0; $y < $map->size; $y++) {
            $row = '';
            for ($x = 0; $x < $map->size; $x++) {
                $row .= match ($map->terrain($x, $y)) {
                    GameMap::FOREST => 'F',
                    GameMap::RIVER => 'R',
                    GameMap::MOUNTAIN => $map->isGold($x, $y) ? 'G' : ($map->isSilver($x, $y) ? 'S' : 'M'),
                    default => '.',
                };
            }
            $rows[] = $row;
        }
        return $rows;
    }

    public function def(string $key): CardDef
    {
        return GameData::cards()[$key];
    }

    /** translatable card name */
    public function cardName(string $key): string
    {
        $name = $this->def($key)->name;
        return self::cardNames()[$name];
    }

    /** @return array<string,string> marks every name for translation */
    private static function cardNames(): array
    {
        return [
            'Church' => clienttranslate('Church'),
            'Bank' => clienttranslate('Bank'),
            'Sheriff' => clienttranslate('Sheriff'),
            'Market' => clienttranslate('Market'),
            'General store' => clienttranslate('General store'),
            'Saloon' => clienttranslate('Saloon'),
            'House' => clienttranslate('House'),
            'Tailor' => clienttranslate('Tailor'),
            'Carpenter' => clienttranslate('Carpenter'),
            'Toolmaker' => clienttranslate('Toolmaker'),
            'Joinery' => clienttranslate('Joinery'),
            'Smelter' => clienttranslate('Smelter'),
            'Blacksmith' => clienttranslate('Blacksmith'),
            'Bakery' => clienttranslate('Bakery'),
            'Silos' => clienttranslate('Silos'),
            'Butcher' => clienttranslate('Butcher'),
            'Hunter' => clienttranslate('Hunter'),
            'Fisherman' => clienttranslate('Fisherman'),
            'Potato field' => clienttranslate('Potato field'),
            'Apple orchard' => clienttranslate('Apple orchard'),
            'Vineyard' => clienttranslate('Vineyard'),
            'Ranch' => clienttranslate('Ranch'),
            'Spice farm' => clienttranslate('Spice farm'),
            'Sugar plantation' => clienttranslate('Sugar plantation'),
            'Coffee plantation' => clienttranslate('Coffee plantation'),
            'Wheat field' => clienttranslate('Wheat field'),
            'Forester' => clienttranslate('Forester'),
            'Lumberjack' => clienttranslate('Lumberjack'),
            'Log driver' => clienttranslate('Log driver'),
            'Gold mine' => clienttranslate('Gold mine'),
            'Silver mine' => clienttranslate('Silver mine'),
            'Gold panner' => clienttranslate('Gold panner'),
            'Trading office' => clienttranslate('Trading office'),
            'Water mill' => clienttranslate('Water mill'),
            'Barbed wire' => clienttranslate('Barbed wire'),
            'Canals' => clienttranslate('Canals'),
            'Trading post' => clienttranslate('Trading post'),
            'Bridge' => clienttranslate('Bridge'),
            'Construction company' => clienttranslate('Construction company'),
            'Sawmill' => clienttranslate('Sawmill'),
            'Oil fields' => clienttranslate('Oil fields'),
            'Doctor' => clienttranslate('Doctor'),
            'Harbor' => clienttranslate('Harbor'),
            'Town center' => clienttranslate('Town center'),
            'Capitol' => clienttranslate('Capitol'),
            'Mine cart railway' => clienttranslate('Mine cart railway'),
            'Dynamite factory' => clienttranslate('Dynamite factory'),
            'Military fort' => clienttranslate('Military fort'),
            'Steamboat' => clienttranslate('Steamboat'),
            'Telegraph' => clienttranslate('Telegraph'),
            'Movie theater' => clienttranslate('Movie theater'),
            'Postal service' => clienttranslate('Postal service'),
            'Airfield' => clienttranslate('Airfield'),
            'Railroad' => clienttranslate('Railroad'),
            'Newspaper' => clienttranslate('Newspaper'),
            'Bandit camp' => clienttranslate('Bandit camp'),
            'Power plant' => clienttranslate('Power plant'),
        ];
    }

    private function toBuilding(array $row): Building
    {
        $def = $this->def($row['card_key']);
        $cells = Placement::cells($def, (int) $row['x'], (int) $row['y'], (int) $row['orientation']);
        $river = array_map(fn (int $i) => $cells[$i], $def->riverCells);
        return new Building((int) $row['player_id'], $def->type, $def->key, $cells, $river);
    }

    private function buildingRows(): array
    {
        return $this->getObjectListFromDB('SELECT * FROM `gowest_building` ORDER BY `building_id`');
    }

    public function board(): Board
    {
        return new Board(GameData::map($this->mapSize()), array_map(fn (array $r) => $this->toBuilding($r), $this->buildingRows()));
    }

    /** @return array<int, array<int, list<int>>> legal positions per card id and orientation */
    public function legalPositions(int $playerId, array $cards): array
    {
        $board = $this->board();
        $byKey = [];
        $result = [];
        foreach ($cards as $card) {
            $byKey[$card->cardKey] ??= Placement::legalPositions($board, $this->def($card->cardKey), $playerId);
            $result[$card->id] = $byKey[$card->cardKey];
        }
        return $result;
    }

    // --- cards ---

    public function ownCard(int $cardId, string $location, int $playerId): Card
    {
        /** @var ?Card $card */
        $card = $this->cards->getItemById($cardId);
        if ($card === null || $card->location !== $location || $card->locationArg !== $playerId) {
            throw new UserException(clienttranslate('This card is not available to you'));
        }
        return $card;
    }

    public function discardCard(Card $card): void
    {
        $this->cards->moveItem($card, $this->def($card->cardKey)->type === Building::ORDER ? 'orderDiscard' : 'discard');
    }

    // --- building ---

    public function build(int $playerId, Card $card, int $x, int $y, int $orientation): void
    {
        $def = $this->def($card->cardKey);
        if ($orientation < 0 || $orientation >= Shape::ORIENTATIONS
            || Placement::check($this->board(), $def, $playerId, $x, $y, $orientation) !== Placement::OK) {
            throw new UserException(clienttranslate('You cannot build there'));
        }

        // symbols of earlier cards only (p. 10), and the farm sets before this building
        $earlier = [];
        $sets = [];
        foreach ($this->buildingRows() as $row) {
            if ((int) $row['player_id'] !== $playerId) {
                continue;
            }
            $earlierDef = $this->def($row['card_key']);
            $earlier[] = $earlierDef;
            if ($earlierDef->farmSymbol !== null) {
                $sets = FarmSets::add($sets, $earlierDef->farmSymbol)['sets'];
            }
        }

        $this->DbQuery(sprintf(
            "INSERT INTO `gowest_building` (`card_id`, `card_key`, `player_id`, `x`, `y`, `orientation`) VALUES (%d, '%s', %d, %d, %d, %d)",
            $card->id, $this->escapeStringForDB($card->cardKey), $playerId, $x, $y, $orientation,
        ));
        $this->cards->moveItem($card, ['played', $playerId]);

        $board = $this->board();
        $buildings = $board->buildings();
        $fromCard = Scoring::card($board, $def, $buildings[count($buildings) - 1]);
        $fromBonus = Scoring::buildBonus($earlier, $def->type);
        $fromFarm = $def->farmSymbol !== null ? FarmSets::add($sets, $def->farmSymbol)['money'] : 0;

        $this->bga->playerStats->inc('buildings_built', 1, $playerId);
        $this->bga->playerStats->inc('money_from_cards', $fromCard, $playerId);
        $this->bga->playerStats->inc('money_from_bonus', $fromBonus, $playerId);
        $this->bga->playerStats->inc('money_from_farms', $fromFarm, $playerId);

        $this->bga->notify->all('log', clienttranslate('${player_name} builds ${card_name}'), [
            'player_id' => $playerId,
            'player_name' => $this->getPlayerNameById($playerId),
            'card_name' => $this->cardName($def->key),
            'i18n' => ['card_name'],
        ]);
        // for the log the farm set is the value of a farm card
        $this->earn($playerId, $fromCard + $fromFarm, $fromBonus);
    }

    private function scoresOpen(): bool
    {
        return $this->bga->tableOptions->get(self::OPTION_SCORES) === self::SCORES_OPEN;
    }

    /** Adds the money of a new building and logs how it is made up. */
    public function earn(int $playerId, int $fromCard, int $fromBonus): void
    {
        $amount = $fromCard + $fromBonus;
        if ($amount === 0) {
            return;
        }
        $money = $this->bga->globals->get('money');
        $money[$playerId] += $amount;
        $this->bga->globals->set('money', $money);

        $args = [
            'player_id' => $playerId,
            'player_name' => $this->getPlayerNameById($playerId),
            'amount' => $amount,
            'from_card' => $fromCard,
            'from_bonus' => $fromBonus,
        ];
        if ($this->scoresOpen()) {
            $this->bga->playerScore->set($playerId, $money[$playerId]);
            $this->bga->notify->all('log', clienttranslate('${player_name} earns ${amount} $ (card: ${from_card}, build bonus: ${from_bonus})'), $args);
        } else {
            // hidden scores: only the player learns the amount
            $this->bga->notify->player($playerId, 'log', clienttranslate('You earn ${amount} $ (card: ${from_card}, build bonus: ${from_bonus})'), $args);
        }
    }

    /** Pays the order cards at the end of the game, on the final map. */
    public function scoreOrders(): void
    {
        $board = $this->board();
        $money = $this->bga->globals->get('money');
        // for the final overview: what was collected during the game, then the order cards one by one
        $final = [];
        foreach ($money as $playerId => $before) {
            $final[$playerId] = ['tens' => intdiv($before, 10), 'track' => $before % 10, 'orders' => [], 'total' => $before];
        }
        foreach ($board->buildings() as $building) {
            if ($building->type !== Building::ORDER) {
                continue;
            }
            $amount = OrderScoring::score($board, $this->def($building->card), $building);
            $args = [
                'player_id' => $building->owner,
                'player_name' => $this->getPlayerNameById($building->owner),
                'card_name' => $this->cardName($building->card),
                'i18n' => ['card_name'],
            ];
            $final[$building->owner]['orders'][] = ['key' => $building->card, 'amount' => $amount];
            $final[$building->owner]['total'] += $amount;
            $money[$building->owner] += $amount;
            $this->bga->playerStats->inc('money_from_orders', $amount, $building->owner);
            $this->bga->notify->all('log', clienttranslate('${player_name} earns ${amount} $ with ${card_name}'), $args + ['amount' => $amount]);
        }
        $this->bga->globals->set('money', $money);
        $this->bga->globals->set('final', $final);
    }

    /** Writes the final scores (reveals hidden ones). */
    public function revealScores(): void
    {
        foreach ($this->bga->globals->get('money') as $playerId => $money) {
            $this->bga->playerScore->set((int) $playerId, (int) $money);
        }
    }

    // --- undo ---

    /**
     * Called when a building turn starts. The savepoint is only made for players who want the confirmation;
     * the flag keeps a preference switched on in the middle of a turn from restoring an older savepoint.
     */
    public function prepareUndo(int $playerId): void
    {
        $wanted = $this->bga->userPreferences->get($playerId, self::PREFERENCE_CONFIRM) === 1;
        $this->bga->globals->set('savepoint', $wanted);
        if ($wanted) {
            $this->undoSavepoint();
        }
    }

    /** Where a building turn goes after its action. */
    public function afterTurnAction(string $next): string
    {
        if (!$this->bga->globals->get('savepoint')) {
            return $next;
        }
        $this->bga->globals->set('afterConfirm', $next);
        return States\ConfirmTurn::class;
    }

    // --- views ---

    /** @return list<list<int>> card ids per farm set of the player, in the order the sets were started */
    private function farmSets(int $playerId): array
    {
        $sets = [];
        $ids = [];
        foreach ($this->buildingRows() as $row) {
            $symbol = $this->def($row['card_key'])->farmSymbol;
            if ((int) $row['player_id'] !== $playerId || $symbol === null) {
                continue;
            }
            $added = FarmSets::add($sets, $symbol)['sets'];
            foreach ($added as $i => $set) {
                if (count($set) > count($sets[$i] ?? [])) {
                    $ids[$i][] = (int) $row['card_id'];
                }
            }
            $sets = $added;
        }
        return $ids;
    }

    public function publicView(): array
    {
        $open = $this->scoresOpen();
        $players = [];
        $money = $this->bga->globals->get('money');
        foreach (array_keys($this->loadPlayersBasicInfos()) as $index => $playerId) {
            $playerId = (int) $playerId;
            // the track has two halves with a start field each; players use them alternately
            $half = $index % 2;
            $players[$playerId] = [
                'hand' => $this->cards->countItemsInLocation(['hand', $playerId]),
                'played' => $this->cards->getItemsInLocation(['played', $playerId])->values(),
                'farmSets' => $this->farmSets($playerId),
                // position on the loop of 20 spaces (-1: still on the start field); further tens are in the safe
                'track' => $money[$playerId] === 0 ? -1 : (10 * $half + $money[$playerId] - 1) % 20,
                'start' => $half,
                'money' => $open ? $money[$playerId] : null,
            ];
        }
        return [
            'round' => (int) $this->bga->globals->get('round'),
            'startPlayer' => (int) $this->bga->globals->get('startPlayer'),
            'buildings' => array_map(fn (array $r) => [
                'owner' => (int) $r['player_id'],
                'type' => $this->def($r['card_key'])->type,
                'key' => $r['card_key'],
                'orientation' => (int) $r['orientation'],
                'cells' => $this->toBuilding($r)->cells,
                'river' => $this->toBuilding($r)->riverCells,
            ], $this->buildingRows()),
            'players' => $players,
            // only set once the game is over, then public for everybody
            'final' => $this->bga->globals->get('final'),
        ];
    }

    public function privateView(int $playerId): array
    {
        $list = fn (string $location) => $this->cards->getItemsInLocation([$location, $playerId])->values();
        return [
            'hand' => $list('hand'),
            'draft' => $list('draft'),
            'pick' => $list('pick'),
            'offer' => $list('offer'),
            'money' => $this->bga->globals->get('money')[$playerId],
        ];
    }

    /** Sends everybody the current situation: public data to all, private data to each player. */
    public function sync(): void
    {
        $this->bga->notify->all('publicView', '', ['view' => $this->publicView()]);
        foreach (array_keys($this->loadPlayersBasicInfos()) as $playerId) {
            $this->bga->notify->player((int) $playerId, 'privateView', '', ['view' => $this->privateView((int) $playerId)]);
        }
    }

    public function upgradeTableDb($from_version)
    {
    }
}
