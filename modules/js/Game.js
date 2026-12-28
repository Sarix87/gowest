/**
 * Go West implementation : © Sarix
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 */

/**
 * Go West (Skellig Games) - client. Card faces are built from the illustrations with translatable text.
 */

// Sprite sheets in img/ (publisher art, not in git). ART_KEYS is the order of the cards in art.webp,
// 10 per row: 60 building cards including the Kontor, then the 24 order cards.
const ART_KEYS = `church bank sheriff market store saloon
    house_corner_lumber house_corner_mine house_line3_lumber house_line3_mine
    house_corner_farm house_corner_production house_line3_farm house_line3_production
    tailor_tee tailor_skew carpenter_skew carpenter_ell toolmaker_ell toolmaker_skew joinery_ell joinery_skew
    smelter_skew smelter_tee blacksmith_tee blacksmith_ell bakery_ell bakery_tee silos_ell silos_tee butcher_tee butcher_skew
    hunter fisherman potatoes orchard vineyard ranch spices sugar coffee wheat
    forester_bulk lumberjack_bulk logdriver_bulk forester_hook lumberjack_hook logdriver_hook
    forester_zigzag lumberjack_zigzag logdriver_zigzag
    goldmine_tee goldmine_skew goldmine_ell silvermine_tee silvermine_ell silvermine_skew panner_ell panner_skew
    kontor
    water_mill barbed_wire canals trading_post bridge construction_company sawmill oil_fields doctor harbor
    town_center capitol mine_cart dynamite military_fort steamboat telegraph movie_theater postal_service airfield
    railroad newspaper bandit_camp power_plant`.split(/\s+/);
const BUILDING_CARDS = 60;
// icons.png, 5 per row
const ICONS = ['steppe', 'forest', 'mountain', 'river', 'city', 'lumber', 'mine', 'farm', 'production',
    'fur', 'fish', 'potato', 'apple', 'grape', 'cow', 'spice', 'sugar', 'coffee', 'wheat',
    'steppe_star', 'forest_star', 'mountain_star'];

/** background-position of a tile in a sprite sheet */
const spritePosition = (index, columns, rows) =>
    `${(index % columns) * 100 / (columns - 1)}% ${Math.floor(index / columns) * 100 / (rows - 1)}%`;
