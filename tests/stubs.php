<?php

/** Minimal in-memory stand-in for the BGA framework, only what this game uses. Not a replacement for Studio tests. */

declare(strict_types=1);

namespace {
    function clienttranslate(string $s): string { return $s; }
    function bga_rand(int $min, int $max): int { return mt_rand($min, $max); }
}

namespace Bga\GameFramework {
    enum StateType { case GAME; case ACTIVE_PLAYER; case MULTIPLE_ACTIVE_PLAYER; }
    class UserException extends \Exception {}

    class Table
    {
        public object $bga;
        public array $players = [];
        public array $buildings = [];
        public int $active = 0;
        public array $multi = [];
        public ?string $multiNext = null;
        public array $options = [];
        public array $preferences = [];
        public bool $savepointPending = false;
        public ?array $savepoint = null;
        public object $gamestate;

        public function __construct()
        {
            $table = $this;
            $store = new class {
                public array $data = [];
                public function set(string|int $k, mixed $v): void { $this->data[$k] = $v; }
                public function get(string|int $k): mixed { return $this->data[$k] ?? null; }
                public function inc(string|int $k, int $v): void { $this->data[$k] = ($this->data[$k] ?? 0) + $v; }
            };
            $this->bga = (object) [
                'globals' => $store,
                'playerScore' => clone $store,
                'notify' => new class {
                    public array $log = [];
                    public function all(string $type, string $msg = '', array $args = []): void { $this->log[] = [null, $type, $msg, $args]; }
                    public function player(int $pid, string $type, string $msg = '', array $args = []): void { $this->log[] = [$pid, $type, $msg, $args]; }
                },
                'tableOptions' => new class($table) {
                    public function __construct(private Table $t) {}
                    public function get(int $id): ?int { return $this->t->options[$id] ?? null; }
                },
                'itemManagerFactory' => new class($table) {
                    public function __construct(private Table $t) {}
                    public function createItemManager(string $class, array $locations = []): Components\ItemManager\ItemManager
                    {
                        return $this->t->items = new Components\ItemManager\ItemManager($class, $locations);
                    }
                },
                'userPreferences' => new class($table) {
                    public function __construct(private Table $t) {}
                    public function get(int $playerId, int $prefId): ?int { return $this->t->preferences[$playerId] ?? 0; }
                },
                'playerStats' => new class {
                    public array $data = [];
                    public function init(array $names, int $value): void {}
                    public function inc(string $name, int $value, int $playerId): void { $this->data[$playerId][$name] = ($this->data[$playerId][$name] ?? 0) + $value; }
                },
            ];
            $this->gamestate = new class($table) {
                public function __construct(private Table $t) {}
                public function setAllPlayersMultiactive(): void { $this->t->multi = array_keys($this->t->players); }
                public function setPlayerNonMultiactive(int $pid, string $next): void { $this->t->multi = array_values(array_diff($this->t->multi, [$pid])); $this->t->multiNext = $next; }
                public function setPlayersMultiactive(array $pids, string $next, bool $exclusive = false): void { $this->t->multi = array_values(array_unique([...$this->t->multi, ...$pids])); }
                public function checkPossibleAction(string $a): void {}
                public function changeActivePlayer(int $pid): void { $this->t->active = $pid; }
            };
        }

        public object $items;

        // like BGA, the savepoint is taken when the request is finished
        public function undoSavepoint(): void { $this->savepointPending = true; }
        public function endRequest(): void
        {
            if ($this->savepointPending) {
                $this->savepoint = $this->snapshot();
                $this->savepointPending = false;
            }
        }
        public function undoRestorePoint(): void
        {
            [$this->buildings, $items, $this->bga->globals->data, $this->bga->playerScore->data, $this->bga->playerStats->data] = $this->savepoint;
            $this->items->restore($items);
        }
        public function snapshot(): array
        {
            return [$this->buildings, $this->items->copy(), $this->bga->globals->data, $this->bga->playerScore->data, $this->bga->playerStats->data];
        }

        public function getGameinfos(): array { return ['player_colors' => ['111111', 'eeeeee', '88ccaa', 'aa6699']]; }
        public function loadPlayersBasicInfos(): array { return $this->players; }
        public function reloadPlayersBasicInfos(): void {}
        public function reattributeColorsBasedOnPreferences(array $p, array $c): void {}
        public function getPlayersNumber(): int { return count($this->players); }
        public function getPlayerNameById(int $id): string { return "P$id"; }
        public function giveExtraTime(int $id): void {}
        public function activeNextPlayer(): void { $this->active = array_key_first($this->players); }
        public function getPlayerAfter(int $id): int { $ids = array_keys($this->players); return $ids[(array_search($id, $ids) + 1) % count($ids)]; }
        public function getPlayerBefore(int $id): int { $ids = array_keys($this->players); return $ids[(array_search($id, $ids) + count($ids) - 1) % count($ids)]; }
        public function escapeStringForDB(string $s): string { return addslashes($s); }

