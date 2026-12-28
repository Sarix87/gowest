/**
 * Go West implementation : © Sarix
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 */

/**
 * Go West (Skellig Games) - client. Card graphics are still missing; order cards are a placeholder.
 */

// placeholders until the real card graphics exist
const TYPE_SYMBOLS = { lumber: '🪓', mine: '⛏', farm: '🔱', production: '⚙', city: '🏠' };
const FARM_SYMBOLS = { fur: '🦌', fish: '🐟', potato: '🥔', apple: '🍎', grape: '🍇', cow: '🐄', spice: '🌶', sugar: '🧂', coffee: '☕', wheat: '🌾' };

/** Base class: redraws the game area whenever the state or the activation changes. */
class State {
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
    }

    onEnteringState(args, isCurrentPlayerActive) {
        this.args = args;
        this.game.enter(this, isCurrentPlayerActive);
    }

    onPlayerActivationChange(args, isCurrentPlayerActive) {
        this.args = args;
        this.game.enter(this, isCurrentPlayerActive);
    }

    onLeavingState() {
        this.game.leave();
    }

    /** override: adds buttons to the status bar */
    buttons() {}

    /** override: click on a card; zone is 'hand', 'draft' or 'offer' */
    onCard() {}

    /** override: legal positions of the selected card, {orientation: [position]} */
    placements() {
        return null;
    }

    button(label, handler, options) {
        this.bga.statusBar.addActionButton(label, handler, options);
    }

    act(action, args) {
        this.bga.actions.performAction(action, args);
    }
}

class StartDiscard extends State {
    onCard(zone, id) {
        if (zone === 'hand') this.game.toggle(id);
    }

    buttons() {
        this.button(_('Discard selected cards'), () => this.act('actStartDiscard', { cardIds: [...this.game.selected].join(',') }));
    }
}

class PlaceKontor extends State {
    placements() {
        const card = this.args.cards[0];
        return card ? this.args.legal[card.id] : null;
    }

    build(x, y, orientation) {
        this.act('actPlaceKontor', { x, y, orientation });
    }
}

class Draft extends State {
    onCard(zone, id) {
        if (zone === 'draft') this.bga.actions.performAction('actPick', { cardId: id }, { checkAction: false });
        else if (zone === 'pick') this.unpick();
    }

    unpick() {
        this.bga.actions.performAction('actUnpick', {}, { checkAction: false });
    }

    buttons(active) {
        if (!active && !this.bga.players.isCurrentPlayerSpectator()) {
            this.button(_('Change my choice'), () => this.unpick(), { color: 'secondary' });
        }
    }
}

class Build extends State {
    legal() {
        return this.args._private?.legal ?? {};
    }

    onCard(zone, id) {
        if (zone !== 'hand') return;
        this.game.selected = new Set([id]);
        this.game.ghost = null;
        this.game.orientation = null;
        this.game.render();
        this.game.refreshButtons();
    }

    placements() {
        const [id] = this.game.selected;
        return id === undefined ? null : this.legal()[id] ?? null;
    }

    build(x, y, orientation) {
        const [cardId] = this.game.selected;
        this.act('actBuild', { cardId, x, y, orientation });
    }

    buttons() {
        const nothingFits = Object.values(this.legal()).every(o => Object.keys(o).length === 0);
        const [cardId] = this.game.selected;
        if (nothingFits && cardId !== undefined) {
            this.button(_('Discard this card'), () => this.act('actDiscard', { cardId }));
        }
    }
}

/** Optional confirmation after building (user preference). */
class ConfirmTurn extends State {
    buttons() {
        this.button(_('Confirm'), () => this.act('actConfirm'));
        this.button(_('Cancel'), () => this.act('actUndo'), { color: 'secondary' });
    }
}

class ChooseOrder extends State {
    onCard(zone, id) {
        if (zone === 'offer') this.order = id;
        else if (zone === 'hand') this.discard = id;
        else return;
        this.game.selected = new Set([this.order, this.discard].filter(v => v !== undefined));
        this.game.render();
    }

