/**
 * Go West (Skellig Games) - client. Card names, shapes and the map are placeholders.
 */

const NAMES = {
    kontor: 'Kontor', saloon: 'Saloon', lumberjack: 'Lumberjack', goldmine: 'Gold mine', smithy: 'Smithy',
    orchard: 'Orchard', ranch: 'Ranch', fishery: 'Fishery', vineyard: 'Vineyard', wheatfield: 'Wheat field',
    order_demo: 'Order (placeholder)',
};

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
        if (zone === 'draft') this.act('actPick', { cardId: id });
    }

    buttons(active) {
        if (!active && !this.bga.players.isCurrentPlayerSpectator()) {
            this.button(_('Change my choice'), () => this.bga.actions.performAction('actUnpick', {}, { checkAction: false }), { color: 'secondary' });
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
        this.orientationIndex = 0;
        this.current = null;
        this.active = false;
        for (const [name, type] of Object.entries({ StartDiscard, PlaceKontor, Draft, Build, ChooseOrder, Mulligan })) {
            bga.states.register(name, new type(this, bga));
        }
    }

    setup(gamedatas) {
        this.gamedatas = gamedatas;
        this.public = gamedatas.public;
        this.private = gamedatas.private;

        this.bga.gameArea.getElement().insertAdjacentHTML('beforeend', `
            <div id="gw_info"></div>
            <div id="gw_cards"></div>
            <div id="gw_toolbar"></div>
            <div id="gw_map_scroll"><div id="gw_map"></div></div>
            <div id="gw_played"></div>`);
        for (const player of Object.values(gamedatas.players)) {
            this.bga.playerPanels.getElement(player.id).insertAdjacentHTML('beforeend', `<div id="gw_panel_${player.id}"></div>`);
        }

        document.getElementById('gw_cards').addEventListener('click', e => {
            const card = e.target.closest('[data-card]');
            if (card && this.active) this.current?.onCard(card.dataset.zone, Number(card.dataset.card));
        });
        document.getElementById('gw_map').addEventListener('click', e => {
            const cell = e.target.closest('[data-x]');
            if (cell) this.onMapClick(Number(cell.dataset.x), Number(cell.dataset.y));
        });
        document.getElementById('gw_toolbar').addEventListener('click', e => this.onToolbar(e.target.dataset.tool));

        this.render();
        this.bga.notifications.setupPromiseNotifications();
    }

    enter(state, active) {
        this.current = state;
        this.active = active;
        this.selected = new Set();
        this.ghost = null;
        this.orientationIndex = 0;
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

    /** card definition and legal orientations for the card being placed */
    placing() {
        if (!this.active || !this.current) return null;
        const legal = this.current.placements();
        if (!legal) return null;
        const orientations = Object.keys(legal).map(Number);
        if (!orientations.length) return null;
        let cardKey;
        if (this.current.args.cards) {
            cardKey = this.current.args.cards[0].cardKey;
        } else {
            const [id] = this.selected;
            cardKey = this.private.hand.find(c => c.id == id)?.cardKey;
        }
        if (!cardKey) return null;
        const orientation = orientations[this.orientationIndex % orientations.length];
        const size = this.gamedatas.map.length;
        const shape = this.gamedatas.defs[cardKey].shapes[orientation];
        const spots = legal[orientation].map(p => {
            const x = p % size, y = Math.floor(p / size);
            return { x, y, cells: shape.map(([dx, dy]) => `${x + dx},${y + dy}`) };
        });
        return { orientation, spots };
    }

    onMapClick(x, y) {
        const placing = this.placing();
        if (!placing) return;
        const key = `${x},${y}`;
        // several positions may cover the cell: repeated clicks cycle through them
        const matches = placing.spots.filter(s => s.cells.includes(key));
        if (!matches.length) return;
        const previous = this.ghost ? matches.findIndex(s => s.x === this.ghost.x && s.y === this.ghost.y) : -1;
        this.ghost = matches[(previous + 1) % matches.length];
        this.render();
    }

    onToolbar(tool) {
        if (tool === 'turn') {
            this.orientationIndex++;
            this.ghost = null;
            this.render();
        } else if (tool === 'build' && this.ghost) {
            this.current.build(this.ghost.x, this.ghost.y, this.placing().orientation);
        }
    }

    // --- drawing ---

    render() {
        const { gamedatas } = this;
        const view = this.public;
        const colors = {};
        for (const player of Object.values(gamedatas.players)) {
            colors[player.id] = '#' + player.color;
        }

        document.getElementById('gw_info').textContent = view.round ? _('Round') + ' ' + view.round + ' / 4' : _('Setup');

        const cardHtml = (card, zone) => `<div class="gw_card gw_type_${gamedatas.defs[card.cardKey].type}${this.selected.has(card.id) ? ' gw_selected' : ''}" data-card="${card.id}" data-zone="${zone}">
            <span>${_(NAMES[card.cardKey])}</span>${this.shapeHtml(card.cardKey)}</div>`;
        const zones = [['draft', _('Draft')], ['pick', _('Chosen')], ['offer', view.round ? _('New orders') : _('Your Kontor')], ['hand', _('Hand')]];
        document.getElementById('gw_cards').innerHTML = !this.private ? '' : zones
            .filter(([zone]) => this.private[zone].length)
            .map(([zone, label]) => `<div class="gw_zone"><h4>${label}</h4>${this.private[zone].map(c => cardHtml(c, zone)).join('')}</div>`)
            .join('');

        const placing = this.placing();
        const legalCells = new Set(placing ? placing.spots.flatMap(s => s.cells) : []);
        const ghost = new Set(this.ghost && placing ? this.ghost.cells : []);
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
            if (ghost.has(key)) classes.push('gw_ghost');
            const marker = entry?.marker ? `<i style="background:${colors[entry.building.owner]}"></i>` : '';
            const title = entry ? ` title="${_(NAMES[entry.building.key])}"` : '';
            return `<div class="${classes.join(' ')}" data-x="${x}" data-y="${y}"${title}>${marker}</div>`;
        }).join('')).join('');

        document.getElementById('gw_toolbar').innerHTML = !placing ? '' : `
            <button type="button" data-tool="turn">${_('Rotate / flip')}</button>
            <button type="button" data-tool="build"${this.ghost ? '' : ' disabled'}>${_('Build')}</button>`;

        document.getElementById('gw_played').innerHTML = Object.entries(view.players).map(([id, p]) => `
            <div class="gw_zone"><h4>${this.bga.players.getFormattedPlayerName(Number(id))}</h4>
            ${p.played.map(c => `<span class="gw_tag gw_type_${gamedatas.defs[c.cardKey].type}">${_(NAMES[c.cardKey])}</span>`).join('')}</div>`).join('');

        for (const [id, p] of Object.entries(view.players)) {
            const own = Number(id) === this.bga.players.getCurrentPlayerId() ? this.private?.money : null;
            const money = p.money ?? own;
            document.getElementById('gw_panel_' + id).innerHTML =
                `${_('Track')}: ${p.track}${money === null || money === undefined ? '' : ` · ${money} $`}<br>${_('Cards')}: ${p.hand}${Number(id) === view.startPlayer ? ' ★' : ''}`;
        }
    }

    shapeHtml(cardKey) {
        const shape = this.gamedatas.defs[cardKey].shapes[0];
        const width = Math.max(...shape.map(c => c[0])) + 1;
        const height = Math.max(...shape.map(c => c[1])) + 1;
        let html = '';
        for (let y = 0; y < height; y++) {
            for (let x = 0; x < width; x++) {
                html += `<b class="${shape.some(c => c[0] === x && c[1] === y) ? 'gw_on' : ''}"></b>`;
            }
        }
        return `<div class="gw_shape" style="grid-template-columns:repeat(${width}, 10px)">${html}</div>`;
    }

    // --- notifications ---

    async notif_publicView(args) {
        this.public = args.view;
        this.ghost = null;
        this.render();
    }

    async notif_privateView(args) {
        this.private = args.view;
        this.render();
    }

    async notif_log() {}
}