        public function DbQuery(string $sql): void
        {
            if (str_starts_with($sql, 'INSERT INTO `gowest_building`')) {
                preg_match("/VALUES \((\d+), '(\w+)', (\d+), (-?\d+), (-?\d+), (\d+)\)/", $sql, $m);
                $this->buildings[] = array_combine(['card_id', 'card_key', 'player_id', 'x', 'y', 'orientation'], array_slice($m, 1));
            }
        }

        public function getObjectListFromDB(string $sql): array { return $this->buildings; }
        public function getCollectionFromDb(string $sql): array { return []; }
    }
}

namespace Bga\GameFramework\States {
    #[\Attribute] class PossibleAction {}

    abstract class GameState
    {
        public object $gamestate;
        public object $globals;
        public object $notify;

        public object $bga;

        public function __construct($game, public int $id, public \Bga\GameFramework\StateType $type, public string $description = '', public string $descriptionMyTurn = '', public bool $updateGameProgression = false)
        {
            $this->bga = $game->bga;
            $this->gamestate = $game->gamestate;
            $this->globals = $game->bga->globals;
            $this->notify = $game->bga->notify;
        }

        public function getRandomZombieChoice(array $choices): mixed { return $choices[array_rand($choices)]; }
    }
}

namespace Bga\GameFramework\Actions {
    #[\Attribute] class CheckAction { public function __construct(public bool $enabled = true) {} }
}

namespace Bga\GameFramework\Actions\Types {
    #[\Attribute] class IntArrayParam {}
}

namespace Bga\GameFramework\Components\ItemManager {
    #[\Attribute] class Item { public function __construct(public ?string $name = null) {} }
    #[\Attribute] class ItemField { public function __construct(public mixed $kind = null, public int $locationIndex = 0) {} }
    class ItemFieldKind { const ID = 1; const LOCATION = 2; const ORDER = 3; }
    class ItemLocation { public function __construct(public string $name, public ?string $autoReshuffleFrom = null) {} }

    class Collection extends \ArrayObject
    {
        public function values(): array { return array_values($this->getArrayCopy()); }
        public function first(): ?object { return $this->values()[0] ?? null; }
    }

    class ItemManager
    {
        private array $items = [];
        private array $locations = [];

        public function __construct(private string $class, array $locations) { foreach ($locations as $l) { $this->locations[$l->name] = $l; } }
        public function initDb(): void {}

        private function parse(string|array $loc): array
        {
            [$name, $arg] = is_array($loc) ? [$loc[0], $loc[1] ?? null] : [$loc, null];
            if (!isset($this->locations[$name])) {
                throw new \LogicException("Unknown location $name");
            }
            return [$name, $arg];
        }

        public function createItems(array $rows): void
        {
            foreach ($rows as $row) {
                $item = new $this->class();
                $item->id = count($this->items) + 1;
                $item->locationArg = null;
                foreach ($row as $k => $v) {
                    $item->$k = $v;
                }
                $item->order = count($this->items);
                $this->items[$item->id] = $item;
            }
        }

        private function in(string|array $loc): array
        {
            [$name, $arg] = $this->parse($loc);
            $found = array_filter($this->items, fn ($i) => $i->location === $name && (!is_array($loc) || $i->locationArg === $arg));
            uasort($found, fn ($a, $b) => $a->order <=> $b->order);
            return $found;
        }

        public function getItemsInLocation(string|array $loc): Collection { return new Collection($this->in($loc)); }
        public function countItemsInLocation(string|array $loc): int { return count($this->in($loc)); }
        public function getItemById(int $id): ?object { return $this->items[$id] ?? null; }
        public function getItemsByFieldName(string $f, mixed $v): Collection { return new Collection(array_filter($this->items, fn ($i) => $i->$f === $v)); }

        public function moveItem(object $item, string|array $to): void
        {
            static $order = 100000;
            [$item->location, $item->locationArg] = $this->parse($to);
            $item->order = ++$order;
        }

        public function moveItems(array $items, string|array $to): void { foreach ($items as $i) { $this->moveItem($i, $to); } }
        public function moveAllItemsInLocation(string|array $from, string|array $to): void { $this->moveItems($this->in($from), $to); }

        public function shuffle(string $location): void
        {
            $ids = array_keys($this->in($location));
            shuffle($ids);
            foreach ($ids as $n => $id) {
                $this->items[$id]->order = $n;
            }
        }

        public function pickItems(int $n, string|array $from, string|array $to): void
        {
            for ($i = 0; $i < $n; $i++) {
                $name = $this->parse($from)[0];
                if (!$this->in($from) && ($source = $this->locations[$name]->autoReshuffleFrom)) {
                    $this->moveAllItemsInLocation($source, $name);
                    $this->shuffle($name);
                }
                $stack = $this->in($from);
                if (!$stack) {
                    throw new \LogicException("Location $name is empty");
                }
                $this->moveItem(reset($stack), $to);
            }
        }

        public function all(): array { return $this->items; }
        public function copy(): array { return array_map(fn ($i) => clone $i, $this->items); }
        public function restore(array $items): void { $this->items = array_map(fn ($i) => clone $i, $items); }
    }
}