    buttons() {
        this.button(_('Confirm'), () => {
            if (this.order === undefined || this.discard === undefined) {
                this.bga.dialogs.showMessage(_('Choose a new order card and a card to discard'), 'error');
                return;
            }
            this.act('actChooseOrder', { orderId: this.order, discardId: this.discard });
        });
        this.button(_('Keep my hand, discard the new card'), () => {
            if (this.order === undefined) {
                this.bga.dialogs.showMessage(_('Choose a new order card first'), 'error');
                return;
            }
            this.act('actChooseOrder', { orderId: this.order, discardId: this.order });
        }, { color: 'secondary' });
    }
}

class Mulligan extends State {
    onCard(zone, id) {
        if (zone === 'hand') this.game.toggle(id);
    }

    buttons() {
        this.button(_('Swap selected cards'), () => this.act('actMulligan', { cardIds: [...this.game.selected].join(',') }));
        this.button(_('Keep all'), () => this.act('actMulligan', { cardIds: '' }), { color: 'secondary' });
    }
}

export class Game {
    constructor(bga) {
        this.bga = bga;
        this.selected = new Set();
        this.ghost = null;
        this.orientation = null;
        this.current = null;
        this.active = false;
        this.tooltipIds = [];
        for (const [name, type] of Object.entries({ StartDiscard, PlaceKontor, Draft, Build, ConfirmTurn, ChooseOrder, Mulligan })) {
            bga.states.register(name, new type(this, bga));
        }
    }

    setup(gamedatas) {
        this.gamedatas = gamedatas;
        this.public = gamedatas.public;
        this.private = gamedatas.private;

        this.bga.gameArea.getElement().insertAdjacentHTML('beforeend', `
            <div id="gw_info"></div>
            <div id="gw_layout">
                <div id="gw_board">
                    <div id="gw_map_scroll"><div id="gw_map_area"><div id="gw_map"></div><div id="gw_menu"></div></div></div>
                    <div id="gw_track"></div>
                </div>
                <div id="gw_side">
                    <div id="gw_cards"></div>
                    <div id="gw_played"></div>
                </div>
            </div>`);
        for (const player of Object.values(gamedatas.players)) {
            this.bga.playerPanels.getElement(player.id).insertAdjacentHTML('beforeend', `<div id="gw_panel_${player.id}"></div>`);
        }

        document.getElementById('gw_cards').addEventListener('click', e => {
            const card = e.target.closest('[data-card]');
            // in the draft the choice can still be changed after becoming inactive
            if (card && (this.active || this.current instanceof Draft)) this.current?.onCard(card.dataset.zone, Number(card.dataset.card));
        });
        document.getElementById('gw_map').addEventListener('click', e => {
            const cell = e.target.closest('[data-x]');
            if (cell) this.onMapClick(Number(cell.dataset.x), Number(cell.dataset.y));
        });
        document.getElementById('gw_menu').addEventListener('click', e => this.onMenu(e.target.closest('[data-tool]')?.dataset.tool));

        this.render();
        this.bga.notifications.setupPromiseNotifications();
    }

    enter(state, active) {
        this.current = state;
        this.active = active;
        this.selected = new Set();
        this.ghost = null;
        this.orientation = null;
        state.order = state.discard = undefined;
        this.render();
        this.refreshButtons();
    }

    leave() {
        this.current = null;
        this.active = false;
        this.selected = new Set();
        this.ghost = null;
    }

    refreshButtons() {
        this.bga.statusBar.removeActionButtons();
        // only the draft offers something to inactive players (changing the choice)
        if (this.current && (this.active || this.current instanceof Draft)) this.current.buttons(this.active);
    }

    toggle(id) {
        this.selected.has(id) ? this.selected.delete(id) : this.selected.add(id);
        this.render();
    }

    // --- placement ---