const icon = (name, kind, title) =>
    `<i class="gw_icon ${kind}" title="${title}" style="background-position:${spritePosition(ICONS.indexOf(name), 5, 5)}"></i>`;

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
        this.button(_('Cancel'), () => this.act('actUndo'), { color: 'alert' });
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
            <div id="gw_top">
                <div id="gw_info"></div>
                <div id="gw_nudge"></div>
                <div id="gw_jump">
                    <button type="button" data-jump="gw_board">${_('Map')}</button>
                    <button type="button" data-jump="gw_cards">${_('My cards')}</button>
                    <button type="button" data-jump="gw_played">${_('Buildings')}</button>
                </div>
            </div>
            <div id="gw_final"></div>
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
        // every player gets a shape as well, so that nobody depends on the colour (p0 = own colour order)
        this.shapes = {};
        Object.keys(gamedatas.players).forEach((id, i) => this.shapes[id] = i % 4);
        document.getElementById('gw_jump').addEventListener('click', e => {
            const target = e.target.closest('[data-jump]')?.dataset.jump;
            if (target) document.getElementById(target).scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
        document.getElementById('gw_nudge').addEventListener('click', e => {
            const button = e.target.closest('[data-dx]');
            if (button) this.nudge(Number(button.dataset.dx), Number(button.dataset.dy));
        });
        window.addEventListener('resize', () => this.render());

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

    /** key of the card being placed */
    placingKey() {
        return this.current.args.cards ? this.current.args.cards[0].cardKey
            : this.private.hand.find(c => this.selected.has(c.id))?.cardKey;
    }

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
        // every field the card can cover in any rotation or flip
        const buildable = new Set(Object.entries(legal).flatMap(([orientation, list]) =>
            list.flatMap(p => def.shapes[orientation].map(([dx, dy]) => `${p % size + dx},${Math.floor(p / size) + dy}`))));
        return { targets, ghost, buildable };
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

    /** moves the placed tile by one field */
    nudge(dx, dy) {
        const placing = this.placing();
        if (!placing?.ghost) return;
        const [gripX, gripY] = placing.ghost.grip.split(',').map(Number);
        const size = this.gamedatas.map.length;
        const x = placing.ghost.x + dx;
        const y = placing.ghost.y + dy;
        if (x < 0 || y < 0 || x + placing.ghost.width > size || y + placing.ghost.height > size) return;
        this.ghost = { tx: gripX + dx, ty: gripY + dy };
        this.render();
        document.querySelector('#gw_map .gw_grip')?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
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
        // fields with 1px gap and border; the frame is at least button sized so that the buttons do not overlap
        const step = this.cell + 1;
        const width = Math.max(ghost.width * step - 1, 44);
        const height = Math.max(ghost.height * step - 1, 44);
        const left = 1 + ghost.x * step + (ghost.width * step - 1 - width) / 2;
        const top = 1 + ghost.y * step + (ghost.height * step - 1 - height) / 2;
        menu.innerHTML = `<div class="gw_place_tool" style="left:${left}px;top:${top}px;width:${width}px;height:${height}px">
            ${button('ccw', '↺', _('Rotate counterclockwise'))}
            ${button('flip', '⇋', _('Flip'))}
            ${button('cw', '↻', _('Rotate clockwise'))}
            ${button('cancel', '✕', _('Cancel'))}
            ${button('ok', '✓', _('Build'), !ghost.legal)}
        </div>`;
    }

    // --- drawing ---

    /**
     * The field size follows the window: beside each other the whole map should be visible,
     * stacked (phones) the fields stay large enough to tap and the map scrolls.
     */
    fitLayout() {
        const layout = document.getElementById('gw_layout');
        const size = this.gamedatas.map.length;
        // money track, minimal width of the card column, gaps and margins
        const byWidth = Math.floor((layout.clientWidth - 94 - 290 - 70) / size) - 1;
        const narrow = byWidth < 18;
        // the title bar of the page is partly scrolled away while playing
        const byHeight = Math.floor((window.innerHeight - 150) / size) - 1;
        this.cell = narrow ? 32 : Math.max(18, Math.min(40, byWidth, byHeight));
        layout.classList.toggle('gw_narrow', narrow);
        document.getElementById('gw_top').classList.toggle('gw_narrow', narrow);
        document.getElementById('gw_map').style.setProperty('--gw-cell', this.cell + 'px');
    }

    /** a player marker: colour and shape */
    markHtml(playerId) {
        const player = this.gamedatas.players[playerId];
        return `<i class="gw_mark gw_p${this.shapes[playerId]}" title="${player.name}"><s style="background:#${player.color}"></s></i>`;
    }

    render() {
        const { gamedatas } = this;
        const view = this.public;
        this.fitLayout();

        this.tooltipIds.forEach(id => this.bga.gameui.removeTooltip(id));
        document.getElementById('gw_info').textContent = view.round ? _('Round') + ' ' + view.round + ' / 4' : _('Setup');

        this.renderFinal();

        const placing = this.placing();
        const cardHtml = (card, zone) => `<div class="gw_card${this.selected.has(card.id) || zone === 'pick' ? ' gw_selected' : ''}" id="gw_card_${card.id}" data-card="${card.id}" data-zone="${zone}" data-key="${card.cardKey}" data-number="${card.number ?? 0}">
            ${this.faceHtml(card.cardKey, this.selected.has(card.id) && zone === 'hand' ? this.orientation ?? 0 : 0, card.number)}</div>`;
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
        // canal fields that will count as river
        const ghostRiver = new Set(placing?.ghost ? this.gamedatas.defs[this.placingKey()].riverCells.map(i => placing.ghost.cells[i]) : []);
        const river = new Set(view.buildings.flatMap(b => b.river.map(([x, y]) => `${x},${y}`)));
        const built = {};
        for (const building of view.buildings) {
            building.cells.forEach(([x, y], i) => built[`${x},${y}`] = { building, marker: i === 0 });
        }
        const map = document.getElementById('gw_map');
        // the printed board as background; its grid matches the fields
        map.className = `gw_board_art gw_board_${gamedatas.map.length}`;
        map.style.gridTemplateColumns = `repeat(${gamedatas.map.length}, var(--gw-cell))`;
        map.innerHTML = gamedatas.map.map((row, y) => [...row].map((terrain, x) => {
            const key = `${x},${y}`;
            const entry = built[key];
            const classes = ['gw_cell', 'gw_t_' + { '.': 'steppe', F: 'forest', R: 'river', M: 'mountain', G: 'gold', S: 'silver' }[terrain]];
            if (entry) classes.push('gw_built', 'gw_type_' + entry.building.type);
            if (legalCells.has(key)) classes.push('gw_legal');
            // buildings stay bright; the placed tile as well
            if (placing && !entry && !ghost.has(key) && !placing.buildable.has(key)) classes.push('gw_blocked');
            if (ghost.has(key)) classes.push(placing.ghost.legal ? 'gw_ghost' : 'gw_ghost_bad');
            if (placing?.ghost?.grip === key) classes.push('gw_grip');
            if (river.has(key) || ghostRiver.has(key)) classes.push('gw_canal');
            const marker = entry?.marker ? this.markHtml(entry.building.owner) : '';
            const title = entry ? ` title="${_(gamedatas.defs[entry.building.key].name)}"` : '';
            return `<div class="${classes.join(' ')}" data-x="${x}" data-y="${y}"${title}>${marker}</div>`;
        }).join('')).join('');

        this.renderMenu(placing?.ghost);
        this.renderNudge(placing);

        // own display first; cards overlap so that every top edge with its symbols stays visible
        const me = this.bga.players.getCurrentPlayerId();
        const order = Object.keys(view.players).sort((a, b) => (Number(b) === me) - (Number(a) === me));
        document.getElementById('gw_played').innerHTML = order.map(id => `
            <div class="gw_display"><h4>${this.markHtml(id)} ${this.bga.players.getFormattedPlayerName(Number(id))}</h4>
            <div class="gw_stack">${view.players[id].played.map(c => `<div class="gw_played_card" id="gw_card_${c.id}" data-key="${c.cardKey}" data-number="${c.number ?? 0}">
                ${this.faceHtml(c.cardKey, 0, c.number)}</div>`).join('')}</div></div>`).join('');

        this.tooltipIds = [...document.querySelectorAll('#gw_side [data-key]')].map(node => {
            this.bga.gameui.addTooltipHtml(node.id, this.tooltipHtml(node.dataset.key, Number(node.dataset.number)));
            return node.id;
        });
        this.renderTrack();

        for (const [id, p] of Object.entries(view.players)) {
            const own = Number(id) === this.bga.players.getCurrentPlayerId() ? this.private?.money : null;
            const money = p.money ?? own;
            document.getElementById('gw_panel_' + id).innerHTML =
                `${this.markHtml(id)} ${_('Track')}: ${p.track < 0 ? 0 : (p.track + 1) % 10}${money === null || money === undefined ? '' : ` · ${money} $`}<br>${_('Cards')}: ${p.hand}${Number(id) === view.startPlayer ? ' ★' : ''}`;
        }
    }

    /** end of the game: where everybody's money comes from */
    renderFinal() {
        const final = this.public.final;
        const node = document.getElementById('gw_final');
        if (!final) {
            node.innerHTML = '';
            return;
        }
        const ids = Object.keys(final);
        const row = (label, cell, kind = '') => `<tr class="${kind}"><th scope="row">${label}</th>${ids.map(id => `<td>${cell(final[id])}</td>`).join('')}</tr>`;
        const orders = p => p.orders.map(o =>
            `<div>${_(this.gamedatas.defs[o.key].name)}: ${o.amount} $</div>`).join('') || '–';
        node.innerHTML = `<table class="gw_final">
            <caption>${_('Final scoring')}</caption>
            <thead><tr><td></td>${ids.map(id => `<th scope="col">${this.markHtml(id)} ${this.bga.players.getFormattedPlayerName(Number(id))}</th>`).join('')}</tr></thead>
            <tbody>
                ${row(_('Order cards'), orders)}
                ${row(_('Sum of order cards'), p => p.orders.reduce((sum, o) => sum + o.amount, 0) + ' $', 'gw_final_sum')}
                ${row(_('$10 markers'), p => `${p.tens} × 10 $ = ${p.tens * 10} $`)}
                ${row(_('Money track'), p => p.track + ' $')}
                ${row(_('Total'), p => p.total + ' $', 'gw_final_total')}
            </tbody>
        </table>`;
    }

    /** arrow buttons for the placed tile, and why it cannot be built there */
    renderNudge(placing) {
        const nudge = document.getElementById('gw_nudge');
        if (!placing?.ghost) {
            nudge.innerHTML = '';
            return;
        }
        const arrow = (dx, dy, symbol, label) =>
            `<button type="button" class="gw_tool" data-dx="${dx}" data-dy="${dy}" title="${label}" aria-label="${label}">${symbol}</button>`;
        nudge.innerHTML = arrow(-1, 0, '←', _('Move left')) + arrow(0, -1, '↑', _('Move up'))
            + arrow(0, 1, '↓', _('Move down')) + arrow(1, 0, '→', _('Move right'))
            + (placing.ghost.legal ? '' : `<span class="gw_reason">${this.reason(placing.ghost)}</span>`);
    }

    /** a hint only; the server decides what is legal */
    reason(ghost) {
        const cardKey = this.placingKey();
        const def = this.gamedatas.defs[cardKey];
        const built = new Map();
        for (const building of this.public.buildings) {
            for (const [x, y] of building.cells) built.set(`${x},${y}`, building.owner);
        }
        const cells = ghost.cells.map(c => c.split(',').map(Number));
        if (ghost.cells.some(c => built.has(c))) return _('These fields are already built on');
        const letters = { steppe: '.', forest: 'F', river: 'R', mountain: 'MGS' };
        const wrong = cells.some(([x, y], i) => {
            const needed = def.cellTerrain[i] ?? def.terrain;
            const terrain = this.gamedatas.map[y][x];
            // forest may count as steppe for the owner of a forestry building
            return !letters[needed].includes(terrain) && !(needed === 'steppe' && terrain === 'F');
        });
        if (wrong) return _('Wrong terrain for this building');
        const me = this.bga.players.getCurrentPlayerId();
        const owns = [...built.values()].includes(me);
        const touches = cells.some(([x, y]) => [[1, 0], [-1, 0], [0, 1], [0, -1]].some(([dx, dy]) => built.get(`${x + dx},${y + dy}`) === me));
        if (!def.wagon && owns && !touches) return _('Must share an edge with one of your buildings');
        return _('A building rule of this card is not met here');
    }

    typeNames() {
        return { lumber: _('forestry'), mine: _('mine'), farm: _('farm'), production: _('production'), city: _('town'), order: _('order') };
    }

    terrainNames() {
        return { steppe: _('steppe'), forest: _('forest'), mountain: _('mountain'), river: _('river') };
    }

    fill(text, values) {
        return text.replace(/\$\{(\w+)\}/g, (match, key) => values[key]);
    }

    /** the special building conditions of a card */
    conditionLines(def) {
        const types = this.typeNames();
        const terrains = this.terrainNames();
        const fill = this.fill;
        const lines = [];
        for (const [terrain, count] of Object.entries(def.needsTerrain)) {
            lines.push(fill(_('Must border on ${count} free ${terrain} field(s)'), { count, terrain: terrains[terrain] }));
        }
        for (const terrain of def.forbidsTerrain) {
            lines.push(fill(_('Must not border on ${terrain}'), { terrain: terrains[terrain] }));
        }
        for (const [type, count] of Object.entries(def.needsType)) {
            lines.push(fill(_('Must border on ${count} ${type} building(s)'), { count, type: types[type] }));
        }
        const requires = def.requires;
        if (requires.buildings) lines.push(fill(_('Must border on ${count} buildings'), { count: requires.buildings }));
        if (requires.opponents) lines.push(fill(_('Must border on ${count} buildings of other players'), { count: requires.opponents }));
        if (requires.types) lines.push(fill(_('Must border on ${count} different building types'), { count: requires.types }));
        if (requires.cityArea) lines.push(fill(_('Must border on a town area of size ${size} or more'), { size: requires.cityArea }));
        if (requires.edge) lines.push(_('Must lie at the edge of the map'));
        if (requires.surrounded) lines.push(_('Must be completely surrounded by buildings'));
        if (def.riverCells.length) lines.push(_('The marked fields count as river'));
        if (Object.keys(def.cellTerrain).length) lines.push(_('The middle field must be built over a river field'));
        if (def.keepDistance) {
            lines.push(fill(_('No other ${name} within range ${range}'), { name: _(def.name), range: def.keepDistance }));
        }

        return lines;
    }

    /** what the card pays */
    payLines(def) {
        const types = this.typeNames();
        const terrains = this.terrainNames();
        const fill = this.fill;
        const rule = def.scoring;
        const lines = [];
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
        if (def.type === 'order') {
            const orders = {
                water_mill: _('At the end: 3 $ per farm in your largest farm area'),
                barbed_wire: _('At the end: 3 $ per farm of yours bordering a farm of another player'),
                canals: _('At the end: 2 $ per farm of yours bordering a river'),
                trading_post: _('At the end: 5 $ per farm symbol you own more than once'),
                bridge: _('At the end: 3 $ per building area of yours with a forestry building'),
                construction_company: _('At the end: 3 $ per two buildings bordering your forestry buildings'),
                sawmill: _('At the end: 15 $ if you have more forestry buildings than every other player'),
                oil_fields: _('At the end: 4 $ per production of yours bordering a building of another player'),
                doctor: _('At the end: 3 $ per two buildings bordering your largest town area'),
                harbor: _('At the end: 5 $ per two town buildings of yours bordering a river'),
                town_center: _('At the end: 3 $ per town building of yours with a different name'),
                capitol: _('At the end: 5 $ per two town buildings in your largest town area'),
                mine_cart: _('At the end: 3 $ per mine of yours bordering another mine of yours'),
                dynamite: _('At the end: 3 $ per mine area of yours'),
                military_fort: _('At the end: 15 $ if you have more mines than every other player'),
                steamboat: _('At the end: 3 $ per two buildings of yours bordering a river'),
                telegraph: _('At the end: 2 $ per building in your second largest building area'),
                movie_theater: _('At the end: 3 $ per building of yours completely surrounded by buildings'),
                postal_service: _('At the end: 4 $ per building area of yours with 3 or more buildings'),
                airfield: _('At the end: 3 $ per production of yours with a different name'),
                railroad: _('At the end: 1 $ per building in your largest building area'),
                newspaper: _('At the end: 3 $ per order building bordering your buildings'),
                bandit_camp: _('At the end: 1 $ per building of yours bordering a building of another player'),
                power_plant: _('At the end: 3 $ per production in your largest building area'),
            };
            lines.push(orders[rule.kind]);
        }
        if (def.farmSymbol) lines.push(_('Farm set: 5 / 6 / 7 / 8 / 10 / 12 / 15 $'));
        return lines;
    }

    /** the card as shown in hand and display: illustration with translatable text */
    faceHtml(cardKey, orientation, number = 0) {
        const def = this.gamedatas.defs[cardKey];
        const types = this.typeNames();
        const symbols = def.bonus.map(type => icon(type, 'gw_bonus', types[type]));
        if (def.farmSymbol) symbols.push(icon(def.farmSymbol, 'gw_farm', _('Farm symbol')));
        if (number === 1) symbols.push(`<b class="gw_first" title="${_('Start player')}">1</b>`);
        const conditions = this.conditionLines(def);
        // like the printed card: an asterisk at the terrain if the card has a condition (river is always marked)
        const terrain = conditions.length && def.terrain !== 'river' ? `${def.terrain}_star` : def.terrain;
        return `<div class="gw_face gw_type_${def.type}">
            <div class="gw_title"><span>${_(def.name)}</span><span class="gw_symbols">${symbols.join('')}</span></div>
            <div class="gw_art" style="background-position:${spritePosition(ART_KEYS.indexOf(cardKey), 10, 9)}">
                ${icon(terrain, 'gw_terrain', this.terrainNames()[def.terrain])}</div>
            <div class="gw_body">${this.shapeHtml(cardKey, orientation)}
                <div class="gw_text">${conditions.map(l => `<p class="gw_condition">✱ ${l}</p>`).join('')}${this.payLines(def).map(l => `<p>${l}</p>`).join('')}</div>
            </div>
        </div>`;
    }

    /** German interface: the printed card. Otherwise the enlarged face with all rules. */
    tooltipHtml(cardKey, number = 0) {
        if (globalThis.dojo?.config?.locale?.startsWith('de')) {
            const art = ART_KEYS.indexOf(cardKey);
            const order = art >= BUILDING_CARDS;
            // the buildings sheet ends with the Kontor card without the "1"
            const index = order ? art - BUILDING_CARDS : cardKey === 'kontor' && number !== 1 ? BUILDING_CARDS : art;
            return `<div class="gw_original ${order ? 'gw_original_orders' : 'gw_original_buildings'}" style="background-position:${spritePosition(index, 10, order ? 3 : 7)}"></div>`;
        }
        const def = this.gamedatas.defs[cardKey];
        const lines = [def.wagon ? _('Need not touch your own buildings') : _('Must share an edge with one of your buildings')];
        if (def.farmSymbol) lines.push(_('A farm set holds up to 7 different farm symbols'));
        if (def.bonus.length) {
            const types = this.typeNames();
            lines.push(this.fill(_('Build bonus: 1 $ for each building of these types you build later: ${types}'), { types: def.bonus.map(t => types[t]).join(', ') }));
        }
        return `<div class="gw_tooltip">${this.faceHtml(cardKey, 0, number)}<ul>${lines.map(l => `<li>${l}</li>`).join('')}</ul></div>`;
    }

    /**
     * The money track as in the box: a loop of two halves (1-9, $10) with a start field each.
     * It stands upright next to the board (p. 3): spaces 0-9 are the right column from top to bottom,
     * 10-19 the left column from bottom to top.
     */
    renderTrack() {
        const players = Object.entries(this.public.players);
        const markers = filter => players.filter(([, p]) => filter(p)).map(([id]) => this.markHtml(id)).join('');
        const space = (column, row, kind, label, content) =>
            `<div class="gw_space${kind}" style="--gw-c:${column};--gw-r:${row}"><span>${label}</span><div>${content}</div></div>`;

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
                const index = shape.findIndex(c => c[0] === x && c[1] === y);
                const classes = [index >= 0 ? 'gw_on' : '', x === gripX && y === gripY ? 'gw_grip' : '',
                    def.riverCells.includes(index) || def.cellTerrain[index] === 'river' ? 'gw_water' : ''];
                html += `<b class="${classes.filter(Boolean).join(' ')}"></b>`;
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