    /** the card being placed: its orientation, ghost cells and legal positions */
    placing() {
        if (!this.active || !this.current) return null;
        const legal = this.current.placements();
        if (!legal) return null;
        let cardKey;
        if (this.current.args.cards) {
            cardKey = this.current.args.cards[0].cardKey;
        } else {
            const [id] = this.selected;
            cardKey = this.private.hand.find(c => c.id == id)?.cardKey;
        }
        if (!cardKey) return null;
        const def = this.gamedatas.defs[cardKey];
        // start with an orientation that fits somewhere
        this.orientation ??= Number(Object.keys(legal)[0] ?? 0);
        const size = this.gamedatas.map.length;
        const shape = def.shapes[this.orientation];
        const grip = this.gripIndex(def);
        const cellsAt = (x, y) => shape.map(([dx, dy]) => `${x + dx},${y + dy}`);
        // identical looking orientations share one list of positions
        const positions = legal[def.canon[this.orientation]] ?? [];
        // the fields on which the grip cell can be put
        const targets = positions.map(p => `${p % size + shape[grip][0]},${Math.floor(p / size) + shape[grip][1]}`);
        let ghost = null;
        if (this.ghost) {
            const width = Math.max(...shape.map(c => c[0])) + 1;
            const height = Math.max(...shape.map(c => c[1])) + 1;
            // the grip cell lies on the tapped field; at the edge the tile is pushed back onto the map
            const x = Math.min(size - width, Math.max(0, this.ghost.tx - shape[grip][0]));
            const y = Math.min(size - height, Math.max(0, this.ghost.ty - shape[grip][1]));
            const cells = cellsAt(x, y);
            ghost = { x, y, width, height, cells, grip: cells[grip], legal: positions.includes(y * size + x) };
        }
        return { targets, ghost };
    }

    /** the cell of a shape closest to its middle; the same cell in every orientation */
    gripIndex(def) {
        const cells = def.shapes[0];
        const mean = axis => cells.reduce((sum, c) => sum + c[axis], 0) / cells.length;
        const distance = c => (c[0] - mean(0)) ** 2 + (c[1] - mean(1)) ** 2;
        return cells.reduce((best, c, i) => distance(c) < distance(cells[best]) - 1e-9 ? i : best, 0);
    }

    onMapClick(x, y) {
        const placing = this.placing();
        if (!placing) return;
        // tapping the grip cell of the placed tile turns it
        if (placing.ghost?.grip === `${x},${y}`) {
            this.onMenu('cw');
            return;
        }
        this.ghost = { tx: x, ty: y };
        this.render();
    }

    onMenu(tool) {
        const placing = this.placing();
        if (!placing?.ghost) return;
        const turns = this.orientation % 4;
        const mirrored = this.orientation - turns;
        switch (tool) {
            case 'ok':
                if (placing.ghost.legal) this.current.build(placing.ghost.x, placing.ghost.y, this.orientation);
                return;
            case 'cancel':
                this.ghost = null;
                break;
            case 'cw':
                this.orientation = mirrored + (turns + 1) % 4;
                break;
            case 'ccw':
                this.orientation = mirrored + (turns + 3) % 4;
                break;
            case 'flip':
                // mirrors what is visible: the rotation is reversed
                this.orientation = (mirrored ? 0 : 4) + (4 - turns) % 4;
                break;
            default:
                return;
        }
        this.render();
    }

    /** round buttons around the tile being placed */
    renderMenu(ghost) {
        const menu = document.getElementById('gw_menu');
        if (!ghost) {
            menu.innerHTML = '';
            return;
        }
        const button = (tool, symbol, label, disabled = false) =>
            `<button type="button" class="gw_tool gw_tool_${tool}" data-tool="${tool}" title="${label}" aria-label="${label}"${disabled ? ' disabled' : ''}>${symbol}</button>`;
        // 26px cells with 1px gap and border
        menu.innerHTML = `<div class="gw_place_tool" style="left:${1 + ghost.x * 27}px;top:${1 + ghost.y * 27}px;width:${ghost.width * 27 - 1}px;height:${ghost.height * 27 - 1}px">
            ${button('ccw', '↺', _('Rotate counterclockwise'))}
            ${button('flip', '⇋', _('Flip'))}
            ${button('cw', '↻', _('Rotate clockwise'))}
            ${button('cancel', '✕', _('Cancel'))}
            ${button('ok', '✓', _('Build'), !ghost.legal)}
        </div>`;
    }

    // --- drawing ---

    render() {
        const { gamedatas } = this;
        const view = this.public;
        const colors = {};
        for (const player of Object.values(gamedatas.players)) {
            colors[player.id] = '#' + player.color;
        }

        this.tooltipIds.forEach(id => this.bga.gameui.removeTooltip(id));
        document.getElementById('gw_info').textContent = view.round ? _('Round') + ' ' + view.round + ' / 4' : _('Setup');

        const placing = this.placing();
        const cardHtml = (card, zone) => `<div class="gw_card gw_type_${gamedatas.defs[card.cardKey].type}${this.selected.has(card.id) || zone === 'pick' ? ' gw_selected' : ''}" id="gw_card_${card.id}" data-card="${card.id}" data-zone="${zone}" data-key="${card.cardKey}">
            ${this.titleHtml(card.cardKey)}${this.shapeHtml(card.cardKey, this.selected.has(card.id) && zone === 'hand' ? this.orientation ?? 0 : 0)}</div>`;
        // the chosen card stays in its place in the draft, only marked; sorting by id keeps the order stable
        const zoneCards = zone => zone !== 'draft' ? this.private[zone]
            : [...this.private.draft, ...this.private.pick].sort((a, b) => a.id - b.id);
        const isPick = card => this.private.pick.some(c => c.id === card.id);
        const zones = [['draft', _('Draft')], ['offer', view.round ? _('New orders') : _('Your Kontor')], ['hand', _('Hand')]];
        document.getElementById('gw_cards').innerHTML = !this.private ? '' : zones
            // the draft stack only matters while drafting
            .filter(([zone]) => zoneCards(zone).length && (zone !== 'draft' || this.current instanceof Draft))
            .map(([zone, label]) => `<div class="gw_zone"><h4>${label}</h4>${zoneCards(zone).map(c => cardHtml(c, zone === 'draft' && isPick(c) ? 'pick' : zone)).join('')}</div>`)
            .join('');

        const legalCells = new Set(placing?.targets ?? []);
        const ghost = new Set(placing?.ghost?.cells ?? []);
        const built = {};
        for (const building of view.buildings) {
            building.cells.forEach(([x, y], i) => built[`${x},${y}`] = { building, marker: i === 0 });
        }
        const map = document.getElementById('gw_map');
        map.style.gridTemplateColumns = `repeat(${gamedatas.map.length}, var(--gw-cell))`;
        map.innerHTML = gamedatas.map.map((row, y) => [...row].map((terrain, x) => {
            const key = `${x},${y}`;
            const entry = built[key];
            const classes = ['gw_cell', 'gw_t_' + { '.': 'steppe', F: 'forest', R: 'river', M: 'mountain', G: 'gold', S: 'silver' }[terrain]];
            if (entry) classes.push('gw_built', 'gw_type_' + entry.building.type);
            if (legalCells.has(key)) classes.push('gw_legal');
            if (ghost.has(key)) classes.push(placing.ghost.legal ? 'gw_ghost' : 'gw_ghost_bad');
            if (placing?.ghost?.grip === key) classes.push('gw_grip');
            const marker = entry?.marker ? `<i style="background:${colors[entry.building.owner]}"></i>` : '';
            const title = entry ? ` title="${_(gamedatas.defs[entry.building.key].name)}"` : '';
            return `<div class="${classes.join(' ')}" data-x="${x}" data-y="${y}"${title}>${marker}</div>`;
        }).join('')).join('');

        this.renderMenu(placing?.ghost);

        // own display first; cards overlap so that every top edge with its symbols stays visible
        const me = this.bga.players.getCurrentPlayerId();
        const order = Object.keys(view.players).sort((a, b) => (Number(b) === me) - (Number(a) === me));
        document.getElementById('gw_played').innerHTML = order.map(id => `
            <div class="gw_display"><h4>${this.bga.players.getFormattedPlayerName(Number(id))}</h4>
            <div class="gw_stack">${view.players[id].played.map(c => `<div class="gw_played_card gw_type_${gamedatas.defs[c.cardKey].type}" id="gw_card_${c.id}" data-key="${c.cardKey}">
                ${this.titleHtml(c.cardKey)}${this.shapeHtml(c.cardKey, 0)}</div>`).join('')}</div></div>`).join('');

        this.tooltipIds = [...document.querySelectorAll('#gw_side [data-key]')].map(node => {
            this.bga.gameui.addTooltipHtml(node.id, this.tooltipHtml(node.dataset.key));
            return node.id;
        });
        this.renderTrack();

        for (const [id, p] of Object.entries(view.players)) {
            const own = Number(id) === this.bga.players.getCurrentPlayerId() ? this.private?.money : null;
            const money = p.money ?? own;
            document.getElementById('gw_panel_' + id).innerHTML =
                `${_('Track')}: ${p.track < 0 ? 0 : (p.track + 1) % 10}${money === null || money === undefined ? '' : ` · ${money} $`}<br>${_('Cards')}: ${p.hand}${Number(id) === view.startPlayer ? ' ★' : ''}`;
        }
    }

    /** top edge of a card: name and the build bonus or farm symbols */
    titleHtml(cardKey) {
        const def = this.gamedatas.defs[cardKey];
        const symbols = def.bonus.map(type => `<em class="gw_type_${type}">${TYPE_SYMBOLS[type]}</em>`);
        if (def.farmSymbol) symbols.push(`<em class="gw_farm_symbol">${FARM_SYMBOLS[def.farmSymbol]}</em>`);
        return `<div class="gw_title"><span>${_(def.name)}</span><span class="gw_symbols">${symbols.join('')}</span></div>`;
    }

    /** what the card requires and pays */
    tooltipHtml(cardKey) {
        const def = this.gamedatas.defs[cardKey];
        const types = { lumber: _('forestry'), mine: _('mine'), farm: _('farm'), production: _('production'), city: _('town'), order: _('order') };
        const terrains = { steppe: _('steppe'), forest: _('forest'), mountain: _('mountain'), river: _('river') };
        const farms = {
            fur: _('fur'), fish: _('fish'), potato: _('potatoes'), apple: _('apples'), grape: _('grapes'),
            cow: _('cattle'), spice: _('spices'), sugar: _('sugar'), coffee: _('coffee'), wheat: _('wheat'),
        };
        const fill = (text, values) => text.replace(/\$\{(\w+)\}/g, (match, key) => values[key]);
        const lines = [fill(_('Build on: ${terrain}'), { terrain: terrains[def.terrain] })];
        lines.push(def.wagon ? _('Need not touch your own buildings') : _('Must share an edge with one of your buildings'));
        for (const [terrain, count] of Object.entries(def.needsTerrain)) {
            lines.push(fill(_('Must border on ${count} free ${terrain} field(s)'), { count, terrain: terrains[terrain] }));
        }
        for (const terrain of def.forbidsTerrain) {
            lines.push(fill(_('Must not border on ${terrain}'), { terrain: terrains[terrain] }));
        }
        for (const type of def.needsType) {
            lines.push(fill(_('Must border on a ${type} building'), { type: types[type] }));
        }
        if (def.keepDistance) {
            lines.push(fill(_('No other ${name} within range ${range}'), { name: _(def.name), range: def.keepDistance }));
        }

        const rule = def.scoring;
        if (rule.kind === 'fixed_plus_terrain') {
            lines.push(fill(_('Pays ${base} $, plus ${extra} $ if it borders on ${terrain}'), { ...rule, terrain: terrains[rule.terrain] }));
        } else if (rule.kind === 'ore' && rule.river) {
            lines.push(fill(_('Pays ${gold} $ per gold field it covers and ${river} $ per adjacent river field'), rule));
        } else if (rule.kind === 'ore') {
            lines.push(fill(_('Pays ${gold} $ per gold and ${silver} $ per silver field it covers'), rule));
        } else if (rule.kind === 'adjacent') {
            lines.push(fill(_('Pays ${value} $ per adjacent building'), rule));
        } else if (rule.kind === 'area_others') {
            lines.push(fill(_('Pays ${value} $ per other town building in its town area (max. ${max} $)'), rule));
        } else if (rule.kind === 'sets_in_range' && rule.types.length === 1) {
            lines.push(fill(_('Pays ${value} $ per ${types} building within range ${range} (all players)'), { ...rule, types: types[rule.types[0]] }));
        } else if (rule.kind === 'sets_in_range') {
            lines.push(fill(_('Pays ${value} $ per set of ${types} buildings within range ${range} (all players)'), { ...rule, types: rule.types.map(t => types[t]).join(' + ') }));
        } else if (rule.kind === 'area_neighbours') {
            const counted = rule.types.length > 2 ? _('other') : rule.types.map(t => types[t]).join(' / ');
            lines.push(fill(_('Pays ${value} $ per ${types} building bordering its town area (max. ${max} $)'), { ...rule, types: counted }));
        }
        if (def.farmSymbol) {
            lines.push(fill(_('Farm symbol: ${symbol}. A set of 1-7 different symbols pays 5/6/7/8/10/12/15 $'), { symbol: farms[def.farmSymbol] }));
        }
        if (def.bonus.length) {
            lines.push(fill(_('Build bonus: 1 $ for each building of these types you build later: ${types}'), { types: def.bonus.map(t => types[t]).join(', ') }));
        }
        if (def.type === 'order') {
            lines.push(_('Order card: placeholder, no scoring yet'));
        }
        return `<div class="gw_tooltip"><b>${_(def.name)}</b> (${types[def.type]})<ul>${lines.map(l => `<li>${l}</li>`).join('')}</ul></div>`;
    }

    /**
     * The money track as in the box: a loop of two halves (1-9, $10) with a start field each.
     * It stands upright next to the board (p. 3): spaces 0-9 are the right column from top to bottom,
     * 10-19 the left column from bottom to top.
     */
    renderTrack() {
        const players = Object.entries(this.public.players);
        const markers = filter => players.filter(([, p]) => filter(p)).map(([id]) =>
            `<i style="background:#${this.gamedatas.players[id].color}" title="${this.gamedatas.players[id].name}"></i>`).join('');
        const space = (column, row, kind, label, content) =>
            `<div class="gw_space${kind}" style="grid-column:${column};grid-row:${row}"><span>${label}</span><div>${content}</div></div>`;

        const spaces = [0, 1].map(half => space(half ? 1 : 2, half ? 11 : 1, ' gw_space_start', _('Start'),
            markers(p => p.track < 0 && p.start === half)));
        for (let position = 0; position < 20; position++) {
            const step = position % 10 + 1;
            const upper = position < 10;
            spaces.push(space(upper ? 2 : 1, upper ? step + 1 : 11 - step, step === 10 ? ' gw_space_ten' : '',
                step === 10 ? '$10 ★' : step, markers(p => p.track === position)));
        }
        document.getElementById('gw_track').innerHTML = spaces.join('');
    }

    shapeHtml(cardKey, orientation) {
        const def = this.gamedatas.defs[cardKey];
        const shape = def.shapes[orientation];
        const [gripX, gripY] = shape[this.gripIndex(def)];
        const width = Math.max(...shape.map(c => c[0])) + 1;
        const height = Math.max(...shape.map(c => c[1])) + 1;
        let html = '';
        for (let y = 0; y < height; y++) {
            for (let x = 0; x < width; x++) {
                const classes = [shape.some(c => c[0] === x && c[1] === y) ? 'gw_on' : '', x === gripX && y === gripY ? 'gw_grip' : ''];
                html += `<b class="${classes.join(' ').trim()}"></b>`;
            }
        }
        return `<div class="gw_shape" style="grid-template-columns:repeat(${width}, 10px)">${html}</div>`;
    }

    // --- notifications ---

    async notif_publicView(args) {
        this.public = args.view;
        this.ghost = null;
        this.orientation = null;
        this.render();
    }

    async notif_privateView(args) {
        this.private = args.view;
        this.render();
    }

    async notif_log() {}
}
