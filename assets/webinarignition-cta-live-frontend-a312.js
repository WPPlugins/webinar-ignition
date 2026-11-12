/* #A-STUFEN (2026-09-29, Tobias): one frame, one cart, several stages.
 *
 * The staged offer block (.wi-commerce-cta-stages, built in inc/wi-capability-kernel-part2.php,
 * commerce_stages_html()) carries ONE [advanced_iframe] for every stage of the sales ladder. The
 * stage chips are plain links whose target is that frame's name — so a chip click loads the next
 * product INTO the frame the participant already has, WITHOUT replacing the element: the cart he
 * filled stays filled. That part needs no JavaScript at all.
 *
 * What JavaScript does here:
 *   1. keeps the block's own "Go to checkout" button in step with the stage on screen (the chip
 *      carries that stage's buy URL in data-wi-stage-buy),
 *   2. marks the active chip,
 *   2b. gives the two arrows (#K3-pfeile) their neighbour — left/right of the stage on screen — and
 *      disables the one that has none,
 *   3. raises the loading veil over the block while the next stage loads, and takes it down again
 *      when the frame reports the load — a bounded safety timer takes it down anyway, because a
 *      veil that never lifts is a click trap, and a click trap is worse than no veil (Tobias
 *      2026-09-29: "wenn es zu ist, darf nichts hängen bleiben").
 *
 * Self-contained on purpose: no jQuery, no dependency on the manager below, and idempotent — the
 * room loads this file twice (two registered handles, measured on LIVE), so the second run must
 * change nothing.
 */
(function () {
    if (window.wiCommerceStages) {
        return;
    }

    var BLOCK_SEL = '.wi-commerce-cta-stages';
    var CHIP_SEL = '.wi-commerce-stage-btn';
    var BUTTON_SEL = '.wi-commerce-cta-btn';
    var PREV_SEL = '.wi-commerce-stage-prev';
    var NEXT_SEL = '.wi-commerce-stage-next';
    var LABEL_SEL = '.wi-commerce-stage-label';

    /* #CTA-kaufschritt (2026-10-08, Tobias): "go to checkout zeigst du immer an, auch wenn die
     * order schon received ist und wenn er schon auf der Kasse ist. […] Wenn er einmal auf Go to
     * Checkout geklickt hat, dass er dann vielleicht nicht mehr anzeigt. Oder auf der Kasse dann
     * Place Order anzeigt. […] und wenn es fertig ist […] dann vielleicht gar nicht mehr anzeigen."
     *
     * Der Checkout läuft in einem fremden Frame; der Raum kann nicht hineinsehen. Der Frame sagt
     * selbst, wo der Käufer steht (inc/wi-checkout-clean.php: wi_checkout_report_state_to_room()).
     * Drei Zustände, drei Antworten — und keine zeigt einen Knopf, der nicht mehr passt:
     *
     *   'checkout' → der Knopf heisst "Place order" (er führt ja schon zur Kasse).
     *   'done'     → der Knopf verschwindet; ein abgeschlossener Kauf braucht keinen zweiten.
     *   'cart'     → nichts ändert sich.
     *
     * Ein Wiederholungs-Webinar (#Recurring) bekommt damit denselben Schutz: der Zustand gilt pro
     * Aufruf, nicht für immer — eine neue Runde stellt den Knopf von selbst wieder her, weil die
     * Kasse dann wieder 'checkout' meldet. */
    var STAGE_TEXT_GO = null;   // der Ausgangstext, aus dem DOM gelesen (nie fest verdrahtet)
    var STAGE_DONE_MSG = '';

    /* Nur Meldungen aus DEM Frame, das zu diesem Block gehört: der Absender prueft seine eigene
     * Herkunft (wiCheckoutOrigin), und wir pruefen, dass sie zu diesem Block passt. Ein fremdes
     * Fenster kann dem Raum nichts einreden. */
    function applyCheckoutState(block, state, origin) {
        if (!block || !state) { return; }
        var btn = block.querySelector(BUTTON_SEL);
        if (!btn) { return; }

        /* Nur wenn der Ursprung zum Block passt: derselbe Host, der im Frame steht. Ohne diese
         * Probe wuerde die Meldung EINES Frames auf ALLE Bloecke wirken. */
        var frame = block.querySelector('iframe');
        var frameSrc = frame ? String(frame.getAttribute('src') || '') : '';
        if (origin && frameSrc && frameSrc.indexOf(origin) === -1) {
            return;
        }

        if (STAGE_TEXT_GO === null) {
            STAGE_TEXT_GO = String(btn.textContent || '');
        }

        var wrap = btn.parentNode;
        if (state === 'done') {
            /* Fertig: der Knopf geht ganz weg. Der Rahmen zeigt "Order received" — mehr braucht
             * es nicht, und ein zweiter Kaufversuch waere nur verwirrend. */
            btn.style.display = 'none';
            btn.setAttribute('aria-hidden', 'true');
            if (!STAGE_DONE_MSG) {
                var note = block.querySelector('.wi-checkout-done-note');
                if (!note && wrap) {
                    note = document.createElement('p');
                    note.className = 'wi-checkout-done-note';
                    note.textContent = 'Purchase complete — thank you.';
                    wrap.appendChild(note);
                }
            }
            return;
        }

        if (state === 'checkout') {
            /* Schon an der Kasse: derselbe Knopf, nur die richtige Beschriftung. Er fuehrt zur
             * Kasse, also heisst er dort "Place order". */
            btn.style.display = '';
            btn.removeAttribute('aria-hidden');
            btn.textContent = 'Place order';
            return;
        }

        /* 'cart' und alles Unbekannte: der Ausgangszustand. */
        btn.style.display = '';
        btn.removeAttribute('aria-hidden');
        if (STAGE_TEXT_GO !== null) { btn.textContent = STAGE_TEXT_GO; }
    }

    /* #Kasse-leer (Tobias 2026-10-21): der gruene Kassenknopf erscheint nur, wenn im Korb des Shops
     * etwas liegt. Der Shop meldet die Zahl selbst (wi_cart_count_report_to_room() in
     * inc/wi-checkout-clean.php, postMessage mit eigener Herkunft) — der Raum kann einen fremden
     * Korb nicht lesen. Hier wird daraus eine Klasse am Knopf, das Ausblenden macht CSS. Ohne
     * Meldung bleibt alles wie bisher: ein Shop, der nichts sendet, aendert nichts. */
    function applyCartCount(block, count, origin) {
        if (!block) { return; }
        var frame = block.querySelector('iframe');
        var frameSrc = frame ? String(frame.getAttribute('src') || '') : '';
        if (origin && frameSrc && frameSrc.indexOf(origin) === -1) { return; }
        var btn = block.querySelector(BUTTON_SEL);
        if (!btn) { return; }
        if (count > 0) {
            btn.classList.remove('wi-cart-empty');
        } else {
            btn.classList.add('wi-cart-empty');
        }
    }

    function bindCheckoutStateListener() {
        if (window.wiCheckoutStateBound) { return; }
        window.wiCheckoutStateBound = true;
        window.addEventListener('message', function (event) {
            var data = event && event.data;
            if (!data || typeof data !== 'object') { return; }
            var hasCount = (typeof data.wiCartCount !== 'undefined');
            if (!data.wiCheckoutState && !hasCount) { return; }
            var origin = String(data.wiCheckoutOrigin || '');
            var source = event.source;
            var blocks = document.querySelectorAll(BLOCK_SEL);
            for (var i = 0; i < blocks.length; i++) {
                var block = blocks[i];
                var frame = block.querySelector('iframe');
                /* Nur der Frame, der wirklich gesendet hat, darf seinen Block schalten. */
                if (source && frame && frame.contentWindow && frame.contentWindow !== source) {
                    continue;
                }
                if (hasCount) {
                    applyCartCount(block, parseInt(data.wiCartCount, 10) || 0, origin);
                }
                if (data.wiCheckoutState) {
                    applyCheckoutState(block, String(data.wiCheckoutState), origin);
                }
            }
        });
    }
    /* #CTA-zwei Teil 1b (2026-10-02): the marker every HOST tool carries (chip ring AND the two
     * arrows) and the ordered stage chain the server writes into the block. */
    var HOST_NAV_SEL = '[data-wi-host-nav]';
    var STAGES_ATTR = 'data-wi-stages';
    var ACTIVE_CLASS = 'is-active';
    var LOADING_CLASS = 'wi-commerce-stage-loading';
    var DISABLED_CLASS = 'is-disabled';
    /* #FIX13 (2026-10-14, Tobias im LIVE-Raum: "keiner von den Buttons ging — nach 1 Minute ging
     * es dann."): gemessen im QA-Raum 9403 lag dieser Schleier 7 988 ms ueber dem CTA-Block, und
     * er wurde bei JEDEM Aufziehen neu gesetzt (Stufen-Anwenden, Chip, Pfeil, Kaufklick).
     * Zwei Kuerzungen mit einer Absicht — der Schleier ist eine Anzeige, keine Sperre:
     *   • hoechstens 2 s statt 8 s Sicherheits-Timer, und
     *   • sofort weg, wenn der Rahmen gar nicht laedt: `error` (Netz/Ablehnung) oder ein
     *     CSP-Verstoss (frame-src) — dann zeigt die CTA ihren ehrlichen "Open offer"-Rueckfall.
     * Seit der CSS-Scheibe (#Klickfalle, 2026-10-14) liegt der Schleier ohnehin nur noch auf dem
     * eigenen Bedien-Streifen und ist dort `pointer-events: none`; diese Zeitgrenzen sind der
     * zweite Boden unter demselben Fuss. */
    var VEIL_SAFETY_MS = 2000;
    /* Die Adresse, fuer die der Schleier zuletzt aufgezogen wurde — die Sperre gegen ein zweites
     * Aufziehen derselben Stufe (siehe armVeil). */
    var VEIL_FOR_ATTR = 'data-wi-veil-for';

    function armVeil(block, target, force) {
        if (!block || !block.classList) {
            return;
        }
        /* #FIX13: KEIN Neu-Setzen ohne echten Adresswechsel. Ein Re-Render des Rahmens (der
         * Advanced-iFrame-Shortcode baut sein Element neu), ein Poll oder ein Manager-Ruf mit
         * DERSELBEN Stufe darf den Rahmen nicht erneut zudecken — und ihn erst recht nicht neu
         * laden. Gemerkt wird die zuletzt aufgezogene STUFEN-Adresse; ein echter Klick des
         * Besuchers/Hosts (`force`, Chip/Pfeil/Kaufknopf) navigiert den Rahmen wirklich und zieht
         * den Schleier deshalb immer auf. */
        var key = (target === undefined || target === null) ? '' : String(target);
        if (!force && key !== '' && block.getAttribute(VEIL_FOR_ATTR) === key) {
            return;
        }
        if (!force && key !== '') {
            block.setAttribute(VEIL_FOR_ATTR, key);
        }
        block.classList.add(LOADING_CLASS);
        /* The listener is bound to the frame that exists RIGHT NOW, not to the one seen at bind
         * time: the Advanced iFrame plugin builds its element itself and may swap it after the
         * page has loaded. A stale reference would never report the load and the veil would only
         * lift on the timer below — measured on the demo room, exactly that happened. */
        var frame = block.querySelector('iframe');
        if (frame) {
            var done = function () {
                frame.removeEventListener('load', done);
                frame.removeEventListener('error', done);
                disarmVeil(block);
            };
            frame.addEventListener('load', done);
            /* #FIX13: ein Rahmen, der gar nicht laedt (abgelehnt, blockiert, tot), meldet sich
             * ueber `error` — dann faellt der Schleier sofort, nicht erst nach 2 s. */
            frame.addEventListener('error', done);
        }
        window.setTimeout(function () {
            block.classList.remove(LOADING_CLASS);
        }, VEIL_SAFETY_MS);
    }

    function disarmVeil(block) {
        if (block && block.classList) {
            block.classList.remove(LOADING_CLASS);
        }
    }

    /* #FIX13: der eine Ausgang fuer "der Rahmen kann nicht laden" — jeder sichtbare Schleier
     * faellt sofort. Der Aufrufer zeigt danach den "Open offer"-Rueckfall (jQuery-Teil unten). */
    function disarmAllVeils() {
        var blocks = document.querySelectorAll(BLOCK_SEL);
        for (var i = 0; i < blocks.length; i++) {
            disarmVeil(blocks[i]);
        }
    }

    /* Ein abgelehnter Rahmen darf den Schleier nicht stehen lassen: der Browser meldet den
     * CSP-Verstoss selbst (frame-src/child-src) — sofort abnehmen, statt auf den Timer zu warten. */
    function bindCspVeilRelease() {
        if (!document.addEventListener) {
            return;
        }
        document.addEventListener('securitypolicyviolation', function (event) {
            var directive = String((event && (event.effectiveDirective || event.violatedDirective)) || '');
            if (directive.indexOf('frame-src') === -1 && directive.indexOf('child-src') === -1) {
                return;
            }
            disarmAllVeils();
            if (typeof window.wiShowCtaOpenForBlockedFrame === 'function') {
                window.wiShowCtaOpenForBlockedFrame(String((event && event.blockedURI) || ''));
            }
        });
    }

    function setActiveChip(block, chip) {
        var chips = block.querySelectorAll(CHIP_SEL);
        for (var i = 0; i < chips.length; i++) {
            var on = (chips[i] === chip);
            if (on) {
                chips[i].classList.add(ACTIVE_CLASS);
            } else {
                chips[i].classList.remove(ACTIVE_CLASS);
            }
            chips[i].setAttribute('aria-selected', on ? 'true' : 'false');
        }
    }

    function syncBuyButton(block, chip) {
        var buy = chip && chip.getAttribute ? (chip.getAttribute('data-wi-stage-buy') || '') : '';
        if (!buy) {
            /* The attribute is gone (a CTA saved through the console passes wp_kses, which drops
             * data-* attributes). The frame is then the honest source of truth: it shows the stage
             * the participant picked and carries its own add-to-cart. Nothing is invented here. */
            return;
        }
        var button = block.querySelector(BUTTON_SEL);
        if (button) {
            button.setAttribute('href', buy);
        }
        block.setAttribute('data-wi-buy-src', buy);
    }

    /* #CTA-zwei (2026-10-02, Tobias): the participant's block has NO chips any more — the row is a
     * plain label between the two arrows. Every read of "the stage on screen" therefore goes
     * through the arrows first: each arrow carries data-wi-stage-buy / data-wi-stage-view of the
     * stage it steps to. The chip path below is kept WORD FOR WORD as the fallback, so a CTA saved
     * before this change (its markup still holds chips) and the host-only copy keep working. */

    /* #K3-pfeile (2026-09-30, Tobias): "von einem Offer zum nächsten durchschalten, statt dem
     * Neuladen … Zwei Pfeile, einer links, einer rechts."
     *
     * The two arrows are ordinary links whose `target` is the frame's name — the server writes them
     * exactly like a stage chip, so a click loads the neighbour INTO the frame the participant
     * already has and never reloads the room, never adds anything to the cart. What is left for
     * this script is the NEIGHBOUR: which stage lies left and right of the one on screen. It reads
     * that from the chips themselves (their `href` is the stage's own view address) — there is no
     * second list of addresses anywhere that could drift away from the chips.
     *
     * Without a neighbour the arrow keeps its place but loses its `href` (`.is-disabled`): a dead
     * arrow must never look clickable and must never jump somewhere unexpected. That is also the
     * shape the server renders for the first stage, so the initial state is already right without
     * this script — and after a chip click the arrow's `href` is corrected here, exactly like the
     * green button. */
    function applyArrow(arrow, chip, frameName, stage) {
        if (!arrow || !arrow.className) {
            return;
        }
        /* The frame the arrow has to load into. It is read from the block (the chips carry it),
         * never written by hand: an arrow without a `target` opens in the ROOM itself — a "back"
         * click would navigate the participant out of the webinar (measured on the demo room,
         * 2026-09-30). Both arrows therefore keep their target, dead or alive. */
        if (frameName) {
            arrow.setAttribute('target', frameName);
        }
        /* #CTA-zwei (2026-10-02): the neighbour is handed in either as a chip (the old path, kept
         * for the host copy and for CTAs saved before this change) or as a plain stage record
         * {view, buy}. The chip wins when both are given, so the old behaviour is bit-identical. */
        var view = chip && chip.getAttribute ? (chip.getAttribute('href') || '') : '';
        var buy = chip && chip.getAttribute ? (chip.getAttribute('data-wi-stage-buy') || '') : '';
        if (!view && stage) {
            view = (stage.view || '');
            buy = (stage.buy || '');
        }
        if (!view) {
            arrow.classList.add(DISABLED_CLASS);
            arrow.setAttribute('aria-disabled', 'true');
            arrow.removeAttribute('href');
            /* #CTA-zwei: a dead arrow keeps its two attributes — empty, exactly as the server wrote
             * them — so "present but empty" stays the one shape of a dead arrow. */
            arrow.setAttribute('data-wi-stage-view', '');
            arrow.setAttribute('data-wi-stage-buy', '');
            return;
        }
        arrow.classList.remove(DISABLED_CLASS);
        arrow.removeAttribute('aria-disabled');
        arrow.setAttribute('href', view);
        /* #CTA-zwei (2026-10-02): the neighbour's two addresses are written onto the arrow itself —
         * data-wi-stage-view is where it loads, data-wi-stage-buy is what the button has to point at
         * once that stage is on screen. So the arrow is the single source for the click handler. */
        arrow.setAttribute('data-wi-stage-view', view);
        arrow.setAttribute('data-wi-stage-buy', buy);
    }

    function frameNameOf(block) {
        /* #CTA-zwei: the frame name is a property of the block, not of the chips — the arrows carry
         * the same `target` the chips do, so a participant block WITHOUT chips can still be read. */
        var arrow = block.querySelector(PREV_SEL + ', ' + NEXT_SEL);
        var name = arrow && arrow.getAttribute ? (arrow.getAttribute('target') || '') : '';
        if (name) {
            return name;
        }
        var chip = block.querySelector(CHIP_SEL);
        return chip && chip.getAttribute ? (chip.getAttribute('target') || '') : '';
    }

    /* #CTA-zwei (2026-10-02): the label of the STAGE ON SCREEN. The server wrote the label for the
     * first stage; every other stage's label travels in an inline data map (data-wi-stage-labels,
     * one "view|label" pair per stage) so the participant never sees a bare number. Unknown
     * addresses keep the label they already have — never blank, never invented. */
    function labelForView(block, view) {
        if (!view) {
            return null;
        }
        var raw = block.getAttribute('data-wi-stage-labels') || '';
        if (!raw) {
            return null;
        }
        var pairs = stagesSplit(raw); // #Stufen-Trenner: beide Formen (;; und Umbruch/Leerzeichen)
        for (var i = 0; i < pairs.length; i++) {
            var cut = pairs[i].indexOf('|');
            if (cut < 0) {
                continue;
            }
            if (pairs[i].slice(0, cut) === view) {
                return pairs[i].slice(cut + 1);
            }
        }
        return null;
    }

    function setStageLabelFromView(block, view) {
        if (!view) {
            return;
        }
        var text = labelForView(block, view);
        if (text === null) {
            return;
        }
        var label = block.querySelector(LABEL_SEL);
        if (label) {
            label.textContent = text;
        }
        /* #Knopf-einfach (Tobias 21.10.2026): der gruene Knopf sagt nur noch "Zur Kasse". Der
         * Stufenname gehoert nicht auf den Knopf; welches Angebot gilt, sagt das Angebot selbst.
         * Aeltere Angebote tragen "Zur Kasse — Angebot N" fest im Text, deshalb wird der Zusatz
         * hier abgeschnitten statt neu gebaut. */
        var button = block.querySelector(BUTTON_SEL);
        if (button) {
            var current = String(button.textContent || '');
            var cut = current.indexOf(' — ');
            if (cut > -1) {
                button.textContent = current.slice(0, cut);
            }
        }
    }

    /* #CTA-zwei Teil 1b (2026-10-02, Tobias): the ordered stage chain the server wrote into
     * data-wi-stages — one "view|buy" line per stage. The participant's block has neither chips nor
     * arrows any more, so THIS is the only place the script can learn the addresses of a stage other
     * than the one on screen: the host sets a stage INDEX over the live connection, the script reads
     * the view (where the frame loads) and the buy URL (what the button points at) here. */
    /* #Stufen-Trenner (Tobias 15.10.2026): der Server trennte die Stufen mit "\n" — und
     * `wp_kses_post()` macht beim Speichern jedes `response`-Feldes ein LEERZEICHEN daraus.
     * Gemessen: `data-wi-stages` trug 3 Stufen, aber NULL Umbrüche; der Client las nur die erste
     * Zeile, `stageIndexOfView()` fand die Chip-Adresse nicht (Index -1) und der Host-Klick schrieb
     * NICHTS — der Teilnehmer blieb auf Angebot 1 stehen.
     *
     * Neue Angebote trennen mit `;;` (überlebt wp_kses_post unverändert). Der Leser versteht BEIDE
     * Formen, damit Angebote, die vorher gespeichert wurden, ohne Neubau weiterlaufen: zuerst `;;`,
     * sonst Umbruch, sonst — als letzte Rettung für ein bereits zerstörtes Alt-Angebot — das
     * Leerzeichen VOR einem `https://`, das eine neue Stufe einleitet. */
    function stagesSplit(raw) {
        if (!raw) {
            return [];
        }
        if (raw.indexOf(';;') !== -1) {
            return raw.split(';;');
        }
        if (raw.indexOf('\n') !== -1) {
            return raw.split('\n');
        }
        /* Nur die Notform: ein bereits von wp_kses_post zerstörtes Attribut. Getrennt wird an der
         * Adresse, die auf ein Leerzeichen folgt — das ist genau die Grenze, an der eine Stufe
         * begann. Eine Adresse selbst enthält kein Leerzeichen. */
        return raw.split(/\s+(?=https?:\/\/)/);
    }

    function readStages(block) {
        var raw = block.getAttribute(STAGES_ATTR) || '';
        var lines = stagesSplit(raw);
        var out = [];
        for (var i = 0; i < lines.length; i++) {
            var cut = lines[i].indexOf('|');
            if (cut < 0) {
                continue;
            }
            out.push({ view: lines[i].slice(0, cut), buy: lines[i].slice(cut + 1) });
        }
        return out;
    }

    function stageIndexOfView(block, view) {
        if (!view) {
            return -1;
        }
        var stages = readStages(block);
        for (var i = 0; i < stages.length; i++) {
            if (stages[i].view === view) {
                return i;
            }
        }
        return -1;
    }

    /* #CTA-zwei Teil 1b (2026-10-02, Tobias): put ONE stage of the block's own chain on screen —
     * label, frame address and the green button. This is exactly what a host stage change does to a
     * PARTICIPANT's block (arriving over the socket/poll) and what a host chip does to his own. It is
     * idempotent: the frame is only navigated when its address really differs, so a repeated poll
     * never reloads an offer that is already there. Nothing happens for a block without a chain (old
     * saved markup, a single offer) — `false` is returned and no address is invented. */
    function applyStage(block, index) {
        if (!block || !block.getAttribute) {
            return false;
        }
        var stages = readStages(block);
        index = parseInt(index, 10);
        if (!stages.length || isNaN(index) || index < 0 || index >= stages.length) {
            return false;
        }
        var stage = stages[index];
        var moved = false;
        /* §FUND4 (Prüfer, 2026-10-02): idempotence must not hang on the raw `src` attribute — the
         * Advanced iFrame plugin may rewrite `src` to its own wrapped address, and then a raw
         * comparison would never match → the 4s poll would reload the frame over and over. The
         * authority is the stage INDEX we applied last (data-wi-active-stage): a repeated poll with
         * the same index never navigates. */
        var lastApplied = block.getAttribute('data-wi-active-stage');
        var reapply = ( lastApplied === null || String(lastApplied) !== String(index) );
        var frame = block.querySelector('iframe');
        if (frame && stage.view) {
            var srcAttr = frame.getAttribute('src') || '';
            var lazyAttr = frame.getAttribute('data-wi-lazy-src');
            if (srcAttr) {
                /* Frame already carries a real address (loaded or visible): navigate it in place. */
                if (reapply && srcAttr !== stage.view) {
                    armVeil(block, stage.view);
                    frame.setAttribute('src', stage.view);
                    moved = true;
                }
                if (lazyAttr !== null && lazyAttr !== stage.view) {
                    frame.setAttribute('data-wi-lazy-src', stage.view);
                }
            } else if (lazyAttr !== null) {
                /* Not hydrated yet (Advanced iFrame lazy path): only the deferred address changes. */
                if (reapply && lazyAttr !== stage.view) {
                    frame.setAttribute('data-wi-lazy-src', stage.view);
                    moved = true;
                }
            } else {
                /* #FIX13: auch hier nur bei einem ECHTEN Wechsel — sonst zog jeder Manager-Ruf an
                 * einem frisch gebauten, noch leeren Rahmen einen neuen Schleier auf. */
                if (reapply) {
                    armVeil(block, stage.view);
                    frame.setAttribute('src', stage.view);
                    moved = true;
                }
            }
        }
        block.setAttribute('data-wi-view-src', stage.view || '');
        block.setAttribute('data-wi-buy-src', stage.buy || '');
        var button = block.querySelector(BUTTON_SEL);
        if (button && stage.buy) {
            button.setAttribute('href', stage.buy);
        }
        var label = block.querySelector(LABEL_SEL);
        if (label) {
            var text = labelForView(block, stage.view);
            if (text !== null) {
                label.textContent = text;
            }
        }
        /* Host's own copy: move the chip ring too (active chip, button, arrows). A participant block
         * has no chips, so this is a no-op there. */
        var chips = block.querySelectorAll(CHIP_SEL);
        if (chips.length) {
            var chip = chips[index] || null;
            if (chip) {
                setActiveChip(block, chip);
                syncBuyButton(block, chip);
                syncArrows(block, chip);
            }
        }
        block.setAttribute('data-wi-active-stage', String(index));
        return moved;
    }

    /* #CTA-zwei Teil 1b (2026-10-02, Tobias): a host click on an arrow/chip is meant for the
     * PARTICIPANTS too — the stage on screen has to change for them over the live connection. This
     * script does not know the CTA slot, the nonce or ajaxurl; the room's manager does. The click is
     * handed over, and the manager checks the ROLE once more before anything leaves the browser (a
     * participant must never control the stage, not even from old markup whose chips are visible to
     * everyone). A block without a stage chain hands over -1 and nothing is sent. */
    function notifyHostStage(block, index) {
        index = parseInt(index, 10);
        if (isNaN(index) || index < 0) {
            return;
        }
        /* #Stufenwechsel-Timing (Tobias 15.10.2026): "für die Teilnehmer wechselt das Produkt
         * nicht … Es bleibt einfach beim ersten Angebot. Dem Admin wechselt das."
         *
         * Gemessen im Raum 9403: der Chip-Klick schrieb NICHTS an den Server — kein
         * `webinarignition_update_cta_stage`, `active_stage` blieb 0. Zwei Ursachen, beide hier:
         *
         *   1. `window.wiLiveCtaManager` wird ERST am Ende des Skripts gesetzt (Zeile ~8961). Der
         *      Chip-Handler wird aber beim Binden gebunden — zu einem Zeitpunkt, an dem es den
         *      Manager noch gar nicht gibt. Der alte, einmalige Blick auf `window.wiLiveCtaManager`
         *      lief also ins Leere, obwohl der Manager Sekundenbruchteile später da war. Jetzt wird
         *      er bei JEDEM Klick frisch geholt (und ein kurzer Nachfass-Versuch, falls der Klick
         *      genau zwischen Binden und Manager-Start fällt).
         *   2. Die CTA-Nummer des Blocks wurde über die ID-Kette gesucht und verlangte die Ziffer
         *      DIREKT hinter dem Namen (`orderBTNCopy5`). Gemessen hieß der Container aber
         *      `orderBTNCopy` OHNE Ziffer, die Nummer stand zwei Ebenen höher — siehe
         *      ctaIdForStageBlock().
         *
         * Bleibt der Manager aus (Skript nicht geladen, kein Live-Raum), passiert weiterhin nichts —
         * ein Klick darf nie etwas erfinden. */
        function absenden() {
            var mgr = window.wiLiveCtaManager;
            if (!mgr || typeof mgr.emitCtaStageChange !== 'function') {
                return false;
            }
            try {
                mgr.emitCtaStageChange(block, index);
            } catch (e) {
                return false;
            }
            return true;
        }
        if (absenden()) {
            return;
        }
        /* Einmal kurz nachfassen: der Chip kann geklickt werden, bevor der Manager gebaut ist. */
        var versuche = 0;
        var warten = window.setInterval(function () {
            versuche++;
            if (absenden() || versuche > 20) {
                window.clearInterval(warten);
            }
        }, 150);
    }

    /* Chip-less participant block (#CTA-zwei): the server already wrote the stage on screen and the
     * next stage into the arrows. This normalises them from their own attributes — a single, cheap,
     * idempotent step, run once when a chip-less block is bound (bindBlock). It writes the same
     * values the server already wrote, so it can never lose an address; it only guarantees the two
     * arrow attributes stay a matched pair if a room ever hands over a half-written markup. */
    function syncArrowsWithList(block) {
        var prev = block.querySelector(PREV_SEL);
        var next = block.querySelector(NEXT_SEL);
        if (!prev || !next) {
            return;
        }
        var frameName = frameNameOf(block);
        var prevView = prev.getAttribute('href') || '';
        var nextView = next.getAttribute('href') || '';
        var prevBuy = prev.getAttribute('data-wi-stage-buy') || '';
        var nextBuy = next.getAttribute('data-wi-stage-buy') || '';
        if (prevView) {
            applyArrow(prev, null, frameName, { view: prevView, buy: prevBuy });
        }
        if (nextView) {
            applyArrow(next, null, frameName, { view: nextView, buy: nextBuy });
        }
    }

    function syncArrows(block, chip) {
        var chips = block.querySelectorAll(CHIP_SEL);
        if (!chips.length) {
            /* #CTA-zwei: chip-less participant block. Its arrows are updated from the two stage
             * records the server put on them (see syncArrowsWithList). */
            syncArrowsWithList(block);
            return;
        }
        var index = -1;
        for (var i = 0; i < chips.length; i++) {
            if (chips[i] === chip) {
                index = i;
            }
        }
        if (index < 0) {
            return;
        }
        var frameName = frameNameOf(block);
        applyArrow(block.querySelector(PREV_SEL), index > 0 ? chips[index - 1] : null, frameName);
        applyArrow(block.querySelector(NEXT_SEL), index + 1 < chips.length ? chips[index + 1] : null, frameName);
    }

    function activeChip(block) {
        var chips = block.querySelectorAll(CHIP_SEL);
        for (var i = 0; i < chips.length; i++) {
            if (chips[i].classList && chips[i].classList.contains(ACTIVE_CLASS)) {
                return chips[i];
            }
        }
        return chips.length ? chips[0] : null;
    }

    /* #FUND1 (2026-10-02): the chip ring is built into the block for BOTH roles (the build runs on
     * the write path and its result is SAVED — a server-side role test there would bake the host's
     * chips into every participant's CTA). The role is therefore decided HERE, at render time, from
     * the room's own signal: #is-user-admin is '1' for the host (inc/lp/webinar-modern.php:563).
     *   • host          → the ring becomes visible;
     *   • anyone else   → the ring is removed outright (not merely hidden: it never survives into
     *                     the participant's DOM).
     * Idempotent: re-running finds no [data-wi-host-nav] for a participant and leaves the host's
     * node untouched. Without #is-user-admin (an offer box outside the room) the safe default is
     * participant — the chips are host tooling and must never leak. */
    function applyHostNavVisibility(block) {
        /* #CTA-zwei Teil 1b (2026-10-02, Tobias): BOTH host tools carry the marker now — the chip
         * ring AND the two arrows (each arrow is an <a data-wi-host-nav="1" hidden>). The role cut
         * is read ONCE and applied to every marked node:
         *   • host        → reveal (drop `hidden`);
         *   • anyone else → REMOVE the node outright (it must never survive into the participant's
         *                   DOM — a merely hidden arrow that a stray stylesheet could show is worse
         *                   than no node at all).
         * Idempotent: on the host a second run only re-drops an attribute that is already gone; for
         * a participant the nodes are already removed, so the query finds nothing. Old saved markup
         * carries no marker at all and is left exactly as it is — its visible chip ring keeps
         * working (the chip fallback in syncArrows/bindBlock). */
        var nodes = block.querySelectorAll(HOST_NAV_SEL);
        if (!nodes.length) {
            return;
        }

        /* #Hinweis-oben (Tobias 15.10.2026): "Das muss ganz sicher ganz oben stehen. Sonst
         * uebersieht das der Admin. Und wenn der Hinweis unten steht, denkt er sich, es
         * funktioniert irgendwas nicht."
         *
         * Der Hinweis liegt bei NEU gebauten Angeboten schon oben (der Renderer schreibt ihn vor
         * den Ring). JEDES vorher gespeicherte Angebot traegt aber die alte Reihenfolge in seinem
         * gespeicherten HTML — dort stand er unter dem Ring und las sich wie eine Fussnote.
         * Deshalb wird die Reihenfolge HIER korrigiert, einmal beim Anzeigen: der Hinweis wandert
         * vor den Ring. Laeuft fuer Host UND Teilnehmer (der Teilnehmer verliert beide Knoten
         * gleich danach), ist idempotent und laesst einen Block ohne Hinweis unberuehrt.
         *
         * Bewusst OHNE die Bind-Bedingung weiter unten: diese Korrektur ist reine Anzeige und darf
         * nicht daran haengen, ob der Block schon als "stages-bound" markiert wurde (genau daran
         * scheiterte der erste Versuch: der Hinweis blieb unten). */
        for (var h = 0; h < nodes.length; h++) {
            var box = nodes[h];
            var note = box.querySelector('.wi-commerce-stage-hostnote');
            var ring = box.querySelector('.wi-commerce-stage-nav');
            if (note && ring && note.parentNode === box && ring.parentNode === box
                && !(note.compareDocumentPosition(ring) & Node.DOCUMENT_POSITION_FOLLOWING)) {
                box.insertBefore(note, ring);
            }
        }

        var el = document.getElementById('is-user-admin');
        var isHost = !!(el && String(el.value) === '1');
        for (var i = nodes.length - 1; i >= 0; i--) {
            var nav = nodes[i];
            if (isHost) {
                nav.removeAttribute('hidden');
            } else if (nav.parentNode) {
                nav.parentNode.removeChild(nav);
            }
        }
    }

    function bindBlock(block) {
        /* #Doppel-Bindung (Tobias 15.10.2026): "für die Teilnehmer wechselt das Produkt nicht."
         *
         * Gemessen im Raum 9403: BEIDE Stufen-Blöcke trugen `data-wi-stages-bound="1"` — und
         * KEINER hatte einen Klick-Handler (`jq._data(chip,'events')` = leer, 0 click-Handler).
         * Folge: der Host-Klick auf einen Chip lief ins Leere, kein `update_cta_stage`, der
         * Teilnehmer blieb auf Angebot 1.
         *
         * Ursache: der Marker wurde gesetzt, als der Block noch OHNE Chips im DOM stand (der
         * Raum baut die Tab-Inhalte nachträglich). Beim zweiten Durchlauf — jetzt mit Chips —
         * stieg genau diese Zeile sofort aus, und die Handler wurden nie gebunden.
         *
         * Deshalb ist der Marker keine Einbahnstraße mehr: fehlt einem bereits markierten Block
         * die Handler-Bindung, läuft er erneut durch. Ein Flag auf dem ELEMENT (nicht nur das
         * Attribut) macht das billig und idempotent — doppelt gebundene Handler kann es damit
         * nicht geben. */
        if (!block || !block.getAttribute) {
            return;
        }
        if (block.getAttribute('data-wi-stages-bound') === '1' && block.__wiStageHandlersBound === true) {
            return;
        }
        /* #FUND1: the chip ring is stripped or revealed by the viewer's role BEFORE the block is
         * read, so "which chips exist" is already the participant's truth (none) or the host's. */
        applyHostNavVisibility(block);
        /* #CTA-zwei (2026-10-02): the participant's block carries NO chips any more — only the label
         * and the two arrows. #CTA-zwei Teil 1b (2026-10-02): those arrows are host-only too, so a
         * PARTICIPANT block reaches this point with no chips and no arrows at all — but with the
         * ordered stage chain (data-wi-stages). It is therefore bound when ANY of the three is
         * present; a block with none (an old single-button offer) stays exactly as untouched as
         * before. Binding is what lets a remote stage change reach the block's label/frame/button. */
        var chips = block.querySelectorAll(CHIP_SEL);
        var arrows = block.querySelectorAll(PREV_SEL + ', ' + NEXT_SEL);
        var hasStages = !!block.getAttribute(STAGES_ATTR);
        if (!chips.length && !arrows.length && !hasStages) {
            return;
        }
        block.setAttribute('data-wi-stages-bound', '1');
        block.__wiStageHandlersBound = true;
        if (hasStages && block.getAttribute('data-wi-active-stage') === null) {
            /* The server rendered stage 0; the manager may overwrite this with the stored stage the
             * moment it hands the CTA over (applyStageToBlocks). */
            block.setAttribute('data-wi-active-stage', '0');
        }

        var frame = block.querySelector('iframe');
        if (frame) {
            frame.addEventListener('load', function () {
                disarmVeil(block);
            });
        }

        for (var i = 0; i < chips.length; i++) {
            chips[i].addEventListener('click', function () {
                /* The link's own target attribute already navigates the frame; we only follow
                 * along. Never preventDefault() — a chip must keep working without this script. */
                armVeil(block, this.getAttribute('href') || '', true);
                setActiveChip(block, this);
                syncBuyButton(block, this);
                syncArrows(block, this);
                /* #CTA-zwei: keep the label in step with the chip the host jumped to. */
                setStageLabelFromView(block, this.getAttribute('href') || '');
                /* #CTA-zwei Teil 1b: the host's jump is the PARTICIPANT's new stage too — hand the
                 * clicked stage to the manager, which broadcasts it over the live connection. */
                var chipStage = stageIndexOfView(block, this.getAttribute('href') || '');
                if (chipStage >= 0) {
                    block.setAttribute('data-wi-active-stage', String(chipStage));
                }
                notifyHostStage(block, chipStage);
            });
        }

        /* #K3-pfeile: the arrows are links into the same frame; this only follows along (veil +
         * the stage they step to). The stage itself cannot be read from the frame (the shop's page
         * is a document of its own) — but the DIRECTION is known, so the stage on screen is moved
         * by exactly one chip: the same three things a chip click does happen here.
         *
         * #CTA-zwei (2026-10-02): the participant's block has no chips to move along, so the two
         * data-wi-stage-* attributes the arrow itself carries are the bookkeeping. Where chips DO
         * exist (the host copy, an old CTA) the chip is moved exactly as before — the old path is
         * kept word for word.
         *
         * The bookkeeping is deferred by one tick ON PURPOSE: this handler runs BEFORE the link's
         * own default action, and rewriting THIS arrow's `href` here would make the browser follow
         * the NEW address and jump two stages at once (measured on the demo room, 2026-09-30). */
        for (var a = 0; a < arrows.length; a++) {
            arrows[a].addEventListener('click', function () {
                if (!this.getAttribute('href')) {
                    /* No neighbour (first/last stage): the arrow is dead on purpose — it must not
                     * raise a veil over an offer that is not going anywhere. */
                    return;
                }
                /* #CTA-zwei Teil 1b: a live host arrow names the stage it steps to (data-wi-stage-view)
                 * — that is exactly the stage the participants must be switched to. Handed over
                 * before the default navigation so the room and the offer move together. */
                var arrowStage = stageIndexOfView(block, this.getAttribute('data-wi-stage-view') || '');
                if (arrowStage >= 0) {
                    block.setAttribute('data-wi-active-stage', String(arrowStage));
                }
                notifyHostStage(block, arrowStage);
                var step = this.className.indexOf('wi-commerce-stage-prev') !== -1 ? -1 : 1;
                var arrow = this;
                armVeil(block, this.getAttribute('data-wi-stage-view') || '', true);
                window.setTimeout(function () {
                    /* The stage this arrow offers is on screen now — the click just loaded it. */
                    if (block.querySelectorAll(CHIP_SEL).length) {
                        /* Chips exist (host copy, or a CTA saved before this change): move the whole
                         * chip bookkeeping along exactly as before. */
                        var stageChips = block.querySelectorAll(CHIP_SEL);
                        var current = activeChip(block);
                        var index = -1;
                        for (var c = 0; c < stageChips.length; c++) {
                            if (stageChips[c] === current) {
                                index = c;
                            }
                        }
                        var want = index + step;
                        if (index < 0 || want < 0 || want >= stageChips.length) {
                            return;
                        }
                        setActiveChip(block, stageChips[want]);
                        syncBuyButton(block, stageChips[want]);
                        syncArrows(block, stageChips[want]);
                        setStageLabelFromView(block, stageChips[want].getAttribute('href') || '');
                        return;
                    }
                    /* #CTA-zwei: chip-less participant block. It starts knowing the stage on screen
                     * (the block's data-wi-view-src/data-wi-buy-src — the stage the server rendered)
                     * and the ONE stage its live arrow names (decision B). A step therefore swaps
                     * them:
                     *   • the clicked arrow names the stage now on screen;
                     *   • the other arrow becomes the way BACK to the stage just left (its address is
                     *     the block's own data-wi-view-src/buy-src — the stage that WAS on screen);
                     *   • the clicked arrow's former target is consumed and becomes dead, because the
                     *     block holds no address beyond it — nothing is invented.
                     * So the participant steps between the two stages the server wrote and no further;
                     * a third stage this block never carried stays out of reach. */
                    var shownView = arrow.getAttribute('data-wi-stage-view') || '';
                    var shownBuy = arrow.getAttribute('data-wi-stage-buy') || '';
                    var backView = block.getAttribute('data-wi-view-src') || '';
                    var backBuy = block.getAttribute('data-wi-buy-src') || '';
                    var other = block.querySelector(step < 0 ? NEXT_SEL : PREV_SEL);
                    var frame = frameNameOf(block);
                    /* The other arrow becomes the "back" arrow to the stage just left. */
                    applyArrow(other, null, frame, { view: backView, buy: backBuy });
                    /* The clicked arrow was the shown stage; the stage it used to open is now
                     * consumed — render it as the dead arrow of the block (empty, present). */
                    applyArrow(arrow, null, frame, { view: '', buy: '' });
                    /* The block's own "on screen" addresses move to the stage just loaded, so the
                     * next step's back target is correct too. */
                    block.setAttribute('data-wi-view-src', shownView);
                    if (shownBuy) {
                        block.setAttribute('data-wi-buy-src', shownBuy);
                    }
                    var button = block.querySelector(BUTTON_SEL);
                    if (button && shownBuy) {
                        button.setAttribute('href', shownBuy);
                    }
                    setStageLabelFromView(block, shownView);
                }, 0);
            });
        }

        /* The state the server rendered is the truth for the stage on screen — but only if the
         * active chip really is the one the arrows were written for. Re-syncing costs nothing and
         * covers a CTA built by hand (the console's own preview, a saved slot). */
        var chipNow = activeChip(block);
        if (chipNow) {
            syncArrows(block, chipNow);
        } else {
            /* #CTA-zwei: chip-less participant block — normalise its two arrows from what the
             * server wrote (idempotent, see syncArrowsWithList). */
            syncArrowsWithList(block);
        }

        var button = block.querySelector(BUTTON_SEL);
        if (button) {
            button.addEventListener('click', function () {
                /* The buy click navigates the same frame to the checkout: the veil covers the
                 * block while that load runs, so a second, impatient click cannot land on the
                 * half-loaded shop page. #FIX13: die Ziel-Adresse des Knopfes ist der Schluessel —
                 * derselbe Kaufklick zweimal zieht den Schleier nicht zweimal auf. */
                armVeil(block, button.getAttribute('href') || '', true);
            });
        }
    }

    function scan(root) {
        var scope = root && root.querySelectorAll ? root : document;
        hoistHostNote(scope);
        var blocks = scope.querySelectorAll(BLOCK_SEL);
        for (var i = 0; i < blocks.length; i++) {
            bindBlock(blocks[i]);
        }
    }

    /* #Hinweis-oben (Tobias 15.10.2026): der Hinweis muss GANZ OBEN stehen, auch in Angeboten, die
     * vor dieser Änderung gespeichert wurden — dort steht er in ihrem eigenen HTML noch unter dem
     * Ring. Diese eine Korrektur läuft bei jedem Scan mit, unabhängig davon, ob ein Block schon
     * gebunden ist (bindBlock steigt dann früh aus), und ist mehrfach ausführbar. */
    function hoistHostNote(root) {
        var scope = root && root.querySelectorAll ? root : document;
        var notes = scope.querySelectorAll('.wi-commerce-stage-hostnote');
        for (var i = 0; i < notes.length; i++) {
            var note = notes[i];
            var box = note.parentNode;
            if (!box || !box.querySelector) {
                continue;
            }
            var ring = box.querySelector('.wi-commerce-stage-nav');
            if (ring && ring.parentNode === box
                && !(note.compareDocumentPosition(ring) & Node.DOCUMENT_POSITION_FOLLOWING)) {
                box.insertBefore(note, ring);
            }
        }
    }

    /* #CTA-zwei Teil 1b: applyStage is the one public hook a remote stage change needs — the room
     * manager finds the CTA's block and asks it to show stage N (label + frame + button).
     * #FIX13: disarmAll is the second hook — ein abgelehnter/toter Rahmen nimmt JEDEN Schleier
     * sofort ab (der jQuery-Teil unten ruft ihn aus seinem Fehler- und CSP-Pfad). */
    window.wiCommerceStages = { scan: scan, bindBlock: bindBlock, applyStage: applyStage, disarmAll: disarmAllVeils };

    /* #CTA-kaufschritt (2026-10-08): der Empfaenger fuer die Zustands-Meldung des Checkout-Frames
     * steht von Anfang an — ein spaeterer Empfaenger verpasst die erste Meldung. */
    bindCheckoutStateListener();
    /* #FIX13: ein CSP-Verstoss (frame-src) nimmt den Schleier sofort ab — kein Warten auf den Timer. */
    bindCspVeilRelease();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            scan();
        });
    } else {
        scan();
    }
    /* The room builds and swaps CTA panes after load (tabs, sidebar, additional CTAs). */
    window.setTimeout(function () {
        scan();
    }, 600);
    window.setTimeout(function () {
        scan();
    }, 1800);

    if (window.MutationObserver) {
        try {
            var observer = new MutationObserver(function (records) {
                for (var i = 0; i < records.length; i++) {
                    var added = records[i].addedNodes || [];
                    for (var j = 0; j < added.length; j++) {
                        var node = added[j];
                        if (!node || node.nodeType !== 1) {
                            continue;
                        }
                        if (node.matches && node.matches(BLOCK_SEL)) {
                            bindBlock(node);
                        } else if (node.querySelectorAll) {
                            scan(node);
                        }
                    }
                }
            });
            observer.observe(document.documentElement, { childList: true, subtree: true });
        } catch (e) {
            /* A room without MutationObserver is a room without late CTA panes — nothing to do. */
        }
    }
})();

/* Modern room guard: ensure WEBINARIGNITION.webinar exists before class reads it at startup. */
(function(){
  if(!window.WEBINARIGNITION)window.WEBINARIGNITION={};
  var _el=document.querySelector('body#webinarignition [data-webinar-id]')||document.querySelector('[data-webinar-id]');
  var _wid=_el?parseInt(_el.getAttribute('data-webinar-id'),10)||0:0;
  var _swRaw=_el?_el.getAttribute('data-webinar-switch'):null;
  var _sw=(_swRaw!=null&&String(_swRaw).trim()!=='')?String(_swRaw).trim():'live';
  if(!window.WEBINARIGNITION.webinar){
    window.WEBINARIGNITION.webinar={webinar_date:'manual',live_stats:'enabled',id:_wid,webinar_switch:_sw};
  } else {
    var b=window.WEBINARIGNITION.webinar;
    if(!b.webinar_switch||b.webinar_switch===''){b.webinar_switch=_sw;}
    if((!b.id||b.id===0)&&_wid){b.id=_wid;}
  }
})();
(function ($) {
    var WI_CTA_IFRAME_LOADING_HTML = '<div class="wi-cta-iframe-loading" aria-hidden="true" role="status"><span class="wi-cta-iframe-loading-spinner"></span></div>';

    function wiCtaCopySelector() {
        return '.orderBTNCopy, [id^="orderBTNCopy"], [id^="overlayOrderBTNCopy"], .wi-cta-fill';
    }

    // Host controls (chat toggle, master switch, 100ms room switcher, admin FABs) read their
    // labels from the host-scoped object, which the server localizes in the WP user locale.
    // Participant strings keep the campaign-language `translations`; fall back to it when the
    // host object is absent (guest or older cached payload) so nothing renders empty.
    function wiHostTranslations() {
        var w = window.WEBINARIGNITION || {};
        var host = w.hostTranslations;
        if (host && typeof host === 'object' && Object.keys(host).length) {
            return host;
        }
        return w.translations || {};
    }

    // Attribute-safe escaping for host labels that are spliced into an HTML string via template
    // literals (console/FAB title + aria). Translated labels can carry quotes or angle brackets;
    // raw interpolation would break the attribute. Values read through jQuery .attr()/.text()
    // must NOT pass through here (they would be double-escaped).
    function wiEscapeHtmlAttr(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/'/g, '&#39;');
    }

    // D3 — participant-facing labels come from the plugin's own string source: the server
    // localizes the `webinar-ignition` text domain into WEBINARIGNITION.translations
    // (class-frontend-scripts.php, the same array the room already reads for other room UI
    // labels). The English source string stays the fallback, so an older cached payload or a
    // locale without that entry never renders an empty aria-label.
    function wiParticipantLabel(key, fallback) {
        var translations = (window.WEBINARIGNITION && window.WEBINARIGNITION.translations) || {};
        var value = translations && typeof translations[key] === 'string' ? translations[key] : '';
        value = String(value).trim();
        return value || fallback;
    }

    function wiCtaResolveCopy($el) {
        if (!$el || !$el.length) {
            return $();
        }
        var $copy = $el.closest(wiCtaCopySelector());
        return $copy.length ? $copy : $el;
    }

    function isCtaIframeMounted(iframeEl) {
        return !!(iframeEl && iframeEl.getAttribute && iframeEl.getAttribute('data-wi-cta-mounted') === '1');
    }

    function isCtaIframeSameOrigin(iframeEl) {
        if (!iframeEl) {
            return true;
        }
        try {
            var raw = (iframeEl.getAttribute && iframeEl.getAttribute('src')) ? iframeEl.getAttribute('src') : (iframeEl.src || '');
            if (!raw || raw === 'about:blank' || String(raw).indexOf('http') !== 0) {
                return true;
            }
            var url = new URL(String(raw), window.location.href);
            return url.origin === window.location.origin;
        } catch (e) {
            return true;
        }
    }

    function markCtaIframeMounted($iframe) {
        if (!$iframe || !$iframe.length) {
            return;
        }
        $iframe.attr('data-wi-cta-mounted', '1');
        if (isCtaIframeLoadedStable($iframe[0])) {
            wiMarkCtaIframeLoaded($iframe);
        }
    }

    function clearCtaIframeMounted($container) {
        if (!$container || !$container.length) {
            return;
        }
        $container.find('iframe').removeAttr('data-wi-cta-mounted');
    }

    function ctaIframeSrcNeedsPrefill(src) {
        if (!src || src === 'about:blank') {
            return true;
        }
        src = String(src);
        if (src.indexOf('{') !== -1 || src.indexOf('%7B') !== -1) {
            return true;
        }
        if (/[=](EMAIL|FIRSTNAME|LASTNAME|NAME|REASON|PHONENUM)\b/.test(src)) {
            return true;
        }
        return false;
    }

    function isCtaIframeReadyForZeroTouch(iframeEl) {
        if (!iframeEl) {
            return false;
        }
        const src = iframeEl.getAttribute('src') || iframeEl.src || '';
        if (!src || src === 'about:blank' || ctaIframeSrcNeedsPrefill(src)) {
            return false;
        }
        return isCtaIframeMounted(iframeEl);
    }

    function isCtaIframeLoadedStable(iframeEl) {
        if (!iframeEl) {
            return false;
        }
        const src = iframeEl.getAttribute('src') || iframeEl.src || '';
        if (!src || src === 'about:blank' || ctaIframeSrcNeedsPrefill(src)) {
            return false;
        }
        if (isCtaIframeMounted(iframeEl)) {
            return true;
        }
        if (!isCtaIframeSameOrigin(iframeEl)) {
            return false;
        }
        try {
            if (iframeEl.contentDocument && iframeEl.contentDocument.readyState === 'complete') {
                return true;
            }
        } catch (e) {}
        return false;
    }

    /* #FIX13 (2026-10-14): der ehrliche Rueckfall an EINER Stelle. Bisher stand er nur im
     * 8-s-Timer; ein Rahmen, der GAR NICHT laedt (abgelehnt/blockiert/tot), musste also 8 s
     * warten, obwohl es nichts mehr zu warten gab. Jetzt benutzen ihn beide Wege: der Timer (der
     * Rahmen braucht lange) und der Fehler-/CSP-Pfad (der Rahmen kommt nie). */
    function wiShowCtaOpenOffer($copy) {
        if (!$copy || !$copy.length) {
            return false;
        }
        wiMarkCtaCopyReady($copy);
        var $iframe = $copy.find('iframe').first();
        if ($copy.find('.wi-cta-native-iframe-open').length === 0 && $iframe.length) {
            var openSrc = $iframe.attr('src') || '';
            if (openSrc && openSrc.indexOf('http') === 0) {
                $copy.append('<p class="wi-cta-native-iframe-open" style="margin:10px 0;text-align:center;"><a href="' + String(openSrc).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer">Open offer</a></p>');
            }
        }
        return true;
    }

    function wiScheduleCtaIframeLoadTimeout($copy) {
        if (!$copy || !$copy.length || $copy.data('wiCtaLoadTimeoutBound')) {
            return;
        }
        $copy.data('wiCtaLoadTimeoutBound', 1);
        setTimeout(function () {
            if (!$copy.length || wiCtaCopyIsContentReady($copy)) {
                return;
            }
            var $iframe = $copy.find('iframe').first();
            if ($iframe.length) {
                var src = $iframe.attr('src') || $iframe.attr('data-wi-lazy-src') || '';
                if (src && src !== 'about:blank' && ctaIframeSrcNeedsPrefill(src)) {
                    return;
                }
                if (src && src !== 'about:blank') {
                    markCtaIframeMounted($iframe);
                }
            }
            wiShowCtaOpenOffer($copy);
        }, 8000);
    }

    /* #FIX13: der Rahmen, der nie kommt, meldet sich ueber `error`. Dann sofort: Stufen-Schleier
     * abnehmen (der andere Teil dieser Datei besitzt ihn) und den Rueckfall zeigen.
     * #FUND (Bauer 2026-10-14, gemessen): die erste Fassung suchte `wiCtaCopySelector() + ' iframe'`
     * INNERHALB der Kopie — die Kopie selbst ist aber der Vorfahre in diesem Selektor, also fand
     * der Ruf nie einen Rahmen (jQuery-Ereignisse am Rahmen: nur `load`). Deshalb hier ueber alle
     * Rahmen des Bereichs gehen und ueber `closest()` pruefen, ob einer zu einer CTA-Kopie gehoert. */
    function wiBindCtaFrameFailure($scope) {
        var $root = $scope && $scope.length ? $scope : $(document);
        $root.find('iframe').each(function () {
            var $iframe = $(this);
            if (!$iframe.closest(wiCtaCopySelector()).length) {
                return;
            }
            if ($iframe.data('wiCtaFrameFailureBound')) {
                return;
            }
            $iframe.data('wiCtaFrameFailureBound', 1);
            $iframe.off('error.wiCtaFrameFailure').on('error.wiCtaFrameFailure', function () {
                if (window.wiCommerceStages && typeof window.wiCommerceStages.disarmAll === 'function') {
                    window.wiCommerceStages.disarmAll();
                }
                wiShowCtaOpenOffer(wiCtaResolveCopy($iframe));
            });
        });
    }

    /* #FIX13: gerufen aus dem CSP-Pfad des anderen Teils (securitypolicyviolation, frame-src).
     * Getroffen wird die CTA, deren Rahmen diese Adresse laden wollte; laesst sich keine zuordnen,
     * gilt der Rueckfall fuer jede sichtbare CTA — ein blockierter Rahmen ist nie unsichtbar-los. */
    window.wiShowCtaOpenForBlockedFrame = function (blockedUri) {
        var $visible = $();
        wiEachVisibleCtaCopy(function ($copy) { $visible = $visible.add($copy); });
        if (!$visible.length) {
            return;
        }
        var $target = $();
        if (blockedUri) {
            $visible.each(function () {
                var $copy = $(this);
                var src = String($copy.find('iframe').attr('src') || '');
                if (src && src.indexOf(blockedUri) === 0) {
                    $target = $target.add($copy);
                }
            });
        }
        if (!$target.length) {
            $target = $visible;
        }
        $target.each(function () { wiShowCtaOpenOffer($(this)); });
    };

    function tryMarkCtaIframeMounted($iframe) {
        if (!$iframe || !$iframe.length) {
            return;
        }
        const el = $iframe[0];
        const src = el.getAttribute('src') || el.src || '';
        if (!src || src === 'about:blank' || ctaIframeSrcNeedsPrefill(src)) {
            return;
        }
        if (!isCtaIframeLoadedStable(el)) {
            return;
        }
        markCtaIframeMounted($iframe);
    }

    /* #A-CTA-LIVE (2026-09-30, Tobias): "Das fuehlt sich bloed an, neuzuladen statt einfach nur den
     * Parameter nicht zu nutzen. Unruhe, weniger Vertrauen."
     *
     * Eine Stelle in der Rahmen-Adresse, die dieser Client nicht fuellen kann ({FOO}), hielt den
     * Rahmen bisher FUER IMMER "nicht fertig" (ctaIframeSrcNeedsPrefill unten) — und ein Rahmen, der
     * nie fertig wird, wurde bei JEDER CTA-Aenderung neu aufgebaut: alles Eingetippte weg (gemessen
     * auf der Demo am 30.09.2026: `&x={FOO}` → Neuaufbau nach 2 073 ms).
     *
     * Die ehrliche Antwort ist nicht ein Neuladen, sondern eine kuerzere Adresse: der Parameter,
     * den niemand beliefern kann, wird einfach NICHT BENUTZT. Was bleibt, ist eine normale Adresse,
     * der Rahmen gilt als fertig — und eine CTA-Aenderung laesst ihn in Ruhe.
     */
    function wiCtaUrlValueIsUnresolvedParam(value) {
        if (value === null || value === undefined) {
            return false;
        }
        var v = String(value);
        if (!v) {
            return false;
        }
        if (v.indexOf('{') !== -1 || v.indexOf('}') !== -1 || /%7[bd]/i.test(v)) {
            return true;
        }
        /* Die klammerlose Form entsteht, wenn der Advanced-iFrame-Kurzcode die Klammern frisst
         * (…&last_name=LASTNAME). Genau die Namen, auf die ctaIframeSrcNeedsPrefill() prueft. */
        return /^(EMAIL|FIRSTNAME|LASTNAME|NAME|REASON|PHONENUM)(?![A-Za-z0-9_])/.test(v);
    }

    /**
     * Drop every query parameter whose value nobody can supply (#A-CTA-LIVE).
     *
     * Only whole `name=value` pairs disappear, and only in the query — a path or fragment is never
     * rewritten. The pair is dropped WITH its separator, so the address that is left is still a
     * well-formed one (`?a=1&b=2` → `?a=1`, `?a={X}` → no query at all).
     *
     * @param {string} raw Address (may be an HTML-escaped `&amp;` form).
     * @return {string} The same address without the unresolvable pairs.
     */
    function wiDropUnresolvableUrlParams(raw) {
        var s = String(raw === null || raw === undefined ? '' : raw);
        var q = s.indexOf('?');
        if (q === -1) {
            return s;
        }
        var base = s.slice(0, q);
        var rest = s.slice(q + 1);
        var frag = '';
        var h = rest.indexOf('#');
        if (h !== -1) {
            frag = rest.slice(h);
            rest = rest.slice(0, h);
        }
        var sep = rest.indexOf('&amp;') !== -1 ? '&amp;' : '&';
        var pieces = rest.split(/&amp;|&/);
        var kept = [];
        var dropped = false;
        for (var i = 0; i < pieces.length; i++) {
            var pair = pieces[i];
            if (!pair) {
                continue;
            }
            var eq = pair.indexOf('=');
            if (eq !== -1 && wiCtaUrlValueIsUnresolvedParam(pair.slice(eq + 1))) {
                dropped = true;
                continue;
            }
            kept.push(pair);
        }
        if (!dropped) {
            return s;
        }
        return base + (kept.length ? '?' + kept.join(sep) : '') + frag;
    }

    /**
     * Take ONE placeholder pair out of an address completely when there is no value for it
     * (#EMPTY, 2026-09-30, Tobias: "Achtung: kein Wert → Feld leer! … niemals ein
     * Platzhalter-Wort oder ein Rest"). A pair that goes out empty (`email=`, `first_name=`,
     * `salutation=`) is the same rubbish in the buyer's order form as the bare token was: a
     * field nobody filled, and not one of the vendor's documented shapes. The pair therefore
     * goes WITH its separator; a leading `?` is promoted (`?email={EMAIL}&first_name=X` →
     * `?first_name=X`) or dropped together with the pair (`?email={EMAIL}` → no query at all).
     *
     * Only the VALUE matters, never the host's own parameter: his `&salutation=Herr` is left
     * untouched, and so is `{WI_AT}` (see fillBareIframeLeadParams — an empty `wi_at=` is the
     * documented "normal checkout, no discount" form for the coupled shop).
     *
     * @param {string} raw  Address (may be an HTML-escaped `&amp;` form).
     * @param {string} name Token name without braces, e.g. 'EMAIL'.
     * @return {string} The same address without that pair.
     */
    function wiDropEmptyUrlPairs(raw, name) {
        var s = String(raw === null || raw === undefined ? '' : raw);
        if (!s || !name) {
            return s;
        }
        var shape = '(?:\\{' + name + '\\}|' + name + ')';
        var sep = '(?:&amp;|&#0*38;|&)';
        // Der Parameter-NAME darf prozentkodiert oder mit Klammern geschrieben sein:
        // ThriveCarts Doku-Name `passthrough[customer_email]` steht in der Adresse als
        // `passthrough%5Bcustomer_email%5D`.
        var pname = '[A-Za-z0-9_\\-%\\[\\]]+';
        // 1) '&'-led: the pair goes together with the separator in front of it.
        s = s.replace(new RegExp(sep + pname + '=' + shape + '(?=[&"\'<>\\s#]|$)', 'g'), '');
        // 2) '?'-led and a second pair behind it: the '?' stays, the next pair takes its place.
        s = s.replace(new RegExp('\\?' + pname + '=' + shape + sep, 'g'), '?');
        // 3) '?'-led and the only pair: the '?' goes with it — no dangling question mark.
        s = s.replace(new RegExp('\\?' + pname + '=' + shape + '(?=[#"\'<>\\s]|$)', 'g'), '');
        return s;
    }

    /* ---- #A-CTA-LIVE: eine Inhalts-Aenderung erreicht den Raum, ohne den Rahmen anzufassen ----
     *
     * Tobias (2026-09-30): "Dann koennen wir ja alle Aenderungen bei den CTAs direkt an den
     * Live-Raum weitergeben. Denn so funktioniert das bei allen anderen CTAs. Du schaust nur, dass
     * die iframe-Huelle keine neue Sitzung, kein neues Token aufmacht."
     *
     * Die richtige Sperre war schon da (#A959: ein geladener Rahmen wird nicht neu gebaut) — sie
     * warf mit dem Neuaufbau aber die Aenderung weg: der Teilnehmer sah den neuen Inhalt nie
     * (gemessen am 30.09.2026 auf der Demo: geaenderter Hash, Entscheidung "no update needed").
     * Text-CTAs kennen das Problem nicht, weil sie keinen Rahmen tragen.
     *
     * Hier ist die fehlende Mitte: das Markup der Kopie wird AN ORT UND STELLE nachgezogen, der
     * geladene Rahmen bleibt dabei stehen, wo er ist — nicht verschoben, nicht neu erzeugt, nicht
     * entfernt. Sitzung und Token des Shops bleiben damit dieselben, und was der Teilnehmer schon
     * eingetippt hat, ueberlebt.
     *
     * Reihenfolge: erst pruefen (wiCtaCanMergeChildLevel, liest nur), dann mergen. So kann nie
     * eine halb zusammengefuehrte Kopie zurueckbleiben. Passt die Form nicht zusammen (Rahmen
     * hinzugefuegt/entfernt), gibt es ein ehrliches "nein" und der Aufrufer entscheidet.
     */
    function wiCtaIsFrame(node) {
        return !!(node && node.nodeType === 1 && String(node.tagName || '').toLowerCase() === 'iframe');
    }

    /* Die Kinder, unter denen ein Rahmen haengt — direkt oder tiefer. Das sind die Haltepunkte:
     * nur sie (und alles unter ihnen) darf der Merge nicht anfassen. */
    function wiCtaChildAnchors(parent) {
        var out = [];
        var kids = parent && parent.childNodes ? parent.childNodes : [];
        for (var i = 0; i < kids.length; i++) {
            var k = kids[i];
            if (k.nodeType !== 1) {
                continue;
            }
            if (wiCtaIsFrame(k) || (k.querySelector && k.querySelector('iframe'))) {
                out.push(i);
            }
        }
        return out;
    }

    /* Knoten, die der RAUM selbst in die Kopie gelegt hat (Ladeschleier, Notfall-Link) — sie
     * gehoeren nicht zur gelieferten Fassung und werden deshalb nie entfernt. */
    function wiCtaIsKeepNode(node) {
        return !!(node && node.nodeType === 1 && node.className
            && (String(node.className).indexOf('wi-cta-iframe-loading') !== -1
                || String(node.className).indexOf('wi-cta-native-iframe-open') !== -1));
    }

    function wiCtaKeyOf(node) {
        if (!node) {
            return '';
        }
        if (node.nodeType !== 1) {
            return '#text';
        }
        return String(node.tagName || '').toLowerCase() + '#' + (node.id || '') + '.' + (node.className || '');
    }

    function wiCtaIndexOfKey(nodes, from, key) {
        for (var i = from; i < nodes.length; i++) {
            if (wiCtaKeyOf(nodes[i]) === key) {
                return i;
            }
        }
        return -1;
    }

    function wiCtaCopyAttrs(live, next) {
        var want = next.attributes || [];
        var seen = {};
        var i;
        for (i = 0; i < want.length; i++) {
            seen[want[i].name] = true;
            if (live.getAttribute(want[i].name) !== want[i].value) {
                live.setAttribute(want[i].name, want[i].value);
            }
        }
        var have = live.attributes || [];
        for (i = have.length - 1; i >= 0; i--) {
            if (!seen[have[i].name]) {
                live.removeAttribute(have[i].name);
            }
        }
    }

    /**
     * Der geladene Rahmen bleibt das Element, das er ist — und er wird auch NICHT woandershin
     * geschickt. Mitgewandert ist nur sein `name` (das Ziel der Stufen-Chips und Pfeile), und auch
     * der nur, wenn die neue Fassung wirklich einen anderen nennt.
     *
     * Warum die Adresse NICHT uebernommen wird (gemessen, 2026-09-30): die Adresse im Markup ist die
     * START-Adresse des Rahmens. Der Teilnehmer navigiert danach weiter (gruener Knopf → Kasse,
     * Stufen-Chips → anderes Produkt). Ein Nachziehen wuerde ihn bei JEDER Inhalts-Aenderung auf
     * die Startseite zuruecksetzen und die halb ausgefuellte Kasse wegwerfen — genau die Unruhe,
     * die hier nicht entstehen soll. Die neue Adresse ist trotzdem erreichbar: die Chips/Pfeile
     * kommen mit der neuen Fassung und laden sie in denselben Rahmen.
     *
     * @param {Element} liveFrame Der Rahmen im Raum (wird nie ersetzt).
     * @param {Element} nextFrame Der Rahmen aus der neuen Fassung.
     */
    function wiCtaCarryFrameIdentity(liveFrame, nextFrame) {
        if (!nextFrame) {
            return;
        }
        var wantName = nextFrame.getAttribute('name') || '';
        if (wantName && liveFrame.getAttribute('name') !== wantName) {
            liveFrame.setAttribute('name', wantName);
        }
    }

    /* Nur lesen: koennen die Rahmen beider Seiten 1:1 gepaart werden? */
    function wiCtaCanMergeChildLevel(liveParent, nextParent) {
        var liveAnchors = wiCtaChildAnchors(liveParent);
        var nextAnchors = wiCtaChildAnchors(nextParent);
        if (liveAnchors.length !== nextAnchors.length) {
            return false;
        }
        var liveKids = liveParent.childNodes;
        var nextKids = nextParent.childNodes;
        for (var k = 0; k < liveAnchors.length; k++) {
            var lSub = liveKids[liveAnchors[k]];
            var nSub = nextKids[nextAnchors[k]];
            if (wiCtaIsFrame(lSub) !== wiCtaIsFrame(nSub)) {
                return false;
            }
            if (!wiCtaIsFrame(lSub) && !wiCtaCanMergeChildLevel(lSub, nSub)) {
                return false;
            }
        }
        return true;
    }

    /**
     * One segment (the nodes between two frame anchors) reconciled. Nodes that both sides name the
     * same stay and are merged; nodes only the new side has are inserted; nodes only the live side
     * has are removed — except the room's own keep-nodes.
     *
     * @param {Element}      liveParent Parent of the live nodes.
     * @param {Array}        liveSide   Live nodes of this segment.
     * @param {Array}        nextSide   New nodes of this segment.
     * @param {Element|null} beforeLive Live node the new nodes must be inserted BEFORE (the anchor).
     */
    function wiCtaReplaceSegment(liveParent, liveSide, nextSide, beforeLive) {
        var li = 0;
        var k;
        for (var ni = 0; ni < nextSide.length; ni++) {
            var nextNode = nextSide[ni];
            if (li < liveSide.length && wiCtaKeyOf(liveSide[li]) === wiCtaKeyOf(nextNode)) {
                wiCtaMergeKeepingFrames(liveSide[li], nextNode);
                li++;
                continue;
            }
            var found = wiCtaIndexOfKey(liveSide, li, wiCtaKeyOf(nextNode));
            if (found > -1) {
                for (k = li; k < found; k++) {
                    if (!wiCtaIsKeepNode(liveSide[k])) {
                        liveParent.removeChild(liveSide[k]);
                    }
                }
                li = found;
                continue;
            }
            liveParent.insertBefore(nextNode.cloneNode(true), beforeLive || null);
        }
        for (k = li; k < liveSide.length; k++) {
            if (!wiCtaIsKeepNode(liveSide[k])) {
                liveParent.removeChild(liveSide[k]);
            }
        }
    }

    /* Eine Ebene: die Kinder der neuen Fassung in die lebende Kopie uebernehmen, um die Rahmen
     * herum (die Rahmen selbst sind die Haltepunkte und werden hier nicht angefasst). */
    function wiCtaMergeChildLevel(live, next) {
        var liveKids = Array.prototype.slice.call(live.childNodes);
        var nextKids = Array.prototype.slice.call(next.childNodes);
        var liveAnchors = wiCtaChildAnchors(live);
        var nextAnchors = wiCtaChildAnchors(next);
        var lPrev = -1;
        var nPrev = -1;
        for (var k = 0; k < liveAnchors.length; k++) {
            var lA = liveAnchors[k];
            var nA = nextAnchors[k];
            wiCtaReplaceSegment(live, liveKids.slice(lPrev + 1, lA), nextKids.slice(nPrev + 1, nA), liveKids[lA]);
            var lSub = liveKids[lA];
            var nSub = nextKids[nA];
            if (wiCtaIsFrame(lSub)) {
                wiCtaCarryFrameIdentity(lSub, nSub);
            } else {
                wiCtaMergeKeepingFrames(lSub, nSub);
            }
            lPrev = lA;
            nPrev = nA;
        }
        wiCtaReplaceSegment(live, liveKids.slice(lPrev + 1), nextKids.slice(nPrev + 1), null);
    }

    /* Ein Knoten (kein Rahmen): Attribute uebernehmen, Kinder ebenenweise zusammenfuehren. */
    function wiCtaMergeKeepingFrames(live, next) {
        if (wiCtaIsFrame(live)) {
            wiCtaCarryFrameIdentity(live, next);
            return;
        }
        if (live.nodeType !== 1) {
            if (next.nodeType !== 1 && live.nodeValue !== next.nodeValue) {
                live.nodeValue = next.nodeValue;
            }
            return;
        }
        wiCtaCopyAttrs(live, next);
        wiCtaMergeChildLevel(live, next);
    }

    /**
     * The copy's children brought in line with a freshly delivered version, keeping every loaded
     * frame element exactly where it is (#A-CTA-LIVE).
     *
     * @param {Element} liveRoot Container whose children are the live copy.
     * @param {Element} nextRoot Container whose children are the new copy.
     * @return {boolean} False when the two shapes carry their frames differently — then nothing was
     *                   touched and the caller keeps its old behaviour.
     */
    function wiCtaPatchKeepingFrames(liveRoot, nextRoot) {
        if (!liveRoot || !nextRoot) {
            return false;
        }
        if (!wiCtaCanMergeChildLevel(liveRoot, nextRoot)) {
            return false;
        }
        /* The container's own attributes belong to the room (id, class) — only its children are
         * the delivered copy, so only they are reconciled. */
        wiCtaMergeChildLevel(liveRoot, nextRoot);
        return true;
    }

    function wiCtaLoadingHost($container) {
        if (!$container || !$container.length) {
            return $container;
        }
        var $sidebarArea = $container.closest('#webinarSidebar .timedUnderArea, #webinarSidebarSlot .timedUnderArea, #webinarSidebar [id^="orderBTNSidebar"], #webinarSidebarSlot [id^="orderBTNSidebar"]');
        if ($sidebarArea.length) {
            return $sidebarArea;
        }
        var $sidebarPane = $container.closest('#webinarSidebar .wi-tab-pane, #webinarSidebarSlot .wi-tab-pane');
        if ($sidebarPane.length) {
            return $sidebarPane;
        }
        var $overlayPanel = $container.closest('.timedUnderArea.test-7.hippopotemus, .timedUnderAreaOverlay.wi-cta-tab');
        return $overlayPanel.length ? $overlayPanel : $container;
    }

    function wiCtaCopyContainerVisible($container) {
        if (!$container || !$container.length || !$container.is(':visible')) {
            return false;
        }
        var $pane = $container.closest('.wi-tab-pane');
        if ($pane.length && !$pane.hasClass('active') && !$pane.hasClass('show')) {
            return false;
        }
        if ($pane.length && $pane.css('display') === 'none') {
            return false;
        }
        var $overlayBtn = $container.closest('[id^="orderBTN"]');
        if ($overlayBtn.length) {
            if ($overlayBtn.hasClass('wi-cta-user-hidden')) {
                return false;
            }
            if ($overlayBtn.css('display') === 'none') {
                return false;
            }
        }
        var $egOverlay = $container.closest('.timedUnderAreaOverlay');
        if ($egOverlay.length) {
            if (!$egOverlay.hasClass('active')) {
                return false;
            }
            if ($egOverlay.css('visibility') === 'hidden' && $egOverlay.css('display') === 'none') {
                return false;
            }
        }
        return true;
    }

    function wiCtaCopyHasIframeMarkup($container) {
        return $container.find('iframe, [id^="advanced_iframe"], .aiContainer').length > 0;
    }

    function wiCtaCopyWantsLoadingShell($container) {
        if (!$container || !$container.length) {
            return false;
        }
        if (wiCtaCopyHasIframeMarkup($container)) {
            return true;
        }
        if ($container.closest('#webinarSidebar, #webinarSidebarSlot').length) {
            return true;
        }
        if ($container.closest('.timedUnderArea.test-7.hippopotemus, .timedUnderAreaOverlay.wi-cta-tab').length) {
            return true;
        }
        return false;
    }

    function wiCtaCopyIsContentReady($copy) {
        if (!$copy || !$copy.length) {
            return false;
        }
        if ($copy.hasClass('wi-cta-copy-has-ready')) {
            return true;
        }
        var $iframes = $copy.find('iframe');
        if ($iframes.length) {
            return $iframes.filter(function () {
                return isCtaIframeLoadedStable(this);
            }).length > 0;
        }
        var $imgs = $copy.find('img');
        if ($imgs.length) {
            var ready = true;
            $imgs.each(function () {
                if (!this.complete) {
                    ready = false;
                    return false;
                }
                var src = this.getAttribute('src') || '';
                if (src && !this.naturalWidth && !this.naturalHeight) {
                    ready = false;
                    return false;
                }
            });
            return ready;
        }
        var html = $.trim($copy.html());
        if (!html) {
            return false;
        }
        if ($copy.find('[data-wi-lazy-src]').length) {
            return false;
        }
        var $probe = $copy.clone();
        $probe.find('.wi-cta-iframe-loading').remove();
        var text = $probe.text().replace(/\s+/g, '');
        if (text.length > 0) {
            return true;
        }
        if ($probe.find('iframe, img, [id^="advanced_iframe"], .aiContainer, video, object, embed').length) {
            return false;
        }
        return false;
    }

    function wiMarkCtaCopyReady($copy) {
        if (!$copy || !$copy.length) {
            return;
        }
        $copy.addClass('wi-cta-copy-has-ready');
        wiCtaLoadingHost($copy).addClass('wi-cta-iframe-has-loaded');
    }

    function wiResetCtaCopyReady($container) {
        if (!$container || !$container.length) {
            return;
        }
        var $copy = wiCtaResolveCopy($container);
        if (!$copy.length) {
            return;
        }
        $copy.removeClass('wi-cta-copy-has-ready');
        wiCtaLoadingHost($copy).removeClass('wi-cta-iframe-has-loaded');
    }

    function wiBindCtaCopyContentReady($scope) {
        var $root = $scope && $scope.length ? $scope : $(document);
        $root.find(wiCtaCopySelector()).each(function () {
            var $copy = $(this);
            /* #FIX13: der Fehler-/Ablehnungsweg haengt NICHT am Lade-Geruest (das ueberspringt
             * jede Kopie, die schon `wi-cta-copy-has-ready` traegt) — sonst hatte der abgelehnte
             * Rahmen nie einen Rueckfall. Hier laeuft der Scan ohnehin ueber jede Kopie. */
            wiBindCtaFrameFailure($copy);
            if (wiCtaCopyIsContentReady($copy)) {
                wiMarkCtaCopyReady($copy);
                return;
            }
            $copy.find('iframe').each(function () {
                var $iframe = $(this);
                if ($iframe.data('wiCtaCopyReadyBound')) {
                    return;
                }
                $iframe.data('wiCtaCopyReadyBound', 1);
                var mark = function () {
                    if (!isCtaIframeSameOrigin(this)) {
                        markCtaIframeMounted($(this));
                        return;
                    }
                    if (isCtaIframeLoadedStable(this)) {
                        wiMarkCtaCopyReady(wiCtaResolveCopy($iframe));
                    }
                };
                $iframe.off('load.wiCtaCopyReady').on('load.wiCtaCopyReady', mark);
                mark.call(this);
            });
            $copy.find('img').each(function () {
                var $img = $(this);
                if ($img.data('wiCtaCopyReadyBound')) {
                    return;
                }
                $img.data('wiCtaCopyReadyBound', 1);
                var markImg = function () {
                    if (wiCtaCopyIsContentReady($copy)) {
                        wiMarkCtaCopyReady($copy);
                    }
                };
                $img.off('load.wiCtaCopyReady error.wiCtaCopyReady').on('load.wiCtaCopyReady error.wiCtaCopyReady', markImg);
                markImg();
            });
        });
    }

    window.wiBindCtaCopyContentReady = wiBindCtaCopyContentReady;

    function wiEachVisibleCtaCopy(fn) {
        if (typeof fn !== 'function') {
            return;
        }
        $('#webinarSidebar .wi-tab-pane.active:visible, #webinarSidebarSlot .wi-tab-pane.active:visible').each(function () {
            $(this).find(wiCtaCopySelector()).each(function () {
                fn($(this));
            });
        });
        $('.webinarVideoCTA .timedUnderArea.test-7.hippopotemus:visible').find(wiCtaCopySelector()).each(function () {
            fn($(this));
        });
        $('.webinarVideoCTA .timedUnderAreaOverlay.wi-cta-tab:visible').find(wiCtaCopySelector()).each(function () {
            fn($(this));
        });
        $('[id^="overlayCta"]:visible .timedUnderArea.test-7.hippopotemus:visible [id^="orderBTNCopy"]').each(function () {
            fn($(this));
        });
    }

    function wiEnsureCtaLoadingShell($container) {
        if (!$container || !$container.length || !wiCtaCopyWantsLoadingShell($container)) {
            return;
        }
        if (!wiCtaCopyContainerVisible($container)) {
            return;
        }
        var $copy = wiCtaResolveCopy($container);
        if (!$copy.length) {
            return;
        }
        if ($copy.hasClass('wi-cta-copy-has-ready')) {
            return;
        }
        var $host = wiCtaLoadingHost($copy);
        var $hostLoader = $host.children('.wi-cta-iframe-loading');
        if ($hostLoader.length && !$copy.children('.wi-cta-iframe-loading').length) {
            $copy.prepend($hostLoader);
        }
        if ($copy.css('position') === 'static' || $copy.css('position') === '') {
            $copy.css('position', 'relative');
        }
        if (!$copy.children('.wi-cta-iframe-loading').length) {
            $copy.prepend(WI_CTA_IFRAME_LOADING_HTML);
        }
        wiScheduleCtaIframeLoadTimeout($copy);
        /* #FIX13: der Fehler-/Ablehnungsweg fuer genau diese Kopie — sofort statt nach 8 s. */
        wiBindCtaFrameFailure($copy);
    }

    function wiSyncCtaIframeLoading($container) {
        if (!$container || !$container.length) {
            return;
        }
        if (!wiCtaCopyWantsLoadingShell($container)) {
            return;
        }
        wiEnsureCtaLoadingShell($container);
    }

    function wiScanVisibleCtaIframeLoading() {
        wiEachVisibleCtaCopy(function ($copy) {
            if ($copy.hasClass('wi-cta-copy-has-ready') && !wiCtaCopyIsContentReady($copy)) {
                wiResetCtaCopyReady($copy);
            }
            if (!wiCtaCopyIsContentReady($copy)) {
                wiSyncCtaIframeLoading($copy);
            }
        });
        wiBindCtaCopyContentReady();
    }

    window.wiSyncCtaIframeLoading = wiSyncCtaIframeLoading;
    window.wiScanVisibleCtaIframeLoading = wiScanVisibleCtaIframeLoading;

    function wiMigrateCtaLoadersIntoCopy() {
        $('#webinarSidebar .wi-tab-pane, #webinarSidebarSlot .wi-tab-pane, #webinarSidebar .timedUnderArea, #webinarSidebarSlot .timedUnderArea, .hippopotemus, .timedUnderAreaOverlay.wi-cta-tab').each(function () {
            var $host = $(this);
            var $copy = $host.find(wiCtaCopySelector()).first();
            var $loader = $host.children('.wi-cta-iframe-loading');
            if ($copy.length && $loader.length) {
                $copy.prepend($loader);
            }
        });
    }
    window.wiMigrateCtaLoadersIntoCopy = wiMigrateCtaLoadersIntoCopy;

    function wiMarkCtaIframeLoaded($iframe) {
        var $copy = wiCtaResolveCopy($iframe);
        if ($copy.length) {
            wiMarkCtaCopyReady($copy);
            return;
        }
        $iframe.closest('.timedUnderArea.test-7, .timedUnderAreaOverlay.wi-cta-tab, [id^="orderBTNSidebar"], #webinarSidebar .timedUnderArea, #webinarSidebarSlot .timedUnderArea, #webinarSidebar .wi-tab-pane, #webinarSidebarSlot .wi-tab-pane').addClass('wi-cta-iframe-has-loaded');
    }

    function wiResetCtaIframeLoaded($container) {
        wiResetCtaCopyReady($container);
    }

    function wiBindCtaIframeLoadStack($scope) {
        var $root = $scope && $scope.length ? $scope : $(document);
        $root.find('#webinarSidebar ' + wiCtaCopySelector() + ' iframe, #webinarSidebarSlot ' + wiCtaCopySelector() + ' iframe, .timedUnderArea.hippopotemus [id^="orderBTNCopy"] iframe, .timedUnderAreaOverlay [id^="overlayOrderBTNCopy"] iframe').each(function () {
            var $iframe = $(this);
            if ($iframe.data('wiCtaLoadStackBound')) {
                return;
            }
            $iframe.data('wiCtaLoadStackBound', 1);
            if (isCtaIframeLoadedStable(this)) {
                markCtaIframeMounted($iframe);
            }
            $iframe.off('load.wiCtaLoadStack').on('load.wiCtaLoadStack', function () {
                markCtaIframeMounted($(this));
            });
        });
    }

    window.wiBindCtaIframeLoadStack = wiBindCtaIframeLoadStack;

    function wiCtaTraceEnabled() {
        try {
            var params = typeof URLSearchParams !== 'undefined' ? new URLSearchParams(window.location.search) : null;
            if (params && params.get('wi_cta_trace') === '1') {
                sessionStorage.setItem('wiCtaTrace', '1');
                return true;
            }
            return sessionStorage.getItem('wiCtaTrace') === '1';
        } catch (e) {
            return false;
        }
    }

    function wiCtaTraceRole() {
        var el = document.getElementById('is-user-admin');
        return el && String(el.value) === '1' ? 'admin' : 'participant';
    }

    function wiCtaTrace(entry) {
        if (!wiCtaTraceEnabled()) {
            return;
        }
        if (!window.__wiCtaTrace) {
            window.__wiCtaTrace = [];
        }
        var row = $.extend({ ts: Date.now(), role: wiCtaTraceRole() }, entry || {});
        window.__wiCtaTrace.push(row);
        if (window.__wiCtaTrace.length > 200) {
            window.__wiCtaTrace.shift();
        }
    }

    window.wiCtaTraceDump = function () {
        return (window.__wiCtaTrace || []).slice();
    };

    function wiWrapAiResizeForCtaMount() {
        var orig = window.aiResizeIframe;
        if (typeof orig !== 'function' || orig.__wiCtaMountWrapped) {
            return;
        }
        function wrapped(iframeEl) {
            var rv = orig.apply(this, arguments);
            if (iframeEl) {
                var $iframe = $(iframeEl);
                if ($iframe.closest(wiCtaCopySelector()).length) {
                    markCtaIframeMounted($iframe);
                }
            }
            return rv;
        }
        wrapped.__wiCtaMountWrapped = true;
        window.aiResizeIframe = wrapped;
    }
    wiWrapAiResizeForCtaMount();
    setTimeout(wiWrapAiResizeForCtaMount, 800);
    setTimeout(wiWrapAiResizeForCtaMount, 2500);

    // webinar-cta-manager.js
    class WebinarCTAManager {
        constructor(options) {
            this.defaults = {
                webinar: {},
                nonce: '',
                lead_id: '',
                ip: '',
                isPreview: false,
                showNotifications: true,
                socketEnabled: true,
                pollingInterval: 4000,
                fallbackPollingInterval: 30000,
                startupFetchDelayMs: 12000,
                nodeRelayAvailable: true,
                advancedIframeInstallUrl: '',
                installAdvancedIframeText: 'Install Advanced Iframe',
                isPremium: false,
                firstCtaId: null
            };

            this.settings = $.extend({}, this.defaults, options);
            this.displayedCTAs = {};
            this.pollingInterval = null;
            this.socket = null;
            this.connectionState = 'disconnected';
            this.connectionTimeout = null;
            this.reconnectAttempts = 0;
            this.maxReconnectAttempts = Infinity;
            this.masterSwitchFallbackInterval = null;
            this.pendingCtaStates = {};
            this.pendingCtaGraceUntil = {};
            this.ctaClientId = 'wi-' + String(Date.now()) + '-' + Math.random().toString(36).slice(2, 9);
            this.recentLocalToggleAt = {};
            this.recentLocalStageAt = {};
            this.ctaControlsSignature = '';
            this.ctaToggleGraceMs = 4000;
            this.localToggleRevision = {};
            this.lastKnownToggleRevision = 0;

            this.pendingLiveQaToggle = false;
            this.reloadingCtas = {};
            this.lastIntentionalSidebarTab = '';
            this.lastNonQaSidebarTabHref = '';
            this.lastAdminActivation = { href: '', ts: 0 };
            this.lastPresencePollAt = 0;
            this.presencePollIntervalMs = 30000;
            this.lastKnownHash = (window.WEBINARIGNITION && window.WEBINARIGNITION.wi_global_hash) || '';
            this.wiCtaDeferHydrationBatch = false;
            /** True while a passive apply runs (seed/poll/socket): must never steal the active tab. */
            this.wiCtaPassiveApply = false;
            /** CTA id that must be pulled to the front once the current passive apply is done. */
            this.wiCtaPendingFrontCtaId = '';
            /** href of the tab the user deliberately picked (real click / Q&A "1."); '' = no choice. */
            this.wiCtaUserPickedTabHref = '';
            this.startupFetchTimer = null;
            this.overlayLayoutRaf = null;
            this.overlayFocusSeq = 110;
            /** @type {number|null} sammelt settleVisibleCtaPane() je Schwung (#CTA-Reiter-leer). */
            this.settlePaneTimer = null;
            /** @type {number|null} ms since epoch — last matching socket push from Node in this tab */
            this.lastInboundRelayAt = null;
            /**
             * Newest toggle_revision whose CTA CONTENT arrived through the relay push.
             * The push is the one door for content (2026-11-12), so this is the only proof that
             * the room has the new state. An older push is dropped, a missing one is reported.
             * @type {number}
             */
            this.appliedCtaPushRevision = 0;
            /** @type {Object.<string, number>} ctaId -> revision this tab is still waiting for */
            this.expectedCtaPush = {};

            this.init();
        }

        init() {
            const allowCtaCore = this.shouldInitialize();
            const mountHostChrome =
                $('#cta-toggle-parent-container').length > 0 && $('#is-user-admin').val() === '1';

            if (!allowCtaCore && !mountHostChrome) {
                return;
            }

            if (allowCtaCore) {
                this.syncParticipantPrefillProfile();
                this.cleanSessionStorage();
            }
            this.setupEventHandlers();
            // #CTA-Reiter-leer (2026-11-03): sichtbar wird die Leiste erst nach dem ersten
            // Layout. Deshalb einmal nach dem Laden und nach jedem Drehen nachziehen, damit
            // ein vorhandener CTA-Reiter nie ohne vorderen Reiter und ohne Inhalt bleibt.
            if (allowCtaCore || mountHostChrome) {
                const selfSettle = this;
                $(window)
                    .off('load.wiCtaSettle orientationchange.wiCtaSettle')
                    .on('load.wiCtaSettle orientationchange.wiCtaSettle', function () {
                        selfSettle.scheduleSettleVisibleCtaPane('window-ready');
                    });
                window.setTimeout(function () {
                    selfSettle.scheduleSettleVisibleCtaPane('startup-settle');
                }, 1200);
            }
            if (mountHostChrome || allowCtaCore) {
                this.ensureParticipantSidebarCollapseFlag();
                this.initializeCTAControls();
                this.applyLiveQaDefaultVisibility();
                if (!this.isEvergreenHostHeaderTools()) {
                    this.mountLiveQaAdminToggle();
                }
                if (allowCtaCore) {
                    this.joinCtasSeededFromPage = this.applyInitialLiveCtasSeed();
                }
                if (!this.shouldDeferSidebarSyncToEvergreenCta()) {
                    this.scheduleSidebarToggleSync();
                }
                if (mountHostChrome && !this.isEvergreenHostHeaderTools()) {
                    const selfHost = this;
                    setTimeout(function () {
                        selfHost.mountLiveQaAdminToggle();
                    }, 120);
                    setTimeout(function () {
                        selfHost.mountLiveQaAdminToggle();
                    }, 500);
                    this.applyInitialAdminControlBarState();
                    setTimeout(function () {
                        selfHost.applyInitialAdminControlBarState();
                    }, 120);
                }
            }

            if (!allowCtaCore) {
                return;
            }

            // WordPress checks Node health server-side and caches it. Browsers use that decision;
            // they do not ask WordPress every few seconds whether Node is up.
            const tp = window.WEBINARIGNITION && window.WEBINARIGNITION.enable_third_party_server;
            const thirdPartyOn = (tp === 1 || tp === '1' || tp === true);
            const nodeAvailable = this.isNodeRelayAvailableFromWordPress();

            // If no MainHash exists yet, avoid a thundering herd against admin-ajax when Node is healthy.
            const seededFromPage = !!this.joinCtasSeededFromPage;
            try {
                const mainHash = this.getMainHash && this.getMainHash();
                if (!mainHash && !seededFromPage) {
                    if (mountHostChrome || this.isAdminLiveRoom()) {
                        this.fetchLatestCTAs({ force: true, reason: 'startup-admin-controls' });
                    } else if (thirdPartyOn && nodeAvailable) {
                        this.scheduleLatestCtasFetch(this.settings.startupFetchDelayMs, 'startup-node-deferred');
                    } else {
                        this.fetchLatestCTAs({ force: true, reason: 'startup-polling' });
                    }
                }
            } catch (e) { }

            if (!thirdPartyOn) {
                this.fallbackToPolling();
            } else {
                this.startSocketConnection();
                this.startPresenceCounter();
            }
        }

        isEvergreenHostHeaderTools() {
            return $('#wi-evergreen-host-header-tools').val() === '1';
        }

        isEvergreenTimedWebinar() {
            const webinar = this.settings && this.settings.webinar;
            return !!(webinar && webinar.webinar_date === 'AUTO');
        }

        shouldDeferSidebarSyncToEvergreenCta() {
            return this.isEvergreenHostHeaderTools() || this.isEvergreenTimedWebinar();
        }

        shouldInitialize() {
            const { webinar } = this.settings;
            return (
                webinar.hasOwnProperty('webinar_date') &&
                webinar.webinar_date !== 'AUTO' &&
                webinar.live_stats !== 'disabled'
            );
        }

        cleanSessionStorage() {
            for (let i = 0; i < sessionStorage.length; i++) {
                const key = sessionStorage.key(i);
                if (key.startsWith('hash')) {
                    sessionStorage.removeItem(key);
                    i--;
                }
            }
        }

        setupEventHandlers() {
            // Remove any existing handlers to prevent duplicates
            this.removeEventHandlers();

            this.setupToggleBarHandler();
            this.setupConsoleIconHandler();
            this.setupPrompterFabHandler();
            this.setupToggleButtonHandler();
            this.setupReloadIframeHandler();
            this.setupAdvancedIframeRefreshHandler();
            this.bindPremiumBadgeHandler();
            // A real user click on a sidebar tab marks that tab as a deliberate choice, so the
            // passive front-tab rule protects it (a merely server-rendered active tab does not
            // count). Programmatic .trigger('click') carries no originalEvent and is ignored.
            $(document).on('click.wiCtaHost', '#webinarTabs a[data-toggle="tab"]', (event) => {
                if (!event.originalEvent) {
                    return;
                }
                const h = event.currentTarget.getAttribute('href') || '';
                if (h) {
                    this.wiCtaUserPickedTabHref = h;
                }
            });
            $(document).on('shown.bs.tab', '#webinarTabs a[data-toggle="tab"]', (event) => {
                this.enforceSingleSidebarTabPane($(event.target));
                this.applySidebarCtaPaneStash();
                const self = this;
                setTimeout(function () {
                    self.applySidebarCtaPaneStash();
                }, 100);
                this.rememberActiveSidebarTab($(event.target));
                const href = $(event.target).attr('href');
                if (href && href.charAt(0) === '#') {
                    const $copy = $(href).find(wiCtaCopySelector()).first();
                    if ($copy.length && !this.isContainerLoadedStable($copy)) {
                        this.fixCtaIframePlaceholderSrc($copy);
                    }
                }
                wiScanVisibleCtaIframeLoading();
                if (typeof window.setWebinarPageDimensions === 'function') {
                    window.setWebinarPageDimensions();
                }
            });
        }

        removeEventHandlers() {
            $('body').off('click.wiCtaHost', '.cta-status-bar');
            $('body').off('click.wiCtaHost', '.console-icon-air');
            $(document).off('click.wiCtaHost', '.toggle-btn');
            $(document).off('click.wiCtaHost', '.hide-show-cta-btn');
            $(document).off('click.wiCtaHost', '.cta-reload-btn');
            $(document).off('click.wiCtaHost', '.wi-advanced-iframe-refresh-btn');
            $(document).off('click.wiCtaHost', '[id^="premium-badge-"]');
            $(document).off('click', '#wi-live-qa-toggle-btn');
            $(document).off('click', '#wi-live-qa-front-btn');
            $(document).off('change', '#wi-live-master-switch-select');
            $(document).off('shown.bs.tab', '#webinarTabs a[data-toggle="tab"]');
            $(document).off('click.wiCtaHost', '#webinarTabs a[data-toggle="tab"]');
        }

        setupAdvancedIframeRefreshHandler() {
            $(document).on('click', '.wi-advanced-iframe-refresh-btn', (e) => {
                e.preventDefault();
                window.location.reload();
            });

            $(document).on('click', '#wi-live-qa-toggle-btn', (e) => {
                e.preventDefault();
                this.toggleLiveQaSidebarVisibility();
            });

            $(document).on('click', '#wi-live-qa-front-btn', (e) => {
                e.preventDefault();
                // Ensure chat is on and the Q&A tab becomes the front/active tab. Admin reflects this
                // immediately (forceActivate); participants follow via the live_qa_front Node signal.
                this.applyLiveQaSidebarVisibility(true, true);
                // Deliberate host choice: protect the Q&A tab from the passive front-tab rule.
                const $qa = $('#webinarTabs li.wi-live-qa-sidebar a[data-toggle="tab"]').first();
                if ($qa.length) {
                    this.wiCtaUserPickedTabHref = $qa.attr('href') || '';
                }
                this.persistLiveQaSidebarVisibility(true, { front: true });
            });

            $(document).on('change', '#wi-live-master-switch-select', (e) => {
                this.persistMasterSwitchStatus($(e.currentTarget).val());
            });
        }

        setupToggleBarHandler() {
            $('body').on('click.wiCtaHost', '.cta-status-bar', (event) => {
                event.preventDefault();
                const upperBar = $('#cta-controls-bar');
                const icon = $('#sidebarToggleIconU');
                if (!upperBar.length || upperBar.data('wiBarAnimating') === true) {
                    return;
                }

                if (upperBar.hasClass('bar-closed')) {
                    this.openControlBar(upperBar, icon);
                } else {
                    this.closeControlBar(upperBar, icon);
                }
            });
        }

        openControlBar(upperBar, icon) {
            const $bar = upperBar;
            const el = $bar.get(0);
            if (!el) {
                return;
            }
            $bar.stop(true, true).data('wiBarAnimating', true).removeClass('bar-closed').attr('aria-hidden', 'false');
            $bar.css({ height: '', minHeight: '' });
            const targetPx = Math.max(el.scrollHeight, $bar.outerHeight() || 0);
            $bar.css({ height: 0, opacity: 0 });
            $bar.animate(
                { height: targetPx + 'px', opacity: 1 },
                180,
                function () {
                    // Drop inline height so CSS controls natural height (scrollHeight can over-reserve space).
                    $bar.css({ height: '', minHeight: '' }).data('wiBarAnimating', false);
                    if (typeof window.setWebinarPageDimensions === 'function') {
                        window.setWebinarPageDimensions();
                    }
                }
            );

            icon.html(this.getControlBarOpenChevronPath());
            this.persistAdminControlBarClosed(false);
        }

        getAdminCtaBarStorageKey() {
            const webinarId = (this.settings.webinar && this.settings.webinar.id) ||
                (window.WEBINARIGNITION && window.WEBINARIGNITION.webinar && window.WEBINARIGNITION.webinar.id) ||
                $('#webinar-id').val() ||
                '0';
            return 'wi_admin_cta_bar_closed_' + String(webinarId);
        }

        persistAdminControlBarClosed(closed) {
            if ($('#is-user-admin').val() !== '1') {
                return;
            }
            try {
                sessionStorage.setItem(this.getAdminCtaBarStorageKey(), closed ? '1' : '0');
            } catch (err) { }
        }

        getLiveRoomNavigationType() {
            try {
                const nav = performance.getEntriesByType('navigation')[0];
                return nav && nav.type ? nav.type : 'navigate';
            } catch (err) {
                return 'navigate';
            }
        }

        applyInitialAdminControlBarState() {
            if (this.isEvergreenHostHeaderTools() || $('#is-user-admin').val() !== '1') {
                return;
            }
            const storageKey = this.getAdminCtaBarStorageKey();
            const navType = this.getLiveRoomNavigationType();
            let saved = null;
            try {
                saved = sessionStorage.getItem(storageKey);
            } catch (err) { }
            let closed = false;
            if (navType === 'navigate') {
                try {
                    sessionStorage.removeItem(storageKey);
                } catch (err) { }
                closed = false;
            } else if (navType === 'reload' && saved !== null) {
                closed = saved === '1';
            } else if (saved === '1') {
                closed = true;
            }
            if (closed) {
                this.setAdminControlBarClosedImmediate();
            } else {
                this.setAdminControlBarOpenImmediate();
            }
        }

        setAdminControlBarOpenImmediate() {
            if ($('#is-user-admin').val() !== '1') {
                return;
            }
            const $bar = $('#cta-controls-bar');
            const $icon = $('#sidebarToggleIconU');
            if (!$bar.length) {
                return;
            }
            $bar.stop(true, true).removeClass('bar-closed').attr('aria-hidden', 'false');
            $bar.css({ height: '', minHeight: '', opacity: '' }).data('wiBarAnimating', false);
            if ($icon.length) {
                $icon.html(this.getControlBarOpenChevronPath());
            }
            if (typeof window.setWebinarPageDimensions === 'function') {
                window.setWebinarPageDimensions();
            }
        }

        setAdminControlBarClosedImmediate() {
            if ($('#is-user-admin').val() !== '1') {
                return;
            }
            const $bar = $('#cta-controls-bar');
            const $icon = $('#sidebarToggleIconU');
            if (!$bar.length) {
                return;
            }
            $bar.stop(true, true).addClass('bar-closed').attr('aria-hidden', 'true');
            $bar.css({ height: '', minHeight: '', opacity: '' }).data('wiBarAnimating', false);
            if ($icon.length) {
                $icon.html(this.getControlBarClosedChevronPath());
            }
            if (typeof window.setWebinarPageDimensions === 'function') {
                window.setWebinarPageDimensions();
            }
        }

        getControlBarOpenChevronPath() {
            return '<path d="M484.136 328.473 264.988 109.329c-5.064-5.064-11.816-7.844-19.172-7.844-7.208 0-13.964 2.78-19.02 7.844L7.852 328.265C2.788 333.333 0 340.089 0 347.297s2.784 13.968 7.852 19.032l16.124 16.124c5.064 5.064 11.824 7.86 19.032 7.86s13.964-2.796 19.032-7.86l183.852-183.852 184.056 184.064c5.064 5.06 11.82 7.852 19.032 7.852 7.208 0 13.96-2.792 19.028-7.852l16.128-16.132c10.488-10.492 10.488-27.568 0-38.06z" fill="#000000" opacity="1" data-original="#000000" class=""></path>';
        }

        getControlBarClosedChevronPath() {
            return '<path d="M225.923 354.706c-8.098 0-16.195-3.092-22.369-9.263L9.27 151.157c-12.359-12.359-12.359-32.397 0-44.751 12.354-12.354 32.388-12.354 44.748 0l171.905 171.915 171.906-171.909c12.359-12.354 32.391-12.354 44.744 0 12.365 12.354 12.365 32.392 0 44.751L248.292 345.449c-6.177 6.172-14.274 9.257-22.369 9.257z" fill="#000000" opacity="1" data-original="#000000" class=""></path>';
        }

        closeControlBar(upperBar, icon) {
            const $bar = upperBar;
            $bar.stop(true, true).data('wiBarAnimating', true);
            const startHeight = $bar.outerHeight() || $bar.get(0)?.scrollHeight || 0;
            $bar.css({ height: startHeight + 'px', opacity: 1 });
            $bar.animate(
                { height: '0px', opacity: 0 },
                180,
                function () {
                    $bar.addClass('bar-closed').attr('aria-hidden', 'true');
                    $bar.css({ height: '', minHeight: '' }).data('wiBarAnimating', false);
                    if (typeof window.setWebinarPageDimensions === 'function') {
                        window.setWebinarPageDimensions();
                    }
                }
            );

            icon.html(this.getControlBarClosedChevronPath());
            this.persistAdminControlBarClosed(true);
        }

        scheduleOverlayLayoutRefresh() {
            this.preserveOverlayIframesOnSidebarToggle();
            if (this.overlayLayoutRaf && window.cancelAnimationFrame) {
                window.cancelAnimationFrame(this.overlayLayoutRaf);
            }
            if (!window.requestAnimationFrame) {
                if (typeof window.setWebinarPageDimensions === 'function') {
                    window.setWebinarPageDimensions();
                }
                return;
            }
            this.overlayLayoutRaf = window.requestAnimationFrame(() => {
                this.overlayLayoutRaf = window.requestAnimationFrame(() => {
                    this.overlayLayoutRaf = null;
                    if (typeof window.setWebinarPageDimensions === 'function') {
                        window.setWebinarPageDimensions();
                    }
                    if (typeof window.syncLiveOverlayCtaIframeHeights === 'function') {
                        window.syncLiveOverlayCtaIframeHeights();
                    }
                });
            });
        }

        applyIframeVersion(containerSelector, version, options) {
            options = options || {};
            try {
                if (!version) return;
                var $container = $(containerSelector);
                if (!$container || !$container.length) return;
                if (options.reason !== 'explicit-reload' && options.reason !== 'content-replace' && this.isContainerLoadedStable($container)) {
                    this.ctaTrace({ phase: 'apply', source: 'applyIframeVersion', action: 'version-skip-stable', stable: true });
                    return;
                }
                var needsClear = false;
                $container.find('iframe').each(function () {
                    var $iframe = $(this);
                    var src = $iframe.attr('data-wi-lazy-src') || $iframe.attr('src') || '';
                    if (!src) return;
                    var newSrc = src.replace(/[?&]wi_ver=[^&]*/, '');
                    var hasQuery = newSrc.indexOf('?') !== -1;
                    newSrc += (hasQuery ? '&' : '?') + 'wi_ver=' + encodeURIComponent(version);
                    if (newSrc !== src) {
                        needsClear = true;
                    }
                });
                if (needsClear) {
                    clearCtaIframeMounted($container);
                }
                if (this.shouldLazyDeferCtaContainer($container)) {
                    $container.find('iframe').each(function () {
                        var $iframe = $(this);
                        var src = $iframe.attr('data-wi-lazy-src') || $iframe.attr('src') || '';
                        if (!src) return;
                        var newSrc = src.replace(/[?&]wi_ver=[^&]*/, '');
                        var hasQuery = newSrc.indexOf('?') !== -1;
                        newSrc += (hasQuery ? '&' : '?') + 'wi_ver=' + encodeURIComponent(version);
                        if (newSrc !== src) {
                            wiResetCtaIframeLoaded($container);
                            $iframe.attr('data-wi-lazy-src', newSrc).removeAttr('src');
                        }
                    });
                    return;
                }
                $container.find('iframe').each(function () {
                    var $iframe = $(this);
                    var src = $iframe.attr('src') || $iframe.attr('data-wi-lazy-src') || '';
                    if (!src) return;
                    var newSrc = src.replace(/[?&]wi_ver=[^&]*/, '');
                    var hasQuery = newSrc.indexOf('?') !== -1;
                    newSrc += (hasQuery ? '&' : '?') + 'wi_ver=' + encodeURIComponent(version);
                    if (newSrc !== src) {
                        wiResetCtaIframeLoaded($container);
                        if ($iframe.attr('data-wi-lazy-src') && !$iframe.attr('src')) {
                            $iframe.attr('data-wi-lazy-src', newSrc);
                        } else {
                            $iframe.attr('src', newSrc);
                        }
                    }
                });
            } catch (err) { }
        }
        setupConsoleIconHandler() {
            const consoleTitle = this.getConsoleIconTitle();
            $('.console-icon-air').attr('title', consoleTitle).attr('aria-label', consoleTitle);
            // Fallback only. When console_url is present the icon is a real <a href>
            // built server-side by wi_get_console_url(), which names the campaign.
            // The old handler dropped the whole query string, so on a room URL like
            // /?page_id=780&wi_id=22 nothing was left to identify the webinar and
            // the console request fell through to the start page.
            $('body').on('click.wiCtaHost', 'div.console-icon-air', (e) => {
                e.preventDefault();
                const search = window.location.search;
                const consoleUrl = window.location.origin + window.location.pathname
                    + search + (search ? '&' : '?') + 'console=1#/dashboard';
                window.open(consoleUrl, '_blank');
            });
        }

        getConsoleIconTitle() {
            const fabs = (window.WEBINARIGNITION && window.WEBINARIGNITION.wi_live_admin_fabs) || {};
            return fabs.console_label
                || (window.WEBINARIGNITION?.hostTranslations?.live_console_icon_title)
                || window.WEBINARIGNITION?.translations?.live_console_icon_title
                || 'Console: Participant, CTAs, Questions';
        }

        buildConsoleIconHtml() {
            const fabs = (window.WEBINARIGNITION && window.WEBINARIGNITION.wi_live_admin_fabs) || {};
            const title = wiEscapeHtmlAttr(this.getConsoleIconTitle());
            const letter = '<span class="wi-console-icon-letter" aria-hidden="true">C</span>';
            if (fabs.console_url) {
                return `<a class="down-icon console-icon-air" href="${fabs.console_url}" target="_blank" rel="noopener noreferrer" title="${title}" aria-label="${title}">${letter}</a>`;
            }
            return `<div class="down-icon console-icon-air" title="${title}" aria-label="${title}">${letter}</div>`;
        }

        buildLiveAdminFabIconsHtml() {
            const fabs = (window.WEBINARIGNITION && window.WEBINARIGNITION.wi_live_admin_fabs) || {};
            const paletteSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="13.5" cy="6.5" r=".5" fill="currentColor" stroke="none"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor" stroke="none"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor" stroke="none"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor" stroke="none"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/></svg>';
            const gearSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>';
            let html = '';
            if (fabs.styles_url) {
                const lbl = wiEscapeHtmlAttr(fabs.styles_label || 'Styles');
                html += `<a class="down-icon wi-live-admin-fab wi-live-admin-fab--styles" href="${fabs.styles_url}" target="_blank" rel="noopener noreferrer" title="${lbl}" aria-label="${lbl}">${paletteSvg}</a>`;
            }
            if (fabs.settings_url) {
                const lbl = wiEscapeHtmlAttr(fabs.settings_label || 'Settings');
                html += `<a class="down-icon wi-live-admin-fab wi-live-admin-fab--settings" href="${fabs.settings_url}" target="_blank" rel="noopener noreferrer" title="${lbl}" aria-label="${lbl}">${gearSvg}</a>`;
            }
            return html;
        }

        /**
         * Round (T) button for the room's floating icon cluster: the one opener/closer of the host
         * teleprompter strip (#prompterTab). Rendered ONLY where that strip actually exists, i.e.
         * under the same server-side gate (host + live + interactive), so the button can never
         * appear without a panel and never click into nothing.
         */
        buildPrompterFabHtml() {
            if (!document.getElementById('prompterTab')) {
                return '';
            }
            const label = wiEscapeHtmlAttr(wiHostTranslations().teleprompter_icon_title || 'Teleprompter');
            return `<button type="button" class="down-icon wi-prompter-fab" id="wiPrompterFab" aria-expanded="false" aria-controls="wiPrompterRoomBody" title="${label}" aria-label="${label}"><span class="wi-prompter-icon-letter" aria-hidden="true">T</span></button>`;
        }

        /**
         * The (T) button only dispatches; the strip's own inline script owns open/close state.
         * Delegated, so it is bound no matter when the cluster is built.
         */
        setupPrompterFabHandler() {
            if (!document.getElementById('prompterTab')) {
                return;
            }
            const sync = (open) => {
                $('.wi-prompter-fab').attr('aria-expanded', open ? 'true' : 'false');
            };
            $('body')
                .off('click.wiPrompterFab', '.wi-prompter-fab')
                .on('click.wiPrompterFab', '.wi-prompter-fab', (e) => {
                    e.preventDefault();
                    const body = document.getElementById('wiPrompterRoomBody');
                    const open = !!(body && !body.hidden);
                    window.dispatchEvent(new Event(open ? 'wi:prompter:close' : 'wi:prompter:open'));
                    sync(!open);
                });
            $(window)
                .off('wi:prompter:open.wiPrompterFab')
                .on('wi:prompter:open.wiPrompterFab', () => sync(true))
                .off('wi:prompter:close.wiPrompterFab')
                .on('wi:prompter:close.wiPrompterFab', () => sync(false));
        }


        bindPremiumBadgeHandler() {
            $(document).on('click.wiCtaHost', '[id^="premium-badge-"]', function () {
                if (typeof WebinarCTAManager !== 'undefined' && WebinarCTAManager.showPremiumUpgradeMessage) {
                    WebinarCTAManager.showPremiumUpgradeMessage();
                } else {
                    alert(window.WEBINARIGNITION?.translations?.multiple_cta_premium_message || 'Multiple CTA controls are available in Premium version. Upgrade to unlock all CTA features.');
                }
            });
        }


        isLocalToggleFresh(ctaId) {
            const key = String(ctaId);
            if (this.pendingCtaStates[key]) {
                return true;
            }
            if (this.pendingCtaGraceUntil[key] && Date.now() < this.pendingCtaGraceUntil[key]) {
                return true;
            }
            if (this.recentLocalToggleAt[key] && (Date.now() - this.recentLocalToggleAt[key]) < this.ctaToggleGraceMs) {
                return true;
            }
            return false;
        }

        isAnyLocalToggleFresh() {
            const keys = new Set([
                ...Object.keys(this.pendingCtaStates || {}),
                ...Object.keys(this.pendingCtaGraceUntil || {}),
                ...Object.keys(this.recentLocalToggleAt || {}),
            ]);
            for (const key of keys) {
                if (this.isLocalToggleFresh(key)) {
                    return true;
                }
            }
            return false;
        }

        getCtaToggleUiState(ctaId) {
            const key = String(ctaId);
            const toggleBtn = $(`.cta-toggle[data-cta-id="${ctaId}"] .toggle-btn`);
            if (toggleBtn.length) {
                return toggleBtn.attr('data-status') || (toggleBtn.hasClass('active') ? 'on' : 'off');
            }
            if (window.liveCtas && window.liveCtas[key] && window.liveCtas[key].air_toggle) {
                return window.liveCtas[key].air_toggle === 'on' ? 'on' : 'off';
            }
            return null;
        }

        shouldApplyRemoteAirToggle(ctaId, options, remoteState) {
            options = options || {};
            const key = String(ctaId);
            const remote = remoteState === 'on' ? 'on' : 'off';
            if (this.pendingCtaStates[key]) {
                return false;
            }
            if (this.pendingCtaGraceUntil[key] && Date.now() < this.pendingCtaGraceUntil[key]) {
                return false;
            }
            if (this.isLocalToggleFresh(key)) {
                return false;
            }
            if (!this.isAdminLiveRoom()) {
                return true;
            }
            const uiState = this.getCtaToggleUiState(ctaId);
            if (uiState && uiState === remote) {
                return false;
            }
            const pollRev = options.toggle_revision ? parseInt(options.toggle_revision, 10) : 0;
            const localRev = this.localToggleRevision[key] || this.lastKnownToggleRevision || 0;
            if (options.source === 'poll' || options.source === 'socket') {
                if (localRev && pollRev && pollRev <= localRev) {
                    return false;
                }
            }
            return true;
        }

        shouldIgnorePollToggleForCta(ctaId, pollRevision, pollState) {
            const key = String(ctaId);
            if (!this.isLocalToggleFresh(key)) {
                return false;
            }
            const localRev = this.localToggleRevision[key] || this.lastKnownToggleRevision || 0;
            if (pollRevision && localRev && pollRevision < localRev) {
                return true;
            }
            const localState = window.liveCtas && window.liveCtas[key] ? window.liveCtas[key].air_toggle : null;
            if (localState && pollState && localState !== pollState) {
                return true;
            }
            return true;
        }

        mergePollLiveCtasForFreshToggles(liveCtas) {
            if (!liveCtas || typeof liveCtas !== 'object') {
                return liveCtas;
            }
            const merged = Object.assign({}, liveCtas);
            for (const ctaId in merged) {
                if (!Object.prototype.hasOwnProperty.call(merged, ctaId)) {
                    continue;
                }
                if (!this.isLocalToggleFresh(ctaId)) {
                    continue;
                }
                if (window.liveCtas && window.liveCtas[ctaId] && window.liveCtas[ctaId].air_toggle) {
                    merged[ctaId] = Object.assign({}, merged[ctaId], {
                        air_toggle: window.liveCtas[ctaId].air_toggle,
                    });
                }
            }
            return merged;
        }

        getCtaControlsSignature(liveCtas) {
            const ids = Object.keys(liveCtas || {}).sort();
            return ids.map((id) => {
                const c = liveCtas[id] || {};
                return id + ':' + (c.cta_position || '') + ':' + (c.tab_text || '');
            }).join('|');
        }

        shouldFullRebuildCtaControls(liveCtas, options) {
            options = options || {};
            if ((options.source === 'poll' || options.source === 'socket') && this.isAnyLocalToggleFresh()) {
                return false;
            }
            const sig = this.getCtaControlsSignature(liveCtas);
            if (sig === this.ctaControlsSignature) {
                return false;
            }
            this.ctaControlsSignature = sig;
            return true;
        }

        syncCtaBarFromRemote(liveCtas, options) {
            options = options || {};
            if (liveCtas && typeof liveCtas === 'object') {
                window.liveCtas = window.liveCtas || {};
                Object.assign(window.liveCtas, liveCtas);
            }
            if (this.shouldFullRebuildCtaControls(liveCtas, options)) {
                this.updateCTAControls(liveCtas);
                return;
            }
            for (const ctaId in liveCtas) {
                if (!Object.prototype.hasOwnProperty.call(liveCtas, ctaId)) {
                    continue;
                }
                if (!this.shouldApplyRemoteAirToggle(ctaId, options, liveCtas[ctaId].air_toggle)) {
                    continue;
                }
                this.applyCtaBarState(ctaId, liveCtas[ctaId].air_toggle, { syncOverlay: false, source: options.source || 'remote' });
            }
        }

        applyCtaBarState(ctaId, newState, options) {
            options = options || {};
            const state = newState === 'on' ? 'on' : 'off';
            const toggleBtn = $(`.cta-toggle[data-cta-id="${ctaId}"] .toggle-btn`);
            const ctaToggle = toggleBtn.closest('.cta-toggle');
            const hideShowBtn = ctaToggle.find('.hide-show-cta-btn');
            const isActive = state === 'on';
            if (toggleBtn.length) {
                toggleBtn.toggleClass('active', isActive);
                toggleBtn.attr('data-status', state);
                toggleBtn.css('background', isActive ? 'rgba(76,175,80,0.5)' : 'rgba(244,67,54,0.5)');
            }
            if (hideShowBtn.length) {
                this.updateHideShowButtonIcon(hideShowBtn, isActive);
            }
            if (window.liveCtas && window.liveCtas[ctaId]) {
                window.liveCtas[ctaId].air_toggle = state;
            }
            if (options.syncOverlay === false) {
                return;
            }
            const liveCta = window.liveCtas && window.liveCtas[ctaId];
            const position = liveCta && liveCta.cta_position ? String(liveCta.cta_position) : '';
            if (position === 'overlay') {
                if (state === 'on') {
                    this.showOverlayCTA(ctaId, { focus: true, force: true });
                } else {
                    this.hideOverlayCTA(ctaId);
                }
                return;
            }
            if (position === 'outer') {
                if (state === 'on') {
                    if (this.outerCtaDomExists(ctaId)) {
                        this.showOuterCTA(ctaId);
                    } else if (liveCta) {
                        this.buildCtaDomFromSeedIfMissing(ctaId, Object.assign({}, liveCta, { air_toggle: 'on' }));
                        this.showOuterCTA(ctaId);
                    }
                } else if (this.outerCtaDomExists(ctaId)) {
                    this.hideOuterCTA(ctaId);
                }
                return;
            }
            if (state === 'on') {
                if ($(`#overlayCta${ctaId}`).length) {
                    this.showOverlayCTA(ctaId, { focus: true, force: true });
                } else if (this.outerCtaDomExists(ctaId)) {
                    this.showOuterCTA(ctaId);
                } else if (window.liveCtas && window.liveCtas[ctaId] && window.liveCtas[ctaId].cta_position !== 'overlay') {
                    this.buildCtaDomFromSeedIfMissing(ctaId, Object.assign({}, window.liveCtas[ctaId], { air_toggle: 'on' }));
                    this.showOuterCTA(ctaId);
                }
            } else {
                if ($(`#overlayCta${ctaId}`).length) {
                    this.hideOverlayCTA(ctaId);
                } else if (this.outerCtaDomExists(ctaId)) {
                    this.hideOuterCTA(ctaId);
                }
            }
        }

        setupToggleButtonHandler() {
            $(document).on('click.wiCtaHost', '.toggle-btn', (e) => {
                e.preventDefault();
                e.stopImmediatePropagation();
                const button = $(e.target).closest('.toggle-btn');
                if (button.is('#wi-live-qa-toggle-btn') || button.closest('[data-wi-qa-toggle-wrap="1"]').length) {
                    return;
                }
                const ctaId = button.closest('.cta-toggle').data('cta-id');
                if (ctaId === undefined || ctaId === null || ctaId === '') {
                    return;
                }
                if (!this.settings.isPremium && ctaId !== 1) {
                    this.showPremiumUpgradeMessage();
                    return;
                }
                const currentStatus = this.getCtaToggleUiState(ctaId) || 'off';
                const newState = currentStatus === 'on' ? 'off' : 'on';
                this.updateCTAState(ctaId, newState, button);
            });

            $(document).on('click.wiCtaHost', '.hide-show-cta-btn', (e) => {
                e.preventDefault();
                e.stopImmediatePropagation();
                const button = $(e.target).closest('.hide-show-cta-btn');
                const ctaToggle = button.closest('.cta-toggle');
                const toggleBtn = ctaToggle.find('.toggle-btn');
                const ctaId = ctaToggle.data('cta-id');
                if (ctaToggle.closest('[data-wi-qa-status-wrap="1"]').length || ctaId === undefined || ctaId === null || ctaId === '') {
                    return;
                }
                if (!this.settings.isPremium && ctaId !== 1) {
                    this.showPremiumUpgradeMessage();
                    return;
                }
                const currentStatus = this.getCtaToggleUiState(ctaId) || 'off';
                const newState = currentStatus === 'on' ? 'off' : 'on';
                this.updateCTAState(ctaId, newState, toggleBtn);
            });
        }

        setupReloadIframeHandler() {
            $(document).on('click.wiCtaHost', '.cta-reload-btn', async (e) => {
                e.preventDefault();
                const button = $(e.target).closest('.cta-reload-btn');
                const ctaToggle = button.closest('.cta-toggle');
                const ctaId = ctaToggle.data('cta-id');
                const reloadKey = String(ctaId || '');

                // Check if user is premium and this is not first CTA
                if (!this.settings.isPremium && ctaId !== 1) {
                    this.showPremiumUpgradeMessage();
                    return;
                }

                if (!ctaId || this.reloadingCtas[reloadKey]) {
                    return;
                }

                // Ja/Nein-Warnung VOR dem Reload (Tobias 2026-10-02): Ein Reload der Angebots-Anzeige
                // leert bei allen Teilnehmern im Raum den Warenkorb. Abbrechen lässt alles unberührt —
                // kein reloadingCtas, kein ctaTrace, kein AJAX/Socket, der Knopf bleibt im Normalzustand.
                // Die Abfrage kommt immer, unabhängig von live/evergreen oder Teilnehmerzahl.
                const reloadConfirmed = await this.confirmCtaReload();
                if (!reloadConfirmed) {
                    return;
                }

                this.ctaTrace({ phase: 'emit', source: 'reload-btn', ctaId: reloadKey, action: 'explicit-reload' });
                this.reloadingCtas[reloadKey] = true;
                button.prop('disabled', true).attr('aria-busy', 'true');
                const reloadLiveCta = window.liveCtas && window.liveCtas[reloadKey] ? window.liveCtas[reloadKey] : null;
                const reloadPosition = reloadLiveCta && reloadLiveCta.cta_position ? String(reloadLiveCta.cta_position) : '';
                const $overlayCopyReload = $(`#orderBTNCopy${ctaId}`);
                const $sidebarCopyReload = $(`#tab-new-tab-content${ctaId} .orderBTNCopy`);
                if (reloadPosition === 'overlay' || ($overlayCopyReload.length && reloadPosition !== 'outer')) {
                    clearCtaIframeMounted($overlayCopyReload);
                    wiResetCtaIframeLoaded($overlayCopyReload);
                } else if (reloadPosition === 'outer' || $sidebarCopyReload.length) {
                    clearCtaIframeMounted($sidebarCopyReload);
                    wiResetCtaIframeLoaded($sidebarCopyReload);
                } else if ($overlayCopyReload.length) {
                    clearCtaIframeMounted($overlayCopyReload);
                    wiResetCtaIframeLoaded($overlayCopyReload);
                }

                const finishReload = () => {
                    delete this.reloadingCtas[reloadKey];
                    button.prop('disabled', false).removeAttr('aria-busy');
                    this.scheduleOverlayLayoutRefresh();
                };

                const applyVersionOnce = (ver, ctaPosition) => {
                    if (!ver) {
                        return;
                    }
                    const overlayCTA = $(`#overlayCta${ctaId}`);
                    const sidebarCTA = $(`#tab-new-tab-content${ctaId}`);

                    // Keep current participant/admin visibility state. Reload should refresh content, not force-show a hidden overlay.
                    if (overlayCTA.length) {
                        this.applyIframeVersion(`#orderBTNCopy${ctaId}`, ver, { reason: 'explicit-reload' });
                        this.fixCtaIframePlaceholderSrc($(`#orderBTNCopy${ctaId}`), { reason: 'explicit-reload' });
                        if (window.liveCtas && window.liveCtas[ctaId] && window.liveCtas[ctaId].air_toggle === 'on') {
                            this.scheduleOverlayCtaFocus(ctaId);
                        }
                    }
                    if (sidebarCTA.length && (!ctaPosition || ctaPosition === 'outer')) {
                        this.applyIframeVersion(`#tab-new-tab-content${ctaId} .orderBTNCopy`, ver, { reason: 'explicit-reload' });
                        this.fixCtaIframePlaceholderSrc($(`#tab-new-tab-content${ctaId} .orderBTNCopy`), { reason: 'explicit-reload' });
                        this.activateSidebarCTATab(ctaId, { force: true });
                    }
                    if (window.liveCtas && window.liveCtas[ctaId]) {
                        window.liveCtas[ctaId].iframe_ver = ver;
                    }
                };

                // Bump server-side version once. Other clients pick this up via polling; the current admin tab updates once here.
                try {
                    $.ajax({
                        url: ajaxurl,
                        method: 'POST',
                        dataType: 'json',
                        data: {
                            action: 'webinarignition_bump_cta_version',
                            security: this.settings.nonce,
                            id: this.settings.webinar.id,
                            cta_id: ctaId
                        }
                    }).done((resp) => {
                        if (resp && resp.success && resp.data) {
                            applyVersionOnce(resp.data.iframe_ver, resp.data.cta_position);
                        }
                    }).always(() => {
                        window.setTimeout(finishReload, 250);
                    });
                } catch (err) {
                    console.error('Error bumping CTA version:', err);
                    finishReload();
                }
            });
        }

        // Ja/Nein-Bestätigung vor dem CTA-Reload. Der Reload leert bei allen Teilnehmern im Raum den
        // Warenkorb, deshalb fragt der Knopf immer nach — unabhängig davon, ob live oder nicht.
        // "Cancel" ist vorausgewählt und löst nichts aus; erst "Reload" lässt den bestehenden
        // Reload-Code ab dem ctaTrace laufen. Eigener Dialog im Stil der übrigen Host-Dialoge
        // (showPremiumUpgradeMessage), weil window.confirm den Standard-Knopf nicht steuern kann.
        // Labels über wiHostTranslations() wie die anderen Host-Texte, Englisch als Fallback.
        confirmCtaReload() {
            return new Promise((resolve) => {
                if (document.getElementById('wi-cta-reload-confirm')) {
                    resolve(false);
                    return;
                }

                const t = wiHostTranslations();
                const $wrap = $('<div>', { id: 'wi-cta-reload-confirm' });
                const $overlay = $('<div>', { id: 'wi-cta-reload-confirm-overlay' }).css({
                    position: 'fixed',
                    top: 0,
                    left: 0,
                    width: '100%',
                    height: '100%',
                    background: 'rgba(0,0,0,0.5)',
                    zIndex: 99999
                });
                const $dialog = $('<div>', {
                    role: 'dialog',
                    'aria-modal': 'true',
                    'aria-labelledby': 'wi-cta-reload-confirm-title'
                }).css({
                    position: 'fixed',
                    top: '50%',
                    left: '50%',
                    transform: 'translate(-50%, -50%)',
                    background: '#fff',
                    padding: '24px',
                    borderRadius: '10px',
                    boxShadow: '0 10px 30px rgba(0,0,0,0.3)',
                    zIndex: 100000,
                    maxWidth: '420px',
                    width: 'calc(100% - 40px)',
                    textAlign: 'center'
                });
                const $title = $('<h3>', { id: 'wi-cta-reload-confirm-title' })
                    .text(t.cta_reload_confirm_title || 'Reload the offer display?')
                    .css({ margin: '0 0 12px 0', color: '#333' });
                const $body = $('<p>')
                    .text(t.cta_reload_confirm_body || 'The cart contents of every participant in the room will be deleted. Anything they have already entered is lost as well.')
                    .css({ margin: '0 0 20px 0', color: '#666', lineHeight: '1.5' });
                const $actions = $('<div>').css({ display: 'flex', gap: '10px', justifyContent: 'center' });
                const $cancel = $('<button>', { type: 'button', 'data-action': 'cancel' })
                    .text(t.cta_reload_confirm_cancel || 'Cancel')
                    .css({ background: '#f0f0f0', color: '#333', padding: '10px 20px', border: '1px solid rgba(0,0,0,0.2)', borderRadius: '5px', cursor: 'pointer' });
                const $confirm = $('<button>', { type: 'button', 'data-action': 'confirm' })
                    .text(t.cta_reload_confirm_ok || 'Reload')
                    .css({ background: '#e64f1d', color: '#fff', padding: '10px 20px', border: 'none', borderRadius: '5px', cursor: 'pointer' });

                let settled = false;
                const close = (result) => {
                    if (settled) {
                        return;
                    }
                    settled = true;
                    $(document).off('keydown.wiCtaReloadConfirm');
                    $wrap.remove();
                    resolve(result);
                };

                $cancel.on('click', () => close(false));
                $confirm.on('click', () => close(true));
                $overlay.on('click', () => close(false));
                $(document).on('keydown.wiCtaReloadConfirm', (ev) => {
                    if (ev.key === 'Escape' || ev.keyCode === 27) {
                        close(false);
                    }
                });

                $actions.append($cancel, $confirm);
                $dialog.append($title, $body, $actions);
                $wrap.append($overlay, $dialog);
                $('body').append($wrap);

                // Abbrechen ist der Standard: der Fokus liegt auf "Cancel", Enter bricht damit ab.
                $cancel.trigger('focus');
            });
        }

        updateCTAState(ctaId, newState, button) {
            const pendingKey = String(ctaId);
            const targetState = newState === 'on' ? 'on' : 'off';
            if (this.pendingCtaStates[pendingKey]) {
                return;
            }
            const currentState = this.getCtaToggleUiState(ctaId);
            if (currentState && currentState === targetState) {
                return;
            }
            if (window.liveCtas && window.liveCtas[pendingKey] && window.liveCtas[pendingKey].air_toggle === targetState) {
                return;
            }
            this.ctaTrace({ phase: 'emit', source: 'local-toggle', ctaId: pendingKey, action: 'updateCTAState', state: targetState });
            this.pendingCtaStates[pendingKey] = true;
            this.recentLocalToggleAt[pendingKey] = Date.now();
            this.pendingCtaGraceUntil[pendingKey] = Date.now() + this.ctaToggleGraceMs;
            const $button = button && button.jquery ? button : $(button);
            const ctaToggle = $button.closest('.cta-toggle');
            const $relatedButtons = ctaToggle.find('.toggle-btn, .hide-show-cta-btn');
            $relatedButtons.prop('disabled', true).attr('aria-busy', 'true');

            $.ajax({
                url: ajaxurl,
                method: 'POST',
                data: {
                    action: 'webinarignition_update_cta_state',
                    id: this.settings.webinar.id,
                    cta_id: ctaId,
                    new_state: newState,
                    security: this.settings.nonce,
                    client_id: this.ctaClientId
                },
                success: (response) => {
                    if (response.success) {
                        const rev = response.data && response.data.toggle_revision ? parseInt(response.data.toggle_revision, 10) : 0;
                        if (rev) {
                            this.lastKnownToggleRevision = rev;
                            this.localToggleRevision[pendingKey] = rev;
                        }
                        this.recentLocalToggleAt[pendingKey] = Date.now();
                        this.pendingCtaGraceUntil[pendingKey] = Date.now() + this.ctaToggleGraceMs;
                        this.applyCtaBarState(ctaId, newState, { syncOverlay: true, source: 'local' });
                        /* The content now comes through the ONE door: the relay push. The answer to
                         * this click carries no CTA state any more (Tobias 2026-11-12), so the tab
                         * that clicked cannot build an empty tab out of raw rows. When the push for
                         * this revision does not arrive within 5 s, the room says so to the host
                         * instead of staying silently blank. An offer that was off at page load is
                         * built from the push too, because the push carries that row. */
                        this.expectCtaPush(ctaId, rev);
                        if (newState === 'on') {
                            this.scheduleOverlayCtaFocus(ctaId);
                        }
                        setTimeout(() => {
                            this.preserveOverlayIframesOnSidebarToggle();
                            if (typeof window.setWebinarPageDimensions === 'function') {
                                window.setWebinarPageDimensions();
                            }
                        }, 400);
                    } else {
                        delete this.recentLocalToggleAt[pendingKey];
                        delete this.pendingCtaGraceUntil[pendingKey];
                        console.error('Failed to update CTA state:', response.data);
                        if (this.settings.showNotifications) {
                            this.showNotification('Failed to update CTA state', 'error', 3000);
                        }
                    }
                },
                error: (xhr, status, error) => {
                    delete this.recentLocalToggleAt[pendingKey];
                    delete this.pendingCtaGraceUntil[pendingKey];
                    console.error('AJAX error:', error);
                    if (this.settings.showNotifications) {
                        this.showNotification('Network error updating CTA', 'error', 3000);
                    }
                },
                complete: () => {
                    delete this.pendingCtaStates[pendingKey];
                    $relatedButtons.prop('disabled', false).removeAttr('aria-busy');
                }
            });
        }

        updateHideShowButtonIcon(hideShowBtn, isActive) {
            const eyeIcon = `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z" fill="currentColor"/>
            </svg>`;

            const eyeSlashIcon = `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 7c2.76 0 5 2.24 5 5 0 .65-.13 1.26-.36 1.83l2.92 2.92c1.51-1.26 2.7-2.89 3.43-4.75-1.73-4.39-6-7.5-11-7.5-1.4 0-2.74.25-3.98.7l2.17 2.17C10.74 7.13 11.35 7 12 7zM2 4.27l2.28 2.28.46.46C3.08 8.3 1.78 10.02 1 12c1.73 4.39 6 7.5 11 7.5 1.55 0 3.03-.3 4.38-.84l.42.42L19.73 22 21 20.73 3.27 3 2 4.27zM7.53 9.8l1.55 1.55c-.05.21-.08.43-.08.65 0 1.66 1.34 3 3 3 .22 0 .44-.03.65-.08l1.55 1.55c-.67.33-1.41.53-2.2.53-2.76 0-5-2.24-5-5 0-.79.2-1.53.53-2.2zm4.31-.78l3.15 3.15.02-.16c0-1.66-1.34-3-3-3l-.17.01z" fill="currentColor"/>
            </svg>`;

            hideShowBtn.html(isActive ? eyeIcon : eyeSlashIcon);
        }

        getVisibleSidebarTabItems() {
            return $('#webinarTabs li').filter(function () {
                const $li = $(this);
                if ($li.hasClass('wi-qa-tab-hidden')) {
                    return false;
                }
                if ($li.css('display') === 'none') {
                    return false;
                }
                return true;
            });
        }

        /**
         * Slot number of a sidebar CTA tab element (li or its anchor), or null.
         * JS-family ids are slot based (tab-cta-sidebar-tab<slot>); the legacy
         * server-rendered family is 0-based (wi-cta-<slot-1>-tab).
         */
        ctaSlotFromTabEl(el) {
            const $el = $(el);
            if (!$el.length) {
                return null;
            }
            const ids = [$el.attr('id') || ''];
            const $anchor = $el.is('a') ? $el : $el.find('a[data-toggle="tab"]').first();
            if ($anchor.length) {
                ids.push($anchor.attr('id') || '');
            }
            for (let i = 0; i < ids.length; i++) {
                const id = ids[i];
                if (!id) {
                    continue;
                }
                let m = id.match(/^tab-cta-sidebar-tab(\d+)$/);
                if (m) {
                    return parseInt(m[1], 10);
                }
                m = id.match(/^wi-cta-(\d+)-tab$/);
                if (m) {
                    return parseInt(m[1], 10) + 1;
                }
            }
            return null;
        }

        /**
         * Lowest visible (= switched-on) CTA tab link. Front-tab rule: the lowest active
         * slot owns the sidebar unless someone deliberately picks another tab.
         */
        getLowestActiveCtaTabLink() {
            const self = this;
            let $best = $();
            let bestSlot = null;
            $('#webinarTabs li.wi-cta-tab:visible a[data-toggle="tab"]').each(function () {
                const slot = self.ctaSlotFromTabEl(this);
                if (slot === null) {
                    return;
                }
                if (bestSlot === null || slot < bestSlot) {
                    bestSlot = slot;
                    $best = $(this);
                }
            });
            return $best;
        }

        /**
         * True when a CTA tab itself is the active (front) tab. Used by the passive guard:
         * an active CTA tab must not be stolen (lowest slot wins), while a merely
         * server-rendered active Q&A/custom tab must NOT block the CTA.
         */
        hasActiveVisibleCtaTab() {
            return $('#webinarTabs li.wi-cta-tab:visible a.active').filter(function () {
                return !$(this).closest('li').hasClass('wi-qa-tab-hidden');
            }).length > 0;
        }

        /**
         * The tab the user deliberately picked (real click / Q&A "1." button), if it is
         * still the active, visible tab. An empty set means "no protected user choice".
         */
        getUserPickedActiveTab() {
            if (!this.wiCtaUserPickedTabHref) {
                return $();
            }
            const $link = $(`#webinarTabs a[href="${this.wiCtaUserPickedTabHref}"]`).first();
            if (!$link.length || !$link.hasClass('active')) {
                return $();
            }
            const $li = $link.closest('li');
            if (!$li.length || !$li.is(':visible') || $li.hasClass('wi-qa-tab-hidden')) {
                return $();
            }
            return $link;
        }

        /**
         * Keep the CTA tabs in ascending slot order (slot 1 leftmost). Only CTA tabs are
         * moved; QA/custom tabs keep their place. Replaces the old prepend order, where
         * the most recently created (highest) slot ended up first.
         */
        sortCtaTabsBySlot() {
            const $list = $('#webinarTabs');
            if (!$list.length) {
                return;
            }
            const $ctas = $list.children('li.wi-cta-tab');
            if ($ctas.length < 2) {
                return;
            }
            const self = this;
            const sorted = $ctas.get().sort(function (a, b) {
                const sa = self.ctaSlotFromTabEl(a);
                const sb = self.ctaSlotFromTabEl(b);
                const va = (sa === null) ? Number.MAX_SAFE_INTEGER : sa;
                const vb = (sb === null) ? Number.MAX_SAFE_INTEGER : sb;
                return va - vb;
            });
            const $anchor = $list.children('li').filter(function () {
                return !$(this).hasClass('wi-cta-tab');
            }).first();
            if ($anchor.length) {
                $anchor.before($(sorted));
            } else {
                $list.append($(sorted));
            }
        }

        /**
         * Consume a "bring this CTA to front" wish that arrived over the socket
         * (host toggled a CTA on). Runs AFTER the passive apply so the explicit
         * activation is not swallowed by wiCtaPassiveApply.
         */
        consumePendingFrontCta() {
            const pending = this.wiCtaPendingFrontCtaId;
            if (!pending) {
                return;
            }
            this.wiCtaPendingFrontCtaId = '';
            const resolved = this.resolveOuterCtaTabPane(pending);
            if (!resolved || !resolved.$tab.closest('li').is(':visible')) {
                return;
            }
            this.showOuterCTA(pending);
        }

        resolveOuterCtaTabPane(ctaId) {
            const key = String(ctaId);
            const jsTab = $(`#tab-cta-sidebar-tab${key}`);
            const jsPane = $(`#tab-new-tab-content${key}`);
            if (jsTab.length && jsPane.length) {
                return { $tab: jsTab, $pane: jsPane, scheme: 'js' };
            }
            const phpTab = $(`#wi-cta-${key}-tab`);
            const phpPane = $(`#wi-cta-${key}`);
            if (phpTab.length && phpPane.length) {
                return { $tab: phpTab, $pane: phpPane, scheme: 'php' };
            }
            return null;
        }

        outerCtaDomExists(ctaId) {
            return !!this.resolveOuterCtaTabPane(ctaId);
        }

        hasActiveOuterCtaInSeed() {
            if (this.liveQaSidebarIsVisible()) {
                return true;
            }
            const wi = window.WEBINARIGNITION || {};
            const pools = [window.liveCtas, wi.initial_live_ctas && wi.initial_live_ctas.live_ctas];
            for (let p = 0; p < pools.length; p++) {
                const ctas = pools[p];
                if (!ctas || typeof ctas !== 'object') {
                    continue;
                }
                for (const ctaId in ctas) {
                    if (!Object.prototype.hasOwnProperty.call(ctas, ctaId)) {
                        continue;
                    }
                    const cta = ctas[ctaId];
                    if (cta && cta.air_toggle === 'on' && cta.cta_position !== 'overlay') {
                        return true;
                    }
                }
            }
            return false;
        }

        revealLiveSidebarFromEmpty() {
            const $sidebar = $('#webinarSidebar');
            const $video = $('#webinarVideo');
            const $toggle = $('.sidebar-toggle-container');
            const $host = $('#webinar-content-container-X');
            if (!$sidebar.length || !$video.length || !$toggle.length) {
                return;
            }
            $sidebar.removeClass('wi-hcr-sidebar-empty');
            if ($sidebar[0]) {
                $sidebar[0].style.removeProperty('display');
                $sidebar[0].style.removeProperty('height');
                $sidebar[0].style.removeProperty('min-height');
                $sidebar[0].style.removeProperty('overflow');
            }
            $sidebar.css({ flex: '', maxWidth: '', width: '', paddingLeft: '', paddingRight: '', transform: '', pointerEvents: '' });
            $video.css({ flex: '', maxWidth: '', width: '' });
            if ($host.length) {
                $host.removeClass('wi-evergreen-sidebar-collapsed');
            }
            const participantCollapsed = this.isParticipantSidebarCollapsed();
            if (participantCollapsed) {
                $sidebar.removeClass('wi-col-lg-3');
                $video.removeClass('wi-col-lg-9').addClass('wi-col-lg-12');
                $toggle.addClass('sidebar-visible showOnVideo');
            } else {
                $sidebar.addClass('wi-col-lg-3');
                $video.addClass('wi-col-lg-9').removeClass('wi-col-lg-12');
                $toggle.addClass('sidebar-visible').removeClass('showOnVideo');
            }
            // Erst jetzt ist der Reiter wirklich sichtbar: genau hier scheiterte die Auswahl
            // vorher, und genau hier wird sie nachgeholt (#CTA-Reiter-leer, 2026-11-03).
            this.scheduleSettleVisibleCtaPane('sidebar-revealed');
        }

        clearLiveSidebarEmptyState() {
            const $sidebar = $('#webinarSidebar');
            const $video = $('#webinarVideo');
            const $toggle = $('.sidebar-toggle-container');
            const $host = $('#webinar-content-container-X');
            if (!$sidebar.length) {
                return;
            }
            $video.removeClass('wi-col-lg-9').addClass('wi-col-lg-12');
            $sidebar.removeClass('wi-col-lg-3').addClass('wi-hcr-sidebar-empty');
            $toggle.removeClass('sidebar-visible showOnVideo');
            if ($host.length) {
                $host.removeClass('wi-evergreen-sidebar-collapsed');
            }
            if ($sidebar[0]) {
                $sidebar[0].style.setProperty('display', 'none', 'important');
                $sidebar[0].style.setProperty('height', '0', 'important');
                $sidebar[0].style.setProperty('min-height', '0', 'important');
                $sidebar[0].style.setProperty('overflow', 'hidden', 'important');
            }
            $sidebar.css({ flex: '', maxWidth: '', width: '', paddingLeft: '', paddingRight: '', transform: '', pointerEvents: '' });
            $video.css({ flex: '', maxWidth: '', width: '' });
            $('#webinarSidebar .wi-tab-pane, #webinarTabsContent .wi-tab-pane').each((_, el) => {
                this.hideSidebarTabPaneEl(el);
            });
        }

        ensureParticipantSidebarCollapseFlag() {
            const w = window.WEBINARIGNITION || (window.WEBINARIGNITION = {});
            if (w.wiParticipantSidebarCollapsed !== true && w.wiParticipantSidebarCollapsed !== false) {
                w.wiParticipantSidebarCollapsed = false;
            }
        }

        isParticipantSidebarCollapsed() {
            return !!(window.WEBINARIGNITION && window.WEBINARIGNITION.wiParticipantSidebarCollapsed);
        }

        setParticipantSidebarCollapsed(collapsed) {
            if (!window.WEBINARIGNITION) {
                window.WEBINARIGNITION = {};
            }
            window.WEBINARIGNITION.wiParticipantSidebarCollapsed = !!collapsed;
        }

        hasLiveSidebarSlot() {
            const $sidebar = $('#webinarSidebar');
            if (!$sidebar.length) {
                return false;
            }
            const visibleTabs = this.getVisibleSidebarTabItems().length;
            if (visibleTabs > 0) {
                return true;
            }
            if ($('#webinarTabs').length) {
                return false;
            }
            const seedActive = this.hasActiveOuterCtaInSeed();
            return seedActive;
        }

        scheduleSidebarToggleSync() {
            this.syncSidebarToggleFromVisibleTabs();
            const selfToggle = this;
            setTimeout(function () { selfToggle.syncSidebarToggleFromVisibleTabs(); }, 350);
            setTimeout(function () { selfToggle.syncSidebarToggleFromVisibleTabs(); }, 1500);
        }

        isLiveSidebarCollapsed() {
            const $sidebar = $('#webinarSidebar');
            const $toggle = $('.sidebar-toggle-container');
            if (!$sidebar.length || !$toggle.length) {
                return false;
            }
            return $toggle.hasClass('showOnVideo') || !$sidebar.hasClass('wi-col-lg-3');
        }

        expandLiveSidebarColumns() {
            this.revealLiveSidebarFromEmpty();
        }

        syncSidebarToggleFromVisibleTabs() {
            if (this.shouldDeferSidebarSyncToEvergreenCta()) {
                return;
            }
            const $sidebar = $('#webinarSidebar');
            const $toggle = $('.sidebar-toggle-container');
            const $video = $('#webinarVideo');
            if (!$sidebar.length || !$toggle.length) {
                return;
            }
            const hasSlot = this.hasLiveSidebarSlot();
            const participantCollapsed = this.isParticipantSidebarCollapsed();

            if (!hasSlot) {
                this.clearLiveSidebarEmptyState();
            } else {
                $toggle.addClass('sidebar-visible');
                $sidebar.removeClass('wi-hcr-sidebar-empty');
                if ($sidebar[0]) {
                    $sidebar[0].style.removeProperty('display');
                    $sidebar[0].style.removeProperty('height');
                    $sidebar[0].style.removeProperty('min-height');
                    $sidebar[0].style.removeProperty('overflow');
                }
                $sidebar.css({ flex: '', maxWidth: '', width: '', paddingLeft: '', paddingRight: '', transform: '', pointerEvents: '' });
                $video.css({ flex: '', maxWidth: '', width: '' });
                if (participantCollapsed) {
                    $sidebar.removeClass('wi-col-lg-3');
                    $video.removeClass('wi-col-lg-9').addClass('wi-col-lg-12');
                    $toggle.addClass('showOnVideo');
                } else {
                    $sidebar.addClass('wi-col-lg-3');
                    $video.addClass('wi-col-lg-9').removeClass('wi-col-lg-12');
                    $toggle.removeClass('showOnVideo');
                }
            }
            this.syncSidebarToggleArrowState();
        }

        syncSidebarToggleArrowState() {
            const sidebar = $('#webinarSidebar');
            const icon = $('#sidebarToggleIcon');
            const toggleContainer = $('.sidebar-toggle-container');

            if (!sidebar.length || !icon.length || !toggleContainer.length) {
                return;
            }

            // D3 — the toggle's aria-expanded mirrors the state the arrow is drawn from
            // (`wi-col-lg-3` = expanded). Written BEFORE the early return below, so a sidebar that
            // is hidden/empty reports false instead of a stale "true". Same rule in
            // inc/lp/js/webinar-modern-a312.js and inc/lp/js/webinar-cta.js — all three read the
            // live DOM, none owns state.
            toggleContainer.each(function () {
                const open = sidebar.hasClass('wi-col-lg-3')
                    && !$(this).hasClass('showOnVideo')
                    && !!(sidebar[0] && sidebar[0].offsetParent !== null);
                $(this).attr('aria-expanded', open ? 'true' : 'false');
            });

            if (!toggleContainer.hasClass('sidebar-visible')) {
                if (typeof window.wiScheduleLiveSidebarToggleEdgeSync === 'function') {
                    window.wiScheduleLiveSidebarToggleEdgeSync();
                } else if (typeof window.wiSyncLiveSidebarToggleEdge === 'function') {
                    window.wiSyncLiveSidebarToggleEdge();
                }
                return;
            }

            if (sidebar.hasClass('wi-col-lg-3')) {
                toggleContainer.removeClass('showOnVideo');
                icon.html('<path d="M9 6L15 12L9 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>');
            } else {
                toggleContainer.addClass('showOnVideo');
                icon.html('<path d="M15 6L9.21261 11.7874V11.7874C9.09519 11.9048 9.09519 12.0952 9.21261 12.2126V12.2126L15 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>');
            }
            if (typeof window.wiScheduleLiveSidebarToggleEdgeSync === 'function') {
                window.wiScheduleLiveSidebarToggleEdgeSync();
            } else if (typeof window.wiSyncLiveSidebarToggleEdge === 'function') {
                window.wiSyncLiveSidebarToggleEdge();
            }
        }

        showPremiumUpgradeMessage() {
            const upgradeUrl = window.WEBINARIGNITION?.upgrade_url || '/wp-admin/admin.php?page=webinarignition-dashboard-pricing';
            const message = `
                <div style="position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); 
                     background: white; padding: 30px; border-radius: 10px; box-shadow: 0 10px 30px rgba(0,0,0,0.3); 
                     z-index: 10000; max-width: 400px; text-align: center;" id="premium-modal">
                    <h3 style="margin: 0 0 15px 0; color: #333;">${window.WEBINARIGNITION?.translations?.premium_feature || 'Premium Feature'}</h3>
                    <p style="margin: 0 0 20px 0; color: #666; line-height: 1.5;">
                        ${window.WEBINARIGNITION?.translations?.multiple_cta_premium_message || 'Multiple CTA controls are available in Premium version. Upgrade to unlock all CTA features and enhance your webinar experience.'}
                    </p>
                    <div style="display: flex; gap: 10px; justify-content: center;">
                        <a href="${upgradeUrl}" target="_blank" 
                           style="background: #e64f1d; color: white; padding: 10px 20px; 
                                  text-decoration: none; border-radius: 5px; display: inline-block;">
                            ${window.WEBINARIGNITION?.translations?.upgrade_to_premium || 'Upgrade to Premium'}
                        </a>
                        <button onclick="document.getElementById('premium-modal').remove(); document.getElementById('premium-overlay').remove();" 
                           style="background: #f0f0f0; color: #333; padding: 10px 20px; 
                                  border: none; border-radius: 5px; cursor: pointer;">
                            ${window.WEBINARIGNITION?.translations?.maybe_later || 'Maybe Later'}
                        </button>
                    </div>
                </div>
                <div style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; 
                     background: rgba(0,0,0,0.5); z-index: 9999;" 
                     onclick="document.getElementById('premium-modal').remove(); document.getElementById('premium-overlay').remove();" id="premium-overlay"></div>
            `;
            $('body').append(message);
        }

        // Static method for premium upgrade message
        static showPremiumUpgradeMessage() {
            const upgradeUrl = window.WEBINARIGNITION?.upgrade_url || '/wp-admin/admin.php?page=webinarignition-dashboard-pricing';
            const message = `
                <div style="position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); 
                     background: white; padding: 30px; border-radius: 10px; box-shadow: 0 10px 30px rgba(0,0,0,0.3); 
                     z-index: 10000; max-width: 400px; text-align: center;" id="premium-modal-static">
                    <h3 style="margin: 0 0 15px 0; color: #333;">${window.WEBINARIGNITION?.translations?.premium_feature || 'Premium Feature'}</h3>
                    <p style="margin: 0 0 20px 0; color: #666; line-height: 1.5;">
                        ${window.WEBINARIGNITION?.translations?.multiple_cta_premium_message || 'Multiple CTA controls are available in Premium version. Upgrade to unlock all CTA features and enhance your webinar experience.'}
                    </p>
                    <div style="display: flex; gap: 10px; justify-content: center;">
                        <a href="${upgradeUrl}" target="_blank" 
                           style="background: #e64f1d; color: white; padding: 10px 20px; 
                                  text-decoration: none; border-radius: 5px; display: inline-block;">
                            ${window.WEBINARIGNITION?.translations?.upgrade_to_premium || 'Upgrade to Premium'}
                        </a>
                        <button onclick="document.getElementById('premium-modal-static').remove(); document.getElementById('premium-overlay-static').remove();" 
                           style="background: #f0f0f0; color: #333; padding: 10px 20px; 
                                  border: none; border-radius: 5px; cursor: pointer;">
                            ${window.WEBINARIGNITION?.translations?.maybe_later || 'Maybe Later'}
                        </button>
                    </div>
                </div>
                <div style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; 
                     background: rgba(0,0,0,0.5); z-index: 9999;" 
                     onclick="document.getElementById('premium-modal-static').remove(); document.getElementById('premium-overlay-static').remove();" id="premium-overlay-static"></div>
            `;
            $('body').append(message);
        }

        initializeCTAControls() {
            if ($('#cta-controls-bar').length || $('#cta-toggle-parent-container .toggle-icon-container').length) {
                return;
            }
            const adminFabIcons = this.buildLiveAdminFabIconsHtml();
            const consoleIcon = this.buildConsoleIconHtml();
            const prompterFab = this.buildPrompterFabHtml();
            if (this.isEvergreenHostHeaderTools()) {
                const toolsOnly = `
                    <div class="toggle-icon-container wi-evergreen-host-tools-row">
                        ${consoleIcon}
                        ${prompterFab}
                        ${adminFabIcons}
                    </div>
                `;
                $('#cta-toggle-parent-container').append(toolsOnly);
                setTimeout(() => {
                    if (typeof window.setWebinarPageDimensions === 'function') {
                        window.setWebinarPageDimensions();
                    }
                }, 600);
                return;
            }
            const controlBar = `
                <div id="cta-controls-bar" aria-hidden="false">
                    <span id="wi-live-viewer-count" title="Active participants (excl. admin)" style="display:inline-flex;align-items:center;gap:4px;padding:4px 10px;margin-right:8px;font-size:13px;font-weight:600;color:#fff;background:rgba(0,0,0,0.45);border-radius:12px;cursor:default;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg><span id="wi-viewer-num">–</span></span>
                    <div id="wi-live-qa-admin-toggle-slot"></div>
                    <div id="cta-toggle-container"></div>
                </div>
                <div class="toggle-icon-container">
                    <div class="down-icon cta-status-bar">
                        <svg id="sidebarToggleIconU" xmlns="http://www.w3.org/2000/svg" version="1.1" xmlns:xlink="http://www.w3.org/1999/xlink" width="21" height="21" x="0" y="0" viewBox="0 0 512 512" style="enable-background:new 0 0 512 512" xml:space="preserve" class="">
                            <g>
                                <path d="M484.136 328.473 264.988 109.329c-5.064-5.064-11.816-7.844-19.172-7.844-7.208 0-13.964 2.78-19.02 7.844L7.852 328.265C2.788 333.333 0 340.089 0 347.297s2.784 13.968 7.852 19.032l16.124 16.124c5.064 5.064 11.824 7.86 19.032 7.86s13.964-2.796 19.032-7.86l183.852-183.852 184.056 184.064c5.064 5.06 11.82 7.852 19.032 7.852 7.208 0 13.96-2.792 19.028-7.852l16.128-16.132c10.488-10.492 10.488-27.568 0-38.06z" fill="#000000" opacity="1" data-original="#000000" class=""></path>
                            </g>
                        </svg>
                    </div>
                    ${consoleIcon}
                    ${prompterFab}
                    ${adminFabIcons}
                </div>
            `;

            $('#cta-toggle-parent-container').append(controlBar);

            setTimeout(() => {
                if (typeof window.setWebinarPageDimensions === 'function') {
                    window.setWebinarPageDimensions();
                }
            }, 600);
        }

        /**
         * 100ms ships its own in-room chat — hide WI Q&A tab by default for everyone.
         * YouTube/Vimeo/embed: WI Q&A stays visible by default.
         */
        getVideoIntegration() {
            const w = this.settings.webinar || window.WEBINARIGNITION?.webinar || {};
            if (w.video_integration) {
                return String(w.video_integration);
            }
            const v = $('#wi-video-integration').val();
            return v ? String(v) : '';
        }

        applyLiveQaDefaultVisibility() {
            const $qaLis = $('#webinarTabs li.wi-live-qa-sidebar');
            if (!$qaLis.length) {
                return;
            }
            const w = window.WEBINARIGNITION || {};
            const wb = this.settings.webinar || w.webinar || {};
            const isEvergreen = wb.webinar_date === 'AUTO';
            // The live-room QA toggle (host console) and the 100ms default-off exist for LIVE
            // rooms only. Evergreen rooms render the two-way Q&A as a regular sidebar tab —
            // never hide it here (the webinar_qa setting is the evergreen control).
            if (isEvergreen) {
                $qaLis.removeClass('wi-qa-tab-hidden');
                $qaLis.each(function () {
                    const href = $(this).find('a[data-toggle="tab"]').attr('href');
                    if (href) {
                        $(href).removeClass('wi-qa-tab-hidden');
                    }
                });
                return;
            }
            if (w.wi_live_qa_visibility_set === '1') {
                this.applyLiveQaSidebarVisibility(w.wi_live_qa_visible === '1');
                return;
            }
            const vi = this.getVideoIntegration();
            if (vi === '100_ms_integration') {
                $qaLis.addClass('wi-qa-tab-hidden');
                $qaLis.each(function () {
                    const href = $(this).find('a[data-toggle="tab"]').attr('href');
                    if (href) {
                        $(href).addClass('wi-qa-tab-hidden');
                    }
                });
                this.activateFirstVisibleSidebarTab();
            } else {
                $qaLis.removeClass('wi-qa-tab-hidden');
                $qaLis.each(function () {
                    const href = $(this).find('a[data-toggle="tab"]').attr('href');
                    if (href) {
                        $(href).removeClass('wi-qa-tab-hidden');
                    }
                });
            }
            if (typeof window.setWebinarPageDimensions === 'function') {
                window.setWebinarPageDimensions();
            }
        }

        activateFirstVisibleSidebarTab() {
            if (Date.now() - this.lastAdminActivation.ts < 1500 && this.lastAdminActivation.href) {
                const $saved = this.getRememberedVisibleSidebarTab();
                if ($saved.length) {
                    $saved.trigger('click');
                    return;
                }
            }
            const $preferred = this.getRememberedVisibleSidebarTab();
            const $link = $preferred.length
                ? $preferred
                : $('#webinarTabs li:not(.wi-qa-tab-hidden):visible a[data-toggle="tab"]').first();
            if ($link.length) {
                $link.trigger('click');
            }
        }

        rememberActiveSidebarTab($link) {
            if (!$link || !$link.length) {
                return;
            }
            const $li = $link.closest('li');
            if (!$li.length || $li.hasClass('wi-qa-tab-hidden') || !$li.is(':visible')) {
                return;
            }
            const hrefRaw = $link.attr('href') || '';
            const aria = $link.attr('aria-controls') || '';
            this.lastIntentionalSidebarTab = hrefRaw || aria || '';
            if (!$li.hasClass('wi-live-qa-sidebar')) {
                let norm = '';
                if (hrefRaw && hrefRaw.charAt(0) === '#') {
                    norm = hrefRaw;
                } else if (hrefRaw) {
                    norm = '#' + String(hrefRaw).replace(/^#/, '');
                } else if (aria) {
                    norm = '#' + aria;
                }
                if (norm) {
                    this.lastNonQaSidebarTabHref = norm;
                }
            }
        }

        recordAdminActivation(href) {
            if (!href) {
                return;
            }
            const hrefStr = String(href);
            this.lastAdminActivation = { href: hrefStr, ts: Date.now() };
            this.lastIntentionalSidebarTab = hrefStr;
            /* Keep last CTA/other tab separately so hiding chat does not re-click Q&A. */
            if (!this.isLiveQaSidebarHref(hrefStr)) {
                this.lastNonQaSidebarTabHref = hrefStr;
            }
        }

        isLiveQaSidebarHref(hrefIn) {
            if (!hrefIn) {
                return false;
            }
            const needle = String(hrefIn);
            let found = false;
            $('#webinarTabs li.wi-live-qa-sidebar a[data-toggle="tab"]').each(function () {
                const h = $(this).attr('href') || '';
                const ac = $(this).attr('aria-controls') || '';
                const hashAc = ac ? '#' + ac : '';
                if (needle === h || needle === ac || (hashAc && needle === hashAc)) {
                    found = true;
                    return false;
                }
            });
            return found;
        }

        getRememberedNonQaSidebarTab() {
            if (!this.lastNonQaSidebarTabHref) {
                return $();
            }
            const tabKey = this.lastNonQaSidebarTabHref;
            const selector = tabKey.charAt(0) === '#'
                ? `#webinarTabs a[href="${tabKey}"]`
                : `#webinarTabs a[aria-controls="${tabKey}"]`;
            const $link = $(selector).first();
            if (
                $link.length &&
                $link.closest('li').is(':visible') &&
                !$link.closest('li').hasClass('wi-qa-tab-hidden')
            ) {
                return $link;
            }
            return $();
        }

        ensureOneSidebarTabActive() {
            // A deliberate user choice (Q&A "1." / real tab click) always wins.
            if (this.getUserPickedActiveTab().length) {
                return;
            }
            // Front tab = lowest active CTA slot; a merely server-rendered active tab does not win.
            const $lowest = this.getLowestActiveCtaTabLink();
            if ($lowest.length) {
                if (!$lowest.hasClass('active')) {
                    $lowest.trigger('click');
                }
                return;
            }
            const $already = $('#webinarTabs li:visible a.active').filter(function () {
                return !$(this).closest('li').hasClass('wi-qa-tab-hidden');
            });
            if ($already.length) {
                return;
            }
            const $pref = this.getRememberedNonQaSidebarTab();
            if ($pref.length) {
                $pref.trigger('click');
                return;
            }
            const $nonQa = $('#webinarTabs li:not(.wi-live-qa-sidebar):not(.wi-qa-tab-hidden):visible a[data-toggle="tab"]')
                .first();
            if ($nonQa.length) {
                $nonQa.trigger('click');
                return;
            }
            const $any = $('#webinarTabs li:not(.wi-qa-tab-hidden):visible a[data-toggle="tab"]').first();
            if ($any.length) {
                $any.trigger('click');
            }
        }

        getRememberedVisibleSidebarTab() {
            if (!this.lastIntentionalSidebarTab) {
                return $();
            }
            const selector = this.lastIntentionalSidebarTab.charAt(0) === '#'
                ? `#webinarTabs a[href="${this.lastIntentionalSidebarTab}"]`
                : `#webinarTabs a[aria-controls="${this.lastIntentionalSidebarTab}"]`;
            const $link = $(selector).first();
            if ($link.length && $link.closest('li').is(':visible') && !$link.closest('li').hasClass('wi-qa-tab-hidden')) {
                return $link;
            }
            return $();
        }

        /**
         * wp_localize_script passes wi_node_relay_tip as JSON string; normalize to object on WEBINARIGNITION.
         */
        ensureWiNodeRelayTipParsed() {
            const w = window.WEBINARIGNITION;
            if (!w || !w.wi_node_relay_tip) {
                return;
            }
            if (typeof w.wi_node_relay_tip === 'object' && w.wi_node_relay_tip.strings) {
                return;
            }
            if (typeof w.wi_node_relay_tip === 'string' && w.wi_node_relay_tip.length) {
                try {
                    const parsed = JSON.parse(w.wi_node_relay_tip);
                    if (parsed && parsed.strings) {
                        w.wi_node_relay_tip = parsed;
                    }
                } catch (e) {
                    /* leave as-is */
                }
            }
        }

        /**
         * Inline fallback so relay tooltip stays hidden until hover even if webinar-modern.css is stale or blocked.
         */
        ensureWiNodeRelayTooltipBaseCss() {
            if (typeof document === 'undefined') {
                return;
            }
            const css =
                '#wi-node-relay-info-tip.wi-node-relay-info-tip{' +
                'display:none!important;position:absolute!important;left:0!important;right:auto!important;' +
                'top:100%!important;margin-top:8px!important;bottom:auto!important;z-index:100010!important;' +
                'min-width:268px!important;max-width:min(340px,calc(100vw - 16px))!important;padding:10px 12px!important;' +
                'background:#1e1e1e!important;color:#eee!important;font-size:12px!important;' +
                'line-height:1.45!important;border-radius:6px!important;' +
                'box-shadow:0 6px 20px rgba(0,0,0,0.35)!important;text-align:left!important;' +
                'max-height:min(70vh,420px)!important;overflow-y:auto!important;' +
                '-webkit-overflow-scrolling:touch!important;pointer-events:auto!important;cursor:auto!important;' +
                '-webkit-user-select:text!important;user-select:text!important;' +
                '}' +
                '#wi-node-relay-info-tip.wi-node-relay-info-tip.is-positioned{' +
                'position:fixed!important;margin:0!important;right:auto!important;' +
                'left:auto!important;top:auto!important;bottom:auto!important;' +
                '}' +
                '.wi-node-relay-hover-target:hover #wi-node-relay-info-tip.wi-node-relay-info-tip,' +
                '.wi-node-relay-hover-target:focus-within #wi-node-relay-info-tip.wi-node-relay-info-tip,' +
                '#wi-node-relay-info-tip.wi-node-relay-info-tip.is-open,' +
                '.wi-node-relay-info-btn:hover + #wi-node-relay-info-tip.wi-node-relay-info-tip,' +
                '.wi-node-relay-info-btn:focus + #wi-node-relay-info-tip.wi-node-relay-info-tip,' +
                '#wi-node-relay-info-tip.wi-node-relay-info-tip:hover{' +
                'display:block!important;' +
                '}' +
                '.wi-node-relay-info-btn.wi-node-relay-state-ok{background:rgba(76,175,80,0.5)!important;color:#fff!important;border-color:rgba(76,175,80,0.7)!important;' +
                '}' +
                '.wi-node-relay-info-btn.wi-node-relay-state-bad{background:rgba(244,67,54,0.5)!important;color:#fff!important;border-color:rgba(244,67,54,0.7)!important;' +
                '}' +
                '.wi-node-relay-down-label{display:inline-block;margin-left:8px;padding:3px 8px;border-radius:6px;' +
                'background:#f3f3f3!important;color:#111!important;border:1px solid #666!important;' +
                'font-size:11px!important;line-height:1.3!important;font-weight:700!important;vertical-align:middle;max-width:240px;}';
            let el = document.getElementById('wi-node-relay-tip-base-css');
            if (el) {
                el.textContent = css;
                return;
            }
            el = document.createElement('style');
            el.id = 'wi-node-relay-tip-base-css';
            el.textContent = css;
            document.head.appendChild(el);
        }

        positionWiNodeRelayInfoTip() {
            const btn = document.querySelector('.wi-node-relay-info-btn');
            const tip = document.getElementById('wi-node-relay-info-tip');
            if (!btn || !tip) {
                return;
            }
            this.ensureNodeRelayTipOnBody(tip);
            const pad = 8;
            tip.classList.add('is-positioned');
            tip.style.display = 'block';
            const w = tip.offsetWidth;
            const h = tip.offsetHeight;
            const btnRect = btn.getBoundingClientRect();
            const adminBar = document.getElementById('wpadminbar');
            const topMin = (adminBar ? adminBar.getBoundingClientRect().height : 0) + pad;
            let left = btnRect.left;
            let top = topMin;
            if (left + w > window.innerWidth - pad) {
                left = window.innerWidth - w - pad;
            }
            if (left < pad) {
                left = pad;
            }
            if (top + h > window.innerHeight - pad) {
                top = Math.max(topMin, window.innerHeight - h - pad);
            }
            tip.style.setProperty('left', left + 'px', 'important');
            tip.style.setProperty('top', top + 'px', 'important');
        }

        ensureNodeRelayTipOnBody(tipEl) {
            const $tip = $(tipEl);
            if (!$tip.data('wi-node-relay-tip-home')) {
                $tip.data('wi-node-relay-tip-home', $tip.parent());
            }
            if (!$tip.parent().is('body')) {
                $('body').append($tip);
            }
        }

        restoreNodeRelayTipHome($tip) {
            const $home = $tip.data('wi-node-relay-tip-home');
            if ($home && $home.length) {
                $home.append($tip);
            }
        }

        wireNodeRelayInfoTipHover($hoverTarget, $ibtn, $tip, refreshTipFromServer) {
            const self = this;
            let hideTimer = null;
            const openTip = function () {
                if (hideTimer) {
                    clearTimeout(hideTimer);
                    hideTimer = null;
                }
                self.ensureNodeRelayTipOnBody($tip[0]);
                $tip.addClass('is-open');
                $ibtn.attr('aria-expanded', 'true');
                if (!$ibtn.data('wi-relay-title')) {
                    $ibtn.data('wi-relay-title', $ibtn.attr('title') || '');
                }
                $ibtn.removeAttr('title');
                refreshTipFromServer();
                self.positionWiNodeRelayInfoTip();
            };
            const scheduleClose = function () {
                if (hideTimer) {
                    clearTimeout(hideTimer);
                }
                hideTimer = setTimeout(function () {
                    hideTimer = null;
                    $tip.removeClass('is-open is-positioned');
                    $tip.css({ left: '', top: '', display: '' });
                    const tipNode = $tip[0];
                    if (tipNode) {
                        tipNode.style.removeProperty('left');
                        tipNode.style.removeProperty('top');
                    }
                    self.restoreNodeRelayTipHome($tip);
                    $ibtn.attr('aria-expanded', 'false');
                    const savedTitle = $ibtn.data('wi-relay-title');
                    if (savedTitle) {
                        $ibtn.attr('title', savedTitle);
                    }
                }, 150);
            };
            $hoverTarget.on('mouseenter.wiNodeRelayTip', openTip);
            $hoverTarget.on('mouseleave.wiNodeRelayTip', scheduleClose);
            $tip.on('mouseenter.wiNodeRelayTip', openTip);
            $tip.on('mouseleave.wiNodeRelayTip', scheduleClose);
            $ibtn.on('focusin.wiNodeRelayTip', openTip);
            $ibtn.on('focusout.wiNodeRelayTip', scheduleClose);
            $(window).off('resize.wiNodeRelayTip').on('resize.wiNodeRelayTip', function () {
                if ($tip.hasClass('is-open')) {
                    self.positionWiNodeRelayInfoTip();
                }
            });
        }

        relayTipStringsFallback() {
            return {
                btn_aria: 'Relay status',
                tip_title: 'Realtime relay (Node)',
                relay_path_label: 'Site → Node push',
                relay_path_node_socket: 'Active (socket + HTTP tick to Node)',
                relay_path_node_poll: 'Active (HTTP tick to Node; socket not connected)',
                relay_path_off: 'Off (no HTTP tick to Node)',
                connection: 'Browser connection',
                last_wp_questions: 'Last Q&A tick sent to Node (this site)',
                last_wp_cta: 'Last CTA notify sent to Node (this site)',
                last_inbound: 'Last push received in this tab',
                relay_off: 'Third-party relay disabled: WordPress polling only.',
                none: '—',
                state_socket: 'Socket active',
                state_polling: 'Polling (no socket)',
                state_disconnected: 'Disconnected',
                state_connecting: 'Connecting…',
                state_reconnecting: 'Reconnecting…',
                state_failed: 'Connection failed',
                state_other: 'Idle',
                relay_state_ok: 'Node relay active',
                relay_state_bad: 'Node relay problem',
                relay_down_clear: 'Node server unavailable — answers will take longer'
            };
        }

        ensureLiveQaAdminToggleSlot() {
            if (this.isEvergreenHostHeaderTools()) {
                return;
            }
            if ($('#wi-live-qa-admin-toggle-slot').length) {
                return;
            }
            const $parent = $('#cta-toggle-parent-container');
            if (!$parent.length || $('#is-user-admin').val() !== '1') {
                return;
            }
            if (!$('#cta-controls-bar').length) {
                $parent.append(
                    '<div id="cta-controls-bar" aria-hidden="false">' +
                        '<div id="wi-live-qa-admin-toggle-slot"></div>' +
                    '</div>'
                );
            } else {
                $('#cta-controls-bar').prepend('<div id="wi-live-qa-admin-toggle-slot"></div>');
            }
        }

        mountLiveQaAdminToggle() {
            if (this.isEvergreenHostHeaderTools()) {
                return;
            }
            this.ensureLiveQaAdminToggleSlot();

            const $slot = $('#wi-live-qa-admin-toggle-slot');
            if (!$slot.length) {
                return;
            }
            if ($('#is-user-admin').val() !== '1') {
                $slot.empty();
                return;
            }
            this.ensureWiNodeRelayTooltipBaseCss();
            this.ensureWiNodeRelayTipParsed();
            const t = wiHostTranslations();
            const label = t.live_room_chat_toggle || 'Room chat';
            const onTxt = t.live_room_chat_on || 'Chat: on';
            const offTxt = t.live_room_chat_off || 'Chat: off';
            const $qaLis = $('#webinarTabs li.wi-live-qa-sidebar');
            const $wrap = $('<div class="cta-toggle wi-live-qa-chat-toggle-wrap" data-wi-qa-toggle-wrap="1"></div>');
            const tipPayload = window.WEBINARIGNITION && window.WEBINARIGNITION.wi_node_relay_tip;
            const st = (tipPayload && tipPayload.strings)
                ? tipPayload.strings
                : this.relayTipStringsFallback();
            // Master status + relay "i" always for admins; WI Q&A tab toggle only when a Q&A sidebar tab exists.
            this.mountMasterSwitchAdminDropdown($wrap);
            this.mount100msLanguageSwitchAdminToggle($wrap);
            {
                const $relay = $(
                    '<div class="wi-node-relay-admin-wrap" data-wi-node-relay-wrap="1"></div>'
                );
                const $hoverTarget = $('<span class="wi-node-relay-hover-target"></span>');
                const $ibtn = $(
                    '<button type="button" class="wi-node-relay-info-btn" aria-haspopup="true" aria-expanded="false"></button>'
                );
                $ibtn.attr('aria-label', st.btn_aria || 'Relay status').text('i');
                const tipTitle = st.tip_title || 'Realtime relay (Node)';
                const $tip = $('<div class="wi-node-relay-info-tip" id="wi-node-relay-info-tip" role="region"></div>');
                $tip.attr('aria-label', tipTitle);
                $hoverTarget.append($ibtn).append($tip);
                $relay.append($hoverTarget);
                $wrap.append($relay);
                const self = this;
                const refreshTipFromServer = function () {
                    self.ensureWiNodeRelayTipParsed();
                    self.refreshNodeRelayAdminHud();
                    const ajax = window.WEBINARIGNITION && window.WEBINARIGNITION.ajax_url;
                    const sec = window.WEBINARIGNITION && window.WEBINARIGNITION.nonce;
                    if (ajax && sec) {
                        $.post(ajax, {
                            action: 'webinarignition_wi_node_relay_status',
                            security: sec
                        }).done(function (res) {
                            if (res && res.success && res.data && res.data.tip) {
                                window.WEBINARIGNITION.wi_node_relay_tip = res.data.tip;
                                self.refreshNodeRelayAdminHud();
                            }
                        });
                    }
                };
                this.wireNodeRelayInfoTipHover($hoverTarget, $ibtn, $tip, refreshTipFromServer);
            }
            if ($qaLis.length) {
                const hidden = $qaLis.first().hasClass('wi-qa-tab-hidden');
                const statusText = hidden ? offTxt : onTxt;
                const activeClass = hidden ? '' : ' active';
                const bg = hidden ? 'rgba(244,67,54,0.5)' : 'rgba(76,175,80,0.5)';
                // Chat on/off toggle (left, rounded only on the left to connect with the "1." front button).
                const $btn = $(
                    '<button type="button" id="wi-live-qa-toggle-btn" class="wi-live-qa-toggle-btn tooltip-btn' +
                        activeClass +
                        '" style="height: 32px; min-height: 32px; padding: 0 10px; background: ' +
                        bg +
                        '; color: #fff; border: none; border-top-left-radius: 8px; border-bottom-left-radius: 8px; border-top-right-radius: 0; border-bottom-right-radius: 0; cursor: pointer;"></button>'
                );
                $btn.attr('aria-label', label).attr('aria-pressed', hidden ? 'false' : 'true').removeAttr('title');
                $btn.append($('<span></span>').text(statusText));
                $wrap.append($btn);
                // "Bring chat to front" button (right, connected to the toggle like the CTA reload buttons).
                // "1." reads as "make the Q&A tab the first/front tab" for both admin and participants.
                const frontTxt = t.live_room_chat_to_front || 'Bring chat to front';
                const $frontBtn = $(
                    '<button type="button" id="wi-live-qa-front-btn" class="wi-live-qa-front-btn" style="display:inline-flex;align-items:center;justify-content:center;height:32px;min-height:32px;padding:0 9px;background:#fff;color:#111;border:1px solid rgba(0,0,0,0.2);border-left:none;border-top-left-radius:0;border-bottom-left-radius:0;border-top-right-radius:8px;border-bottom-right-radius:8px;cursor:pointer;font-size:13px;font-weight:700;line-height:1;"></button>'
                );
                $frontBtn.attr('aria-label', frontTxt).attr('title', frontTxt).text('1.');
                $wrap.append($frontBtn);
            }
            $slot.empty().append($wrap);
            this.refreshNodeRelayAdminHud();
        }


        mount100msLanguageSwitchAdminToggle($wrap) {
            const hms = window.WI_HMS || {};
            if (!Array.isArray(hms.streams) || hms.streams.length < 2) {
                return;
            }
            const t = wiHostTranslations();
            const visible = hms.languageSwitchVisible !== false;
            const $btn = $('<button type="button" class="toggle-btn wi-100ms-language-admin-toggle"></button>');
            $btn.text(visible ? (t.rooms_on || 'Rooms: on') : (t.rooms_off || 'Rooms: off'))
                .attr('aria-label', t.room_switcher || 'Room switcher')
                .attr('aria-pressed', visible ? 'true' : 'false')
                .toggleClass('active', visible)
                .on('click', (event) => {
                    event.preventDefault();
                    const nextVisible = $btn.attr('aria-pressed') !== 'true';
                    this.apply100msLanguageSwitchVisibility(nextVisible);
                    this.persist100msLanguageSwitchVisibility(nextVisible);
                });
            $wrap.append($('<div class="cta-toggle wi-100ms-language-toggle-wrap" data-wi-100ms-language-toggle-wrap="1"></div>').append($btn));
        }

        apply100msLanguageSwitchVisibility(visible) {
            if (window.WI_HMS) {
                window.WI_HMS.languageSwitchVisible = !!visible;
            }
            if (window.WI_HMS_SWITCHER) {
                if (visible && typeof window.WI_HMS_SWITCHER.show === 'function') {
                    window.WI_HMS_SWITCHER.show();
                } else if (!visible && typeof window.WI_HMS_SWITCHER.resetToDefault === 'function') {
                    window.WI_HMS_SWITCHER.resetToDefault();
                }
            }
            $('.wi-100ms-language-admin-toggle')
                .text(visible ? (wiHostTranslations().rooms_on || 'Rooms: on') : (wiHostTranslations().rooms_off || 'Rooms: off'))
                .attr('aria-pressed', visible ? 'true' : 'false')
                .toggleClass('active', !!visible);
        }

        apply100msLanguageSwitchFromPayload(payload) {
            if (!payload || typeof payload.wi_100ms_language_switch_visible === 'undefined') {
                return false;
            }
            this.apply100msLanguageSwitchVisibility(!!payload.wi_100ms_language_switch_visible);
            return true;
        }

        persist100msLanguageSwitchVisibility(visible) {
            const ajax = window.WEBINARIGNITION && window.WEBINARIGNITION.ajax_url;
            const sec = window.WEBINARIGNITION && window.WEBINARIGNITION.nonce;
            if (!ajax || !sec || !this.settings.webinar || !this.settings.webinar.id) {
                this.connectionState = 'failed';
                this.refreshNodeRelayAdminHud();
                this.pendingLiveQaToggle = false;
                this.syncLiveQaToggleButtonState(this.liveQaSidebarIsVisible());
                return;
            }
            $.post(ajax, {
                action: 'webinarignition_100ms_language_switch',
                security: sec,
                id: this.settings.webinar.id,
                visible: visible ? '1' : '0'
            }).done((res) => {
                if (!res || !res.success) {
                    this.connectionState = 'failed';
                    this.refreshNodeRelayAdminHud();
                    return;
                }
                this.refreshNodeRelayAdminHud();
            }).fail(() => {
                this.connectionState = 'failed';
                this.refreshNodeRelayAdminHud();
            });
        }

        mountMasterSwitchAdminDropdown($wrap) {
            const t = wiHostTranslations();
            const current = String((window.WEBINARIGNITION && (window.WEBINARIGNITION.webinar_switch_status || (window.WEBINARIGNITION.webinar && window.WEBINARIGNITION.webinar.webinar_switch))) || 'countdown');
            const replayFlag = window.WEBINARIGNITION && window.WEBINARIGNITION.replay_available;
            const replayAvailable = replayFlag === true || replayFlag === 1 || replayFlag === '1';
            const $select = $('<select id="wi-live-master-switch-select" class="wi-live-master-switch-select" aria-label="' + (t.webinar_status || 'Webinar status') + '"></select>');
            [
                ['countdown', t.status_countdown || 'Countdown'],
                ['live', t.status_live || 'Live'],
                ['replay', t.status_replay || 'Replay'],
                ['closed', t.status_closed || 'Closed']
            ].forEach(function (row) {
                if (row[0] === 'replay' && !replayAvailable && current !== 'replay') {
                    return;
                }
                $select.append($('<option></option>').attr('value', row[0]).text(row[1]));
            });
            $select.val(current);
            $select.css({
                'height': '28px',
                'max-width': '118px',
                'border-radius': '6px',
                'border': '1px solid #bbb',
                'font-size': '12px',
                'margin-right': '6px'
            });
            $wrap.append($select);
        }

        updateMasterSwitchAdminDropdown(status) {
            const $select = $('#wi-live-master-switch-select');
            if ($select.length) {
                $select.val(status);
            }
        }

        persistMasterSwitchStatus(status) {
            const ajax = window.WEBINARIGNITION && window.WEBINARIGNITION.ajax_url;
            const sec = window.WEBINARIGNITION && window.WEBINARIGNITION.nonce;
            if (!ajax || !sec || !this.settings.webinar || !this.settings.webinar.id || !status) {
                return;
            }
            $.post(ajax, {
                action: 'webinarignition_update_admin_webinar_status',
                webinarId: this.settings.webinar.id,
                security: sec,
                webinar_switch: status
            }).done((res) => {
                if (res && res.success) {
                    window.WEBINARIGNITION.webinar_switch_status = status;
                    this.updateMasterSwitchAdminDropdown(status);
                } else {
                    this.showNotification((res && res.data && res.data.message) || 'Failed to update webinar status', 'error', 3000);
                }
            }).fail(() => {
                this.showNotification('Network error updating webinar status', 'error', 3000);
            });
        }

        recordInboundFromNode() {
            this.lastInboundRelayAt = Date.now();
            this.refreshNodeRelayAdminHud();
        }

        getNodeRelayConnectionLabel() {
            this.ensureWiNodeRelayTipParsed();
            const tip = window.WEBINARIGNITION && window.WEBINARIGNITION.wi_node_relay_tip;
            const st = (tip && tip.strings) ? tip.strings : this.relayTipStringsFallback();
            const tp = window.WEBINARIGNITION && window.WEBINARIGNITION.enable_third_party_server;
            const thirdPartyOn = (tp === 1 || tp === '1' || tp === true);
            if (!thirdPartyOn) {
                return st.relay_off || 'Relay off';
            }
            const s = this.connectionState;
            if (s === 'authenticated' || s === 'connected') {
                return st.state_socket || 'Socket active';
            }
            if (s === 'polling') {
                return st.state_polling || 'Polling';
            }
            if (s === 'reconnecting') {
                return st.state_reconnecting || 'Reconnecting…';
            }
            if (s === 'failed') {
                return st.state_failed || 'Failed';
            }
            if (s === 'connecting') {
                return st.state_connecting || 'Connecting…';
            }
            if (s === 'disconnected') {
                return st.state_disconnected || 'Disconnected';
            }
            return st.state_other || s;
        }

        isNodeRelayAvailableFromWordPress() {
            const w = window.WEBINARIGNITION || {};
            if (w.node_relay_available === undefined && w.nodeRelayAvailable === undefined) {
                return true;
            }
            const available = w.node_relay_available !== undefined ? w.node_relay_available : w.nodeRelayAvailable;
            return (available === 1 || available === '1' || available === true);
        }

        stopPolling() {
            if (this.pollingInterval) {
                clearTimeout(this.pollingInterval);
                this.pollingInterval = null;
            }
        }

        scheduleLatestCtasFetch(baseDelayMs, reason) {
            if (this.startupFetchTimer) {
                clearTimeout(this.startupFetchTimer);
            }
            const base = Math.max(3000, parseInt(baseDelayMs, 10) || 12000);
            const jitter = Math.floor(Math.random() * base);
            this.startupFetchTimer = setTimeout(() => {
                this.startupFetchTimer = null;
                const mainHash = this.getMainHash && this.getMainHash();
                const hasCtas = window.liveCtas && Object.keys(window.liveCtas).length > 0;
                if (mainHash || hasCtas) {
                    return;
                }
                this.fetchLatestCTAs({ force: true, reason: reason || 'scheduled-recovery' });
            }, base + jitter);
        }

        /**
         * Whether WP→Node HTTP ticks are enabled (matches PHP wi_node_third_party_enabled).
         */
        isNodeRelayPushEnabled() {
            const tp = window.WEBINARIGNITION && window.WEBINARIGNITION.enable_third_party_server;
            return (tp === 1 || tp === '1' || tp === true);
        }

        /**
         * Short admin-facing line: confirms Node path vs polling-only.
         */
        getRelayPushPathLabel() {
            const fb = this.relayTipStringsFallback();
            const tip = window.WEBINARIGNITION && window.WEBINARIGNITION.wi_node_relay_tip;
            const s = (tip && tip.strings) ? Object.assign({}, fb, tip.strings) : fb;
            if (!this.isNodeRelayPushEnabled()) {
                return s.relay_path_off || fb.relay_path_off;
            }
            const cs = this.connectionState;
            if (cs === 'authenticated' || cs === 'connected') {
                return s.relay_path_node_socket || fb.relay_path_node_socket;
            }
            return s.relay_path_node_poll || fb.relay_path_node_poll;
        }

        isNodeRelayHealthy() {
            if (!this.isNodeRelayPushEnabled()) {
                return false;
            }
            return (this.connectionState === 'authenticated' || this.connectionState === 'connected');
        }

        refreshNodeRelayButtonState() {
            const $btn = $('.wi-node-relay-info-btn');
            if (!$btn.length) {
                return;
            }
            const fb = this.relayTipStringsFallback();
            const tip = window.WEBINARIGNITION && window.WEBINARIGNITION.wi_node_relay_tip;
            const st = (tip && tip.strings) ? Object.assign({}, fb, tip.strings) : fb;
            const ok = this.isNodeRelayHealthy();
            const titleText = ok ? (st.relay_state_ok || 'Node relay active') : (st.relay_state_bad || 'Node relay problem');
            $btn
                .toggleClass('wi-node-relay-state-ok', ok)
                .toggleClass('wi-node-relay-state-bad', !ok)
                .data('wi-relay-title', titleText);
            if ($btn.attr('aria-expanded') !== 'true') {
                $btn.attr('title', titleText);
            }
        }

        refreshNodeRelayAdminDownLabel() {
            const $wrap = $('.wi-node-relay-admin-wrap');
            if (!$wrap.length) {
                return;
            }
            if (this.relayHudStartedAt === undefined) {
                this.relayHudStartedAt = Date.now();
            }
            let $label = $wrap.find('.wi-node-relay-down-label');
            const showAlarm =
                this.isNodeRelayPushEnabled() &&
                !this.isNodeRelayHealthy() &&
                (this.connectionState === 'failed' || (Date.now() - this.relayHudStartedAt) >= 2500);
            if (!showAlarm) {
                if ($label.length) {
                    $label.remove();
                }
                return;
            }
            if (!$label.length) {
                $label = $('<span class="wi-node-relay-down-label" role="status"></span>');
                $wrap.append($label);
            }
            const fb = this.relayTipStringsFallback();
            const tip = window.WEBINARIGNITION && window.WEBINARIGNITION.wi_node_relay_tip;
            const st = (tip && tip.strings) ? Object.assign({}, fb, tip.strings) : fb;
            $label.text(st.relay_down_clear || 'Node server unavailable — answers will take longer');
        }

        refreshNodeRelayAdminHud() {
            const $tip = $('#wi-node-relay-info-tip');
            this.refreshNodeRelayButtonState();
            this.refreshNodeRelayAdminDownLabel();
            if (!$tip.length) {
                return;
            }
            this.ensureWiNodeRelayTipParsed();
            const tip = window.WEBINARIGNITION && window.WEBINARIGNITION.wi_node_relay_tip;
            const fb = this.relayTipStringsFallback();
            const st = (tip && tip.strings) ? Object.assign({}, fb, tip.strings) : fb;
            const none = st.none || '—';
            const lq = (tip && tip.last_questions_outbound) ? tip.last_questions_outbound : none;
            const lc = (tip && tip.last_cta_outbound) ? tip.last_cta_outbound : none;
            let inbound = none;
            if (this.lastInboundRelayAt) {
                try {
                    inbound = new Date(this.lastInboundRelayAt).toLocaleString();
                } catch (e) {
                    inbound = none;
                }
            }
            const title = st.tip_title || 'Node relay';
            const conn = this.getNodeRelayConnectionLabel();
            const pathLine = this.getRelayPushPathLabel();
            const tz = (tip && tip.tz_label) ? tip.tz_label : '';
            const lines = [
                '<div class="wi-node-relay-tip-title">' + $('<span/>').text(title).html() + '</div>',
                '<div class="wi-node-relay-tip-row"><span class="wi-node-relay-tip-k">' +
                    $('<span/>').text(st.relay_path_label || 'Site → Node').html() +
                    '</span> <span class="wi-node-relay-tip-v">' +
                    $('<span/>').text(pathLine).html() + '</span></div>',
                '<div class="wi-node-relay-tip-row"><span class="wi-node-relay-tip-k">' +
                    $('<span/>').text(st.connection || 'Connection').html() +
                    '</span> <span class="wi-node-relay-tip-v">' +
                    $('<span/>').text(conn).html() + '</span></div>',
                '<div class="wi-node-relay-tip-row"><span class="wi-node-relay-tip-k">' +
                    $('<span/>').text(st.last_wp_questions || 'Last Q&A tick (WP→Node)').html() +
                    '</span> <span class="wi-node-relay-tip-v">' +
                    $('<span/>').text(lq).html() + '</span></div>',
                '<div class="wi-node-relay-tip-row"><span class="wi-node-relay-tip-k">' +
                    $('<span/>').text(st.last_wp_cta || 'Last CTA notify (WP→Node)').html() +
                    '</span> <span class="wi-node-relay-tip-v">' +
                    $('<span/>').text(lc).html() + '</span></div>',
                '<div class="wi-node-relay-tip-row"><span class="wi-node-relay-tip-k">' +
                    $('<span/>').text(st.last_inbound || 'Last push (this tab)').html() +
                    '</span> <span class="wi-node-relay-tip-v">' +
                    $('<span/>').text(inbound).html() + '</span></div>'
            ];
            if (tz) {
                lines.push(
                    '<div class="wi-node-relay-tip-tz">' +
                        $('<span/>').text('TZ: ' + tz).html() +
                        '</div>'
                );
            }
            $tip.html(lines.join(''));
            if ($tip.hasClass('is-open')) {
                this.positionWiNodeRelayInfoTip();
            }
        }

        wiDecodeChatStatusLabel(label) {
            return String(label || '').replace(/&amp;/g, '&');
        }

        getLiveChatStatus() {
            const t = wiHostTranslations();
            const hcr = window.WI_HCR || {};
            const w = window.WEBINARIGNITION?.webinar || this.settings?.webinar || {};
            const qaType = String(w.webinar_qa || hcr.webinar_qa || '').trim();
            if (qaType !== 'chat') {
                return {
                    state: 'off',
                    label: t.live_room_chat_status_off || 'Chat: Off',
                    tip: t.live_room_chat_tip_off || 'Chat Q&A not selected',
                    bg: 'rgba(158,158,158,0.55)'
                };
            }
            if (this.liveQaSidebarIsVisible()) {
                return {
                    state: 'onshow',
                    label: t.live_room_chat_status_on_show || 'Chat: ON&Show',
                    tip: t.live_room_chat_tip_on_show || 'Chat enabled in room',
                    bg: 'rgba(76,175,80,0.5)'
                };
            }
            return {
                state: 'on',
                label: t.live_room_chat_status_on || 'Chat: ON',
                tip: t.live_room_chat_tip_on || 'Chat Q&A selected',
                bg: 'rgba(255,193,7,0.55)'
            };
        }

        syncLiveQaStatusBadge() {
            const $badge = $('#wi-live-qa-status-badge');
            if (!$badge.length) {
                return;
            }
            const status = this.getLiveChatStatus();
            $badge
                .removeClass('wi-live-qa-status-badge--off wi-live-qa-status-badge--on wi-live-qa-status-badge--onshow')
                .addClass('wi-live-qa-status-badge--' + status.state)
                .attr('title', status.tip)
                .css('background', status.bg)
                .find('span').first().text(this.wiDecodeChatStatusLabel(status.label));
        }

        syncLiveQaToggleButtonState(visible) {
            const $btn = $('#wi-live-qa-toggle-btn');
            if (!$btn.length) {
                return;
            }
            const t = wiHostTranslations();
            const onTxt = t.live_room_chat_on || 'Chat: on';
            const offTxt = t.live_room_chat_off || 'Chat: off';
            $btn.toggleClass('active', !!visible)
                .attr('aria-pressed', visible ? 'true' : 'false')
                .css('background', visible ? 'rgba(76,175,80,0.5)' : 'rgba(244,67,54,0.5)')
                .find('span').text(visible ? onTxt : offTxt);
        }

        liveQaSidebarIsVisible() {
            const $qaLis = $('#webinarTabs li.wi-live-qa-sidebar');
            if ($qaLis.length) {
                return !$qaLis.first().hasClass('wi-qa-tab-hidden');
            }
            const $hcrSidebar = $('.wi-hcr__sidebar');
            if ($hcrSidebar.length) {
                if ($hcrSidebar.hasClass('wi-hcr__sidebar--qa-hidden')) {
                    return false;
                }
                const hcr = window.WI_HCR || {};
                if (hcr.qa_visible !== undefined && String(hcr.qa_visible) !== '') {
                    return String(hcr.qa_visible) === '1';
                }
            }
            const w = window.WEBINARIGNITION || {};
            if (w.wi_live_qa_visibility_set === '1') {
                return w.wi_live_qa_visible === '1';
            }
            return false;
        }

        toggleLiveQaSidebarVisibility() {
            if (this.pendingLiveQaToggle) {
                return;
            }
            const $qaLis = $('#webinarTabs li.wi-live-qa-sidebar');
            if (!$qaLis.length) {
                return;
            }
            this.pendingLiveQaToggle = true;
            const nowHidden = $qaLis.first().hasClass('wi-qa-tab-hidden');
            this.applyLiveQaSidebarVisibility(nowHidden, true);
            this.persistLiveQaSidebarVisibility(nowHidden);
        }

        applyLiveQaSidebarVisibility(visible, forceActivate) {
            const $qaLis = $('#webinarTabs li.wi-live-qa-sidebar');
            if (!$qaLis.length) {
                this.syncLiveQaToggleButtonState(false);
                return;
            }
            visible = !!visible;
            if (visible) {
                $qaLis.removeClass('wi-qa-tab-hidden');
                $qaLis.each(function () {
                    const href = $(this).find('a[data-toggle="tab"]').attr('href');
                    if (href) {
                        $(href).removeClass('wi-qa-tab-hidden');
                    }
                });
                this.setParticipantSidebarCollapsed(false);
                this.revealLiveSidebarFromEmpty();
                $('#webinarSidebar').addClass('wi-col-lg-3').removeClass('wi-hcr-sidebar-empty');
                $('#webinarVideo').addClass('wi-col-lg-9').removeClass('wi-col-lg-12');
                $('.sidebar-toggle-container').removeClass('showOnVideo').addClass('sidebar-visible');
                const $activeVisibleTab = $('#webinarTabs li:visible a.active').filter(function () {
                    return !$(this).closest('li').hasClass('wi-qa-tab-hidden');
                }).first();
                const $qaLink = $qaLis.first().find('a[data-toggle="tab"]').first();
                if ($qaLink.length && (forceActivate || !$activeVisibleTab.length)) {
                    if (typeof $qaLink.tab === 'function') {
                        $qaLink.tab('show');
                    } else {
                        this.activateSidebarTabLink($qaLink);
                    }
                    // Explicit "bring chat to front" (host button or live_qa_front broadcast):
                    // protect the Q&A tab from the next passive CTA poll stealing it back.
                    this.wiCtaUserPickedTabHref = $qaLink.attr('href') || '';
                    this.recordAdminActivation($qaLink.attr('href') || $qaLink.attr('aria-controls') || '');
                    this.enforceSingleSidebarTabPane($qaLink);
                }
                this.syncSidebarToggleFromVisibleTabs();
            } else {
                $qaLis.addClass('wi-qa-tab-hidden');
                $qaLis.each(function () {
                    const href = $(this).find('a[data-toggle="tab"]').attr('href');
                    if (href) {
                        $(href).removeClass('active show').addClass('wi-qa-tab-hidden');
                    }
                    $(this).find('a[data-toggle="tab"]').removeClass('active').attr('aria-selected', 'false');
                });
                const $visibleTabs = $('#webinarTabs li').filter(function () {
                    return !$(this).hasClass('wi-qa-tab-hidden') && $(this).is(':visible');
                });
                this.ensureOneSidebarTabActive();
                this.syncSidebarToggleFromVisibleTabs();
            }
            this.syncLiveQaToggleButtonState(visible);
            $(window).trigger('wi_webinar_refresh');
        }

        persistLiveQaSidebarVisibility(visible, options) {
            const opts = options || {};
            const front = !!opts.front;
            const ajax = window.WEBINARIGNITION && window.WEBINARIGNITION.ajax_url;
            const sec = window.WEBINARIGNITION && window.WEBINARIGNITION.nonce;
            if (!ajax || !sec || !this.settings.webinar || !this.settings.webinar.id) {
                this.connectionState = 'failed';
                this.refreshNodeRelayAdminHud();
                return;
            }
            $.post(ajax, {
                action: 'webinarignition_live_qa_visibility',
                security: sec,
                id: this.settings.webinar.id,
                visible: visible ? '1' : '0',
                front: front ? '1' : '0'
            }).done((res) => {
                if (!res || !res.success) {
                    this.connectionState = 'failed';
                    this.refreshNodeRelayAdminHud();
                    if (this.settings.showNotifications) {
                        this.showNotification('Failed to update chat state', 'error', 3000);
                    }
                    return;
                }
                this.refreshNodeRelayAdminHud();
            }).fail(() => {
                this.connectionState = 'failed';
                this.refreshNodeRelayAdminHud();
                if (this.settings.showNotifications) {
                    this.showNotification('Network error updating chat state', 'error', 3000);
                }
            }).always(() => {
                this.pendingLiveQaToggle = false;
                this.syncLiveQaToggleButtonState(this.liveQaSidebarIsVisible());
            });
        }

        detectIframeInCTA(cta) {
            return !this.ctaIsStaticOnly(cta);
        }

        ctaIsStaticOnly(cta) {
            const htmlContent = cta.showHTML || cta.response || '';

            if (!htmlContent || !htmlContent.trim()) {
                return true;
            }

            if (/\[[a-z][a-z0-9_-]*[\s\]]/i.test(htmlContent)) {
                return false;
            }

            if (/<iframe[\s>]|<embed[\s>]|<object[\s>]|<script[\s>]/i.test(htmlContent)) {
                return false;
            }

            return true;
        }

        /**
         * Returns HTML for "Install Advanced Iframe" block when CTA content uses [advanced_iframe] shortcode but plugin is inactive.
         * Includes install link and refresh-after-activate message.
         */
        getInstallAdvancedIframeMarkup() {
            // Prefer native offer fallback over admin-only install UX for participants.
            const fallback = (typeof window.WEBINARIGNITION !== 'undefined' && window.WEBINARIGNITION.cta_ai_fallback_html) || '';
            if (fallback) {
                return fallback;
            }
            const openOffer = 'Open offer';
            return '<div class="wi-cta-native-iframe-fallback"><p class="wi-cta-native-iframe-open" style="margin:10px 0;text-align:center;">' +
                openOffer + ' is available once Advanced iFrame is active, or use the CTA button below.</p></div>';
        }

        /**
         * Name part of one CTA tile in the host bar, without the slot number. The tab-name field
         * in the console arrives pre-filled with the slot number, so a CTA that was never renamed
         * carries "2" as its name (measured 2026-11-03, host room campaign 3, second CTA: the bar
         * read "2. 2"). A name that only repeats the slot number adds nothing, so it counts as
         * unnamed here.
         */
        ctaBarName(ctaId, tabText) {
            const name = String(tabText == null ? '' : tabText).trim().replace(/^\d+\.\s*/, '');
            if (name === '' || name === String(ctaId == null ? '' : ctaId).trim()) {
                return '';
            }
            return name;
        }

        /**
         * Whole tile label: "1. Videokurs …", and "2. CTA" when the CTA has no name of its own.
         * Der Reiter-Titel in der Seitenleiste bleibt unberuehrt (dort steht weiter der eingetragene
         * Name, bei Michael "2"), damit die Zuordnung der Reiter gleich bleibt.
         */
        ctaBarLabel(ctaId, tabText) {
            const name = this.ctaBarName(ctaId, tabText);
            return name === '' ? ctaId + '. CTA' : ctaId + '. ' + name;
        }

        updateCTAControls(liveCtas) {
            const toggleContainer = $('#cta-toggle-container');
            // ALLE CTA-Kacheln stehen im Raum (Tobias 22.10.: "Leider fehlen die CTAs in der
            // Leiste. Auch alle CTAs in der Leiste."). Der Zustand wird wieder aus dem DOM gelesen,
            // weil dort jede Kachel steht.
            const currentStates = {};

            // Store current states for comparison
            toggleContainer.find('.cta-toggle').each(function () {
                const ctaId = $(this).data('cta-id');
                const toggleBtn = $(this).find('.toggle-btn');
                const tabText = toggleBtn.find('span').text().trim();
                currentStates[ctaId] = {
                    position: toggleBtn.data('position'),
                    active: toggleBtn.hasClass('active'),
                    tabText: tabText,
                };
            });

            // Check if we need to update anything
            let needsUpdate = false;
            const ctaIds = Object.keys(liveCtas);

            for (const ctaId in liveCtas) {
                if (liveCtas.hasOwnProperty(ctaId)) {
                    const cta = liveCtas[ctaId];
                    const isActive = cta.air_toggle === "on";
                    const positionText = cta.cta_position === 'overlay' ? 'overlay' : 'sidebar';
                    // Vergleich gegen denselben Text, den die Kachel anzeigt (Label mit Nummer),
                    // sonst gilt eine Kachel ohne eigenen Namen bei jedem Abruf als geaendert und
                    // die Leiste baut sich endlos neu.
                    const tabText = this.ctaBarLabel(ctaId, cta.tab_text);

                    if (!currentStates[ctaId] ||
                        currentStates[ctaId].position !== positionText ||
                        currentStates[ctaId].active !== isActive ||
                        currentStates[ctaId].tabText !== tabText) {
                        needsUpdate = true;
                        console.log(`CTA ${ctaId} needs update:`, {
                            position: currentStates[ctaId]?.position !== positionText,
                            active: currentStates[ctaId]?.active !== isActive,
                            tabText: currentStates[ctaId]?.tabText !== tabText,
                            oldTabText: currentStates[ctaId]?.tabText,
                            newTabText: tabText
                        });
                        break;
                    }
                }
            }

            // Only update if something changed
            if (!needsUpdate && ctaIds.length === Object.keys(currentStates).length) {
                return;
            }

            toggleContainer.empty();

            console.log("Live ctas: ", liveCtas);

            for (const ctaId in liveCtas) {
                if (liveCtas.hasOwnProperty(ctaId)) {
                    const cta = liveCtas[ctaId];
                    const isActive = cta.air_toggle === "on";
                    const isNonPremiumCTA = !this.settings.isPremium && ctaId !== "1";

                    const positionText = cta.cta_position === 'overlay' ? 'overlay' : 'sidebar';
                    const tab_text = this.ctaBarLabel(ctaId, cta.tab_text);
                    const positionIcon = this.getCtaPositionIconHtml(positionText);
                    const ctaIds = Object.keys(liveCtas);
                    const isLastCTA = ctaId === ctaIds[ctaIds.length - 1];
                    const hasIframe = this.detectIframeInCTA(cta);
                    // console.log("CTA ID: ", ctaIds);

                    // console.log("hasIframe: ", hasIframe);

                    const toggleButton = `
                        <div class="cta-toggle ${isNonPremiumCTA ? 'non-premium-cta' : ''}" data-cta-id="${ctaId}">
                            <button class="hide-show-cta-btn ${isNonPremiumCTA ? 'disabled-btn' : ''}" type="button" title="${((window.WEBINARIGNITION && window.WEBINARIGNITION.translations && window.WEBINARIGNITION.translations.hide_show_cta) || 'Hide/Show CTA')}" aria-label="${((window.WEBINARIGNITION && window.WEBINARIGNITION.translations && window.WEBINARIGNITION.translations.hide_show_cta) || 'Hide/Show CTA')}" style="display:inline-flex;align-items:center;justify-content:center;padding:4px;width:26px;height:26px;border:1px solid rgba(0,0,0,0.2);border-top-left-radius: 8px;border-bottom-left-radius: 8px;border-top-right-radius:0px;border-bottom-right-radius:0px; background:#fff;color:#111;cursor:${isNonPremiumCTA ? 'not-allowed' : 'pointer'};opacity:${isNonPremiumCTA ? '0.5' : '1'};">
                                ${isActive ?
                            `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z" fill="currentColor"/>
                                    </svg>` :
                            `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M12 7c2.76 0 5 2.24 5 5 0 .65-.13 1.26-.36 1.83l2.92 2.92c1.51-1.26 2.7-2.89 3.43-4.75-1.73-4.39-6-7.5-11-7.5-1.4 0-2.74.25-3.98.7l2.17 2.17C10.74 7.13 11.35 7 12 7zM2 4.27l2.28 2.28.46.46C3.08 8.3 1.78 10.02 1 12c1.73 4.39 6 7.5 11 7.5 1.55 0 3.03-.3 4.38-.84l.42.42L19.73 22 21 20.73 3.27 3 2 4.27zM7.53 9.8l1.55 1.55c-.05.21-.08.43-.08.65 0 1.66 1.34 3 3 3 .22 0 .44-.03.65-.08l1.55 1.55c-.67.33-1.41.53-2.2.53-2.76 0-5-2.24-5-5 0-.79.2-1.53.53-2.2zm4.31-.78l3.15 3.15.02-.16c0-1.66-1.34-3-3-3l-.17.01z" fill="currentColor"/>
                                    </svg>`
                        }    
                            </button>
                            <button class="toggle-btn ${isActive ? 'active' : ''} ${isNonPremiumCTA ? 'disabled-btn' : ''}"
                                    style="padding: 5px 10px; background: ${isNonPremiumCTA ? '#ccc' : (isActive ? 'rgba(76,175,80,0.5)' : 'rgba(244,67,54,0.5)')}; 
                                        color: white; border: none; border-top-left-radius: 0px;border-bottom-left-radius: 0px;${hasIframe ? 'border-top-right-radius:0px;border-bottom-right-radius:0px;' : 'border-top-right-radius:8px; border-bottom-right-radius:8px;'} cursor: ${isNonPremiumCTA ? 'not-allowed' : 'pointer'};opacity:${isNonPremiumCTA ? '0.5' : '1'};" aria-label="${wiEscapeHtmlAttr(tab_text)}" title="${wiEscapeHtmlAttr(tab_text)}" data-cta-num="${ctaId}" data-position="${positionText}" data-status="${isActive ? 'on' : 'off'}">
                                        <span aria-hidden="true">${tab_text}</span>${positionIcon}
                            </button>
                            ${hasIframe ? `
                                <button class="cta-reload-btn ${isNonPremiumCTA ? 'disabled-btn' : ''}" type="button" title="Reload iframe" aria-label="Reload iframe" style="display:inline-flex;align-items:center;justify-content:center;padding:4px;width:26px;height:26px;border:1px solid rgba(0,0,0,0.2); border-top-right-radius: 8px;border-bottom-right-radius: 8px; border-top-left-radius: 0px; border-bottom-left-radius: 0px;background:#fff;color:#111;cursor:${isNonPremiumCTA ? 'not-allowed' : 'pointer'};opacity:${isNonPremiumCTA ? '0.5' : '1'};">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="23 4 23 10 17 10"></polyline>
                                        <polyline points="1 20 1 14 7 14"></polyline>
                                        <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10"></path>
                                        <path d="M20.49 15a9 9 0 0 1-14.85 3.36L1 14"></path>
                                    </svg>
                                </button>` : ''}
                        </div>
                        ${!isLastCTA ? '<hr class="hr-line-on-off">' : ''}
                    `;

                    toggleContainer.append(toggleButton);
                }
            }
            this.mountLiveQaAdminToggle();
            this.ensureCtaScrollArrows();
        }

        /**
         * Mobile-only (CSS: max-width 991.98px): two sticky arrow tiles at the ends of the host CTA
         * bar scroll the CTA row sideways (Tobias 2026-10-03, "pfeil links 1,2,3 … pfeilkästchen
         * rechts"). They are real buttons inside #cta-controls-bar, so the bar stays the single
         * scroll container and the chevron handle (.toggle-icon-container) is untouched. On desktop
         * the CSS hides them (display:none) — the desktop layout is byte-for-byte unchanged.
         */
        ensureCtaScrollArrows() {
            const bar = document.getElementById('cta-controls-bar');
            if (!bar) {
                return;
            }

            // Host-scoped labels, same path as the reload dialog (cta_reload_confirm_*): the server
            // localizes WEBINARIGNITION.hostTranslations; the English source string is the fallback,
            // so a missing/newer key never yields an empty label. These two arrow keys
            // (cta_scroll_left / cta_scroll_right) still have to be added server-side.
            const t = wiHostTranslations();
            const leftLabel = t.cta_scroll_left || 'Scroll CTA bar left';
            const rightLabel = t.cta_scroll_right || 'Scroll CTA bar right';

            const chevron = (dir) => dir === 'left'
                ? '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>'
                : '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>';

            let left = bar.querySelector('.wi-cta-scroll-left');
            if (!left) {
                left = document.createElement('button');
                left.type = 'button';
                left.className = 'wi-cta-scroll-arrow wi-cta-scroll-left';
                left.setAttribute('aria-label', leftLabel);
                left.setAttribute('title', leftLabel);
                left.innerHTML = chevron('left');
            }
            let right = bar.querySelector('.wi-cta-scroll-right');
            if (!right) {
                right = document.createElement('button');
                right.type = 'button';
                right.className = 'wi-cta-scroll-arrow wi-cta-scroll-right';
                right.setAttribute('aria-label', rightLabel);
                right.setAttribute('title', rightLabel);
                right.innerHTML = chevron('right');
            }

            // Keep the two tiles at the very ends of the scroller, whatever else mounts into the bar
            // (the viewer count and the Q&A toggle slot are prepended elsewhere).
            if (bar.firstElementChild !== left) {
                bar.insertBefore(left, bar.firstChild);
            }
            if (bar.lastElementChild !== right) {
                bar.appendChild(right);
            }

            // Gescrollt wird die LEISTE: #cta-toggle-container hat display:contents, die Kacheln
            // sind also direkt Kinder der Leiste und sie ist der eine Scrollbereich (so ist der
            // Aufbau seit Oktober gedacht). Ein eigener Scrollkasten haette keine Masse.
            const scroller = () => bar;
            const step = () => {
                const sEl = scroller();
                const firstTile = sEl.querySelector('.cta-toggle');
                const tileWidth = firstTile ? firstTile.getBoundingClientRect().width : 0;
                // One CTA tile per click; without a measurable tile a sensible portion of the row.
                return tileWidth > 0 ? Math.round(tileWidth) + 8 : Math.max(120, Math.round(sEl.clientWidth * 0.8));
            };

            // Idempotent per ELEMENT, not per manager instance. The room loads this file twice
            // (two registered handles, see the file header), and the second run calls
            // window.wiLiveCtaManager.destroy() before building its own manager;
            // removeEventHandlers() only drops jQuery-namespaced handlers, never these native
            // listeners, and the old per-instance flag died with the old instance. So the SAME
            // button node collected a second click listener and one tap scrolled two tiles. The
            // marker lives on the DOM node, which outlives the instance — ensureCtaScrollArrows()
            // reuses the two buttons (it never recreates them; toggleContainer.empty() clears only
            // #cta-toggle-container, not the bar). A rebuilt button is a fresh, unmarked node and
            // gets exactly one binding again.
            const bindOnce = (el, flag, apply) => {
                if (!el || el[flag]) {
                    return;
                }
                el[flag] = true;
                apply();
            };
            bindOnce(left, '__wiCtaArrowBound', () => {
                left.addEventListener('click', (e) => {
                    e.preventDefault();
                    scroller().scrollBy({ left: -step(), behavior: 'smooth' });
                });
            });
            bindOnce(right, '__wiCtaArrowBound', () => {
                right.addEventListener('click', (e) => {
                    e.preventDefault();
                    scroller().scrollBy({ left: step(), behavior: 'smooth' });
                });
            });
            bindOnce(bar, '__wiCtaScrollArrowsWired', () => {
                const sEl = scroller();
                if (sEl) { sEl.addEventListener('scroll', () => this.updateCtaScrollArrows(), { passive: true }); }
                window.addEventListener('resize', () => this.updateCtaScrollArrows());
            });

            this.updateCtaScrollArrows();
            // Widths settle after fonts/layout — recompute once more so the arrows are not stuck
            // disabled on first paint.
            setTimeout(() => this.updateCtaScrollArrows(), 350);
        }

        /**
         * Arrow state from the scroll position: no left arrow at the start, no right arrow at the
         * end, both disabled when the bar has nothing to scroll at all. Keeps the tiles in place
         * (disabled, not removed) so the layout never jumps.
         */
        updateCtaScrollArrows() {
            const bar = document.getElementById('cta-controls-bar');
            if (!bar) {
                return;
            }
            const left = bar.querySelector('.wi-cta-scroll-left');
            const right = bar.querySelector('.wi-cta-scroll-right');
            if (!left || !right) {
                return;
            }
            const sEl = bar;
            const max = sEl.scrollWidth - sEl.clientWidth;
            const scrollable = max > 4;
            // Die Pfeile erscheinen nur, wenn die Leiste wirklich ueberlaeuft (Tobias 22.10.:
            // "diese Pfeile braucht es auch nur, wenn wirklich CTAs da sind, die Platz brauchen").
            bar.classList.toggle('wi-cta-bar-scrollable', scrollable);
            const atStart = sEl.scrollLeft <= 2;
            const atEnd = sEl.scrollLeft >= max - 2;
            left.classList.toggle('wi-cta-arrow-disabled', !scrollable || atStart);
            right.classList.toggle('wi-cta-arrow-disabled', !scrollable || atEnd);
            left.disabled = !scrollable || atStart;
            right.disabled = !scrollable || atEnd;
        }

        getCtaPositionIconHtml(position) {
            if (position === 'overlay') {
                return '<svg class="wi-cta-position-icon wi-cta-position-icon-overlay" aria-label="Overlay" role="img" width="15" height="15" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="margin-left:6px;vertical-align:-2px;display:inline-block;">' +
                    '<rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="2"/>' +
                    '<rect x="7" y="9" width="10" height="6" rx="1" fill="currentColor" opacity="0.85"/>' +
                    '</svg>';
            }

            return '<svg class="wi-cta-position-icon wi-cta-position-icon-sidebar" aria-label="Sidebar" role="img" width="15" height="15" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="margin-left:6px;vertical-align:-2px;display:inline-block;">' +
                '<rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="2"/>' +
                '<path d="M15 5v14" stroke="currentColor" stroke-width="2"/>' +
                '<rect x="16.5" y="7.5" width="2.5" height="9" rx="0.8" fill="currentColor" opacity="0.85"/>' +
                '</svg>';
        }

        // startPolling() {
        //     this.pollWebinarStatus({
        //         data: {
        //             action: 'webinarignition_broadcast_msg_poll_callback',
        //             security: this.settings.nonce,
        //             id: this.settings.webinar.id,
        //             lead_id: this.settings.lead_id, 
        //             ip: this.settings.ip,
        //             isPreview: this.settings.isPreview
        //         }
        //     });
        // }

        // pollWebinarStatus(options) {
        //     const settings = $.extend({
        //         method: 'GET',
        //         dataType: 'json',
        //         interval: 1000,
        //         data: {},
        //         url: ajaxurl
        //     }, options);

        //     const poll = () => {
        //         $.ajax({
        //             url: settings.url,
        //             method: settings.method,
        //             dataType: settings.dataType,
        //             data: settings.data,
        //             success: (jsonString) => {
        //                 this.handlePollResponse(jsonString);
        //                 setTimeout(poll, settings.interval);
        //             },
        //             error: (xhr, status, error) => {
        //                 console.error("Error in AJAX request: ", status, error);
        //                 setTimeout(poll, settings.interval);
        //             }
        //         });
        //     };

        //     poll();
        // }

        /**
         * Socket payloads may use webinar_id and/or id (e.g. webinarID-12).
         */
        expectedSiteKey() {
            const c = window.WEBINARIGNITION || {};
            return String(c.siteKey || c.site_key || '');
        }

        socketPayloadMatchesThisWebinar(data) {
            if (!data || typeof data !== 'object') {
                return false;
            }
            const cur = String(this.settings.webinar && this.settings.webinar.id !== undefined && this.settings.webinar.id !== null
                ? this.settings.webinar.id
                : '');
            if (!cur || cur === 'undefined') {
                return false;
            }
            const expectedSk = this.expectedSiteKey();
            if (expectedSk && data.site_key !== undefined && String(data.site_key) !== expectedSk) {
                return false;
            }
            if (data.webinar_id !== undefined && String(data.webinar_id) === cur) {
                return true;
            }
            if (data.id !== undefined && data.id !== null) {
                const s = String(data.id);
                const m = /^webinarID-(\d+)$/i.exec(s);
                if (m && m[1] === cur) {
                    return true;
                }
                if (s === cur) {
                    return true;
                }
            }
            return false;
        }

        socketPayloadHasWebinarScope(data) {
            return !!(data && typeof data === 'object' && (data.webinar_id !== undefined || data.id !== undefined));
        }

        normalizeSocketPayload(data) {
            if (!data || typeof data !== 'object') {
                return data;
            }
            if (data.data && typeof data.data === 'object') {
                return $.extend({}, data, data.data, data.data.data && typeof data.data.data === 'object' ? data.data.data : {});
            }
            return data;
        }

        getMasterSwitchStatusFromPayload(data) {
            if (!data || typeof data !== 'object') {
                return '';
            }
            return String(data.webinar_switch_status || data.webinar_switch || data.status || '').toLowerCase();
        }

        isMasterSwitchPayload(data) {
            const action = String((data && (data.action || data.kind)) || '').toLowerCase();
            return action === 'webinar_status_updated' || action === 'master_switch_status_updated' || !!this.getMasterSwitchStatusFromPayload(data);
        }

        isAdminLiveRoom() {
            const el = document.getElementById('is-user-admin');
            return !!(el && el.value === '1');
        }

        isPreviewSurface() {
            if (this.settings.isPreview) {
                return true;
            }
            const params = new URLSearchParams(window.location.search);
            if (params.get('preview') === 'true') {
                return true;
            }
            const wi = window.WEBINARIGNITION;
            if (wi && (wi.is_preview === true || wi.is_preview === 1 || wi.is_preview === '1')) {
                return true;
            }
            const lids = [params.get('lid'), wi && wi.leadId, wi && wi.lid];
            for (let i = 0; i < lids.length; i++) {
                if (lids[i] === undefined || lids[i] === null) {
                    continue;
                }
                const s = String(lids[i]);
                if (s === '11111' || s === '[lead_id]') {
                    return true;
                }
            }
            return false;
        }

        masterSwitchIgnoredRedirectMessage(status) {
            switch (status) {
                case 'countdown':
                    return 'Redirect impulse to the thank-you page. Ignored.';
                case 'live':
                    return 'Redirect impulse to the live room. Ignored.';
                case 'replay':
                    return 'Redirect impulse to the replay. Ignored.';
                case 'closed':
                    return 'Redirect impulse to the closed page. Ignored.';
                default:
                    return 'Redirect impulse ignored.';
            }
        }

        showPreviewRedirectToast(status) {
            const message = this.masterSwitchIgnoredRedirectMessage(status);
            $('.wi-ms-preview-toast').remove();
            const toast = $(`
                <div class="wi-ms-preview-toast wi-socket-notification wi-notification-info" style="
                    position: fixed;
                    top: 20px;
                    right: 20px;
                    background: #2196f3;
                    color: white;
                    padding: 12px 20px;
                    border-radius: 4px;
                    box-shadow: 0 2px 8px rgba(0,0,0,0.2);
                    z-index: 10000;
                    font-size: 14px;
                    max-width: 300px;
                    word-wrap: break-word;
                "></div>
            `);
            toast.text(message);
            $('body').append(toast);
            setTimeout(() => {
                toast.fadeOut(300, () => {
                    toast.remove();
                });
            }, 4000);
        }

        hasClientLeadPlaceholderMap() {
            const wi = window.WEBINARIGNITION;
            if (!wi || !wi.cta_lead_data || typeof wi.cta_lead_data !== 'object') {
                return false;
            }
            return Object.keys(wi.cta_lead_data).length > 0;
        }

        shouldUseClientLeadPlaceholderFill() {
            return this.hasClientLeadPlaceholderMap();
        }

        shouldUseSharedCtaFetch() {
            if (this.isAdminLiveRoom()) {
                return false;
            }
            if (this.settings.host_preview_key) {
                return false;
            }
            // #FUND2: the shared payload is lead-neutral and keeps `wi_at={WI_AT}` so THIS client
            // can fill it from its per-lead map. Ask for it only while that map can really fill
            // something — `typeof [] === 'object'`, so an EMPTY `cta_lead_data` (a CTA whose stored
            // text carries no {TOKEN} at all, e.g. the brace-less `wi_at=WI_AT` form
            // wi_cta_wi_at_restore() exists for) used to take the shared route and then had
            // nothing to fill: the participant's link read `wi_at={WI_AT}` and no discount applied.
            // Without a map the lead-aware poll is the right one — it resolves the token
            // server-side for this lead, or empties the parameter.
            return this.hasClientLeadPlaceholderMap();
        }

        getCtaPollAction() {
            return this.shouldUseSharedCtaFetch()
                ? 'webinarignition_broadcast_msg_poll_shared_callback'
                : 'webinarignition_broadcast_msg_poll_callback';
        }

        fillLeadPlaceholders(html) {
            if (html === null || html === undefined) {
                return html;
            }
            const wi = window.WEBINARIGNITION;
            const map = wi && wi.cta_lead_data;
            if (!map || typeof map !== 'object') {
                return html;
            }
            let out = String(html);
            // #salutation (2026-09-30): an EMPTY mapped salutation drops the whole pair instead of
            // leaving `salutation=` in the buyer's order form — the same rule the server-side pass
            // applies (wi_cta_replace_bare_url_placeholders(), inc/callback.php). Only the pair
            // wi_agent_checkout_build_url() writes is touched: it must carry our token or be empty,
            // so a value the HOST put into his own URL (`&salutation=Herr`) is never removed. The
            // leading `?` form is not produced by the builder and is left alone on purpose.
            // #EMPTY (2026-09-30): wiDropEmptyUrlPairs() in fillBareIframeLeadParams() already
            // takes every valueless pair out — this stays as the net for an address that still
            // carries an emptied `salutation=` from an older payload.
            if (!map['{SALUTATION_CODE}']) {
                out = out.replace(
                    /(?:&amp;|&#0*38;|&)salutation=(?:\{SALUTATION_CODE\})?(?=[&"'<>\s]|$)/g,
                    ''
                );
            }
            const keys = Object.keys(map).sort((a, b) => b.length - a.length);
            for (let i = 0; i < keys.length; i++) {
                const token = keys[i];
                if (Object.prototype.hasOwnProperty.call(map, token) && token && out.indexOf(token) !== -1) {
                    out = out.split(token).join(map[token]);
                }
                const encToken = encodeURIComponent(token);
                const encValue = encodeURIComponent(map[token] || '');
                if (encToken && encValue && out.indexOf(encToken) !== -1) {
                    out = out.split(encToken).join(encValue);
                }
            }
            out = this.fillBareIframeLeadParams(out, map);
            return out;
        }

        // WI participant prefill (CTA iframes: WI Reg, Groundhogg calendar, CRM embeds).
        // Source: WEBINARIGNITION.cta_lead_data from live-room seed (no extra poll).
        // Priority: input[type=email|tel] -> autocomplete -> #email/#first_name/#last_name/#phone -> WI #opt* -> name/id alias.
        // Multi-step widgets (GH date/time then form): MutationObserver + delayed retries on same-origin nested iframes.
        // Never overwrite non-empty values; placeholder text counts as empty (John/Doe defaults).
        syncParticipantPrefillProfile() {
            const wi = window.WEBINARIGNITION;
            if (!wi || !wi.cta_lead_data || typeof wi.cta_lead_data !== 'object') {
                return null;
            }
            const map = wi.cta_lead_data;
            const profile = {
                email: map['{EMAIL}'] || '',
                firstName: map['{FIRSTNAME}'] || '',
                lastName: map['{LASTNAME}'] || '',
                fullName: map['{FULLNAME}'] || map['{NAME}'] || '',
                salutation: map['{SALUTATION}'] || '',
                phone: map['{PHONENUM}'] || '',
                reason: map['{REASON}'] || ''
            };
            wi.wi_participant_prefill = profile;
            return profile;
        }

        wiNormPrefillFieldName(name) {
            return (name || '').toString().toLowerCase().replace(/[\s_-]+/g, '');
        }

        isEmptyPrefillField(el) {
            if (!el) {
                return false;
            }
            const tag = (el.tagName || '').toLowerCase();
            if (tag === 'select') {
                return !String(el.value || '').trim();
            }
            if (el.type === 'checkbox' || el.type === 'radio') {
                return false;
            }
            const val = String(el.value || '').trim();
            if (!val) {
                return true;
            }
            const ph = String(el.placeholder || '').trim();
            if (ph && val === ph) {
                return true;
            }
            return false;
        }

        setPrefillFieldValue(el, value) {
            if (!el || value === null || value === undefined || value === '') {
                return;
            }
            if (!this.isEmptyPrefillField(el)) {
                return;
            }
            el.value = String(value);
            try {
                el.dispatchEvent(new Event('input', { bubbles: true }));
                el.dispatchEvent(new Event('change', { bubbles: true }));
            } catch (e) {
                // ignore
            }
        }

        fillParticipantIdentityInDocument(doc) {
            if (!doc || !this.shouldUseClientLeadPlaceholderFill()) {
                return;
            }
            const profile = this.syncParticipantPrefillProfile();
            if (!profile) {
                return;
            }
            const root = doc.body || doc.documentElement;
            if (!root) {
                return;
            }
            root.querySelectorAll('input[type="email"]').forEach((el) => {
                this.setPrefillFieldValue(el, profile.email);
            });
            root.querySelectorAll('input[type="tel"]').forEach((el) => {
                this.setPrefillFieldValue(el, profile.phone);
            });
            // autocomplete is a TOKEN LIST, never a single word: a real checkout writes
            // "section-billing billing given-name" (measured on the demo, WooCommerce block
            // checkout, 30.09.2026). `[autocomplete="given-name"]` is an exact match and therefore
            // never hits — the first name stayed empty in the very checkout Tobias wants filled.
            // `~=` compares ONE token, which is what the attribute really holds.
            root.querySelectorAll('input[autocomplete~="email"]').forEach((el) => {
                this.setPrefillFieldValue(el, profile.email);
            });
            root.querySelectorAll('input[autocomplete~="tel"]').forEach((el) => {
                this.setPrefillFieldValue(el, profile.phone);
            });
            root.querySelectorAll('input[autocomplete~="given-name"]').forEach((el) => {
                this.setPrefillFieldValue(el, profile.firstName || profile.fullName);
            });
            root.querySelectorAll('input[autocomplete~="family-name"]').forEach((el) => {
                this.setPrefillFieldValue(el, profile.lastName);
            });
            const stdIds = {
                email: profile.email,
                first_name: profile.firstName,
                last_name: profile.lastName,
                phone: profile.phone,
                mobile: profile.phone
            };
            Object.keys(stdIds).forEach((id) => {
                const el = doc.getElementById(id);
                if (el) {
                    this.setPrefillFieldValue(el, stdIds[id]);
                }
            });
            const wiIds = {
                optEmail: profile.email,
                optName: profile.firstName || profile.fullName,
                optFName: profile.firstName,
                optLName: profile.lastName,
                optPhone: profile.phone,
                optReason: profile.reason,
                optSalutation: profile.salutation
            };
            Object.keys(wiIds).forEach((id) => {
                const el = doc.getElementById(id);
                if (el) {
                    this.setPrefillFieldValue(el, wiIds[id]);
                }
            });
            root.querySelectorAll('input[type="text"], input:not([type])').forEach((el) => {
                const nn = this.wiNormPrefillFieldName(el.name || el.id || '');
                // Teilnamen statt Gleichheit: "billing_first_name" wird zu "billingfirstname" und
                // ist damit genauso ein Vornamensfeld wie "first_name". Ein Feld, in dem schon
                // etwas steht, wird nie ueberschrieben (setPrefillFieldValue).
                if (profile.email && (nn === 'email' || nn === 'eemail' || (nn.indexOf('email') !== -1 && nn.indexOf('confirm') === -1))) {
                    this.setPrefillFieldValue(el, profile.email);
                }
                if (profile.firstName && nn !== 'fullname' && nn.indexOf('confirm') === -1
                    && (nn === 'fname' || nn === 'firstname' || nn.indexOf('firstname') !== -1)) {
                    this.setPrefillFieldValue(el, profile.firstName);
                }
                if (profile.lastName && nn !== 'fullname'
                    && (nn === 'lname' || nn === 'lastname' || nn.indexOf('lastname') !== -1)) {
                    this.setPrefillFieldValue(el, profile.lastName);
                }
            });
        }

        fillParticipantIdentityInIframe(iframeEl) {
            if (!iframeEl) {
                return;
            }
            try {
                const doc = iframeEl.contentDocument || (iframeEl.contentWindow && iframeEl.contentWindow.document);
                if (doc) {
                    this.fillParticipantIdentityInDocument(doc);
                    this.observeParticipantPrefillInDocument(doc);
                    doc.querySelectorAll('iframe').forEach((nested) => {
                        this.fillParticipantIdentityInIframe(nested);
                    });
                }
            } catch (e) {
                // cross-origin
            }
        }

        observeParticipantPrefillInDocument(doc) {
            if (!doc || doc.__wiParticipantPrefillObserved) {
                return;
            }
            doc.__wiParticipantPrefillObserved = true;
            const self = this;
            const runFill = function () {
                self.fillParticipantIdentityInDocument(doc);
                doc.querySelectorAll('iframe').forEach((nested) => {
                    self.fillParticipantIdentityInIframe(nested);
                });
            };
            try {
                const target = doc.body || doc.documentElement;
                if (target && typeof MutationObserver !== 'undefined') {
                    const mo = new MutationObserver(function () {
                        runFill();
                    });
                    mo.observe(target, { childList: true, subtree: true, attributes: true, attributeFilter: ['value', 'class', 'style'] });
                }
            } catch (e) {
                // ignore
            }
        }

        shouldLazyDeferCtaContainer($container) {
            if (!$container || !$container.length) {
                return false;
            }
            const $overlayBtn = $container.closest('[id^="orderBTN"]');
            if ($overlayBtn.length) {
                if ($overlayBtn.hasClass('wi-cta-user-hidden')) {
                    return true;
                }
                if ($overlayBtn.css('display') === 'none') {
                    return true;
                }
            }
            const $pane = $container.closest('.wi-tab-pane');
            if ($pane.length) {
                if (!$pane.hasClass('active') && !$pane.hasClass('show')) {
                    return true;
                }
                if ($pane.css('display') === 'none') {
                    return true;
                }
            }
            if (!$container.is(':visible')) {
                return true;
            }
            return false;
        }

        shouldPreserveSidebarTabIframe($copy) {
            return this.shouldPreserveCtaIframeState($copy);
        }

        isCtaCopyInSidebarTab($copy) {
            if (!$copy || !$copy.length) {
                return false;
            }
            return $copy.closest('#webinarSidebar .wi-tab-pane, #webinarSidebarSlot .wi-tab-pane').length > 0;
        }

        isCtaCopyInOverlay($copy) {
            if (!$copy || !$copy.length || this.isCtaCopyInSidebarTab($copy)) {
                return false;
            }
            return $copy.closest('.timedUnderArea.test-7.hippopotemus, .timedUnderAreaOverlay.wi-cta-tab, [id^="orderBTN"]').length > 0;
        }

        shouldPreserveCtaIframeState($copy) {
            return this.isCtaCopyInSidebarTab($copy) || this.isCtaCopyInOverlay($copy);
        }

        isContainerCtaIframeMounted($container) {
            if (!$container || !$container.length) {
                return false;
            }
            const iframe = $container.find('iframe').get(0);
            return isCtaIframeMounted(iframe);
        }

        isContainerReadyForZeroTouch($container) {
            if (!$container || !$container.length) {
                return false;
            }
            return $container.find('iframe').filter(function () {
                return isCtaIframeReadyForZeroTouch(this);
            }).length > 0;
        }

        overlayCopyHasLoadedIframe(ctaId) {
            let loaded = false;
            $(`#orderBTNCopy${ctaId} iframe`).each(function () {
                const src = this.getAttribute('src') || this.src || '';
                if (src && src !== 'about:blank') {
                    loaded = true;
                    return false;
                }
            });
            return loaded;
        }

        preserveOverlayIframesOnSidebarToggle() {
            $('.timedUnderArea.test-7.hippopotemus [id^="orderBTNCopy"] iframe').each(function () {
                tryMarkCtaIframeMounted($(this));
            });
        }

        isContainerLoadedStable($container) {
            if (!$container || !$container.length) {
                return false;
            }
            return $container.find('iframe').filter(function () {
                return isCtaIframeLoadedStable(this);
            }).length > 0;
        }

        getCtaCopyContainer(ctaId, position) {
            const key = String(ctaId);
            if (position === 'overlay') {
                return $(`#orderBTNCopy${key}`);
            }
            return $(`#tab-new-tab-content${key} ${wiCtaCopySelector()}`).first();
        }

        /* ── #CTA-zwei Teil 1b (2026-10-02, Tobias): host stage control ─────────────────────────
         * The host's arrows/chips live inside the offer block (self-contained script
         * window.wiCommerceStages). They know the STAGE INDEX they mean but not the CTA slot, the
         * nonce or ajaxurl — those live here. This is the one bridge:
         *   • a host click travels to WordPress (webinarignition_update_cta_stage),
         *   • the server stores live_ctas[$slot]['active_stage'] and pushes `stage_changed`,
         *   • every PARTICIPANT's block applies the stage over the socket or the next poll.
         * Nothing is invented when the block carries no chain (old markup, single offer). */

        isHostViewer() {
            const el = document.getElementById('is-user-admin');
            return !!(el && String(el.value) === '1');
        }

        ctaIdForStageBlock(block) {
            let node = block;
            let kandidat = '';
            while (node && node.getAttribute) {
                const id = String(node.id || '');
                /* #CTA-ohne-Nummer (Tobias 15.10.2026): gemessen im Raum 9403 — die Kette lautete
                 *   .wi-commerce-cta-stages  →  #orderBTNCopy  (OHNE Ziffer)
                 *                            →  #orderBTNSidebar6
                 *                            →  #tab-new-tab-content6
                 * Das alte Muster verlangte die Ziffer DIREKT nach dem Namen (`orderBTNCopy\d+`),
                 * traf `orderBTNCopy` also nicht, und der erste Treffer kam erst zwei Ebenen höher —
                 * gemeldet wurde dann die falsche (oder gar keine) Nummer. Folge: der Host-Klick
                 * schrieb NICHTS, der Teilnehmer blieb auf Angebot 1 stehen. Gemessen: kein AJAX
                 * an `webinarignition_update_cta_stage`, `active_stage` blieb 0.
                 *
                 * Jetzt wird die ganze Kette gelesen: die ERSTE Zahl, die in einer der bekannten
                 * Container-Formen steht, gewinnt — die nächste am Block gewinnt vor einer weiter
                 * oben (der Block selbst weiss am besten, zu welchem CTA er gehört). Findet sich
                 * keine, ist das Ergebnis weiterhin '' und nichts wird angefasst. */
                if (id) {
                    const m = id.match(/^(?:orderBTNCopy|overlayOrderBTNCopy|orderBTNSidebar|tab-new-tab-content|overlayCta|wi-cta-?)[_-]?(\d+)/);
                    if (m && m[1]) {
                        if (!kandidat) {
                            kandidat = m[1];   // die ERSTE gefundene Nummer zählt (am nächsten am Block)
                        }
                    }
                }
                node = node.parentElement;
            }
            return kandidat;
        }

        ctaStageBlocks(ctaId) {
            const key = String(ctaId);
            const out = [];
            const selectors = [
                // §FUND2 (Prüfer, 2026-10-02): the server renders the CONTAINER ids with an
                // underscore (`orderBTNCopy_1`, `overlayOrderBTNCopy_1`, `wi-cta-1-tab`), while the
                // JS-built live room uses the plain form (`orderBTNCopy1`, `overlayCta1`). Cover
                // both spellings, or a server-rendered staged block (evergreen/classic layout)
                // would only ever be found by the "exactly one block" last resort.
                `#orderBTNCopy${key} .wi-commerce-cta-stages`,
                `#orderBTNCopy_${key} .wi-commerce-cta-stages`,
                `#overlayOrderBTNCopy${key} .wi-commerce-cta-stages`,
                `#overlayOrderBTNCopy_${key} .wi-commerce-cta-stages`,
                `#tab-new-tab-content${key} .wi-commerce-cta-stages`,
                `#tab-new-tab-content_${key} .wi-commerce-cta-stages`,
                `#overlayCta${key} .wi-commerce-cta-stages`,
                `#overlayCta_${key} .wi-commerce-cta-stages`,
                `#wi-cta-${key} .wi-commerce-cta-stages`,
                `#wi-cta-${key}-tab .wi-commerce-cta-stages`
            ];
            selectors.forEach((sel) => {
                $(sel).each(function () {
                    if (out.indexOf(this) === -1) {
                        out.push(this);
                    }
                });
            });
            if (!out.length) {
                /* Last resort: exactly ONE staged block on the page — it can only be this CTA's.
                 * With several blocks nothing is touched: switching the WRONG offer would be worse
                 * than not reacting at all. */
                const $all = $('.wi-commerce-cta-stages');
                if ($all.length === 1) {
                    out.push($all[0]);
                }
            }
            return out;
        }

        applyStageToBlocks(ctaId, stageIndex) {
            if (!window.wiCommerceStages || typeof window.wiCommerceStages.applyStage !== 'function') {
                return;
            }
            const blocks = this.ctaStageBlocks(ctaId);
            for (let i = 0; i < blocks.length; i++) {
                try {
                    window.wiCommerceStages.applyStage(blocks[i], stageIndex);
                } catch (e) {
                    // A block that cannot show the stage (no chain, old markup) is left as it is.
                }
            }
        }

        applyStageFromPayload(ctaId, cta) {
            if (!cta || cta.active_stage === undefined || cta.active_stage === null) {
                return;
            }
            const index = parseInt(cta.active_stage, 10);
            if (isNaN(index) || index < 0) {
                return;
            }
            const key = String(ctaId);
            if (window.liveCtas && window.liveCtas[key]) {
                window.liveCtas[key].active_stage = index;
            }
            /* The host just set this stage himself: do not let the answer to his own request snap
             * the offer back while that request is still travelling (a poll can land between the
             * click and the AJAX response). Same grace the on/off toggle already uses. */
            if (this.isHostViewer() && this.recentLocalStageAt[key] && (Date.now() - this.recentLocalStageAt[key]) < this.ctaToggleGraceMs) {
                return;
            }
            this.applyStageToBlocks(key, index);
        }

        /* Called by window.wiCommerceStages when the host clicks an arrow or a chip. The role is
         * checked again here — a participant (or old markup whose chips are visible to everyone)
         * must never control another participant's stage. */
        emitCtaStageChange(block, stageIndex) {
            if (!this.isHostViewer()) {
                return;
            }
            const ctaId = this.ctaIdForStageBlock(block);
            if (ctaId === '') {
                return;
            }
            this.updateCTAStage(ctaId, stageIndex);
        }

        updateCTAStage(ctaId, stageIndex) {
            const key = String(ctaId);
            const index = parseInt(stageIndex, 10);
            if (isNaN(index) || index < 0) {
                return;
            }
            this.recentLocalStageAt[key] = Date.now();
            if (window.liveCtas && window.liveCtas[key]) {
                window.liveCtas[key].active_stage = index;
            }
            $.ajax({
                url: ajaxurl,
                method: 'POST',
                data: {
                    action: 'webinarignition_update_cta_stage',
                    id: this.settings.webinar.id,
                    cta_id: key,
                    active_stage: index,
                    security: this.settings.nonce,
                    client_id: this.ctaClientId
                },
                success: (response) => {
                    if (response && response.success) {
                        if (window.liveCtas && window.liveCtas[key]) {
                            window.liveCtas[key].active_stage = index;
                        }
                    } else if (response && response.data && response.data.message) {
                        console.error('Failed to update CTA stage:', response.data.message);
                    }
                },
                error: (xhr, status, error) => {
                    console.error('AJAX error updating CTA stage:', error);
                }
            });
        }

        // #A959: loaded CTA iframes stay alive; only explicit reload may reset src/DOM.
        mayMutateCtaIframe($container, reason) {
            if (!$container || !$container.length) {
                return false;
            }
            if (reason === 'explicit-reload') {
                return true;
            }
            return !this.isContainerLoadedStable($container);
        }

        ctaTrace(entry) {
            wiCtaTrace(entry);
        }

        shouldReplaceCtaCopyHtml($container, html) {
            if (!$container || !$container.length || !html) {
                return false;
            }
            const copyHtml = $container.html();
            const deferred = this.deferIframeSrcInHtml(html);
            return copyHtml !== html && copyHtml !== deferred;
        }

        /**
         * #A-CTA-LIVE (2026-09-30, Tobias): die Inhalts-Aenderung erreicht den Raum, OHNE den
         * geladenen Angebots-Rahmen anzufassen (Helfer oben, wiCtaPatchKeepingFrames).
         *
         * Kein clearCtaIframeMounted/wiResetCtaIframeLoaded hier: die Marke "dieser Rahmen ist
         * geladen" ist der Beweis, dass es der Rahmen des Teilnehmers ist — sie wird nicht
         * weggeworfen. Nur die Buchhaltung des Raums (Ladeschleier, Ready-Bindung) laeuft nach.
         *
         * @return {boolean} True = die Kopie ist jetzt auf dem neuen Stand. False = die Formen
         *                   passen nicht zusammen; dann wurde NICHTS angefasst.
         */
        patchCtaCopyHtmlKeepingFrames($container, html, meta) {
            meta = meta || {};
            if (!$container || !$container.length || !html) {
                return false;
            }
            const liveRoot = $container[0];
            const nextRoot = $('<div></div>').html(this.deferIframeSrcInHtml(html))[0];
            if (!wiCtaPatchKeepingFrames(liveRoot, nextRoot)) {
                this.ctaTrace($.extend({
                    phase: 'apply',
                    action: 'content-patch-refused',
                    stable: true
                }, meta));
                /* Der Auftrag-3-Fall: die Form passt nicht zusammen (Rahmen dazu oder weg). Es wird
                 * NICHTS neu gebaut und NICHTS geloescht — die Eingabe bleibt, die Aenderung kommt
                 * bei diesem Teilnehmer nicht an. Der Host bekommt dazu EINEN ruhigen Satz. */
                this.notifyHostCtaStructureDeferred();
                return false;
            }
            this.ctaTrace($.extend({
                phase: 'apply',
                action: 'content-patch-keep-frame',
                stable: true
            }, meta));
            wiSyncCtaIframeLoading($container);
            wiBindCtaIframeLoadStack($container);
            wiBindCtaCopyContentReady($container);
            return true;
        }

        /**
         * Ein ruhiger Satz an den HOST, wenn eine CTA-Aenderung die FORM des Angebots veraendert
         * (Rahmen kommt dazu oder weg) und deshalb nicht nachgezogen werden kann
         * (Tobias 2026-09-30).
         *
         * Warum kein Neuaufbau: neu laden hiesse, dem Teilnehmer die halb ausgefuellte Kasse
         * wegzuwerfen — "das fuehlt sich bloed an, neuzuladen statt einfach nur den Parameter nicht
         * zu nutzen". Also bleibt der Rahmen, wie er ist, und der Host erfaehrt in EINEM ruhigen
         * Satz, dass seine Aenderung nur die erreicht, die das Angebot frisch oeffnen.
         *
         * Nur der Host sieht ihn (Teilnehmer nie). Kein Fenster, kein Ton, keine Farbe, kein
         * Speichern-Knopf — die Zeile verschwindet von selbst und laesst sich wegklicken.
         */
        notifyHostCtaStructureDeferred() {
            if (!this.isAdminLiveRoom()) {
                return;
            }
            const T = (window.WEBINARIGNITION && window.WEBINARIGNITION.translations) ? window.WEBINARIGNITION.translations : {};
            const text = T.cta_live_structure_deferred
                || 'An offer frame was added or removed. Participants who already have the offer open keep what they typed and see this change the next time they open it.';
            $('#wi-cta-structure-notice').remove();
            const $notice = $('<div id="wi-cta-structure-notice"></div>').css({
                position: 'fixed', left: '50%', bottom: '18px', transform: 'translateX(-50%)',
                background: 'rgba(20,20,20,0.92)', color: '#fff', padding: '10px 14px',
                borderRadius: '6px', fontSize: '13px', lineHeight: '1.45', maxWidth: '560px',
                zIndex: 9998, display: 'flex', alignItems: 'flex-start', gap: '10px'
            });
            $('<div></div>').css({ flex: '1 1 auto' }).text(text).appendTo($notice);
            $('<button type="button" aria-label="Close"></button>')
                .text('×')
                .css({
                    flex: '0 0 auto', border: '0', background: 'transparent', color: '#fff',
                    fontSize: '16px', lineHeight: '1', cursor: 'pointer', padding: '0 2px'
                })
                .on('click', () => $notice.remove())
                .appendTo($notice);
            $('body').append($notice);
            window.setTimeout(() => {
                $notice.fadeOut(300, () => $notice.remove());
            }, 9000);
        }

        /**
         * #A-CTA-LIVE (2026-09-30, Tobias): eine CTA-Aenderung an einen geladenen Rahmen
         * weitergeben, ohne ihn neu zu bauen.
         *
         * Was hier absichtlich NICHT passiert: kein createOuterCTA/createOverlayCTA (die bauen die
         * Huelle neu), kein applyIframeVersion, kein clearCtaIframeMounted.
         *
         * @param {string|number} ctaId CTA-Kennung.
         * @param {Object}        cta   CTA-Zeile (Platzhalter bereits gefuellt).
         * @return {boolean} True = die Aenderung steht im Raum.
         */
        applyCtaContentInPlace(ctaId, cta) {
            if (!cta) {
                return false;
            }
            const position = cta.cta_position === 'overlay' ? 'overlay' : 'outer';
            const $copy = this.getCtaCopyContainer(ctaId, position);
            if (!$copy.length) {
                return false;
            }
            const html = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '');
            if (!html) {
                return false;
            }
            const applied = this.setCtaCopyHtmlIfChanged($copy, html, {
                source: 'content-patch',
                ctaId: String(ctaId)
            });
            if (position === 'outer') {
                /* Der gruene Knopf liegt NEBEN der Kopie (nicht in ihr) — ihn nachzuziehen fasst
                 * keinen Rahmen an und haelt ihn mit button_url/button_text im Schritt
                 * (dieselbe Regel wie createOuterCTA). */
                const $area = $(`#orderBTNAreaPanel${ctaId}`);
                const buttonHtml = this.buildTimedCtaButtonHtml(cta);
                if (buttonHtml) {
                    if ($area.length) {
                        if ($area.html() !== buttonHtml) {
                            $area.html(buttonHtml);
                        }
                    } else {
                        $(`#orderBTNSidebar${ctaId}`).append(`<div id="orderBTNAreaPanel${ctaId}">${buttonHtml}</div>`);
                    }
                } else {
                    $area.remove();
                }
            }
            return applied;
        }

        setCtaCopyHtmlIfChanged($container, html, meta) {
            meta = meta || {};
            if (!$container || !$container.length || !html) {
                return false;
            }
            const stable = this.isContainerLoadedStable($container);
            if (stable && (!meta.forceReplace)) {
                /* #A-CTA-LIVE (2026-09-30, Tobias): "dann koennen wir ja alle Aenderungen bei den
                 * CTAs direkt an den Live-Raum weitergeben … Du schaust nur, dass die iframe-Huelle
                 * keine neue Sitzung, kein neues Token aufmacht." Ein geladener Rahmen wird weiter
                 * NIE neu gebaut — aber die Aenderung wird auch nicht mehr mit ihm weggeworfen:
                 * die Kopie wird an Ort und Stelle nachgezogen, der Rahmen bleibt stehen. */
                if (this.patchCtaCopyHtmlKeepingFrames($container, html, meta)) {
                    return true;
                }
                this.ctaTrace($.extend({
                    phase: 'apply',
                    action: 'content-replace-skip-stable',
                    stable: true
                }, meta));
                return false;
            }
            if (!this.shouldReplaceCtaCopyHtml($container, html)) {
                this.ctaTrace($.extend({
                    phase: 'apply',
                    action: 'content-replace-skip',
                    stable: stable
                }, meta));
                return false;
            }
            this.ctaTrace($.extend({
                phase: 'apply',
                action: 'content-replace',
                stable: stable
            }, meta));
            this.setCtaCopyHtml($container, html, { reason: 'content-replace', source: meta.source || '' });
            return true;
        }

        applyOverlayCtaUserHide(ctaId) {
            const $orderBtn = $(`#orderBTN${ctaId}`);
            if (!$orderBtn.length) {
                return;
            }
            $orderBtn.addClass('wi-cta-user-hidden').attr('aria-hidden', 'true');
            // D2 — the stashed panel stays mounted (only shifted off-screen, #A957) so the
            // checkout iframe survives the hide. Everything inside it is aria-hidden now, and a
            // focusable child in an aria-hidden subtree is a focus trap for screen readers: the
            // "Hide offer" (X) icon must leave the tab order while the panel is hidden.
            this.setOverlayCtaHideIconHidden($orderBtn, true);
            if (this.overlayCopyHasLoadedIframe(ctaId)) {
                $orderBtn.addClass('wi-overlay-cta-stashed');
                $orderBtn[0].style.removeProperty('display');
                $(`#orderBTNCopy${ctaId} iframe`).each(function () {
                    tryMarkCtaIframeMounted($(this));
                });
            } else {
                $orderBtn.removeClass('wi-overlay-cta-stashed');
                $orderBtn[0].style.setProperty('display', 'none', 'important');
            }
        }

        clearOverlayCtaUserHide(ctaId) {
            const $orderBtn = $(`#orderBTN${ctaId}`);
            if ($orderBtn.length) {
                $orderBtn.removeClass('wi-cta-user-hidden wi-overlay-cta-stashed').removeAttr('aria-hidden');
                $orderBtn[0].style.removeProperty('display');
                this.setOverlayCtaHideIconHidden($orderBtn, false);
            }
        }

        /**
         * D2 — mirror the panel's hidden state on its own hide icon (X): while the panel is
         * aria-hidden/stashed the icon must not be focusable, and when the offer is shown again
         * it must be reachable by keyboard exactly as before (the markup ships tabindex="0").
         */
        setOverlayCtaHideIconHidden($orderBtn, hidden) {
            const $icon = $orderBtn.find('.cta-overlay-hide-icon');
            if (!$icon.length) {
                return;
            }
            if (hidden) {
                $icon.attr('tabindex', '-1').attr('aria-hidden', 'true');
            } else {
                $icon.attr('tabindex', '0').removeAttr('aria-hidden');
            }
        }

        deferIframeSrcInHtml(html) {
            if (!html || typeof html !== 'string') {
                return html;
            }
            return html.replace(/<iframe\b([^>]*)>/gi, (full, attrs) => {
                if (/data-wi-lazy-src\s=/i.test(attrs)) {
                    return full;
                }
                const srcMatch = attrs.match(/\ssrc\s=\s*(["'])([\s\S]*?)\1/i);
                if (!srcMatch) {
                    return full;
                }
                const src = srcMatch[2];
                if (!src || src === 'about:blank') {
                    return full;
                }
                /* #A-CTA-LIVE (2026-09-30): die Adresse geht durch dieselbe Regel wie jede andere —
                 * was niemand fuellen kann, wird nicht benutzt. Sonst laedt der Rahmen eine Adresse
                 * mit offener Stelle und gilt danach fuer immer als "nicht fertig". */
                const cleaned = wiDropUnresolvableUrlParams(src);
                let newAttrs = attrs.replace(/\ssrc\s=\s*(["'])([\s\S]*?)\1/i, '');
                newAttrs += ' data-wi-lazy-src="' + String(cleaned).replace(/"/g, '&quot;') + '"';
                return '<iframe' + newAttrs + '>';
            });
        }

        setCtaCopyHtml($container, html, options) {
            options = options || {};
            if (!$container || !$container.length) {
                return false;
            }
            const reason = options.reason || 'content-replace';
            if (!this.mayMutateCtaIframe($container, reason)) {
                this.ctaTrace({
                    phase: 'apply',
                    action: 'setCtaCopyHtml-skip-stable',
                    stable: true,
                    source: options.source || ''
                });
                return false;
            }
            this.ctaTrace({
                phase: 'apply',
                action: 'setCtaCopyHtml',
                stable: this.isContainerLoadedStable($container),
                source: options.source || ''
            });
            clearCtaIframeMounted($container);
            wiResetCtaIframeLoaded($container);
            $container.html(this.deferIframeSrcInHtml(html));
            wiSyncCtaIframeLoading($container);
            wiBindCtaIframeLoadStack($container);
            wiBindCtaCopyContentReady($container);
            return true;
        }

        restoreLazyDeferForHiddenIframes() {
            const self = this;
            $(wiCtaCopySelector()).each(function () {
                const $copyRoot = $(this);
                if (self.isContainerLoadedStable($copyRoot)) {
                    $copyRoot.find('iframe').each(function () {
                        tryMarkCtaIframeMounted($(this));
                    });
                    return;
                }
                $copyRoot.find('iframe').each(function () {
                    const $iframe = $(this);
                    const $copy = wiCtaResolveCopy($iframe);
                    if (!$copy.length) {
                        return;
                    }
                    if (isCtaIframeLoadedStable(this)) {
                        tryMarkCtaIframeMounted($iframe);
                        return;
                    }
                    if (self.isCtaCopyInOverlay($copy)) {
                        const iframeSrc = this.getAttribute('src') || this.src || '';
                        if (iframeSrc && iframeSrc !== 'about:blank' && !ctaIframeSrcNeedsPrefill(iframeSrc)) {
                            tryMarkCtaIframeMounted($iframe);
                            return;
                        }
                    }
                    if (isCtaIframeMounted(this)) {
                        return;
                    }
                    if (!self.shouldLazyDeferCtaContainer($copy)) {
                        return;
                    }
                    const lazySrc = $iframe.attr('data-wi-lazy-src') || '';
                    const src = $iframe.attr('src') || '';
                    if (src && lazySrc && src !== 'about:blank') {
                        $iframe.attr('data-wi-lazy-src', src).removeAttr('src');
                    } else if (src && !lazySrc && src !== 'about:blank') {
                        $iframe.attr('data-wi-lazy-src', src).removeAttr('src');
                    }
                });
            });
        }

        hydrateVisibleCtaIframes() {
            this.preserveOverlayIframesOnSidebarToggle();
            this.restoreLazyDeferForHiddenIframes();
            const $activeCopy = $('.wi-tab-content .wi-tab-pane.active:visible').find(wiCtaCopySelector()).first();
            if ($activeCopy.length && !this.isContainerLoadedStable($activeCopy)) {
                this.fixCtaIframePlaceholderSrc($activeCopy);
            }
            $('.timedUnderArea.test-7.hippopotemus:visible [id^="orderBTNCopy"]').each((_, el) => {
                const $copy = $(el);
                const stable = this.isContainerLoadedStable($copy);
                if (!stable) {
                    this.fixCtaIframePlaceholderSrc($copy);
                }
            });
            wiScanVisibleCtaIframeLoading();
            wiBindCtaIframeLoadStack();
            wiBindCtaCopyContentReady();
        }

        /**
         * #CTA-Reiter-leer (Tobias 2026-11-03, generelle Lösung): "noch ohne Inhalt, aber CTA
         * ist da". Ein frisch gebauter CTA-Reiter landet in einer Seitenleiste, die in diesem
         * Moment noch als leer markiert ist; `ensureOneSidebarTabActive()` lief dort ins Leere
         * (`li:visible` war noch falsch), also blieb KEIN Reiter vorn. Das Pane bleibt damit
         * `display:none`, der Rahmen behält nur `data-wi-lazy-src` und die Fläche bleibt weiß,
         * bis jemand den Reiter antippt.
         *
         * Diese eine Stelle repariert den Zustand unabhängig davon, WER ihn erzeugt hat
         * (Seed, Poll, Socket, Wiederherstellung, Umschalten Empfänger/Host, Drehen des Geräts):
         *   1. Ist gar kein Reiter vorn, den vordersten sichtbaren setzen (die bewusste Wahl
         *      des Teilnehmers schützt `ensureOneSidebarTabActive()` selbst).
         *   2. Den sichtbaren CTA-Inhalt füllen: `data-wi-lazy-src` wird zu `src`.
         * Sie ersetzt keinen Reiter und keine Auswahl, sie stellt nur her, was sichtbar sein muss.
         *
         * @param {Object} options {source: string}
         * @return {boolean} true, wenn ein sichtbarer Inhalt nachgeladen wurde.
         */
        settleVisibleCtaPane(options) {
            options = options || {};
            const $links = $('#webinarTabs a[data-toggle="tab"]');
            if (!$links.length) {
                return false;
            }
            // Ohne CTA-Reiter gibt es hier nichts zu schlichten. Das hält den Aufruf auf
            // Countdown-, Danke- und Replay-Seiten und in Räumen ohne Angebot aus dem Weg.
            if (!$('#webinarTabs li.wi-cta-tab a[data-toggle="tab"]').length) {
                return false;
            }
            const $activeVisible = $links.filter(function () {
                return $(this).hasClass('active') && $(this).closest('li').is(':visible');
            });
            if (!$activeVisible.length) {
                this.ensureOneSidebarTabActive();
            }
            let filled = false;
            const $front = $('#webinarTabs a[data-toggle="tab"].active').filter(function () {
                return $(this).closest('li').is(':visible');
            }).first();
            if ($front.length) {
                const href = $front.attr('href') || '';
                if (href.charAt(0) === '#') {
                    const $copy = $(href).find(wiCtaCopySelector()).first();
                    if ($copy.length && !this.isContainerLoadedStable($copy)) {
                        // Der sichtbare Reiter ist die Erlaubnis: hier darf der Rahmen laden.
                        this.fixCtaIframePlaceholderSrc($copy, {
                            source: options.source || 'settle-visible-pane',
                            reason: 'pane-visible'
                        });
                        filled = true;
                    }
                }
            }
            this.hydrateVisibleCtaIframes();
            if (filled && !this.wiCtaDeferHydrationBatch) {
                wiScanVisibleCtaIframeLoading();
            }
            return filled;
        }

        /**
         * Sammelt die Aufrufe von settleVisibleCtaPane() kurz, damit ein Schwung von Poll,
         * Socket und Aufbau nicht dreimal dieselbe Fläche anfasst.
         *
         * @param {string} reason Kurzer Grund für den Trace.
         * @return {void}
         */
        scheduleSettleVisibleCtaPane(reason) {
            if (this.settlePaneTimer) {
                window.clearTimeout(this.settlePaneTimer);
            }
            const self = this;
            this.settlePaneTimer = window.setTimeout(function () {
                self.settlePaneTimer = null;
                self.settleVisibleCtaPane({ source: reason || 'scheduled' });
            }, 60);
        }

        bindParticipantPrefillOnContainer($container) {
            if (!$container || !$container.length || !this.shouldUseClientLeadPlaceholderFill()) {
                return;
            }
            const self = this;
            $container.find('iframe').each(function () {
                const iframe = this;
                const runFill = function () {
                    self.fillParticipantIdentityInIframe(iframe);
                    setTimeout(function () {
                        self.fillParticipantIdentityInIframe(iframe);
                    }, 400);
                    setTimeout(function () {
                        self.fillParticipantIdentityInIframe(iframe);
                    }, 1500);
                    setTimeout(function () {
                        self.fillParticipantIdentityInIframe(iframe);
                    }, 5000);
                    setTimeout(function () {
                        self.fillParticipantIdentityInIframe(iframe);
                    }, 12000);
                };
                $(iframe).off('load.wiParticipantPrefill').on('load.wiParticipantPrefill', runFill);
                try {
                    if (iframe.contentDocument && iframe.contentDocument.readyState === 'complete') {
                        runFill();
                    }
                } catch (e) {
                    // cross-origin
                }
            });
        }

        isWiRegIframeSrc(src) {
            if (!src) {
                return false;
            }
            const s = String(src).toLowerCase();
            return s.indexOf('register-now') !== -1 || s.indexOf('register_now') !== -1 || s.indexOf('ai_content_page') !== -1 || s.indexOf('iframe-wi-cta') !== -1;
        }

        ensureWiRegIframePrefillSrc(src) {
            if (!src || !this.shouldUseClientLeadPlaceholderFill()) {
                return src;
            }
            src = this.fillLeadPlaceholders(String(src));
            const profile = this.syncParticipantPrefillProfile();
            if (!profile || !this.isWiRegIframeSrc(src)) {
                return src;
            }
            try {
                const url = new URL(src, window.location.href);
                const setIfMissing = function (key, val) {
                    if (!val) {
                        return;
                    }
                    const cur = url.searchParams.get(key);
                    if (!cur || cur === 'EMAIL' || cur === 'FIRSTNAME' || cur === 'LASTNAME' || cur === 'REASON' || cur === 'NAME' || cur.indexOf('{') !== -1) {
                        url.searchParams.set(key, val);
                    }
                };
                setIfMissing('e', profile.email);
                setIfMissing('n', profile.firstName || profile.fullName);
                setIfMissing('r', profile.reason);
                setIfMissing('email', profile.email);
                setIfMissing('ln', profile.lastName);
                setIfMissing('lastname', profile.lastName);
                setIfMissing('user_lastname', profile.lastName);
                return url.toString();
            } catch (e) {
                return src;
            }
        }

        fixCtaIframePlaceholderSrc($container, options) {
            options = options || {};
            if (!$container || !$container.length) {
                return;
            }
            if (this.wiCtaDeferHydrationBatch) {
                return;
            }
            const reason = options.reason || 'first-hydrate';
            if (!this.mayMutateCtaIframe($container, reason)) {
                this.ctaTrace({
                    phase: 'apply',
                    action: 'fix-src-skip',
                    source: options.source || reason,
                    reason: reason,
                    stable: this.isContainerLoadedStable($container)
                });
                return;
            }
            this.ctaTrace({
                phase: 'apply',
                action: 'fix-src',
                source: options.source || reason,
                reason: reason,
                stable: false
            });
            const wi = window.WEBINARIGNITION;
            const map = wi && wi.cta_lead_data;
            const hasLeadMap = !!(map && typeof map === 'object');
            if (this.shouldLazyDeferCtaContainer($container)) {
                return;
            }
            $container.find('iframe').each((_, iframe) => {
                const $iframe = $(iframe);
                if (isCtaIframeLoadedStable(iframe)) {
                    return;
                }
                let src = $iframe.attr('src') || '';
                if (!src && $iframe.attr('data-wi-lazy-src')) {
                    src = $iframe.attr('data-wi-lazy-src');
                    wiResetCtaIframeLoaded($container);
                    $iframe.attr('src', src);
                }
                if (!src) {
                    return;
                }
                const hasTokens = src.indexOf('{') !== -1 || src.indexOf('%7B') !== -1 || src.indexOf('=EMAIL') !== -1 || src.indexOf('=FIRSTNAME') !== -1 || src.indexOf('=LASTNAME') !== -1;
                if (hasTokens || this.isWiRegIframeSrc(src)) {
                    /* Das Fuellen braucht die Teilnehmer-Daten; das WEGLASSEN nicht (#A-CTA-LIVE,
                     * 2026-09-30): ein Rahmen ohne Lead-Map (anonymer Besucher, aeltere Fassung)
                     * litt sonst genauso unter der "nie fertig"-Sperre. */
                    if (hasLeadMap) {
                        src = this.ensureWiRegIframePrefillSrc(src);
                    }
                    src = wiDropUnresolvableUrlParams(src);
                    if (src && src !== $iframe.attr('src') && src !== $iframe.attr('data-wi-lazy-src')) {
                        $iframe.attr('src', src);
                    }
                }
            });
            if (hasLeadMap) {
                this.bindParticipantPrefillOnContainer($container);
            }
            wiSyncCtaIframeLoading($container);
            const self = this;
            $container.find('iframe').each(function () {
                const $iframe = $(this);
                if (!$iframe.attr('src') || !self.shouldPreserveCtaIframeState($container)) {
                    return;
                }
                const markIfReady = function () {
                    tryMarkCtaIframeMounted($iframe);
                };
                $iframe.off('load.wiCtaMountedMark').on('load.wiCtaMountedMark', function () {
                    tryMarkCtaIframeMounted($(this));
                });
                if (this.complete) {
                    tryMarkCtaIframeMounted($iframe);
                } else {
                    setTimeout(markIfReady, 1500);
                    setTimeout(markIfReady, 5000);
                }
            });
        }

        /**
         * Fill the BARE (brace-less) placeholders in an iframe src.
         *
         * Why this exists at all: the Advanced iFrame shortcode rewrites its own src attribute and
         * swallows the braces of a {TOKEN} inside it. What reaches the room is therefore
         * "…&last_name=LASTNAME" — the NAME is still there, the braces are gone, and a plain
         * {TOKEN} replacement finds nothing.
         *
         * Was hier bis 2026-09-30 stand, war eine handgeschriebene Liste von Schreibweisen
         * (email=, e=, name=, n=, lastname=, ln=, phone=, r=). Sie deckte genau die Namen ab, an
         * die jemand gedacht hatte — und `last_name=` war NICHT dabei, obwohl WI's eigener
         * Editor-Beispielcode (inc/lp/console/air.php) genau diese Schreibweise zeigt. Gemessen am
         * 30.09.2026 im Live-Raum: die src des Angebots kam als
         * "…&email=…&first_name=Testteilnehmer&last_name=LASTNAME" an — der Nachname des
         * Teilnehmers wurde also nie uebergeben, und der offene Token hielt den Rahmen dauerhaft
         * fuer "nicht fertig" (siehe ctaIframeSrcNeedsPrefill), weshalb er bei jeder CTA-Aenderung
         * neu geladen wurde.
         *
         * Jetzt gilt EIN generelles Muster: jedes "<param>=<TOKEN>" in einer Query-Position wird
         * mit dem Wert dieses Tokens gefuellt — anbieterneutral, ohne eine einzige erfundene
         * Parameter-Schreibweise und ohne eine Liste, die man pflegen muss. Ein unbekannter
         * (leerer) Wert nimmt das ganze Paar aus der Adresse (wiDropEmptyUrlPairs()), statt den
         * nackten Tokennamen an ein Bestellformular zu schicken oder ein leeres `param=` zu
         * hinterlassen — Tobias 2026-09-30: "Fehlt ein Wert, bleibt das Feld LEER … niemals ein
         * Platzhalter-Wort oder ein Rest". Die {WI_AT}-Regel bleibt unveraendert: sie ist ein
         * Wert wie jeder andere und wird von derselben Schleife ersetzt (der echte Token oder
         * leer — nie der Name; die leere Form ist dort ausdruecklich der normale Checkout).
         *
         * @param {string} html HTML/URL string.
         * @param {Object} map  Token => value (e.g. '{EMAIL}': 'a@b.com').
         * @return {string}
         */
        fillBareIframeLeadParams(html, map) {
            if (!html || !map || typeof map !== 'object') {
                return html;
            }
            let out = String(html);
            const tokens = Object.keys(map).filter((key) => /^\{[A-Z][A-Z0-9_]*\}$/.test(key));
            for (let i = 0; i < tokens.length; i++) {
                const token = tokens[i];
                const name = token.slice(1, -1);
                const value = map[token];
                const hasNoValue = (value === null || value === undefined || value === '');
                const encoded = hasNoValue ? '' : encodeURIComponent(String(value));
                // #EMPTY (2026-09-30, Tobias): kein Wert → KEIN Parameter. Vorher wurde der
                // Parameter geleert (`last_name=`), was im Bestellformular wie ein Feld aussah,
                // das niemand gefuellt hat. {WI_AT} ist ausgenommen — die leere Form ist dort
                // ausdruecklich der normale Checkout (siehe emptyUnfilledWiAtPlaceholders()).
                if (hasNoValue && name !== 'WI_AT') {
                    out = wiDropEmptyUrlPairs(out, name);
                    continue;
                }
                // Query-Position: nach ? oder & (auch als &amp;) und vor &, ", ', Leerzeichen oder Zeilenende.
                // Der Parameter-NAME darf prozentkodiert/geklammert sein (ThriveCart:
                // passthrough%5Bcustomer_email%5D) — sonst bliebe DIESES Paar für den späteren
                // strtr()-Durchgang übrig, der den Wert ROH einsetzt (ein `+507…` würde im
                // Bestellformular zu einem führenden Leerzeichen).
                const pattern = new RegExp('([?&](?:amp;)?[A-Za-z0-9_\\-%\\[\\]]+=)' + name + '(?=[&"\'>\\s]|$)', 'g');
                out = out.replace(pattern, '$1' + encoded);
                // Und, falls der Kurzcode die Klammern doch durchgelassen hat, die {TOKEN}-Form.
                out = out.split('=' + token).join('=' + encoded);
            }
            return out;
        }

        /**
         * #A-CTA-LIVE (2026-09-30, Tobias): was der Client nicht fuellen kann, darf den Rahmen
         * nicht fuer immer "unfertig" halten. Der ganze Parameter faellt still weg — der Rahmen
         * gilt als fertig und die naechste CTA-Aenderung laesst ihn in Ruhe.
         *
         * Nur ADRESSEN werden angefasst (die src/data-wi-lazy-src eines Rahmens, die button_url).
         * Ein `{…}` im Text der Kopie geht uns nichts an — dort entscheidet nichts darueber, ob ein
         * Rahmen fertig ist.
         *
         * @param {Object} cta CTA-Zeile (bereits durch die Platzhalter-Fuellung gelaufen).
         * @return {Object} Dieselbe Zeile, nur mit gedroppten Parametern (sonst unveraendert).
         */
        dropUnresolvablePlaceholdersInCta(cta) {
            if (!cta || typeof cta !== 'object') {
                return cta;
            }
            let out = null;
            if (typeof cta.showHTML === 'string' && cta.showHTML.indexOf('=') !== -1) {
                const cleaned = cta.showHTML.replace(
                    /(\s(?:src|data-wi-lazy-src|data-src)\s*=\s*)(["'])([\s\S]*?)\2/gi,
                    function (full, pre, quote, url) {
                        return pre + quote + wiDropUnresolvableUrlParams(url) + quote;
                    }
                );
                if (cleaned !== cta.showHTML) {
                    out = out || Object.assign({}, cta);
                    out.showHTML = cleaned;
                }
            }
            if (typeof cta.button_url === 'string' && cta.button_url) {
                const cleaned = wiDropUnresolvableUrlParams(cta.button_url);
                if (cleaned !== cta.button_url) {
                    out = out || Object.assign({}, cta);
                    out.button_url = cleaned;
                }
            }
            return out || cta;
        }

        applyLeadPlaceholdersToCta(cta) {
            if (!cta) {
                return cta;
            }
            let filled = cta;
            if (this.shouldUseClientLeadPlaceholderFill()) {
                filled = Object.assign({}, cta);
                if (filled.showHTML) {
                    filled.showHTML = this.fillLeadPlaceholders(filled.showHTML);
                }
                if (filled.tab_text) {
                    filled.tab_text = this.fillLeadPlaceholders(filled.tab_text);
                }
                if (filled.button_url) {
                    filled.button_url = this.fillLeadPlaceholders(filled.button_url);
                }
                if (filled.button_text) {
                    filled.button_text = this.fillLeadPlaceholders(filled.button_text);
                }
            }
            // #FUND2: whatever route delivered this payload (shared poll, socket, seed), the
            // {WI_AT} placeholder is a VALUE the participant must never read. This runs on every
            // CTA, also when no map could fill it — see emptyUnfilledWiAtPlaceholders().
            filled = this.emptyUnfilledWiAtPlaceholders(filled);
            // #A-CTA-LIVE: alles, was danach noch offen ist, wird still weggelassen statt den
            // Rahmen dauerhaft "unfertig" zu halten (feste Reihenfolge: erst fuellen, dann droppen).
            return this.dropUnresolvablePlaceholdersInCta(filled);
        }

        // #FUND2 (2026-09-28): the placeholder may never reach the participant. The shared payload
        // keeps `wi_at={WI_AT}` on purpose (it is built once per campaign, so it cannot carry one
        // lead's token) and expects the client map to fill it; the brace-less `wi_at=WI_AT` form
        // comes from the shortcode pass eating the braces. Both are emptied here when nothing
        // filled them: an empty `wi_at` is a normal checkout (no discount, no false promise), the
        // placeholder or the bare name is a broken link.
        emptyUnfilledWiAtPlaceholders(cta) {
            if (!cta) {
                return cta;
            }
            const fields = ['showHTML', 'tab_text', 'button_url', 'button_text'];
            let out = null;
            for (let i = 0; i < fields.length; i++) {
                const key = fields[i];
                const value = cta[key];
                if (typeof value !== 'string' || value.indexOf('wi_at=') === -1) {
                    continue;
                }
                const cleaned = this.emptyUnfilledWiAtParam(value);
                if (cleaned !== value) {
                    if (!out) {
                        out = Object.assign({}, cta);
                    }
                    out[key] = cleaned;
                }
            }
            return out || cta;
        }

        emptyUnfilledWiAtParam(value) {
            // A real token is base64url + '.' + hex and starts with 'eyJ': it can never be one of
            // these three literals, and the lookahead keeps a longer value (a token that merely
            // begins like one) untouched.
            return String(value).replace(
                /(\bwi_at=)(?:\{WI_AT\}|%7BWI_AT%7D|WI_AT|wiAtOneClickToken7c4f)(?![A-Za-z0-9_.\-%])/g,
                '$1'
            );
        }

        applyInitialLiveCtasSeed() {
            const wi = window.WEBINARIGNITION;
            if (!wi || !wi.initial_live_ctas || !wi.initial_live_ctas.live_ctas) {
                return false;
            }
            if (Object.keys(wi.initial_live_ctas.live_ctas).length === 0) {
                return false;
            }
            // 2026-10-08: the old hard guard `hasClientLeadPlaceholderMap()` dropped the WHOLE seed
            // whenever the per-lead map was empty. That map is empty for every campaign whose CTAs
            // carry no {TOKEN} at all (wi_build_cta_lead_data_map() returns array() when it finds no
            // token, inc/callback.php:6385), so the room showed NO CTA on load and waited for the
            // next poll. A host preview polls slowly (the poll is the fallback path), which read
            // as "the preview does nothing". The inline seed is already resolved server-side for
            // this lead (wi_get_live_cta_inline_seed_for_lead()), and handlePollResponse() runs
            // applyLeadPlaceholdersToCta() on every CTA: it fills from the map when present and
            // EMPTIES any still-unfilled {WI_AT} when the map is absent (#FUND2). So the seed is
            // safe to apply either way; the map is a filler, not a gate.
            this.handlePollResponse(wi.initial_live_ctas);
            return true;
        }

        currentMasterSwitchSurface() {
            try {
                const params = new URLSearchParams(window.location.search);
                const wiState = String(params.get('wi_state') || '').toLowerCase();
                if (wiState === 'live' || wiState === 'replay') {
                    return wiState;
                }
                if (params.has('replay') || params.get('watch_type') === 'replay') {
                    return 'replay';
                }
                if (params.has('live') || params.has('webinar')) {
                    return 'live';
                }
                if (params.has('confirmed') || params.has('thankyou') || params.has('countdown')) {
                    return 'countdown';
                }
            } catch (eSurf) {
                // ignore
            }
            return '';
        }

        buildMasterSwitchRedirectUrl(status) {
            const normalized = String(status || '').toLowerCase();
            const current = new URL(window.location.href);
            const params = current.searchParams;
            params.delete('live');
            params.delete('replay');
            params.delete('countdown');
            params.delete('confirmed');
            params.delete('watch_type');
            params.delete('wi_state');
            params.set('webinar', '');
            if (normalized === 'live') {
                params.set('wi_state', 'live');
                params.set('live', '');
                params.set('watch_type', 'live');
            } else if (normalized === 'replay') {
                params.set('wi_state', 'replay');
                params.set('replay', '');
            } else if (normalized === 'countdown') {
                params.set('countdown', '');
            }
            return current.toString();
        }

		wiCtaShouldDeferMasterSwitchToTyWait() {
			var wd = window.webinarData;
			if (wd && String(wd.currentPage || '') === 'thank_you') {
				return true;
			}
			var qs = window.location.search || '';
			var hcLiveTy = /[?&]live(?:=1)?(?:&|$)/i.test(qs) && /[?&]webinar(?:=1)?(?:&|$)/i.test(qs);
			if (hcLiveTy && document.getElementById('webinarBTNNN')) {
				return true;
			}
			if (document.getElementById('webinarBTNNN') && document.querySelector('.page-thankyou_cp, .wi-ty-countdown-host')) {
				return true;
			}
			return false;
		}

        handleMasterSwitchPayload(data) {
            if (this.wiCtaShouldDeferMasterSwitchToTyWait()) {
                return false;
            }
            if (!this.socketPayloadMatchesThisWebinar(data)) {
                return false;
            }
            if (!this.isMasterSwitchPayload(data)) {
                return false;
            }
            const status = this.getMasterSwitchStatusFromPayload(data);
            if (!status) {
                return false;
            }
            window.WEBINARIGNITION = window.WEBINARIGNITION || {};
            window.WEBINARIGNITION.webinar_switch_status = status;
            this.updateMasterSwitchAdminDropdown(status);
            if (!this.isPreviewSurface()) {
                const surface = this.currentMasterSwitchSurface();
                if (status === surface) {
                    return true;
                }
                const masterUrls = window.WEBINARIGNITION && window.WEBINARIGNITION.masterSwitchUrls;
                const targetUrl = (masterUrls && masterUrls[status]) || this.buildMasterSwitchRedirectUrl(status);
                if (targetUrl && targetUrl !== window.location.href) {
                    window.location.href = targetUrl;
                }
            } else if (this.isPreviewSurface()) {
                this.showPreviewRedirectToast(status);
            }
            return true;
        }

        startMasterSwitchFallbackPolling() {
            if (this.masterSwitchFallbackInterval || this.isPreviewSurface()) {
                return;
            }
            this.masterSwitchFallbackInterval = setInterval(() => {
                const ajax = window.WEBINARIGNITION && window.WEBINARIGNITION.ajax_url;
                const sec = window.WEBINARIGNITION && window.WEBINARIGNITION.nonce;
                if (!ajax || !sec || !this.settings.webinar || !this.settings.webinar.id) {
                    return;
                }
                $.post(ajax, {
                    action: 'webinarignition_get_master_switch_status',
                    security: sec,
                    id: this.settings.webinar.id
                }).done((res) => {
                    if (res && res.webinar_switch_status) {
                        this.handleMasterSwitchPayload({
                            webinar_id: String(this.settings.webinar.id),
                            webinar_switch_status: res.webinar_switch_status
                        });
                    }
                });
            }, 8000);
        }

        stopMasterSwitchFallbackPolling() {
            if (this.masterSwitchFallbackInterval) {
                clearInterval(this.masterSwitchFallbackInterval);
                this.masterSwitchFallbackInterval = null;
            }
        }

        applyLiveQaVisibilityFromPayload(data) {
            if (data && data.live_qa_visible !== undefined) {
                const visible = data.live_qa_visible === true || data.live_qa_visible === 1 || data.live_qa_visible === '1';
                if (window.WEBINARIGNITION) {
                    window.WEBINARIGNITION.wi_live_qa_visibility_set = '1';
                    window.WEBINARIGNITION.wi_live_qa_visible = visible ? '1' : '0';
                }
                // When the host turns room chat/Q&A on, participants must land on the Q&A tab too
                // (admin toggle uses forceActivate). Force-activate on false→true transitions, or
                // whenever the host explicitly sent "bring chat to front" (live_qa_front), so the
                // dedicated front button works for participants even when chat is already visible.
                const wasVisible = this.liveQaSidebarIsVisible();
                const wantsFront = data.live_qa_front === true || data.live_qa_front === 1 || data.live_qa_front === '1';
                const forceActivate = !!visible && (!wasVisible || wantsFront);
                this.applyLiveQaSidebarVisibility(visible, forceActivate);
                return true;
            }
            return false;
        }

        shouldShowSocketAdminToast() {
            if (window.WEBINARIGNITION && window.WEBINARIGNITION.wi_socket_cta_toast_admin === '1') {
                return true;
            }
            const el = document.getElementById('is-user-admin');
            return !!(el && el.value === '1');
        }

        joinWebinarRoom() {
            if (!this.socket || !this.settings.webinar || !this.settings.webinar.id) {
                return;
            }
            const payload = { webinar_id: this.settings.webinar.id };
            const sk = this.expectedSiteKey();
            if (sk) {
                payload.site_key = sk;
            }
            this.socket.emit('join_webinar', payload);
        }

        emitSocketAuthenticate() {
            if (!this.socket) {
                return;
            }
            const isAdmin = this.shouldShowSocketAdminToast();
            const auth = {
                webinar_id: this.settings.webinar.id,
                nonce: this.settings.nonce,
                user_role: isAdmin ? 'admin' : 'viewer',
            };
            const sk = this.expectedSiteKey();
            if (sk) {
                auth.site_key = sk;
            }
            this.socket.emit('authenticate', auth);
        }


        getPresenceRestUrl(webinarId) {
            const w = window.WEBINARIGNITION || {};
            if (w.wi_presence_rest_url) {
                return String(w.wi_presence_rest_url);
            }
            const origin = window.location.origin || '';
            const sk = this.expectedSiteKey();
            let url = origin + '/wp-json/wi/v1/presence?webinar_id=' + encodeURIComponent(webinarId);
            if (sk) {
                url += '&site_key=' + encodeURIComponent(sk);
            }
            return url;
        }

        applyViewerCountFromPresence(data) {
            if (!data) {
                return;
            }
            let viewers = null;
            if (typeof data.viewers === 'number') {
                viewers = Math.max(0, data.viewers);
            } else if (typeof data.count === 'number') {
                viewers = Math.max(0, data.count - 1);
            }
            if (viewers === null) {
                return;
            }
            const el = document.getElementById('wi-viewer-num');
            if (el) {
                el.textContent = String(viewers);
            }
        }

        startPresenceCounter() {
            if (!this.shouldShowSocketAdminToast()) {
                return;
            }
            if (!document.getElementById('wi-live-viewer-count')) {
                return;
            }
            const webinarId = this.settings.webinar && this.settings.webinar.id;
            if (!webinarId) {
                return;
            }
            if (this._presenceInterval) {
                clearInterval(this._presenceInterval);
                this._presenceInterval = null;
            }
            const update = () => {
                const url = this.getPresenceRestUrl(webinarId);
                fetch(url, { credentials: 'same-origin' })
                    .then((r) => (r.ok ? r.json() : null))
                    .then((data) => this.applyViewerCountFromPresence(data))
                    .catch(() => {});
            };
            update();
            this._presenceInterval = setInterval(update, 15000);
        }

        startSocketConnection() {
            // Check if socket.io is available and enabled
            console.log('Starting socket connection');
            console.log('Socket.io available:', typeof io !== 'undefined');
            console.log('Socket.io enabled:', this.settings.socketEnabled);
            // // Check if third party server is enabled
            // if (window.WEBINARIGNITION?.enable_third_party_server === 1) {
            //     console.log('Third party server is enabled, using socket connection');
            // } else {
            //     console.log('Third party server is disabled, falling back to polling');
            //     this.fallbackToPolling();
            //     return;
            // }

            if (typeof io === 'undefined' || !this.settings.socketEnabled) {
                console.warn('Socket.io not available or disabled, falling back to polling');
                this.fallbackToPolling();
                this.startMasterSwitchFallbackPolling();
                return;
            }

            try {
                const rawBase = (window.WEBINARIGNITION && window.WEBINARIGNITION.node_socket_base_url)
                    ? String(window.WEBINARIGNITION.node_socket_base_url)
                    : 'https://rt.webinarignition.com/';
                const socketUrl = rawBase.endsWith('/') ? rawBase : (rawBase + '/');
                console.log('Socket URL:', socketUrl);

                // Socket.io connection with proper configuration
                var socketToken = (window.WEBINARIGNITION && window.WEBINARIGNITION.node_socket_token) || '';
                var licenseToken = (window.WEBINARIGNITION && window.WEBINARIGNITION.node_license_token) || '';
                var socketAuth = {};
                if (socketToken) {
                    socketAuth.token = socketToken;
                }
                if (licenseToken) {
                    socketAuth.license_token = licenseToken;
                }
                this.socket = io(socketUrl, {
                    transports: ['websocket', 'polling'],
                    upgrade: true,
                    rememberUpgrade: true,
                    timeout: 20000,
                    forceNew: false,
                    reconnection: true,
                    // Always retry: a tab left open for hours used to burn the 5 attempts, hit
                    // reconnect_failed and stay 'failed' forever — the admin saw a permanent
                    // "Node server unavailable" even though the relay was healthy again. The
                    // backoff cap stays at 5 s, so an idle retry costs the same socket.io
                    // heartbeat the connection already ran; no extra traffic is introduced.
                    reconnectionAttempts: Infinity,
                    reconnectionDelay: 1000,
                    reconnectionDelayMax: 5000,
                    maxReconnectionAttempts: Infinity,
                    auth: socketAuth
                });

                // Connection state management
                this.connectionState = 'connecting';
                this.reconnectAttempts = 0;
                this.maxReconnectAttempts = Infinity;

                this.socket.on('connect', () => {
                    console.log('Socket.io connected for real-time CTA updates');
                    this.connectionState = 'connected';
                    this.reconnectAttempts = 0;
                    this.stopPolling();
                    this.stopMasterSwitchFallbackPolling();

                    // Clear any existing connection timeout
                    if (this.connectionTimeout) {
                        clearTimeout(this.connectionTimeout);
                        this.connectionTimeout = null;
                    }

                    // Authenticate (no lead identifiers — refetch stays on WordPress).
                    this.emitSocketAuthenticate();
                    // Some relay builds do not emit an authenticated ack; join now as a
                    // compatibility fallback and join again on authenticated below.
                    this.joinWebinarRoom();
                    this.refreshNodeRelayAdminHud();
                });

                this.socket.on('authenticated', (data) => {
                    console.log('Socket authentication successful');
                    this.connectionState = 'authenticated';
                    this.stopPolling();
                    // Join the specific webinar room
                    this.joinWebinarRoom();
                    this.recordInboundFromNode();
                });

                this.socket.on('authentication_failed', (error) => {
                    console.error('Socket authentication failed:', error);
                    this.socket.disconnect();
                    this.refreshNodeRelayAdminHud();
                    // this.fallbackToPolling();
                });

                // Listen for CTA updates from the Socket.io server
                this.socket.on('cta_updated', (data) => {
                    console.log('CTA Updated via Socket.io:', data);
                    if (data && data.hash) {
                        this.lastKnownHash = data.hash;
                    }
                    const payload = this.normalizeSocketPayload(data);
                    const hasScope = this.socketPayloadHasWebinarScope(payload);
                    if (hasScope && !this.socketPayloadMatchesThisWebinar(payload)) {
                        return;
                    }
                    const handledMasterSwitch = this.handleMasterSwitchPayload(payload);
                    const handledLiveQa = this.applyLiveQaVisibilityFromPayload(payload);
                    const handledLanguageSwitch = this.apply100msLanguageSwitchFromPayload(payload);
                    // A host toggled a CTA ON elsewhere: remember the explicit "bring to front"
                    // wish. Consumed after the passive apply (handlePollResponse/handleCTAsUpdate),
                    // so it is not swallowed by wiCtaPassiveApply.
                    const wiToggleOn = payload && (payload.new_state === 'on' || payload.new_state === 1 || payload.new_state === '1' || payload.new_state === true);
                    if (payload && payload.action === 'cta_toggle_changed' && payload.cta_id && wiToggleOn) {
                        this.wiCtaPendingFrontCtaId = String(payload.cta_id);
                    }
                    /* #CTA-zwei Teil 1b (2026-10-02, Tobias): the host switched the offer STAGE. The
                     * payload carries only the new index; the block's own chain (data-wi-stages)
                     * supplies the addresses (label, frame, buy button). Nothing else in the payload
                     * has to be re-fetched, so this branch answers and stops. */
                    if (payload && payload.action === 'stage_changed' && payload.cta_id !== undefined && payload.cta_id !== '') {
                        const stageCtaId = String(payload.cta_id);
                        this.ctaTrace({ phase: 'inbound', source: 'socket-stage', ctaId: stageCtaId, action: 'stage_changed', state: String(payload.active_stage) });
                        if (payload.toggle_revision) {
                            this.lastKnownToggleRevision = Math.max(this.lastKnownToggleRevision || 0, parseInt(payload.toggle_revision, 10) || 0);
                        }
                        if (!(payload.origin_client_id && payload.origin_client_id === this.ctaClientId)) {
                            this.applyStageFromPayload(stageCtaId, { active_stage: payload.active_stage });
                        }
                        this.recordInboundFromNode();
                        return;
                    }
                    if (payload && payload.action === 'iframe_version_bumped' && payload.cta_id) {
                        const reloadCtaId = String(payload.cta_id);
                        this.ctaTrace({ phase: 'inbound', source: 'socket-version-bump', ctaId: reloadCtaId, action: 'iframe_version_bumped' });
                        const reloadCta = window.liveCtas && window.liveCtas[reloadCtaId] ? window.liveCtas[reloadCtaId] : null;
                        if (reloadCta && payload.iframe_ver) {
                            reloadCta.iframe_ver = payload.iframe_ver;
                        }
                        if (reloadCta) {
                            this.applyRemoteCtaReload(reloadCtaId, reloadCta, {
                                cta_position: payload.cta_position,
                                iframe_ver: payload.iframe_ver
                            });
                        }
                        this.fetchLatestCTAs({ force: true, reason: 'iframe-version-bumped' });
                        this.recordInboundFromNode();
                        return;
                    }
                    /* Ein Umschalten kommt als `cta_updated` mit `action: 'cta_toggle_changed'` und
                     * OHNE CTA-Stand. Der bisherige Weg fragte dann den Server nach den CTAs, und
                     * diese Abfrage endet bei gesundem Relay sofort ohne Anfrage
                     * (fetchLatestCTAs, Relay-Sperre) — der Raum zeigte den neuen Zustand also erst
                     * nach dem Neuladen. Gemessen 2026-11-03 auf lebedeinenlebenstraum.com: Ereignis
                     * kam an, Kachel und Reiter blieben 75 s unveraendert. Der neue Zustand steckt im
                     * Ereignis selbst, deshalb wird er hier direkt angewendet statt nachgeladen. */
                    if (payload && payload.action === 'cta_toggle_changed') {
                        const wiToggleId = (payload.cta_id === undefined || payload.cta_id === '') ? '' : String(payload.cta_id);
                        const wiToggleState = (payload.new_state === 'on' || payload.new_state === 'off') ? payload.new_state : '';
                        if (wiToggleId && wiToggleState) {
                            this.ctaTrace({ phase: 'inbound', source: 'socket-toggle-in-cta-updated', ctaId: wiToggleId, action: 'cta_toggle_changed', state: wiToggleState });
                            this.handleCTAToggleChange(wiToggleId, wiToggleState, payload);
                            this.recordInboundFromNode();
                            return;
                        }
                        this.fetchLatestCTAs({ force: true, reason: 'toggle-without-state' });
                        this.recordInboundFromNode();
                        return;
                    }
                    if (!hasScope) {
                        // Legacy broadcast without webinar id: refetch from WordPress for this page only.
                        this.fetchLatestCTAs({ force: true, reason: 'legacy-socket-broadcast' });
                        this.recordInboundFromNode();
                        return;
                    }

                    // Handle the CTA update data
                    if (payload && payload.ctas) {
                        this.ctaTrace({ phase: 'inbound', source: 'socket-cta_updated', action: 'cta_updated' });
                        this.handleCTAsUpdate(payload.ctas);
                        this.activateLatestVisibleSidebarCTA(payload.ctas);
                    } else if (payload && payload.live_ctas) {
                        // Handle different data structure
                        this.ctaTrace({ phase: 'inbound', source: 'socket-cta_updated', action: 'live_ctas' });
                        this.handleCTAsUpdate(payload.live_ctas);
                        this.activateLatestVisibleSidebarCTA(payload.live_ctas);
                    } else if (!handledLiveQa && !handledMasterSwitch && !handledLanguageSwitch) {
                        // If no CTA data, fetch fresh data
                        // #CTA-sofort (2026-10-07): `action === 'updated'` kommt vom Speichern eines
                        // CTA (inc/callback.php, save_air). Ein solcher Broadcast MUSS den Inhalt
                        // nachziehen — auch bei gesundem Relay. Deshalb der eigene Grund, der die
                        // Relay-Sperre in fetchLatestCTAs() umgeht.
                        const wiContentChanged = payload && payload.action === 'updated';
                        this.fetchLatestCTAs({ force: wiContentChanged, reason: wiContentChanged ? 'cta-content-changed' : 'socket-missing-cta-data' });
                    }

                    this.recordInboundFromNode();
                });

                this.socket.on('questions_refresh', (data) => {
                    const payload = this.normalizeSocketPayload(data);
                    if (!this.socketPayloadHasWebinarScope(payload) || !this.socketPayloadMatchesThisWebinar(payload)) {
                        return;
                    }
                    this.handleMasterSwitchPayload(payload);
                    this.applyLiveQaVisibilityFromPayload(payload);
                    this.apply100msLanguageSwitchFromPayload(payload);
                    try {
                        $(document.body).trigger('wi_node_questions_tick', [payload]);
                    } catch (e) {
                        console.warn('questions_refresh handler', e);
                    }
                    this.recordInboundFromNode();
                });

                this.socket.on('cta_toggle_changed', (data) => {
                    console.log('CTA toggle changed:', data);
                    if (!this.socketPayloadHasWebinarScope(data) || !this.socketPayloadMatchesThisWebinar(data)) {
                        return;
                    }
                    this.ctaTrace({ phase: 'inbound', source: 'socket-toggle', ctaId: String(data.cta_id || ''), action: 'cta_toggle_changed', state: data.new_state });
                    this.handleCTAToggleChange(data.cta_id, data.new_state, data);
                    this.recordInboundFromNode();
                });

                // Listen for general webinar updates
                this.socket.on('webinar_updated', (data) => {
                    console.log('Webinar updated via Socket.io:', data);
                    if (!this.socketPayloadHasWebinarScope(data) || !this.socketPayloadMatchesThisWebinar(data)) {
                        return;
                    }
                    if (data.live_ctas) {
                        this.handleCTAsUpdate(data.live_ctas);
                    }
                    this.recordInboundFromNode();
                });

                // Listen for specific CTA changes
                this.socket.on('cta_added', (data) => {
                    console.log('CTA added via Socket.io:', data);
                    if (!this.socketPayloadHasWebinarScope(data) || !this.socketPayloadMatchesThisWebinar(data)) {
                        return;
                    }
                    if (this.shouldShowSocketAdminToast()) {
                        this.showNotification('New CTA added!', 'success', 2000);
                    }
                    this.fetchLatestCTAs({ force: true, reason: 'socket-cta-added' }); // Fetch fresh data
                    this.recordInboundFromNode();
                });

                this.socket.on('cta_removed', (data) => {
                    console.log('CTA removed via Socket.io:', data);
                    if (!this.socketPayloadHasWebinarScope(data) || !this.socketPayloadMatchesThisWebinar(data)) {
                        return;
                    }
                    if (this.shouldShowSocketAdminToast()) {
                        this.showNotification('CTA removed!', 'info', 2000);
                    }
                    this.fetchLatestCTAs({ force: true, reason: 'socket-cta-removed' }); // Fetch fresh data
                    this.recordInboundFromNode();
                });

                this.socket.on('webinar_closed', () => {
                    console.log('Webinar closed via Socket.io');
                    if (this.currentMasterSwitchSurface() === 'live' && !this.isPreviewSurface()) {
                        window.location.reload();
                    }
                });

                this.socket.on('reconnect_attempt', (attemptNumber) => {
                    console.log(`Attempting to reconnect Socket.io... (attempt ${attemptNumber})`);
                    this.connectionState = 'reconnecting';
                    this.reconnectAttempts = attemptNumber;
                    this.refreshNodeRelayAdminHud();
                });

                this.socket.on('reconnect', (attemptNumber) => {
                    console.log(`Socket.io reconnected after ${attemptNumber} attempts`);
                    this.connectionState = 'connected';
                    this.reconnectAttempts = 0;
                    this.stopPolling();
                    this.stopMasterSwitchFallbackPolling();

                    // Re-authenticate and re-join rooms
                    this.emitSocketAuthenticate();
                    this.joinWebinarRoom();
                    this.refreshNodeRelayAdminHud();
                });

                this.socket.on('reconnect_failed', () => {
                    console.error('Socket.io reconnection failed after maximum attempts');
                    this.connectionState = 'failed';
                    this.refreshNodeRelayAdminHud();
                    this.fallbackToPolling();
                    this.startMasterSwitchFallbackPolling();
                });

                this.socket.on('disconnect', (reason) => {
                    console.log('Socket.io disconnected:', reason);
                    this.connectionState = 'disconnected';
                    this.refreshNodeRelayAdminHud();

                    if (reason === 'io server disconnect') {
                        // Server forced disconnect, may need to reauthenticate
                        this.socket.connect();
                    } else if (reason === 'io client disconnect') {
                        // Client initiated disconnect, don't reconnect
                        return;
                    }
                });

                this.socket.on('error', (error) => {
                    console.error('Socket.io error:', error);
                });

                // Fall back if the browser cannot establish the socket even though WordPress saw Node as healthy.
                this.connectionTimeout = setTimeout(() => {
                    if (this.connectionState !== 'connected' && this.connectionState !== 'authenticated') {
                        this.fallbackToPolling();
                    }
                }, 10000);

            } catch (error) {
                console.error('Socket.io initialization failed:', error);
                // this.fallbackToPolling();
            }
        }

        // Handle CTA updates from Socket.io
        handleCTAsUpdate(liveCtas, opts) {
            opts = opts || {};
            /* A push that answers a toggle is the SERVER's state (Tobias 2026-11-12): the relay is
             * the one door for content, so its row wins as it is. mergePollLiveCtasForFreshToggles()
             * exists for the poll, which can arrive while a local click is still in the 4 s grace
             * window and must not flip the tile back. On the push path that merge would write the
             * tab's OLD air_toggle into the fresh row, so the offer the host just switched on would
             * arrive as "off" again. Hence no merge when the push is authoritative. */
            if (!opts.authoritative) {
                liveCtas = this.mergePollLiveCtasForFreshToggles(liveCtas);
            }
            this.syncCtaBarFromRemote(liveCtas, { source: 'socket' });

            const ctaIdsToUpdate = new Set();
            const currentCTAs = {};

            for (const ctaId in liveCtas) {
                currentCTAs[ctaId] = true;
                const cta = liveCtas[ctaId];
                const storedHash = this.getCTAHash(ctaId);
                const currentHash = cta.hash;

                if (!storedHash || storedHash !== currentHash) {
                    const $stableCopy = this.getCtaCopyContainer(ctaId, cta.cta_position);
                    /* #A-CTA-LIVE (2026-09-30, Tobias): auch auf dem Socket-Weg ist ein
                     * geaenderter Hash IMMER eine Aenderung — der geladene Rahmen wird dabei nicht
                     * neu gebaut, sondern an Ort und Stelle nachgezogen (siehe der Poll-Weg oben). */
                    if ($stableCopy.length && this.isContainerLoadedStable($stableCopy)) {
                        this.ctaTrace({ phase: 'apply', action: 'hash-changed-patch-stable', source: 'socket', ctaId: String(ctaId), stable: true });
                    }
                    ctaIdsToUpdate.add(ctaId);
                    if (currentHash) {
                        this.setCTAHash(ctaId, currentHash);
                    }
                }
            }

            // Remove CTAs that are no longer in the response
            for (const displayedId in this.displayedCTAs) {
                if (!currentCTAs[displayedId]) {
                    this.removeCTA(displayedId);
                    delete this.displayedCTAs[displayedId];
                    this.removeCTAHash(displayedId);
                }
            }

            // Process each CTA — passive: creating/updating tabs must not steal the active tab.
            this.wiCtaPassiveApply = true;
            try {
                if (Object.keys(liveCtas).length > 0) {
                    for (const ctaId in liveCtas) {
                        if (liveCtas.hasOwnProperty(ctaId)) {
                            this.displayedCTAs[ctaId] = true;
                            const cta = this.applyLeadPlaceholdersToCta(liveCtas[ctaId]);

                            if (cta.cta_position === 'overlay') {
                                this.handleOverlayCTA(ctaId, cta, ctaIdsToUpdate);
                            } else if (cta.cta_position === 'outer') {
                                this.handleOuterCTA(ctaId, cta, ctaIdsToUpdate);
                            }
                            /* #CTA-zwei Teil 1b: the stored stage travels with the row — put it on
                             * screen (idempotent; unchanged stages never reload the frame). */
                            this.applyStageFromPayload(ctaId, cta);
                        }
                    }
                } else {
                    this.handleNoCTAs();
                }
            } finally {
                this.wiCtaPassiveApply = false;
            }
            this.syncSidebarToggleFromVisibleTabs();
            this.consumePendingFrontCta();
        }

        // Show notification to user
        showNotification(message, type = 'info', duration = 3000) {
            if (!this.shouldShowSocketAdminToast()) {
                return;
            }

            // Remove any existing notifications
            $('.wi-socket-notification').remove();

            const notificationClass = type === 'error' ? 'wi-notification-error' :
                type === 'success' ? 'wi-notification-success' :
                    'wi-notification-info';

            const notification = $(`
                <div class="wi-socket-notification ${notificationClass}" style="
                    position: fixed;
                    top: 20px;
                    right: 20px;
                    background: ${type === 'error' ? '#f44336' : type === 'success' ? '#4caf50' : '#2196f3'};
                    color: white;
                    padding: 12px 20px;
                    border-radius: 4px;
                    box-shadow: 0 2px 8px rgba(0,0,0,0.2);
                    z-index: 10000;
                    font-size: 14px;
                    max-width: 300px;
                    word-wrap: break-word;
                ">
                    ${message}
                </div>
            `);

            $('body').append(notification);

            // Auto-remove after duration
            setTimeout(() => {
                notification.fadeOut(300, () => {
                    notification.remove();
                });
            }, duration);
        }

        // Fallback to polling when socket.io fails
        fallbackToPolling() {
            console.log('Falling back to polling mechanism');
            this.connectionState = 'polling';

            // Disconnect socket if connected
            if (this.socket) {
                this.socket.disconnect();
                this.socket = null;
            }

            // Clear socket timeout
            if (this.connectionTimeout) {
                clearTimeout(this.connectionTimeout);
                this.connectionTimeout = null;
            }

            // Start polling only as a non-Node fallback. Keep it slow enough to protect WordPress.
            this.startPolling();
            this.refreshNodeRelayAdminHud();
            this.startPresenceCounter();
        }

        // Start polling mechanism
        startPolling() {
            if (this.pollingInterval) {
                clearInterval(this.pollingInterval);
            }

            this.pollWebinarStatus({
                data: () => this.buildPollingPayload()
            });
        }

        buildPollingPayload() {
            const now = Date.now();
            const shouldTrackPresence = !this.lastPresencePollAt || (now - this.lastPresencePollAt) >= this.presencePollIntervalMs;
            if (shouldTrackPresence) {
                this.lastPresencePollAt = now;
            }
            return {
                action: 'webinarignition_broadcast_msg_poll_callback',
                security: this.settings.nonce,
                id: this.settings.webinar.id,
                lead_id: this.settings.lead_id,
                ip: this.settings.ip,
                isPreview: this.settings.isPreview,
                host_preview_key: this.settings.host_preview_key || '',
                track_presence: shouldTrackPresence ? '1' : '0'
            };
        }

        // Get current connection status
        getConnectionStatus() {
            return {
                state: this.connectionState,
                isConnected: this.connectionState === 'connected' || this.connectionState === 'authenticated',
                isPolling: this.connectionState === 'polling',
                reconnectAttempts: this.reconnectAttempts,
                hasSocket: this.socket !== null
            };
        }

        // Poll webinar status
        pollWebinarStatus(options) {
            const serverSafeInterval = (window.WEBINARIGNITION && window.WEBINARIGNITION.wi_safe_poll_interval_ms) || 30000;
            const baseInterval = this.isNodeRelayPushEnabled()
                ? Math.max(serverSafeInterval, parseInt(this.settings.fallbackPollingInterval, 10) || serverSafeInterval)
                : Math.max(4000, parseInt(this.settings.pollingInterval, 10) || 4000);

            const settings = $.extend({
                method: 'GET',
                dataType: 'json',
                interval: baseInterval,
                data: {},
                url: ajaxurl
            }, options);

            this._pollBackoffFactor = 1;

            const poll = () => {
                if (this.isNodeRelayHealthy()) {
                    this.stopPolling();
                    return;
                }

                const webinarId = this.settings.webinar && this.settings.webinar.id;
                if (webinarId && this.lastKnownHash) {
                    $.ajax({
                        url: ajaxurl,
                        method: 'GET',
                        dataType: 'json',
                        data: { action: 'wi_poll_hash', id: webinarId },
                        success: (res) => {
                            const serverHash = (res && res.hash) || '';
                            if (serverHash && serverHash === this.lastKnownHash) {
                                this._pollBackoffFactor = Math.min(this._pollBackoffFactor * 1.5, 4);
                                const nextInterval = Math.round(settings.interval * this._pollBackoffFactor);
                                this.pollingInterval = setTimeout(poll, nextInterval);
                                return;
                            }
                            this.lastKnownHash = serverHash;
                            this._pollBackoffFactor = 1;
                            this._doFullPoll(settings, poll);
                        },
                        error: () => {
                            this._doFullPoll(settings, poll);
                        }
                    });
                } else {
                    this._doFullPoll(settings, poll);
                }
            };

            poll();
        }

        _doFullPoll(settings, nextPoll) {
            $.ajax({
                url: settings.url,
                method: settings.method,
                dataType: settings.dataType,
                data: (typeof settings.data === 'function') ? settings.data() : settings.data,
                success: (jsonString) => {
                    this.handlePollResponse(jsonString);
                    this.pollingInterval = setTimeout(nextPoll, settings.interval);
                },
                error: (xhr, status, error) => {
                    console.error("Error in AJAX polling request: ", status, error);
                    this.pollingInterval = setTimeout(nextPoll, settings.interval);
                }
            });
        }

        // Handle no CTAs scenario
        handleNoCTAs() {
            // Remove all CTAs
            for (const displayedId in this.displayedCTAs) {
                this.removeCTA(displayedId);
                delete this.displayedCTAs[displayedId];
                this.removeCTAHash(displayedId);
            }

            // Hide control bar if no CTAs
            $('#cta-controls-bar').hide();
            this.syncSidebarToggleFromVisibleTabs();
        }

        // Fetch latest CTAs from server when Socket.io doesn't provide complete data
        fetchLatestCTAs(options) {
            options = options || {};
            // #CTA-sofort (2026-10-07, Tobias): "Das muss direkt kommen, wenn sich der Inhalt
            // ändert vom CTA und gespeichert habe."
            //
            // Vorher: Bei „gesundem" Node-Relay brach diese Funktion ab, solange der Aufrufer
            // nicht ausdrücklich `force` setzte. Der Speicher-Broadcast trug damals aber KEINEN
            // CTA-Stand (siehe inc/callback.php, save_air) — die Teilnehmer-Seite erfuhr also nie
            // vom neuen Inhalt und brauchte einen vollständigen Seiten-Reload.
            //
            // Jetzt tragen zwei Wege den neuen Stand:
            //   1. der Broadcast selbst (`ctas`) — das Frontend wendet ihn direkt an, und
            //   2. dieser Nachlade-Weg, der bei einem INHALTS-Grund (nicht bei einem bloßen
            //      Routine-Poll) nicht mehr blockiert. `reason: 'cta-content-changed'` umgeht die
            //      Relay-Sperre, damit auch ein ausgefallener Broadcast den Inhalt nachzieht.
            const isContentChange = options.reason === 'cta-content-changed';
            if (this.isNodeRelayHealthy() && !options.force && !isContentChange) {
                return;
            }
            console.log('Fetching latest CTAs from server...', options.reason || 'manual');

            const useShared = this.shouldUseSharedCtaFetch();
            const pollData = {
                action: this.getCtaPollAction(),
                security: this.settings.nonce,
                id: this.settings.webinar.id,
                isPreview: this.settings.isPreview
            };
            if (!useShared) {
                pollData.lead_id = this.settings.lead_id;
                pollData.ip = this.settings.ip;
                pollData.host_preview_key = this.settings.host_preview_key || '';
            }

            $.ajax({
                url: ajaxurl,
                method: 'GET',
                dataType: 'json',
                data: pollData,
                success: (response) => {
                    console.log('Latest CTAs fetched:', response);
                    this.handlePollResponse(response);
                },
                error: (xhr, status, error) => {
                    console.error('Error fetching latest CTAs:', error);
                    if (this.settings.showNotifications) {
                        this.showNotification('Failed to fetch latest CTAs', 'error', 3000);
                    }
                }
            });
        }

        // Cleanup method for proper resource management
        destroy() {
            console.log('Destroying WebinarCTAManager...');

            // Disconnect socket
            if (this.socket) {
                this.socket.disconnect();
                this.socket = null;
            }

            // Clear polling interval
            this.stopPolling();
            if (this.startupFetchTimer) {
                clearTimeout(this.startupFetchTimer);
                this.startupFetchTimer = null;
            }
            // #CTA-Reiter-leer: das Nachziehen darf eine tote Instanz nicht überleben.
            $(window).off('load.wiCtaSettle orientationchange.wiCtaSettle');
            if (this.settlePaneTimer) {
                window.clearTimeout(this.settlePaneTimer);
                this.settlePaneTimer = null;
            }
            this.stopMasterSwitchFallbackPolling();

            // Clear connection timeout
            if (this.connectionTimeout) {
                clearTimeout(this.connectionTimeout);
                this.connectionTimeout = null;
            }

            // Remove event handlers
            this.removeEventHandlers();

            // Clean up displayed CTAs
            for (const displayedId in this.displayedCTAs) {
                this.removeCTA(displayedId);
                this.removeCTAHash(displayedId);
            }

            // Clean up main hash
            this.removeMainHash();

            this.displayedCTAs = {};
            this.connectionState = 'disconnected';

            console.log('WebinarCTAManager destroyed');
        }

        buildCtaDomFromSeedIfMissing(ctaId, cta) {
            const key = String(ctaId);
            if (!cta || cta.air_toggle !== 'on') {
                return false;
            }
            const position = cta.cta_position === 'outer' ? 'outer' : 'overlay';
            const domExists = position === 'outer'
                ? this.outerCtaDomExists(key)
                : $(`#overlayCta${key}`).length > 0;
            if (domExists) {
                return false;
            }
            const seeded = window.liveCtas && window.liveCtas[key];
            const showHTML = (cta.showHTML && String(cta.showHTML).trim()) || (seeded && seeded.showHTML && String(seeded.showHTML).trim());
            const hasButton = (cta.button_url && String(cta.button_url).trim()) || (cta.button_text && String(cta.button_text).trim())
                || (seeded && seeded.button_url && String(seeded.button_url).trim())
                || (seeded && seeded.button_text && String(seeded.button_text).trim());
            if (!showHTML && !hasButton) {
                return false;
            }
            const built = this.applyLeadPlaceholdersToCta(Object.assign({}, seeded || {}, cta, {
                showHTML: showHTML,
                air_toggle: 'on',
            }));
            if (window.liveCtas && window.liveCtas[key]) {
                window.liveCtas[key].air_toggle = 'on';
            }
            const btnColorA = this.getTextColorFromBgColor(built.button_color);
            if (position === 'outer') {
                this.createOuterCTA(key, built, btnColorA);
            } else {
                this.createOverlayCTA(key, built, btnColorA);
            }
            this.displayedCTAs[key] = true;
            if (built.hash) {
                this.setCTAHash(key, built.hash);
            }
            return true;
        }

        // Handle individual CTA toggle changes
        handleCTAToggleChange(ctaId, newState, meta) {
            meta = meta || {};
            const key = String(ctaId);
            this.ctaTrace({ phase: 'inbound', source: 'handleCTAToggleChange', ctaId: key, action: 'toggle-apply', state: newState });
            /* Content first, and for EVERY client, including the one that clicked: the push is the
             * one door for CTA content (Tobias 2026-11-12). The two short-circuits below only keep
             * the clicking tab from fighting its own tile; they must not swallow the content. */
            this.applyPushedCtaContent(key, meta);
            if (meta.origin_client_id && meta.origin_client_id === this.ctaClientId) {
                return;
            }
            if (this.recentLocalToggleAt[key] && (Date.now() - this.recentLocalToggleAt[key]) < this.ctaToggleGraceMs) {
                return;
            }
            if (meta.toggle_revision) {
                this.lastKnownToggleRevision = parseInt(meta.toggle_revision, 10) || this.lastKnownToggleRevision;
                this.localToggleRevision[key] = this.lastKnownToggleRevision;
            }
            if (newState === 'on') {
                const seededCta = window.liveCtas && window.liveCtas[key];
                if (seededCta) {
                    this.buildCtaDomFromSeedIfMissing(key, Object.assign({}, seededCta, { air_toggle: 'on' }));
                } else {
                    /* Kein Seed: der CTA war beim Laden aus und fehlt deshalb in liveCtas. Ohne
                     * Nachladen entsteht weder Reiter noch Flaeche (gemessen 2026-11-03). */
                    this.fetchLatestCTAs({ force: true, reason: 'toggle-on-no-seed' });
                }
            }
            this.applyCtaBarState(ctaId, newState, { syncOverlay: true, source: 'socket' });
            if (newState === 'on') {
                if (!this.showOuterCTA(ctaId) && this.getVisibleSidebarTabItems().length === 0) {
                    const selfToggle = this;
                    window.setTimeout(function () {
                        if (selfToggle.getVisibleSidebarTabItems().length === 0) {
                            selfToggle.fetchLatestCTAs({ force: true, reason: 'toggle-on-empty-sidebar' });
                        }
                    }, 150);
                }
                this.scheduleOverlayCtaFocus(ctaId);
                /* #CTA-zwei Teil 1b: a CTA switched on elsewhere arrives carrying the stage the host
                 * left it at — the freshly built block starts at 0 and has to move to it. */
                const stageCta = window.liveCtas && window.liveCtas[key];
                if (stageCta) {
                    this.applyStageFromPayload(ctaId, stageCta);
                }
            }
        }

        /**
         * Apply the CTA content that travelled with a relay push. Runs for every client, the
         * clicking one included: host and participant read the SAME source (Tobias 2026-11-12).
         * Returns true when the push carried content and it was applied.
         */
        applyPushedCtaContent(ctaId, meta) {
            if (!meta) {
                return false;
            }
            const oneRow = (meta.cta && typeof meta.cta === 'object') ? meta.cta : null;
            const allRows = (meta.ctas && typeof meta.ctas === 'object' && Object.keys(meta.ctas).length) ? meta.ctas : null;
            if (!oneRow && !allRows) {
                return false;
            }
            const rev = meta.toggle_revision ? parseInt(meta.toggle_revision, 10) : 0;
            if (rev && this.appliedCtaPushRevision && rev < this.appliedCtaPushRevision) {
                this.ctaTrace({ phase: 'inbound', source: 'push-content', ctaId: ctaId, action: 'stale-push-dropped', state: String(rev) });
                return false;
            }
            if (rev) {
                this.appliedCtaPushRevision = rev;
            }
            const key = String(ctaId);
            window.liveCtas = window.liveCtas || {};
            if (oneRow) {
                /* ONE built row: merge it into what this tab already has, then apply the set as it
                 * stands. The relay refuses bodies above 100 KiB, so a full snapshot cannot travel
                 * on a webinar with many offers (2026-11-12). A row this tab did not have yet (the
                 * offer was off at page load) is created right here, which is the case that used
                 * to end in an empty tab. Everything else stays as the tab already had it. */
                window.liveCtas[key] = Object.assign({}, window.liveCtas[key] || {}, oneRow);
                this.handleCTAsUpdate(window.liveCtas, { authoritative: true });
            } else {
                this.handleCTAsUpdate(allRows, { authoritative: true });
            }
            this.markCtaPushSeen(rev);
            return true;
        }

        /**
         * Remember that this tab waits for the content push of one toggle. The 5 s check is display
         * only: no second way to load content, no reload. It exists so the host SEES a dead relay
         * instead of staring at an empty offer (Tobias 2026-11-12).
         */
        expectCtaPush(ctaId, rev) {
            const key = String(ctaId);
            if (!rev) {
                return;
            }
            this.expectedCtaPush[key] = rev;
            window.setTimeout(() => {
                if (this.expectedCtaPush[key] !== rev) {
                    return;
                }
                if ((this.appliedCtaPushRevision || 0) >= rev) {
                    delete this.expectedCtaPush[key];
                    return;
                }
                this.notifyHostCtaPushMissing();
            }, 5000);
        }

        /**
         * A content push arrived. It is a full snapshot, so it settles every expectation up to its
         * revision. When nothing is outstanding any more, the host notice goes away by itself.
         */
        markCtaPushSeen(rev) {
            const map = this.expectedCtaPush || {};
            Object.keys(map).forEach((key) => {
                if (!rev || map[key] <= rev) {
                    delete map[key];
                }
            });
            if (Object.keys(map).length === 0) {
                $('#wi-cta-push-missing-notice').remove();
            }
        }

        /**
         * One quiet line for the HOST when the push for his own toggle did not arrive in 5 s, with
         * the relay status beside it (same strings as the relay tooltip). Participants never see
         * it. Display only, the 30 s poll stays the last net.
         */
        notifyHostCtaPushMissing() {
            if (!this.isAdminLiveRoom()) {
                return;
            }
            const T = (window.WEBINARIGNITION && window.WEBINARIGNITION.translations) ? window.WEBINARIGNITION.translations : {};
            const text = T.cta_live_push_missing
                || 'The content of this offer did not arrive through the relay within 5 seconds. Participants see it with the next refresh, at most 30 seconds.';
            const tip = window.WEBINARIGNITION && window.WEBINARIGNITION.wi_node_relay_tip;
            const fb = this.relayTipStringsFallback();
            const st = (tip && tip.strings) ? Object.assign({}, fb, tip.strings) : fb;
            let status = this.getNodeRelayConnectionLabel();
            if (this.lastInboundRelayAt) {
                try {
                    status += ', ' + (st.last_inbound || 'Last push (this tab)') + ': ' + new Date(this.lastInboundRelayAt).toLocaleString();
                } catch (e) {
                    // A locale without toLocaleString support keeps the plain connection label.
                }
            }
            $('#wi-cta-push-missing-notice').remove();
            const $notice = $('<div id="wi-cta-push-missing-notice" role="status"></div>').css({
                position: 'fixed', left: '50%', bottom: '18px', transform: 'translateX(-50%)',
                background: 'rgba(20,20,20,0.92)', color: '#fff', padding: '10px 14px',
                borderRadius: '6px', fontSize: '13px', lineHeight: '1.45', maxWidth: '560px',
                zIndex: 9998, display: 'flex', alignItems: 'flex-start', gap: '10px'
            });
            const $body = $('<div></div>').css({ flex: '1 1 auto' });
            $('<div></div>').text(text).appendTo($body);
            $('<div></div>').css({ opacity: '0.75', marginTop: '4px' }).text(status).appendTo($body);
            $body.appendTo($notice);
            $('<button type="button" aria-label="Close"></button>')
                .text('×')
                .css({
                    flex: '0 0 auto', border: '0', background: 'transparent', color: '#fff',
                    fontSize: '16px', lineHeight: '1', cursor: 'pointer', padding: '0 2px'
                })
                .on('click', () => $notice.remove())
                .appendTo($notice);
            $('body').append($notice);
            window.setTimeout(() => {
                $notice.fadeOut(300, () => $notice.remove());
            }, 30000);
        }




        handlePollResponse(jsonString) {
            if (this.wiCtaShouldDeferMasterSwitchToTyWait()) {
                return;
            }
            this.ctaTrace({ phase: 'inbound', source: 'poll', action: 'handlePollResponse' });
            this.wiCtaDeferHydrationBatch = true;
            try {
            if (jsonString.hasOwnProperty('success') && jsonString.success === false &&
                jsonString.data.message === 'Invalid nonce' && $is_webinar_page) {
                location.reload();
                return;
            }

            const jsonobj = typeof jsonString === "string" ? JSON.parse(jsonString) : jsonString;

            console.log("jsonobj: ", jsonobj)

            // 2026-10-08 (Tobias): the master-switch CTA lock is gone, so `webinar_closed=YES` no
            // longer means "no CTAs". When the payload carries CTAs, they are applied below. Only a
            // payload WITHOUT CTAs keeps the old behaviour.
            const wiPayloadHasCtas = !!(jsonobj.live_ctas && typeof jsonobj.live_ctas === 'object'
                && Object.keys(jsonobj.live_ctas).length > 0);
            if (jsonobj.webinar_closed === 'YES' && !wiPayloadHasCtas) {
                // "Not live" is the steady state on replay/countdown/closed surfaces; a payload
                // without CTAs there must not reload unconditionally (it would blink the page on
                // every tick). Only the live room reloads; master-switch payloads handle real
                // surface changes.
                if (this.currentMasterSwitchSurface() === 'live' && !this.isPreviewSurface()) {
                    window.location.reload();
                }
                return;
            }

            // Store main CTA hash if it exists
            if (jsonobj.hash) {
                sessionStorage.setItem('MainHash', jsonobj.hash);
            }

            this.applyLiveQaVisibilityFromPayload(jsonobj);
            this.apply100msLanguageSwitchFromPayload(jsonobj);
            let liveCtas = jsonobj.live_ctas || {};
            if (jsonobj.advanced_iframe_install_url) {
                this.settings.advancedIframeInstallUrl = jsonobj.advanced_iframe_install_url;
            }
            if (jsonobj.install_advanced_iframe_text) {
                this.settings.installAdvancedIframeText = jsonobj.install_advanced_iframe_text;
            }
            const pollRevision = jsonobj.toggle_revision ? parseInt(jsonobj.toggle_revision, 10) : 0;
            if (pollRevision) {
                this.lastKnownToggleRevision = Math.max(this.lastKnownToggleRevision || 0, pollRevision);
            }
            liveCtas = this.mergePollLiveCtasForFreshToggles(liveCtas);
            this.syncCtaBarFromRemote(liveCtas, { source: 'poll', toggle_revision: pollRevision });
            /* The 30 s poll is the last net: a payload with this revision IS the content, so
             * whatever this tab still waited for is settled and the host's notice goes away.
             * Its own behaviour is untouched; only the notice is affected. */
            if (this.expectedCtaPush && Object.keys(this.expectedCtaPush).length && pollRevision) {
                this.markCtaPushSeen(pollRevision);
            }

            const ctaIdsToUpdate = new Set();
            const currentCTAs = {};

            for (const ctaId in liveCtas) {
                currentCTAs[ctaId] = true;
                const cta = liveCtas[ctaId];
                const storedHash = this.getCTAHash(ctaId);
                const currentHash = cta.hash;

                console.log(`CTA ${ctaId} Hash Check:`);
                console.log(`  - Stored hash: ${storedHash}`);
                console.log(`  - Current hash: ${currentHash}`);
                console.log(`  - Match: ${storedHash === currentHash}`);
                console.log(`  - air_toggle: ${cta.air_toggle}`);

                // Determine if update is needed
                let needsUpdate = false;
                let reason = '';

                if (currentHash) {
                    // CTA is ON (has a hash)
                    const $stableCopy = this.getCtaCopyContainer(ctaId, cta.cta_position);
                    if (!storedHash || storedHash !== currentHash) {
                        /* #A-CTA-LIVE (2026-09-30, Tobias): "alle Aenderungen bei den CTAs direkt an
                         * den Live-Raum weitergeben. Denn so funktioniert das bei allen anderen
                         * CTAs." Ein geaenderter Hash ist deshalb IMMER eine Aenderung — auch bei
                         * geladenem Rahmen. Der Rahmen wird dabei nicht neu gebaut, sondern an Ort
                         * und Stelle nachgezogen (setCtaCopyHtmlIfChanged →
                         * patchCtaCopyHtmlKeepingFrames). Vorher fiel die Aenderung hier still aus. */
                        if ($stableCopy.length && this.isContainerLoadedStable($stableCopy)) {
                            this.ctaTrace({ phase: 'apply', action: 'hash-changed-patch-stable', source: 'poll', ctaId: String(ctaId), stable: true });
                        }
                        needsUpdate = true;
                        reason = 'CTA is ON and hash changed or first load';
                    }
                    // Always update stored hash when CTA is ON
                    this.setCTAHash(ctaId, currentHash);
                } else if (storedHash && cta.air_toggle === 'off') {
                    // Visibility-only while OFF — preserve stored hash; no content rebuild on each poll.
                } else if (cta.air_toggle === 'on') {
                    needsUpdate = true;
                    reason = 'CTA is ON without hash, build sidebar/overlay DOM';
                }

                if (needsUpdate) {
                    console.log(`  → Adding CTA ${ctaId} to update set (${reason})`);
                    ctaIdsToUpdate.add(ctaId);
                } else {
                    console.log(`  → CTA ${ctaId} no rebuild needed (hash unchanged or always OFF)`);
                }
            }

            console.log('ctaIdsToUpdate:', ctaIdsToUpdate);

            // Remove CTAs that are no longer in the response
            for (const displayedId in this.displayedCTAs) {
                if (!currentCTAs[displayedId]) {
                    this.removeCTA(displayedId);
                    delete this.displayedCTAs[displayedId];
                    this.removeCTAHash(displayedId);
                }
            }

            // Process each CTA — passive: creating/updating tabs must not steal the active tab.
            this.wiCtaPassiveApply = true;
            try {
                if (Object.keys(liveCtas).length > 0) {
                    for (const ctaId in liveCtas) {
                        if (liveCtas.hasOwnProperty(ctaId)) {
                            this.displayedCTAs[ctaId] = true;
                            const cta = this.applyLeadPlaceholdersToCta(liveCtas[ctaId]);

                            if (cta.cta_position === 'overlay') {
                                this.handleOverlayCTA(ctaId, cta, ctaIdsToUpdate);
                                console.log("handle overlay cta overlay CTA !");
                            } else if (cta.cta_position === 'outer') {
                                this.handleOuterCTA(ctaId, cta, ctaIdsToUpdate);
                            }
                            /* #CTA-zwei Teil 1b: the stored stage travels with the row (this is the
                             * path the inline seed and every poll take) — put it on screen. */
                            this.applyStageFromPayload(ctaId, cta);
                        }
                    }
                } else {
                    this.handleNoCTAs();
                }
            } finally {
                this.wiCtaPassiveApply = false;
            }
            // Explicit "host toggled this CTA on" wish: pull it forward now (not passive).
            this.consumePendingFrontCta();

            const $activeSidebarLink = $('#webinarTabs li:visible a.active').filter(function () {
                return !$(this).closest('li').hasClass('wi-qa-tab-hidden');
            }).first();
            if ($activeSidebarLink.length) {
                this.enforceSingleSidebarTabPane($activeSidebarLink);
            }
            if (jsonobj.changed_cta_action === 'reload' && jsonobj.changed_cta_id) {
                const reloadCtaId = String(jsonobj.changed_cta_id);
                if (liveCtas[reloadCtaId]) {
                    this.applyRemoteCtaReload(reloadCtaId, this.applyLeadPlaceholdersToCta(liveCtas[reloadCtaId]), { source: 'poll-reload' });
                }
            }
            this.syncSidebarToggleFromVisibleTabs();
            } finally {
            this.wiCtaDeferHydrationBatch = false;
            this.hydrateVisibleCtaIframes();
            }
        }
        handleOuterCTA(ctaId, cta, ctaIdsToUpdate) {
            const btnColorA = this.getTextColorFromBgColor(cta.button_color);

            // Check if CTA exists and if tab name has changed
            const existingTab = $(`#tab-cta-sidebar-tab${ctaId}`);
            const existingTabName = existingTab.length ? existingTab.text().trim() : '';
            const newTabName = (cta.tab_text || 'No tab found.').trim();
            const tabNameChanged = existingTabName !== newTabName;

            // Only refresh content if CTA is in the update set (hash changed)
            // Tab name changes should not trigger content refresh
            if (ctaIdsToUpdate.has(ctaId)) {
                const $sidebarCopyStable = $(`#tab-new-tab-content${ctaId} .orderBTNCopy`).first();
                if (existingTab.length && $sidebarCopyStable.length && this.isContainerLoadedStable($sidebarCopyStable)) {
                    // #A-CTA-LIVE (2026-09-30, Tobias): der Rahmen bleibt, die Aenderung geht rein.
                    this.applyCtaContentInPlace(ctaId, cta);
                    this.ctaTrace({ phase: 'apply', source: 'handleOuterCTA', ctaId: ctaId, action: 'patch-stable', stable: true });
                    if (cta.air_toggle === "on") {
                        this.showOuterCTA(ctaId);
                    } else if (cta.air_toggle === "off") {
                        this.hideOuterCTA(ctaId);
                    }
                    return;
                }
                if (cta.air_toggle === "on") {
                    console.log("handle outer cta outer CTA on!!");
                    this.createOuterCTA(ctaId, cta, btnColorA);
                } else if (cta.air_toggle === "off") {
                    // Hide CTA but keep in DOM (toggle is off but CTA still in array)
                    this.hideOuterCTA(ctaId);
                }
            } else if (cta.air_toggle === "on") {
                if (this.buildCtaDomFromSeedIfMissing(ctaId, cta)) {
                    return;
                }
                // If no content update needed but tab name changed, update only the tab text
                if (tabNameChanged && existingTab.length) {
                    console.log(`Updating only tab name for CTA ${ctaId} without content refresh`);
                    existingTab.text(newTabName);
                }
                // Ensure CTA is visible without refreshing content
                this.showOuterCTA(ctaId);
            } else if (cta.air_toggle === "off") {
                // If no update needed but toggle is off, ensure it's hidden
                this.hideOuterCTA(ctaId);
            }
        }

        activateLatestVisibleSidebarCTA(liveCtas) {
            if ($('#is-user-admin').val() !== '1') {
                return;
            }
            if (!liveCtas || typeof liveCtas !== 'object') {
                return;
            }
            const activeOuterIds = Object.keys(liveCtas).filter((ctaId) => {
                const cta = liveCtas[ctaId];
                return cta && cta.air_toggle === 'on' && cta.cta_position === 'outer';
            });
            if (!activeOuterIds.length) {
                return;
            }
            if (Date.now() - this.lastAdminActivation.ts < 1500 && this.lastAdminActivation.href) {
                const $saved = this.getRememberedVisibleSidebarTab();
                if ($saved.length) {
                    const href = $saved.attr('href');
                    const paneId = (href && href.charAt(0) === '#') ? href.substring(1) : ($saved.attr('aria-controls') || '');
                    const $copy = paneId ? $('#' + paneId).find(wiCtaCopySelector()).first() : $();
                    const stable = $copy.length && this.isContainerLoadedStable($copy);
                    this.ctaTrace({ phase: 'apply', source: 'activateLatestVisibleSidebarCTA', action: stable ? 'restore-saved-stable' : 'restore-saved-click', stable: !!stable });
                    if (stable) {
                        if (!$saved.hasClass('active')) {
                            this.activateSidebarTabLink($saved);
                        }
                        return;
                    }
                    if (!$saved.hasClass('active')) {
                        $saved.trigger('click');
                    }
                    return;
                }
            }
            // Rule (Tobias 2026-09-13): front tab is the LOWEST active CTA slot; a deliberate
            // user pick (Q&A "1." / real click) stays untouched.
            if (this.getUserPickedActiveTab().length) {
                this.ctaTrace({ phase: 'apply', source: 'activateLatestVisibleSidebarCTA', action: 'keep-user-tab' });
                return;
            }
            const $lowest = this.getLowestActiveCtaTabLink();
            if ($lowest.length) {
                this.ctaTrace({ phase: 'apply', source: 'activateLatestVisibleSidebarCTA', action: 'activate-lowest' });
                this.activateSidebarTabLink($lowest);
                return;
            }
            this.ensureOneSidebarTabActive();
        }

        hideSidebarTabPaneEl(el) {
            if (!el) {
                return;
            }
            const self = this;
            const $pane = $(el);
            let stashSidebarCta = false;
            $pane.find('iframe').each(function () {
                const src = this.getAttribute('src') || this.src || '';
                if (src && src !== 'about:blank') {
                    stashSidebarCta = true;
                }
                if (isCtaIframeMounted(this)) {
                    stashSidebarCta = true;
                }
            });
            el.classList.remove('active', 'show');
            if (stashSidebarCta && $pane.closest('#webinarSidebar, #webinarSidebarSlot').length) {
                $pane.addClass('wi-sidebar-tab-pane-stashed');
                el.style.removeProperty('display');
            } else {
                $pane.removeClass('wi-sidebar-tab-pane-stashed');
                el.style.setProperty('display', 'none', 'important');
            }
            $pane.find('iframe').each(function () {
                const $iframe = $(this);
                const $copy = wiCtaResolveCopy($iframe);
                if ($copy.length && isCtaIframeLoadedStable(this)) {
                    return;
                }
                const src = $iframe.attr('src') || this.src || '';
                if (src && src !== 'about:blank') {
                    const lazy = $iframe.attr('data-wi-lazy-src') || src;
                    $iframe.attr('data-wi-lazy-src', lazy).removeAttr('src');
                }
            });
        }

        applySidebarCtaPaneStash() {
            const self = this;
            $('#webinarSidebar .wi-tab-pane, #webinarSidebarSlot .wi-tab-pane').each(function () {
                const el = this;
                const $pane = $(el);
                if ($pane.hasClass('active') || $pane.hasClass('show')) {
                    $pane.removeClass('wi-sidebar-tab-pane-stashed');
                    return;
                }
                let stashSidebarCta = false;
                $pane.find('iframe').each(function () {
                    const src = this.getAttribute('src') || this.src || '';
                    if (src && src !== 'about:blank' && !ctaIframeSrcNeedsPrefill(src)) {
                        stashSidebarCta = true;
                    }
                    if (isCtaIframeMounted(this)) {
                        stashSidebarCta = true;
                    }
                });
                if (stashSidebarCta) {
                    $pane.addClass('wi-sidebar-tab-pane-stashed');
                    el.style.removeProperty('display');
                    $pane.find('iframe').each(function () {
                        tryMarkCtaIframeMounted($(this));
                    });
                } else {
                    $pane.removeClass('wi-sidebar-tab-pane-stashed');
                }
            });
        }

        showSidebarTabPaneEl(el) {
            if (!el) {
                return;
            }
            $(el).removeClass('wi-sidebar-tab-pane-stashed');
            el.style.removeProperty('display');
            el.classList.add('active', 'show');
        }

        deactivateAllSidebarTabPanes() {
            $('#webinarTabs .wi-nav-link').removeClass('active').attr('aria-selected', 'false');
            $('.wi-tab-content .wi-tab-pane').each((_, el) => {
                this.hideSidebarTabPaneEl(el);
            });
        }

        enforceSingleSidebarTabPane($activeLink) {
            if (!$activeLink || !$activeLink.length) {
                return;
            }
            const href = $activeLink.attr('href');
            const paneSel = (href && href.charAt(0) === '#') ? href : ('#' + ($activeLink.attr('aria-controls') || ''));
            if (!paneSel || paneSel === '#') {
                return;
            }
            const paneId = paneSel.charAt(0) === '#' ? paneSel.substring(1) : paneSel;
            $('.wi-tab-content .wi-tab-pane').each((_, el) => {
                if (el.id === paneId) {
                    this.showSidebarTabPaneEl(el);
                } else {
                    this.hideSidebarTabPaneEl(el);
                }
            });
        }

        activateSidebarTabLink($link) {
            if (!$link || !$link.length || !$link.closest('li').is(':visible') || $link.closest('li').hasClass('wi-qa-tab-hidden')) {
                return;
            }
            const href = $link.attr('href');
            const paneId = (href && href.charAt(0) === '#') ? href.substring(1) : ($link.attr('aria-controls') || '');
            if (!paneId || !document.getElementById(paneId)) {
                return;
            }
            const paneEl = document.getElementById(paneId);
            if ($link.hasClass('active') && paneEl.classList.contains('active') && paneEl.classList.contains('show')) {
                const $stableCopy = $('#' + paneId).find(wiCtaCopySelector()).first();
                if ($stableCopy.length && this.isContainerLoadedStable($stableCopy)) {
                    this.ctaTrace({ phase: 'apply', source: 'activateSidebarTabLink', ctaId: paneId, action: 'already-active-stable', stable: true });
                    this.rememberActiveSidebarTab($link);
                    return;
                }
            }
            this.deactivateAllSidebarTabPanes();
            $link.addClass('active').attr('aria-selected', 'true');
            this.showSidebarTabPaneEl(paneEl);
            const $copy = $('#' + paneId).find(wiCtaCopySelector()).first();
            if ($copy.length && !this.isContainerLoadedStable($copy)) {
                this.fixCtaIframePlaceholderSrc($copy);
            }
            this.rememberActiveSidebarTab($link);
            if (typeof window.setWebinarPageDimensions === 'function') {
                window.setWebinarPageDimensions();
            }
        }

        // Activate a sidebar CTA tab only when there is no better user-selected visible tab.
        activateSidebarCTATab(ctaId, options = {}) {
            const sidebar = $('#webinarSidebar');
            if (!sidebar.length) {
                return;
            }

            const force = !!options.force;
            if (force) {
                this.setParticipantSidebarCollapsed(false);
                this.expandLiveSidebarColumns();
            } else if (!sidebar.hasClass('wi-col-lg-3')) {
                return;
            }

            const resolved = this.resolveOuterCtaTabPane(ctaId);
            if (!resolved || !resolved.$tab.closest('li').is(':visible')) {
                return;
            }
            const tab = resolved.$tab;

            const $activeVisibleTab = $('#webinarTabs li:visible a.active').filter(function () {
                return !$(this).closest('li').hasClass('wi-qa-tab-hidden');
            }).first();

            if (!force && $activeVisibleTab.length && $activeVisibleTab.closest('li.wi-live-qa-sidebar').length) {
                this.rememberActiveSidebarTab($activeVisibleTab);
                this.enforceSingleSidebarTabPane($activeVisibleTab);
                return;
            }

            if (!force && $activeVisibleTab.length && !$activeVisibleTab.is(tab)) {
                this.rememberActiveSidebarTab($activeVisibleTab);
                this.enforceSingleSidebarTabPane($activeVisibleTab);
                return;
            }

            this.activateSidebarTabLink(tab);
        }

        isOverlayObscured(ctaId) {
            const $orderBtn = $(`#orderBTN${ctaId}`);
            if (!$orderBtn.length) {
                return false;
            }
            if ($orderBtn.hasClass('wi-cta-user-hidden') || $orderBtn.attr('aria-hidden') === 'true') {
                return true;
            }
            return !$orderBtn.is(':visible');
        }

        focusOverlayCtaIfActive(ctaId) {
            const key = String(ctaId);
            const cta = window.liveCtas && window.liveCtas[key];
            if (!cta || cta.cta_position !== 'overlay' || cta.air_toggle !== 'on') {
                return;
            }
            this.bringOverlayCtaToFront(key, { zeroTouch: true });
        }

        scheduleOverlayCtaFocus(ctaId) {
            const key = String(ctaId);
            this.focusOverlayCtaIfActive(key);
            window.setTimeout(() => this.focusOverlayCtaIfActive(key), 400);
            window.setTimeout(() => this.focusOverlayCtaIfActive(key), 1200);
        }

        bringOverlayCtaToFront(ctaId, options) {
            options = options || {};
            const key = String(ctaId);
            this.ctaTrace({ phase: 'apply', source: 'bringOverlayCtaToFront', ctaId: key, action: 'focus', zeroTouch: options.zeroTouch !== false });
            const ctaIndex = parseInt(key, 10);
            if (!key || isNaN(ctaIndex)) {
                return;
            }
            const $stackRoot = $('.webinarVideoCTA .ctaArea').first();
            if (!$stackRoot.length) {
                return;
            }
            const zeroTouch = options.zeroTouch !== false;
            const layerSelectors = [
                `#overlayCta${key}`,
                `#wi-cta-${ctaIndex - 1}-tab`,
            ];
            if (ctaIndex === 1) {
                layerSelectors.push('#wi-cta-default-overlay');
            }
            let hasVisibleLayer = false;
            layerSelectors.forEach((sel) => {
                const $layer = $(sel);
                if (!$layer.length || $layer.hasClass('wi-cta-user-hidden') || $layer.attr('aria-hidden') === 'true') {
                    return;
                }
                if (!zeroTouch) {
                    $layer.appendTo($stackRoot);
                }
                hasVisibleLayer = true;
            });
            const $orderBtn = $(`#orderBTN${key}`);
            if ($orderBtn.length && !$orderBtn.hasClass('wi-cta-user-hidden') && $orderBtn.attr('aria-hidden') !== 'true') {
                hasVisibleLayer = true;
            }
            if (!hasVisibleLayer) {
                return;
            }
            let maxZ = 110;
            $stackRoot.find('[id^="overlayCta"], .timedUnderAreaOverlay.wi-cta-tab, .additional_autoaction_item.timedUnderAreaOverlay, .timedUnderArea.hippopotemus').each(function () {
                const $el = $(this);
                if ($el.hasClass('wi-cta-user-hidden') || $el.attr('aria-hidden') === 'true' || !$el.is(':visible')) {
                    return;
                }
                const z = parseInt(window.getComputedStyle(this).zIndex, 10);
                if (!isNaN(z) && z > maxZ) {
                    maxZ = z;
                }
            });
            this.overlayFocusSeq = Math.max(this.overlayFocusSeq || 110, maxZ) + 1;
            const nextZ = String(this.overlayFocusSeq);
            $(`#overlayCta${key}`).css('z-index', nextZ);
            if ($orderBtn.length && !$orderBtn.hasClass('wi-cta-user-hidden')) {
                $orderBtn.css('z-index', nextZ);
            }
            $(`#wi-cta-${ctaIndex - 1}-tab`).css('z-index', nextZ);
            if (ctaIndex === 1) {
                $('#wi-cta-default-overlay').css('z-index', nextZ);
            }
        }

        applyRemoteCtaReload(ctaId, cta, options = {}) {
            if (!ctaId || !cta) {
                return;
            }
            this.ctaTrace({ phase: 'apply', source: options.source || 'remote-reload', ctaId: String(ctaId), action: 'applyRemoteCtaReload' });
            const position = cta.cta_position || options.cta_position || 'outer';
            const iframeVer = cta.iframe_ver || options.iframe_ver || '';
            const contentHtml = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '');

            if (position === 'overlay') {
                if (cta.air_toggle !== 'on') {
                    if (iframeVer && $(`#orderBTNCopy${ctaId}`).length) {
                        this.applyIframeVersion(`#orderBTNCopy${ctaId}`, iframeVer, { reason: 'explicit-reload' });
                    }
                    return;
                }
                // Respect a participant's manual X-hide: a remote reload must not undo it.
                // Only bring the CTA forward when it is obscured but not user-hidden.
                const isManHiddenReload = this.isOverlayManuallyHidden(ctaId, cta);
                if (!isManHiddenReload && this.isOverlayObscured(ctaId)) {
                    this.showOverlayCTA(ctaId, { focus: true });
                }
                const $overlayCopy = $(`#orderBTNCopy${ctaId}`);
                if ($overlayCopy.length && contentHtml) {
                    this.setCtaCopyHtmlIfChanged($overlayCopy, contentHtml, { source: 'applyRemoteCtaReload-overlay', ctaId: String(ctaId) });
                }
                if (iframeVer) {
                    this.applyIframeVersion(`#orderBTNCopy${ctaId}`, iframeVer, { reason: 'explicit-reload' });
                }
                this.fixCtaIframePlaceholderSrc($(`#orderBTNCopy${ctaId}`), { reason: 'explicit-reload' });
                this.scheduleOverlayCtaFocus(ctaId);
                return;
            }

            if (cta.air_toggle !== 'on') {
                return;
            }
            const $sidebarCopy = $(`#tab-new-tab-content${ctaId} .orderBTNCopy`);
            if ($sidebarCopy.length && contentHtml) {
                this.setCtaCopyHtmlIfChanged($sidebarCopy, contentHtml, { source: 'applyRemoteCtaReload-sidebar', ctaId: String(ctaId) });
            }
            if (iframeVer) {
                this.applyIframeVersion(`#tab-new-tab-content${ctaId} .orderBTNCopy`, iframeVer, { reason: 'explicit-reload' });
            }
            const $sidebarCopyAfter = $(`#tab-new-tab-content${ctaId} .orderBTNCopy`).first();
            if ($sidebarCopyAfter.length && this.isContainerLoadedStable($sidebarCopyAfter)) {
                this.showOuterCTA(ctaId);
            } else {
                this.activateSidebarCTATab(ctaId, { force: true });
            }
            this.hydrateVisibleCtaIframes();
        }

        createSidebarWithTabs(ctaId, cta, tabText, btnColorA) {
            if (!$('#webinarSidebar').length && $('#webinarVideo').length) {
                $('#webinarVideo').after(`
                    <aside id="webinarSidebar" class="wi-col-12 wi-col-lg-3">
                        <div class="wi-col-12">
                            <div id="webinarTabsContent">
                                <div class="webinarTabsContent-inner">
                                    <div class="wi-tab-content"></div>
                                </div>
                            </div>
                        </div>
                    </aside>
                `);
            }
            this.createNewTabs(ctaId, cta, tabText, btnColorA);
        }

        createNewTabs(ctaId, cta, tabText, btnColorA) {
            if ($("#webinarTabs").length) {
                this.updateExistingTabs(ctaId, cta, tabText, btnColorA);
                return;
            }

            const buttonHTML = this.buildTimedCtaButtonHtml(cta);

            const tabsHtml = `
                <ul class="wi-nav wi-nav-tabs wi-bg-light wi-px-1 wi-pt-1" id="webinarTabs" role="tablist" kt-hidden-height="48" style="">
                    <li class="wi-nav-item nav-item wi-cta-tab">
                        <a class="wi-nav-link nav-link" id="tab-cta-sidebar-tab${ctaId}" data-toggle="tab" href="#tab-new-tab-content${ctaId}" role="tab" aria-controls="tab-new-tab-content${ctaId}" aria-selected="false">
                            ${tabText}
                        </a>
                    </li>
                </ul>
            `;

            const sidebarContent = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '');
            const tabsContentHtml = `
                <div class="wi-tab-pane" id="tab-new-tab-content${ctaId}" aria-labelledby="tab-cta-sidebar-tab${ctaId}" role="tabpanel">
                    <div class="timedUnderArea test-7 tabContented" id="orderBTNSidebar${ctaId}" style="margin: auto; width: 100%;">
                        <div class="orderBTNCopy">${WI_CTA_IFRAME_LOADING_HTML}${this.deferIframeSrcInHtml(sidebarContent)}</div>
                        ${buttonHTML ? `<div id="orderBTNAreaPanel${ctaId}">${buttonHTML}</div>` : ''}
                    </div>
                </div>
            `;

            $('#webinarSidebar .wi-col-12').prepend(tabsHtml);
            $('#webinarTabsContent .webinarTabsContent-inner .wi-tab-content').append(tabsContentHtml);

            this.sortCtaTabsBySlot();
            this.ensureOneSidebarTabActive();
            this.syncSidebarToggleFromVisibleTabs();
        }
        createOuterCTA(ctaId, cta, btnColorA) {
            const tabText = cta.tab_text;

            // Hide overlay CTA if it exists
            $(`#overlayCta${ctaId}`).css('display', 'none');

            // Check if sidebar CTA already exists
            const existingTab = $(`#tab-cta-sidebar-tab${ctaId}`);
            const existingContent = $(`#tab-new-tab-content${ctaId}`);

            if (existingTab.length && existingContent.length) {
                const $sidebarCopyEarly = $(`#tab-new-tab-content${ctaId} .orderBTNCopy`).first();
                if ($sidebarCopyEarly.length && this.isContainerLoadedStable($sidebarCopyEarly)) {
                    // #A-CTA-LIVE (2026-09-30, Tobias): nicht nur stehen lassen — nachziehen.
                    this.applyCtaContentInPlace(ctaId, cta);
                    this.ctaTrace({ phase: 'apply', source: 'createOuterCTA', ctaId: ctaId, action: 'patch-stable', stable: true });
                    existingTab.closest('.wi-nav-item').css('display', 'block');
                    if (existingTab.text() !== tabText) {
                        existingTab.text(tabText);
                    }
                    this.showOuterCTA(ctaId);
                    this.syncSidebarToggleFromVisibleTabs();
                    return;
                }
                // CTA exists, update its content
                console.log(`Updating sidebar CTA ${ctaId} content via createOuterCTA`);
                existingTab.closest('.wi-nav-item').css('display', 'block');

                // Update tab text
                if (existingTab.text() !== tabText) {
                    existingTab.text(tabText);
                }

                // Update the HTML content (or show Install Advanced Iframe block when shortcode used but plugin inactive)
                const sidebarContent = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '');
                const $sidebarCopy = $(`#tab-new-tab-content${ctaId} .orderBTNCopy`);
                if ($sidebarCopy.length && sidebarContent) {
                    this.setCtaCopyHtmlIfChanged($sidebarCopy, sidebarContent, { source: 'createOuterCTA', ctaId: ctaId });
                }

                // Update or remove button
                $(`#orderBTNAreaPanel${ctaId}`).remove();
                if (cta.button_url && cta.button_url.trim() !== '') {
                    const buttonHTML = this.buildTimedCtaButtonHtml(cta);
                    $(`#orderBTNSidebar${ctaId}`).append(`<div id="orderBTNAreaPanel${ctaId}">${buttonHTML}</div>`);
                }

                // Apply iframe version if present
                if (cta.iframe_ver) {
                    const $sidebarCopyVer = $(`#tab-new-tab-content${ctaId} .orderBTNCopy`).first();
                    if (!$sidebarCopyVer.length || !this.isContainerLoadedStable($sidebarCopyVer)) {
                        this.applyIframeVersion(`#tab-new-tab-content${ctaId} .orderBTNCopy`, cta.iframe_ver);
                    }
                }

                // Activate the reloaded CTA tab if sidebar is visible
                if ($sidebarCopy.length && this.isContainerLoadedStable($sidebarCopy)) {
                    this.showOuterCTA(ctaId);
                } else {
                    this.activateSidebarCTATab(ctaId);
                }
            } else {
                // CTA doesn't exist, create it
                if ($("#webinarSidebar").length) {
                    if ($("#webinarTabs").length) {
                        this.updateExistingTabs(ctaId, cta, tabText, btnColorA);
                    } else {
                        this.createNewTabs(ctaId, cta, tabText, btnColorA);
                    }
                } else {
                    this.createSidebarWithTabs(ctaId, cta, tabText, btnColorA);
                }
            }

            setTimeout(() => {
                if (typeof window.setWebinarPageDimensions === 'function') {
                    window.setWebinarPageDimensions();
                }
            }, 600);
            if (!this.wiCtaDeferHydrationBatch) {
                this.hydrateVisibleCtaIframes();
            }
            this.revealLiveSidebarFromEmpty();
            this.syncSidebarToggleFromVisibleTabs();
            // Ein Reiter ohne vorderen Reiter heißt: weiße Fläche. Nach jedem Bau nachziehen.
            this.scheduleSettleVisibleCtaPane('outer-cta-built');
        }

        updateExistingTabs(ctaId, cta, tabText, btnColorA) {
            const existingTab = $(`#tab-cta-sidebar-tab${ctaId}`);
            const existingNavItem = existingTab.closest('.wi-nav-item');
            const existingContent = $(`#tab-new-tab-content${ctaId}`);

            if (existingTab.length && existingNavItem.length && existingContent.length) {
                const $sidebarCopyEarly = $(`#tab-new-tab-content${ctaId} .orderBTNCopy`).first();
                if ($sidebarCopyEarly.length && this.isContainerLoadedStable($sidebarCopyEarly)) {
                    this.ctaTrace({ phase: 'apply', source: 'updateExistingTabs', ctaId: ctaId, action: 'skip-rebuild-stable', stable: true });
                    existingNavItem.css('display', 'block');
                    if (existingTab.text() !== tabText) {
                        existingTab.text(tabText);
                    }
                    this.showOuterCTA(ctaId);
                    this.syncSidebarToggleFromVisibleTabs();
                    return;
                }
                // CTA exists but might be hidden - show it and update content
                console.log(`Updating sidebar CTA ${ctaId} content via updateExistingTabs`);
                existingNavItem.css('display', 'block');

                // Update the tab text if it has changed
                if (existingTab.text() !== tabText) {
                    existingTab.text(tabText);
                }

                // Update the HTML content (or show Install Advanced Iframe block when shortcode used but plugin inactive)
                const sidebarContentUpdate = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '');
                const $sidebarCopyUpdate = $(`#tab-new-tab-content${ctaId} .orderBTNCopy`);
                if ($sidebarCopyUpdate.length && sidebarContentUpdate) {
                    this.setCtaCopyHtmlIfChanged($sidebarCopyUpdate, sidebarContentUpdate, { source: 'updateExistingTabs', ctaId: ctaId });
                }

                // Update or remove button
                $(`#orderBTNAreaPanel${ctaId}`).remove();
                if (cta.button_url && cta.button_url.trim() !== '') {
                    const buttonHTML = this.buildTimedCtaButtonHtml(cta);
                    $(`#orderBTNSidebar${ctaId}`).append(`<div id="orderBTNAreaPanel${ctaId}">${buttonHTML}</div>`);
                }

                // Apply iframe version if present
                if (cta.iframe_ver) {
                    const $sidebarCopyVer = $(`#tab-new-tab-content${ctaId} .orderBTNCopy`).first();
                    if (!$sidebarCopyVer.length || !this.isContainerLoadedStable($sidebarCopyVer)) {
                        this.applyIframeVersion(`#tab-new-tab-content${ctaId} .orderBTNCopy`, cta.iframe_ver);
                    }
                }

                // Activate the reloaded CTA tab if sidebar is visible
                if ($sidebarCopyUpdate.length && this.isContainerLoadedStable($sidebarCopyUpdate)) {
                    this.showOuterCTA(ctaId);
                } else {
                    this.activateSidebarCTATab(ctaId);
                }
            } else if (!$(`#tab-cta-sidebar-tab${ctaId}`).length) {
                // Create the new tab (this is first time creation)
                const newTab = `
                    <li class="wi-nav-item nav-item wi-cta-tab">
                        <a class="wi-nav-link nav-link tab-new-tab-content-new" id="tab-cta-sidebar-tab${ctaId}" data-toggle="tab" href="#tab-new-tab-content${ctaId}" role="tab" aria-controls="tab-new-tab-content${ctaId}" aria-selected="false">
                            ${tabText}
                        </a>
                    </li>
                `;
                $("#webinarTabs").prepend(newTab);

                // Append the new content (or show Install Advanced Iframe block when shortcode used but plugin inactive)
                const buttonHTML = this.buildTimedCtaButtonHtml(cta);
                const newTabSidebarContent = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '');
                const newDiv = `
                    <div class="wi-tab-pane tab-new-tab-content-new" id="tab-new-tab-content${ctaId}" aria-labelledby="tab-cta-sidebar-tab${ctaId}" role="tabpanel">
                        <div class="timedUnderArea test-7 tabContented" id="orderBTNSidebar${ctaId}">
                            <div class="orderBTNCopy">${WI_CTA_IFRAME_LOADING_HTML}${this.deferIframeSrcInHtml(newTabSidebarContent)}</div>
                            ${buttonHTML ? `<div id="orderBTNAreaPanel${ctaId}">${buttonHTML}</div>` : ''}
                        </div>
                    </div>
                `;
                $(".wi-tab-content").prepend(newDiv);

                // Keep slot order ascending; only activate a CTA if nothing is active yet.
                this.sortCtaTabsBySlot();
                this.ensureOneSidebarTabActive();

                // Remove any old internal reload buttons from CTA content (sidebar)
                $(`#tab-new-tab-content${ctaId} .orderBTNCopy .wi-iframe-reload-btn`).remove();

                if (cta.iframe_ver) {
                    // this.applyIframeVersion(`#tab-new-tab-content${ctaId} .orderBTNCopy`, cta.iframe_ver);
                }
            } else {
                // Update existing tab content (don't change active state)
                const existingTabName = $(`#tab-cta-sidebar-tab${ctaId}`).text();
                if (existingTabName !== cta.tab_text) {
                    $(`#tab-cta-sidebar-tab${ctaId}`).text(tabText);
                }

                // Always update the content when hash changes (or show Install Advanced Iframe block)
                const sidebarContentHash = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '');
                const $sidebarCopyHash = $(`#tab-new-tab-content${ctaId} .orderBTNCopy`);
                if ($sidebarCopyHash.length && sidebarContentHash) {
                    this.setCtaCopyHtmlIfChanged($sidebarCopyHash, sidebarContentHash, { source: 'updateExistingTabs-hash', ctaId: ctaId });
                }

                // Update or remove button
                $(`#orderBTNAreaPanel${ctaId}`).remove();
                if (cta.button_url && cta.button_url.trim() !== '') {
                    const buttonHTML = this.buildTimedCtaButtonHtml(cta);
                    $(`#orderBTNSidebar${ctaId}`).append(`<div id="orderBTNAreaPanel${ctaId}">${buttonHTML}</div>`);
                }

                // Apply iframe version if present
                if (cta.iframe_ver) {
                    const $sidebarCopyHashVer = $(`#tab-new-tab-content${ctaId} .orderBTNCopy`).first();
                    if (!$sidebarCopyHashVer.length || !this.isContainerLoadedStable($sidebarCopyHashVer)) {
                        this.applyIframeVersion(`#tab-new-tab-content${ctaId} .orderBTNCopy`, cta.iframe_ver);
                    }
                }

                // Activate the reloaded CTA tab if sidebar is visible
                if ($sidebarCopyHash.length && this.isContainerLoadedStable($sidebarCopyHash)) {
                    this.showOuterCTA(ctaId);
                } else {
                    this.activateSidebarCTATab(ctaId);
                }
            }

            if (cta.hash) {
                this.setCTAHash(ctaId, cta.hash);
            }
            this.syncSidebarToggleFromVisibleTabs();
        }
        createOverlayCTA(ctaId, cta, btnColorA) {
            if ($("#webinarTabs").length == 0) {
                $("#webinarVideo").removeClass("wi-col-lg-9");
                $("#webinarSidebar").removeClass("wi-col-12");
            }

            // Hide any existing sidebar/tab instance for this CTA when moving to overlay
            $(`#tab-cta-sidebar-tab${ctaId}`).closest('.wi-nav-item').css('display', 'none');
            $(`#tab-new-tab-content${ctaId}`).removeClass('active');

            // Check if overlay CTA already exists
            const existingOverlayCTA = $(`#overlayCta${ctaId}`);

            if (existingOverlayCTA.length) {
                // CTA exists, update its content
                console.log(`Updating overlay CTA ${ctaId} content`);
                existingOverlayCTA.css('display', 'block');

                // Update the HTML content only when it actually changed; iframe reloads use wi_ver.
                const overlayContent = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '');
                const $copy = $(`#orderBTNCopy${ctaId}`);
                if ($copy.length && this.isContainerLoadedStable($copy)) {
                    // #A-CTA-LIVE (2026-09-30, Tobias): der Rahmen bleibt, die Aenderung geht rein.
                    this.applyCtaContentInPlace(ctaId, cta);
                    this.ctaTrace({ phase: 'apply', source: 'createOverlayCTA', ctaId: String(ctaId), action: 'patch-stable', stable: true });
                } else if ($copy.length && overlayContent) {
                    this.setCtaCopyHtmlIfChanged($copy, overlayContent, { source: 'createOverlayCTA', ctaId: String(ctaId) });
                    if (cta.iframe_ver) {
                        this.applyIframeVersion(`#orderBTNCopy${ctaId}`, cta.iframe_ver);
                    }
                } else if (cta.iframe_ver && (!$copy.length || !this.isContainerLoadedStable($copy))) {
                    this.applyIframeVersion(`#orderBTNCopy${ctaId}`, cta.iframe_ver);
                }

                // Update or remove button only when markup changed.
                const buttonHTML = cta.button_url && cta.button_url.trim() !== '' ? this.buildTimedCtaButtonHtml(cta) : '';
                const $buttonArea = $(`#orderBTNArea${ctaId}`);
                if (buttonHTML) {
                    if ($buttonArea.length) {
                        if ($buttonArea.html() !== buttonHTML) {
                            $buttonArea.html(buttonHTML);
                        }
                    } else {
                        $(`#orderBTN${ctaId}`).append(`<div id="orderBTNArea${ctaId}">${buttonHTML}</div>`);
                    }
                } else {
                    $buttonArea.remove();
                }

            } else {
                // CTA doesn't exist, create it
                const buttonHTML = this.buildTimedCtaButtonHtml(cta);
                const boxWidth = this.normalizeCtaBoxWidth(cta.box_width);
                const overlayWidth = boxWidth === '100%' ? '97%' : boxWidth;
                const overlayInner = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : this.deferIframeSrcInHtml(cta.showHTML || '');

                const overlayCTA = `
                    <div id="overlayCta${ctaId}">
                        <div class="cta-overlay-show-icon" data-cta-id="${ctaId}" role="button" aria-label="${wiEscapeHtmlAttr(wiParticipantLabel('show_offer', 'Show offer'))}" tabindex="0">
                            <svg fill="#000000" width="34px" height="33px" viewBox="0 0 64 64" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2;">
                            <g id="eye">
                                    <path d="M32.513,13.926c10.574,0.15 19.141,9.894 23.487,18.074c0,0 -1.422,2.892 -2.856,4.895c-0.694,0.969 -1.424,1.913 -2.191,2.826c-0.547,0.65 -1.112,1.283 -1.698,1.898c-5.237,5.5 -12.758,9.603 -20.7,8.01c-8.823,-1.77 -15.732,-9.498 -20.058,-17.629c0,0 1.248,-2.964 2.69,-4.964c0.646,-0.897 1.324,-1.77 2.034,-2.617c0.544,-0.649 1.108,-1.282 1.691,-1.897c4.627,-4.876 10.564,-8.63 17.601,-8.596Zm-0.037,4c-5.89,-0.022 -10.788,3.267 -14.663,7.35c-0.527,0.555 -1.035,1.127 -1.527,1.713c-0.647,0.772 -1.265,1.569 -1.854,2.386c-0.544,0.755 -1.057,1.805 -1.451,2.59c3.773,6.468 9.286,12.323 16.361,13.742c6.563,1.317 12.688,-2.301 17.016,-6.846c0.529,-0.555 1.04,-1.128 1.534,-1.715c0.7,-0.833 1.366,-1.694 1.999,-2.579c0.557,-0.778 1.144,-1.767 1.588,-2.567c-3.943,-6.657 -10.651,-13.944 -19.003,-14.074Z"/>
                                    <path d="M32.158,23.948c4.425,0 8.018,3.593 8.018,8.017c0,4.425 -3.593,8.017 -8.018,8.017c-4.424,0 -8.017,-3.592 -8.017,-8.017c0,-4.424 3.593,-8.017 8.017,-8.017Zm0,4.009c2.213,0 4.009,1.796 4.009,4.008c0,2.213 -1.796,4.009 -4.009,4.009c-2.212,0 -4.008,-1.796 -4.008,-4.009c0,-2.212 1.796,-4.008 4.008,-4.008Z"/>
                            </g>
                        </svg>
                        </div>
                        <div class="timedUnderArea test-7 hippopotemus" id="orderBTN${ctaId}" style="width: ${overlayWidth}; display: none;">
                            <div class="cta-overlay-hide-icon" data-cta-id="${ctaId}" role="button" aria-label="${wiEscapeHtmlAttr(wiParticipantLabel('hide_offer', 'Hide offer'))}" tabindex="0">
                                <svg width="32px" height="32px" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd" d="M3.61399 4.21063C3.17804 3.87156 2.54976 3.9501 2.21069 4.38604C1.87162 4.82199 1.95016 5.45027 2.38611 5.78934L4.66386 7.56093C3.78436 8.54531 3.03065 9.68043 2.41854 10.896L2.39686 10.9389C2.30554 11.1189 2.18764 11.3514 2.1349 11.6381C2.09295 11.8661 2.09295 12.1339 2.1349 12.3618C2.18764 12.6485 2.30554 12.881 2.39686 13.0611L2.41854 13.104C4.35823 16.956 7.71985 20 12.0001 20C14.2313 20 16.2129 19.1728 17.8736 17.8352L20.3861 19.7893C20.8221 20.1284 21.4503 20.0499 21.7894 19.6139C22.1285 19.178 22.0499 18.5497 21.614 18.2106L3.61399 4.21063ZM16.2411 16.5654L14.4434 15.1672C13.7676 15.6894 12.9201 16 12.0001 16C9.79092 16 8.00006 14.2091 8.00006 12C8.00006 11.4353 8.11706 10.898 8.32814 10.4109L6.24467 8.79044C5.46659 9.63971 4.77931 10.6547 4.20485 11.7955C4.17614 11.8525 4.15487 11.8948 4.13694 11.9316C4.12114 11.964 4.11132 11.9853 4.10491 12C4.11132 12.0147 4.12114 12.036 4.13694 12.0684C4.15487 12.1052 4.17614 12.1474 4.20485 12.2045C5.9597 15.6894 8.76726 18 12.0001 18C13.5314 18 14.9673 17.4815 16.2411 16.5654ZM10.0187 11.7258C10.0064 11.8154 10.0001 11.907 10.0001 12C10.0001 13.1046 10.8955 14 12.0001 14C12.2667 14 12.5212 13.9478 12.7538 13.8531L10.0187 11.7258Z" fill="#0F1729"/>
                                    <path d="M10.9506 8.13908L15.9995 12.0661C15.9999 12.0441 16.0001 12.022 16.0001 12C16.0001 9.79085 14.2092 7.99999 12.0001 7.99999C11.6369 7.99999 11.285 8.04838 10.9506 8.13908Z" fill="#0F1729"/>
                                    <path d="M19.7953 12.2045C19.4494 12.8913 19.0626 13.5326 18.6397 14.1195L20.2175 15.3467C20.7288 14.6456 21.1849 13.8917 21.5816 13.104L21.6033 13.0611C21.6946 12.881 21.8125 12.6485 21.8652 12.3618C21.9072 12.1339 21.9072 11.8661 21.8652 11.6381C21.8125 11.3514 21.6946 11.1189 21.6033 10.9389L21.5816 10.896C19.6419 7.04402 16.2803 3.99998 12.0001 3.99998C10.2848 3.99998 8.71714 4.48881 7.32934 5.32257L9.05854 6.66751C9.98229 6.23476 10.9696 5.99998 12.0001 5.99998C15.2329 5.99998 18.0404 8.31058 19.7953 11.7955C19.824 11.8525 19.8453 11.8948 19.8632 11.9316C19.879 11.964 19.8888 11.9853 19.8952 12C19.8888 12.0147 19.879 12.036 19.8632 12.0684C19.8453 12.1052 19.824 12.1474 19.7953 12.2045Z" fill="#0F1729"/>
                                </svg>
                            </div>
                            <div id="orderBTNCopy${ctaId}">${WI_CTA_IFRAME_LOADING_HTML}${overlayInner}</div>
                            ${buttonHTML ? `<div id="orderBTNArea${ctaId}">${buttonHTML}</div>` : ''}
                        </div>
                    </div>
                `;

                let $overlayTarget = $('.webinarVideoCTA .ctaArea').first();
                if (!$overlayTarget.length) {
                    const $videoHost = $('#vidBox').length ? $('#vidBox') : $('#webinarVideo');
                    if ($videoHost.length) {
                        $videoHost.css('position', 'relative');
                        if (!$videoHost.find('.webinarVideoCTA .ctaArea').length) {
                            $videoHost.append('<div id="webinarVideoCTA" class="webinarVideoCTA wi-live-overlay-cta-fallback"><div class="ctaArea"></div></div>');
                        }
                        $overlayTarget = $videoHost.find('.webinarVideoCTA .ctaArea').first();
                    }
                }

                if ($overlayTarget.length) {
                    $overlayTarget.append(overlayCTA);
                } else if (document.getElementById('webinarContent')) {
                    // Room pages must have a host to attach the overlay CTA to. Registration, thank-you
                    // and embed pages have none of the room's video markup and no overlay CTA either —
                    // warning there only produced noise in the participant's console.
                    console.error("Target element '.webinarVideoCTA .ctaArea' not found in the DOM.");
                }
            }

            this.styleOverlayCTA(ctaId, cta);
            if (cta && cta.hash) {
                this.setCTAHash(ctaId, cta.hash);
            }
            this.scheduleOverlayLayoutRefresh();

            // When overlay CTA is reloaded, ensure user-hide state is honored.
            // Source of truth: sessionStorage flag set by X-icon click.
            const showIcon = $(`.cta-overlay-show-icon[data-cta-id="${ctaId}"]`);
            const $overlayCopyEnd = $(`#orderBTNCopy${ctaId}`);
if (!this.isOverlayManuallyHidden(ctaId, cta)) {
                $(`#orderBTN${ctaId}`).css('display', 'flex');
                showIcon.hide();
                if ($overlayCopyEnd.length && !this.isContainerLoadedStable($overlayCopyEnd)) {
                    this.fixCtaIframePlaceholderSrc($overlayCopyEnd);
                }
}

            if (cta.iframe_ver && !existingOverlayCTA.length) {
                this.applyIframeVersion(`#orderBTNCopy${ctaId}`, cta.iframe_ver);
            }
            if ($overlayCopyEnd.length && !this.shouldLazyDeferCtaContainer($overlayCopyEnd) && !this.isContainerLoadedStable($overlayCopyEnd)) {
                this.fixCtaIframePlaceholderSrc($overlayCopyEnd);
            }
        }
        normalizeCtaBoxWidth(raw) {
            if (raw === null || raw === undefined) {
                return '60%';
            }
            let v = String(raw).trim();
            if (!v || v === '0') {
                return '60%';
            }
            if (/^\d+$/.test(v)) {
                return v + 'px';
            }
            if (/^\d+p$/i.test(v)) {
                return v.replace(/p$/i, '') + 'px';
            }
            return v;
        }
        ctaBoxWidthIsPercent(width) {
            return /%/.test(String(width || ''));
        }
        styleOverlayCTA(ctaId, cta) {
            const orderBTN = $(`#orderBTN${ctaId}`);
            const boxAlignment = cta.box_alignment;
            const $timedUnderArea = $(`#overlayCta${ctaId} .timedUnderArea.test-7.hippopotemus`);
            const availableHeight = this.getOverlayCtaAvailableHeight();
            const $overlayHostCta = $(`#overlayCta${ctaId}`).closest('.webinarVideoCTA');
            if ($overlayHostCta.length) {
                $overlayHostCta.css({
                    'position': 'absolute',
                    'top': '0',
                    'bottom': 'auto',
                    'left': '0',
                    'right': '0',
                    'height': '100%',
                    'overflow': 'visible'
                });
            }

            const panelUserHidden = $timedUnderArea.hasClass('wi-cta-user-hidden');
            const panelLayoutCss = {
                'flex-direction': 'column',
                'align-items': 'stretch',
            };
            if (!panelUserHidden) {
                panelLayoutCss.display = 'flex';
            }
            $timedUnderArea.css(panelLayoutCss);

            // Set box alignment
            if (boxAlignment && boxAlignment.trim() === "flex-end") {
                $timedUnderArea.css({
                    'right': '10px',
                    'left': 'auto',
                    'margin-top': '0',
                    'margin-bottom': '0'
                });
            } else if (boxAlignment && boxAlignment.trim() === "flex-start") {
                $timedUnderArea.css({
                    'left': '10px',
                    'margin': '0'
                });
            } else if (boxAlignment && boxAlignment.trim() === "center") {
                // Vertical auto-margins would centre an absolutely positioned box that already
                // has top:0;bottom:0;height:slot — with a zero-height host that resolves to a
                // NEGATIVE margin and pushes the CTA half above the video. Only centre horizontally.
                $timedUnderArea.css({
                    'margin': '0 auto',
                    'left': '0',
                    'right': '0'
                });
            } else {
                $timedUnderArea.css({
                    'margin': '0 auto',
                    'left': '0',
                    'right': '0'
                });
            }

            const boxWidth = this.normalizeCtaBoxWidth(cta.box_width);
            const widthIsPercent = this.ctaBoxWidthIsPercent(boxWidth);
            if (boxWidth === '100%') {
                $timedUnderArea.css('width', '97%');
            } else {
                $timedUnderArea.css('width', boxWidth);
            }
            $timedUnderArea.attr('data-wi-cta-width-unit', widthIsPercent ? 'percent' : 'pixel');
            const contentEl = document.getElementById('webinarContent');
            const isRoomFill = !!(contentEl && contentEl.classList.contains('wi-room-fill'));
            const isStackedOverlay = typeof window.wiIsStackedVideoLayout === 'function' && window.wiIsStackedVideoLayout() && !isRoomFill;
            const stackedInsetPx = (typeof window.WI_STACKED_OVERLAY_INSET_PX === 'number') ? window.WI_STACKED_OVERLAY_INSET_PX : 20;
            const overlaySlotPx = (typeof window.computeLiveOverlayCtaMaxHeightPx === 'function')
                ? window.computeLiveOverlayCtaMaxHeightPx()
                : availableHeight;
            const useFillHeight = (isRoomFill && widthIsPercent) || (isStackedOverlay && widthIsPercent);
            const usePixelOverlayFill = (isRoomFill && !widthIsPercent) || (isStackedOverlay && !widthIsPercent);
            // Live room: anchor the CTA box at the video bottom and let it take the height its
            // content needs (max the slot). It grows upward when an iframe grows via AJAX.
            const roomFillAnchored = isRoomFill && (useFillHeight || usePixelOverlayFill);
            const btnAreaEl = document.getElementById('orderBTNArea' + ctaId);
            const btnAreaH = btnAreaEl ? Math.ceil(btnAreaEl.getBoundingClientRect().height) : 0;
            const copySlotPx = Math.max(120, overlaySlotPx - btnAreaH);
            $timedUnderArea.css({
                /* Anchored in the live room: the zone itself is the cap (#A1315); the JS pixel slot
                   stays only where the panel is inset (stacked/pixel-width) and needs the number. */
                'max-height': roomFillAnchored ? '100%' : overlaySlotPx + 'px',
                'min-height': roomFillAnchored ? '0' : ((useFillHeight || usePixelOverlayFill) ? overlaySlotPx + 'px' : '0'),
                height: roomFillAnchored ? 'auto' : ((useFillHeight || usePixelOverlayFill) ? overlaySlotPx + 'px' : 'auto'),
                'overflow-x': 'hidden',
                'overflow-y': 'auto',
                position: 'absolute',
                top: isStackedOverlay ? stackedInsetPx + 'px' : (roomFillAnchored ? 'auto' : (useFillHeight ? '0' : '20px')),
                bottom: isStackedOverlay ? stackedInsetPx + 'px' : (roomFillAnchored ? '0' : (useFillHeight ? '0' : 'auto')),
                'justify-content': '',
                padding: '10px',
                'box-sizing': 'border-box',
            });
            const $copy = $(`#orderBTNCopy${ctaId}`);
            $copy.css({
                flex: (useFillHeight || usePixelOverlayFill) ? '1 1 auto' : '0 1 auto',
                'min-height': '0',
                'max-height': usePixelOverlayFill ? copySlotPx + 'px' : (useFillHeight ? 'none' : overlaySlotPx + 'px'),
                height: usePixelOverlayFill ? copySlotPx + 'px' : (useFillHeight ? '' : 'auto'),
                'overflow-x': 'hidden',
                'overflow-y': 'auto',
                'box-sizing': 'border-box',
                display: 'flex',
                'flex-direction': 'column',
                'align-items': 'stretch',
            });
            $copy.find('img').css({ 'max-width': '100%', height: 'auto', display: 'block' });
            $(`#orderBTNArea${ctaId}`).css({ flexShrink: '0' });
            $(`#orderBTNCopy${ctaId} iframe`).each(function () {
                const isCross = typeof window.wiIsCrossOriginTabIframe === 'function'
                    ? window.wiIsCrossOriginTabIframe(this)
                    : (this.src && this.src.indexOf('checkout.freemius.com') !== -1);
                if (isCross) {
                    if (isRoomFill || isStackedOverlay) {
                        $(this).css({
                            flex: '1 1 0',
                            'min-height': '0',
                            width: '100%',
                        });
                        return;
                    }
                    this.removeAttribute('height');
                    $(this).css({
                        flex: '1 1 auto',
                        'min-height': '0',
                        width: '100%',
                        height: '',
                        'max-height': 'none',
                    });
                    return;
                }
                // Same-origin CTA iframes (Advanced iFrame, [democracy], …) report their own
                // height — never clear or force it here, or they collapse to the default 150px.
                $(this).css({
                    flex: '0 0 auto',
                    'min-height': '0',
                    width: '100%',
                    'max-height': 'none',
                });
            });

            window.requestAnimationFrame(() => {
                window.requestAnimationFrame(() => {
                    if (typeof window.syncLiveOverlayCtaIframeHeights === 'function') {
                        window.syncLiveOverlayCtaIframeHeights();
                    }
                    if ((useFillHeight || usePixelOverlayFill) && (isRoomFill || isStackedOverlay) && typeof window.wiApplyCrossOriginFillIframeChain === 'function') {
                        const copyEl = document.getElementById('orderBTNCopy' + ctaId);
                        if (copyEl) {
                            let chainSlotPx = overlaySlotPx;
                            const btnArea = document.getElementById('orderBTNArea' + ctaId);
                            if (btnArea) {
                                chainSlotPx = Math.max(120, overlaySlotPx - Math.ceil(btnArea.getBoundingClientRect().height));
                            }
                            if (usePixelOverlayFill) {
                                window.wiApplyCrossOriginFillIframeChain(copyEl, chainSlotPx);
                            } else {
                                const copyH = Math.floor(copyEl.getBoundingClientRect().height);
                                if (copyH > 80) {
                                    chainSlotPx = copyH;
                                }
                                window.wiApplyCrossOriginFillIframeChain(copyEl, chainSlotPx);
                            }
                        }
                    }
                });
            });

            // Set background transparency
            this.setBackgroundTransparency(`#overlayCta${ctaId} .timedUnderArea.test-7`, cta.bg_transparency);

            // Show the CTA, but preserve manual hide state if user manually hid it.
            // Source of truth: sessionStorage flag set by X-icon click. NEVER infer from current
            // visibility (caused a self-reinforcing loop where show-icon visibility kept itself on).
            const showIcon = $(`.cta-overlay-show-icon[data-cta-id="${ctaId}"]`);
            const isManuallyHidden = this.isOverlayManuallyHidden(ctaId, cta);
            if (!isManuallyHidden) {
                $('#webinarVideoCTA').addClass('webinarVideoCTAActive');
                this.clearOverlayCtaUserHide(ctaId);
                orderBTN.css('display', 'flex');
                $(`#overlayCta${ctaId}`).removeClass('wi-cta-user-hidden');
                showIcon.hide();
                $(`#wi-cta-${ctaId - 1}-tab`).removeClass('wi-cta-user-hidden').removeAttr('aria-hidden').css('display', '');
                if (parseInt(ctaId, 10) === 1) {
                    $('#wi-cta-default-overlay').removeClass('wi-cta-user-hidden').removeAttr('aria-hidden').css('display', '');
                }
            } else {
                // Use addClass(wi-cta-user-hidden) — beats display:flex !important.
                this.applyOverlayCtaUserHide(ctaId);
                // Keep #overlayCta visible as host for show-icon.
                showIcon.css('display', 'flex');
                $(`#wi-cta-${ctaId - 1}-tab`).addClass('wi-cta-user-hidden').attr('aria-hidden', 'true');
                if (parseInt(ctaId, 10) === 1) {
                    $('#wi-cta-default-overlay').addClass('wi-cta-user-hidden').attr('aria-hidden', 'true');
                }
                $('#webinarVideoCTA').removeClass('webinarVideoCTAActive');
}

            // Handle iframes
            $(`#orderBTNCopy${ctaId} iframe`).on("load", function () {
                window.requestAnimationFrame(() => {
                    if (typeof window.syncLiveOverlayCtaIframeHeights === 'function') {
                        window.syncLiveOverlayCtaIframeHeights();
                    }
                });
                try {
                    const iframeDocument = this.contentDocument || this.contentWindow.document;
                    if (iframeDocument) {
                        const htmlElement = iframeDocument.documentElement;
                        htmlElement.style.setProperty("margin-top", "0px", "important");
                        // Do NOT force the inner document to the copy-slot height: same-origin CTA
                        // iframes (Advanced iFrame, [democracy], …) must report their own content
                        // height so the box can take exactly the height it needs. Cross-origin
                        // frames throw above and keep their outer slot height.
                        htmlElement.style.removeProperty("height");
                    }
                } catch (e) {
                    // Cross-origin; cannot access iframe's document — outer height set in syncLiveOverlayCtaIframeHeights
                }
            });
        }

        getOverlayCtaAvailableHeight() {
            if (typeof window.computeLiveOverlayCtaMaxHeightPx === 'function') {
                return window.computeLiveOverlayCtaMaxHeightPx();
            }
            const overlayInset = 20;
            const vh = window.innerHeight || document.documentElement.clientHeight || 800;
            const videoCol = document.querySelector('.webinarVideoCtaCombined > .webinarVideo');
            const vidBox = document.getElementById('vidBox');
            const colRect = videoCol ? videoCol.getBoundingClientRect() : null;
            const vidRect = vidBox ? vidBox.getBoundingClientRect() : null;
            let anchorTop = 0;
            if (colRect) {
                anchorTop = Math.max(0, colRect.top);
            } else if (vidRect) {
                anchorTop = Math.max(0, vidRect.top);
            }
            const colH = colRect ? colRect.height : 0;
            const vidH = vidRect ? vidRect.height : 0;
            const vidOffset = vidBox ? vidBox.offsetHeight : 0;
            let videoPixelH = Math.max(colH || 0, vidH || 0, vidOffset || 0);
            const toViewportBottom = vh - anchorTop - overlayInset - overlayInset;
            const insideStack =
                videoPixelH > 80
                    ? Math.max(120, videoPixelH - overlayInset - overlayInset)
                    : Math.max(220, toViewportBottom * 0.85);
            let toFooter = toViewportBottom;
            const footer = document.getElementById('webinarFooter');
            if (footer && colRect) {
                const fr = footer.getBoundingClientRect();
                if (fr.top < colRect.bottom - 2 && fr.top > anchorTop + overlayInset + 24) {
                    toFooter = Math.max(120, fr.top - anchorTop - overlayInset - overlayInset);
                }
            }
            const cap = Math.min(toViewportBottom, toFooter, insideStack);
            const slotPx = Math.max(200, Math.floor(cap));
            if (typeof document !== 'undefined' && document.documentElement) {
                document.documentElement.style.setProperty(
                    '--wi-live-overlay-cta-slot-px',
                    slotPx + 'px'
                );
            }
            return slotPx;
        }

        setBackgroundTransparency(element, transparency) {
            // The white CTA frame lives in CSS (background-color: rgba(255,255,255,var(--wi-cta-frame-alpha)));
            // this only moves the alpha. 0 % transparency = 1 (opaque white), 100 % = 0 (fully
            // see-through). Reading the element's own background colour and swapping its alpha turned
            // an unset frame — rgba(0,0,0,0) — into a black frame, with hard black fallbacks.
            const t = Math.max(0, Math.min(100, Number(transparency) || 0));
            const alpha = 1 - (t / 100);

            $(element).each(function () {
                if (this.style) {
                    this.style.setProperty('--wi-cta-frame-alpha', String(alpha));
                }
            });
        }
        getCTAHash(ctaId) {
            return sessionStorage.getItem(`hash${ctaId}`) || '';
        }

        setCTAHash(ctaId, hash) {
            sessionStorage.setItem(`hash${ctaId}`, hash);
        }

        removeCTAHash(ctaId) {
            sessionStorage.removeItem(`hash${ctaId}`);
        }

        getMainHash() {
            return sessionStorage.getItem('MainHash') || '';
        }

        setMainHash(hash) {
            sessionStorage.setItem('MainHash', hash);
        }

        removeMainHash() {
            sessionStorage.removeItem('MainHash');
        }

        getOverlayManualHideKey(ctaId) {
            return `wi_cta_hidden_${ctaId}`;
        }

        getOverlayManualHideHash(ctaId) {
            try {
                return sessionStorage.getItem(this.getOverlayManualHideKey(ctaId)) || '';
            } catch (e) {
                return '';
            }
        }

        setOverlayManuallyHidden(ctaId, hidden, hash) {
            try {
                if (hidden) {
                    sessionStorage.setItem(this.getOverlayManualHideKey(ctaId), hash || this.getCTAHash(ctaId) || '1');
                } else {
                    sessionStorage.removeItem(this.getOverlayManualHideKey(ctaId));
                }
            } catch (e) {}
        }

        isOverlayManuallyHidden(ctaId, cta) {
            try {
                const pendingKey = this.getOverlayManualHideKey(ctaId) + '__pending';
                const pending = sessionStorage.getItem(pendingKey);
                if (pending === '1') {
                    const realHash = (cta && cta.hash) ? String(cta.hash) : (this.getCTAHash(ctaId) || '');
                    if (realHash) {
                        sessionStorage.setItem(this.getOverlayManualHideKey(ctaId), realHash);
                        sessionStorage.removeItem(pendingKey);
                        return true;
                    }
                    return true;
                }
                const stored = this.getOverlayManualHideHash(ctaId);
                if (!stored) {
                    return false;
                }
                const current = (cta && cta.hash !== undefined && cta.hash !== null && String(cta.hash) !== '')
                    ? String(cta.hash)
                    : (this.getCTAHash(ctaId) || '');
                if (!current) {
                    return false;
                }
                return stored === current;
            } catch (e) {
                return false;
            }
        }

        // Hide CTA (when toggle is off, but CTA still exists in array)
        hideCTA(ctaId) {
            // Hide overlay CTA
            $(`#overlayCta${ctaId}`).css('display', 'none');

            // Hide sidebar CTA if it exists
            const tabElement = $(`#tab-cta-sidebar-tab${ctaId}`);
            if (tabElement.length) {
                const wasActive = tabElement.hasClass('active');

                // Hide the nav item completely
                tabElement.closest('.wi-nav-item').css('display', 'none');
                tabElement.removeClass('active').attr('aria-selected', 'false');

                // Remove active class from content (don't use inline display style)
                $(`#tab-new-tab-content${ctaId}`).removeClass('active');

                // If the hidden tab was active, activate another visible tab
                if (wasActive) {
                    const visibleNavItems = $('#webinarTabs .wi-nav-item:visible .wi-nav-link');
                    if (visibleNavItems.length > 0) {
                        const firstVisibleTab = visibleNavItems.first();
                        // Get the content ID from the href attribute (removes the # prefix)
                        // Fallback to aria-controls if href is not available
                        let firstContentId = firstVisibleTab.attr('href');
                        if (firstContentId && firstContentId.startsWith('#')) {
                            firstContentId = firstContentId.substring(1);
                        } else {
                            firstContentId = firstVisibleTab.attr('aria-controls');
                        }

                        if (firstContentId) {
                            firstVisibleTab.addClass('active').attr('aria-selected', 'true');
                            $(`#${firstContentId}`).addClass('active');
                        }
                    }
                }
            }
        }

        // Completely remove CTA from DOM (when CTA is not in array)
        removeCTA(ctaId) {
            // Check if the tab being removed was active
            const tabElement = $(`#tab-cta-sidebar-tab${ctaId}`);
            const wasActive = tabElement.hasClass('active');

            // Remove overlay CTA completely
            $(`#overlayCta${ctaId}`).remove();

            // Remove sidebar tab and content completely
            tabElement.closest('.wi-nav-item').remove();
            $(`#tab-new-tab-content${ctaId}`).remove();

            // If the removed tab was active, the lowest active CTA tab takes over.
            if (wasActive) {
                const $lowest = this.getLowestActiveCtaTabLink();
                if ($lowest.length) {
                    this.activateSidebarTabLink($lowest);
                } else {
                    const visibleNavItems = $('#webinarTabs .wi-nav-item:visible .wi-nav-link');
                    if (visibleNavItems.length > 0) {
                        this.activateSidebarTabLink(visibleNavItems.first());
                    }
                }
            }

            // If no tabs left, adjust layout
            this.syncSidebarToggleFromVisibleTabs();
        }
        // Hide outer CTA (when toggle is off)
        hideOuterCTA(ctaId) {
            this.preserveOverlayIframesOnSidebarToggle();
            const resolved = this.resolveOuterCtaTabPane(ctaId);
            if (!resolved) {
                this.syncSidebarToggleFromVisibleTabs();
                return;
            }
            const tabElement = resolved.$tab;
            const wasActive = tabElement.hasClass('active');

            tabElement.closest('.wi-nav-item').css('display', 'none');
            tabElement.removeClass('active').attr('aria-selected', 'false');

            if (resolved.scheme === 'js') {
                resolved.$pane.removeClass('active show');
                this.hideSidebarTabPaneEl(resolved.$pane[0]);
            } else {
                resolved.$pane.removeClass('active show');
                this.hideSidebarTabPaneEl(resolved.$pane[0]);
            }
            // If the hidden tab was active, the lowest active CTA tab takes over.
            if (wasActive) {
                const $lowest = this.getLowestActiveCtaTabLink();
                if ($lowest.length) {
                    this.activateSidebarTabLink($lowest);
                } else {
                    const visibleNavItems = $('#webinarTabs .wi-nav-item:visible .wi-nav-link');
                    if (visibleNavItems.length > 0) {
                        this.activateSidebarTabLink(visibleNavItems.first());
                    }
                }
            }

            // Check if any tabs are still visible
            if (this.getVisibleSidebarTabItems().length === 0) {
                console.log("No visible tabs remaining.");
            }
            this.syncSidebarToggleFromVisibleTabs();
            if (this.getVisibleSidebarTabItems().length) {
                this.enforceSingleSidebarTabPane($('#webinarTabs li:visible a.active').first());
            }
        }

        // Show outer CTA (when toggle is on and CTA already exists)
        showOuterCTA(ctaId) {
            this.ctaTrace({ phase: 'apply', source: 'showOuterCTA', ctaId: String(ctaId), action: 'show' });
            this.preserveOverlayIframesOnSidebarToggle();
            const resolved = this.resolveOuterCtaTabPane(ctaId);
            if (!resolved) {
                return false;
            }
            const existingTab = resolved.$tab;
            const $navItem = existingTab.closest('.wi-nav-item');
            const wasHidden = $navItem.css('display') === 'none' || !$navItem.is(':visible');

			$navItem.css('display', 'block');
			if (wasHidden) {
				this.setParticipantSidebarCollapsed(false);
				this.revealLiveSidebarFromEmpty();
			}
			this.syncSidebarToggleFromVisibleTabs();

			// Explicit actions (toggle on, reload, tab click, QA "1.") bring the CTA to front.
			// Passive applies (initial seed, poll, socket create/configure) activate the CTA
			// when the current front tab is merely server-rendered (e.g. Q&A marked active by
			// PHP) — only an active CTA tab or a deliberate user pick is protected. So the
			// lowest active CTA slot becomes the front tab on room entry.
			if (this.wiCtaPassiveApply && (this.hasActiveVisibleCtaTab() || this.getUserPickedActiveTab().length)) {
				this.syncSidebarToggleArrowState();
				this.scheduleSettleVisibleCtaPane('outer-cta-passive');
				return true;
			}

			// Always bring this CTA tab to front when shown. Restricting activation to
			// wasHidden left already-visible tabs stuck behind the previously active CTA
			// (admin room buttons looked dead after the first toggle cycle).
			const paneSel = resolved.scheme === 'js' ? ('#tab-new-tab-content' + ctaId) : ('#wi-cta-' + ctaId);
			const $stableCopy = $(paneSel).find(wiCtaCopySelector()).first();
			if ($stableCopy.length && this.isContainerLoadedStable($stableCopy)) {
				this.ctaTrace({ phase: 'apply', source: 'showOuterCTA', ctaId: String(ctaId), action: 'show-stable-tab', stable: true });
				this.activateSidebarTabLink(resolved.$tab);
				this.recordAdminActivation(paneSel);
				this.wiCtaUserPickedTabHref = existingTab.attr('href') || '';
			} else {
				this.activateSidebarCTATab(ctaId, { force: true });
				this.recordAdminActivation(paneSel);
				this.wiCtaUserPickedTabHref = existingTab.attr('href') || '';
			}

			this.syncSidebarToggleArrowState();
			this.scheduleSettleVisibleCtaPane('outer-cta-shown');
			return true;
		}

        usesFsePrimaryCta() {
            const w = typeof window !== 'undefined' ? window.WEBINARIGNITION : null;
            if (w && (w.wi_use_fse_primary_cta === true || w.wi_use_fse_primary_cta === 1 || w.wi_use_fse_primary_cta === '1')) {
                return true;
            }
            // Fallback: if the room already has any wi-fse-primary-cta element (e.g. the "Audio On"
            // button which always gets that class from PHP), the page is running inside a block theme.
            // Apply consistent styling to CTA buttons as well.
            if (typeof document !== 'undefined' && document.querySelector('.wi-fse-primary-cta')) {
                return true;
            }
            return false;
        }

        /**
         * Sidebar/overlay timed CTA link: theme primary on FSE pages, else dashboard pick + contrast text.
         */
        buildTimedCtaButtonHtml(cta) {
            if (!cta || !cta.button_url || String(cta.button_url).trim() === '') {
                return '';
            }
            const url = cta.button_url;
            const text = cta.button_text || '';
            const baseClass = 'large radius button success addedArrow replayOrder wiButton wiButton-lg wiButton-block wi-live-btn';
            if (this.usesFsePrimaryCta()) {
                // FSE/block-theme context: drop wiButton-block (forces 100% width) so the button
                // is auto-width and can be centered by the container. wp-block-button__link keeps
                // theme border-radius and color; wi-live-btn keeps width:auto !important guard.
                const fseCls = 'large radius button success addedArrow replayOrder wiButton wiButton-lg wi-live-btn wi-fse-primary-cta wp-block-button__link';
                return `<a href="${url}" target="_blank" class="${fseCls}">${text}</a>`;
            }
            const btnColorA = this.getTextColorFromBgColor(cta.button_color);
            return `<a href="${url}" target="_blank" class="${baseClass}" style="background-color:${cta.button_color};color:${btnColorA};border: 1px solid rgba(0,0,0,0.20);">${text}</a>`;
        }

        getTextColorFromBgColor(hexColor) {
            // Remove the hash symbol if it exists
            let hexCode = '';
            if (hexColor) {
                hexCode = hexColor.replace(/^#/, '');
            }


            // Expand shorthand hex color (e.g., #abc to #aabbcc)
            if (hexCode.length === 3) {
                hexCode = hexCode.split('').map(char => char + char).join('');
            }

            // Convert hex to RGB
            const r = parseInt(hexCode.substring(0, 2), 16);
            const g = parseInt(hexCode.substring(2, 4), 16);
            const b = parseInt(hexCode.substring(4, 6), 16);

            // Calculate the YIQ value
            const yiq = (r * 299 + g * 587 + b * 114) / 1000;

            // Return black or white based on the YIQ value
            return (yiq >= 198) ? 'black' : 'white';
        }

        handleOverlayCTA(ctaId, cta, ctaIdsToUpdate) {
            const btnColorA = this.getTextColorFromBgColor(cta.button_color);
            console.log("handle overlay cta overlay CTA", ctaIdsToUpdate);
            if (ctaIdsToUpdate.has(ctaId)) {
                if (cta.air_toggle === "on") {
                    const $overlayCopyStable = $(`#orderBTNCopy${ctaId}`);
                    if ($overlayCopyStable.length && this.isContainerLoadedStable($overlayCopyStable)) {
                        // #A-CTA-LIVE (2026-09-30, Tobias): der Rahmen bleibt, die Aenderung geht rein.
                        this.applyCtaContentInPlace(ctaId, cta);
                        this.ctaTrace({ phase: 'apply', source: 'handleOverlayCTA', ctaId: String(ctaId), action: 'patch-stable', stable: true });
                        this.showOverlayCTA(ctaId);
                    } else {
                        console.log("handle overlay cta overlay CTA on!!");
                        this.createOverlayCTA(ctaId, cta, btnColorA);
                    }
                } else if (cta.air_toggle === "off") {
                    // Hide CTA but keep in DOM (toggle is off but CTA still in array)
                    this.hideOverlayCTA(ctaId);
                }
            } else if (cta.air_toggle === "on") {
                if (this.buildCtaDomFromSeedIfMissing(ctaId, cta)) {
                    return;
                }
                // If no update needed but toggle is on, ensure it's visible.
                // Source of truth for "user-hidden": sessionStorage flag only.
                const isManuallyHidden = this.isOverlayManuallyHidden(ctaId, cta);

                if (!isManuallyHidden) {
                    console.log("handle overlay cta overlay CTA on!!! show overlay CTA");
                    this.showOverlayCTA(ctaId);
                } else {
                    console.log("handle overlay cta overlay CTA on but manually hidden, skipping show");
                }
            } else if (cta.air_toggle === "off") {
                // If no update needed but toggle is off, ensure it's hidden
                this.hideOverlayCTA(ctaId);
            }
        }

        // Hide ALL overlay DOM layers for a CTA (JS-injected + server-rendered).
        // Server-rendered: #wi-cta-{n}-tab (0-based index = ctaId-1) and #wi-cta-default-overlay.
        // JS-injected:    #overlayCta{id} + #orderBTN{id}.
        hideAllOverlayDomFor(ctaId) {
            // NOTE: #overlayCta${ctaId} stays visible because it hosts the show-icon (top:12px left:12px).
            // We hide its inner orderBTN + server-rendered layers; the show-icon sits in the video area corner.
            // Add wi-cta-user-hidden class — defeats display:flex !important rules in webinar-modern.css.
            this.applyOverlayCtaUserHide(ctaId);
            const otherSelectors = [
                `#wi-cta-${ctaId - 1}-tab`,
                `[data-cta-index="${ctaId - 1}"]`,
                `[data-cta-id="${ctaId}"].wi-cta-tab`,
            ];
            if (ctaId === 1) {
                otherSelectors.push('#wi-cta-default-overlay');
            }
            $(otherSelectors.join(', ')).addClass('wi-cta-user-hidden').attr('aria-hidden', 'true');
            const $videoCta = $('#webinarVideoCTA');
            const stillVisible = $videoCta.find('.timedUnderArea:visible, .additional_autoaction_item:visible').length;
            if (!stillVisible) {
                $videoCta.removeClass('webinarVideoCTAActive');
            }
        }

        // Hide overlay CTA (when toggle is off)
        hideOverlayCTA(ctaId) {
this.preserveOverlayIframesOnSidebarToggle();
            this.hideAllOverlayDomFor(ctaId);
            $(`.cta-overlay-show-icon[data-cta-id="${ctaId}"]`).hide();
            if (typeof window.setWebinarPageDimensions === 'function') {
                window.setWebinarPageDimensions();
            }
        }

        // Show overlay CTA (when toggle is on and CTA already exists).
        // Admin-bar toggle "on" always clears the user's manual-hide flag so the CTA is shown.
        showOverlayCTA(ctaId, options) {
            options = options || {};
            const existingOverlay = $(`#overlayCta${ctaId}`);
            const isManHidden = this.isOverlayManuallyHidden(ctaId, window.liveCtas && window.liveCtas[ctaId]);

            // A participant's manual X-hide is the source of truth: a poll/socket rebuild must
            // never undo it. Only an explicit host action (options.force) lifts the flag.
            if (isManHidden && !options.force) {
                return;
            }

            if (existingOverlay.length) {
                this.preserveOverlayIframesOnSidebarToggle();
if (isManHidden) {
                    // Admin explicitly re-enabled via toggle -> lift the user-hide flag.
                    this.setOverlayManuallyHidden(ctaId, false);
                }
                // Remove sticky-hide class on all layers (set by X-icon handler).
                existingOverlay.removeClass('wi-cta-user-hidden').css('display', 'block').removeAttr('aria-hidden');
                this.clearOverlayCtaUserHide(ctaId);
                $(`#orderBTN${ctaId}`).css('display', 'flex').removeAttr('aria-hidden');
                $(`.cta-overlay-show-icon[data-cta-id="${ctaId}"]`).hide();
                const $overlayCopy = $(`#orderBTNCopy${ctaId}`);
                if ($overlayCopy.length && !wiCtaCopyIsContentReady($overlayCopy)) {
                    wiResetCtaCopyReady($overlayCopy);
                }
                if ($overlayCopy.length && !this.isContainerLoadedStable($overlayCopy)) {
                    this.fixCtaIframePlaceholderSrc($overlayCopy);
                }
                if ($overlayCopy.length) {
                    wiSyncCtaIframeLoading($overlayCopy);
                    wiBindCtaCopyContentReady($overlayCopy);
                    wiScanVisibleCtaIframeLoading();
                }
                $('#webinarVideoCTA').addClass('webinarVideoCTAActive');
                $(`#wi-cta-${ctaId - 1}-tab`).removeClass('wi-cta-user-hidden').removeAttr('aria-hidden').css('display', '');
                if (ctaId === 1) {
                    $('#wi-cta-default-overlay').removeClass('wi-cta-user-hidden').removeAttr('aria-hidden').css('display', '');
                }
                window.requestAnimationFrame(() => {
                    window.requestAnimationFrame(() => {
                        if (typeof window.syncLiveOverlayCtaIframeHeights === 'function') {
                            window.syncLiveOverlayCtaIframeHeights();
                        }
                    });
                });
                if (options.focus) {
                    this.bringOverlayCtaToFront(ctaId);
                }
            }
        }
    }

    var webinar = window.WEBINARIGNITION.webinar;
    var $lead_id = window.WEBINARIGNITION.lead_id;
    var lead_info = window.WEBINARIGNITION.lead_info;
    var ajaxurl = window.WEBINARIGNITION.ajax_url;
    var webinar_page = window.WEBINARIGNITION.webinar_page;
    var nonce = window.WEBINARIGNITION.nonce;
    var $webinar_type = 'AUTO' === webinar.webinar_date ? 'evergreen' : 'live';
    var ip = window.WEBINARIGNITION.ip;
    var lid = window.WEBINARIGNITION.lid;
    var globalOffset = 0;
    var isPreview = new URLSearchParams(window.location.search).has('preview');
    var $is_webinar_page = window.WEBINARIGNITION.is_webinar_page;
    var $is_alt_webinar_page = window.WEBINARIGNITION.is_alt_webinar_page;
    // Determine premium status
    var isPremium = window.WEBINARIGNITION.can_use_multi_cta || false;

    if (window.wiLiveCtaManager && typeof window.wiLiveCtaManager.destroy === 'function') {
        window.wiLiveCtaManager.destroy();
    }

    var ctaManager = new WebinarCTAManager({
        webinar: webinar,
        nonce: nonce,
        lead_id: $lead_id,
        ip: ip,
        isPreview: isPreview,
        host_preview_key: window.WEBINARIGNITION.host_preview_key || '',
        isPremium: isPremium,
        nodeRelayAvailable: window.WEBINARIGNITION.node_relay_available,
        fallbackPollingInterval: window.WEBINARIGNITION.node_fallback_poll_interval || 30000,
    });
    window.wiLiveCtaManager = ctaManager;

    wiMigrateCtaLoadersIntoCopy();
    wiScanVisibleCtaIframeLoading();
    wiBindCtaIframeLoadStack();
    wiBindCtaCopyContentReady();
    setTimeout(function () { wiMigrateCtaLoadersIntoCopy(); wiScanVisibleCtaIframeLoading(); wiBindCtaIframeLoadStack(); wiBindCtaCopyContentReady(); }, 400);
    setTimeout(function () { wiMigrateCtaLoadersIntoCopy(); wiScanVisibleCtaIframeLoading(); wiBindCtaIframeLoadStack(); wiBindCtaCopyContentReady(); }, 1200);

    // Clean up when needed
    $(window).on('beforeunload', function () {
        if (typeof ctaManager !== 'undefined' && ctaManager.destroy) {
            ctaManager.destroy();
        }
    });

    // Also clean up on page hide (mobile browsers)
    $(window).on('pagehide', function () {
        if (typeof ctaManager !== 'undefined' && ctaManager.destroy) {
            ctaManager.destroy();
        }
    });

    // ── WiYTResume — lightweight sessionStorage helper for YouTube resume on soft reload ──
    window.WiYTResume = (function () {
        var PREFIX = 'wi_yt_pos_';
        var MAX_AGE_MS = 12 * 60 * 60 * 1000; // 12 hours

        function storageKey(webinarId, videoId) {
            return PREFIX + webinarId + '_' + videoId;
        }

        function read(webinarId, videoId) {
            try {
                var raw = sessionStorage.getItem(storageKey(webinarId, videoId));
                if (!raw) { return null; }
                var d = JSON.parse(raw);
                if (!d || typeof d.t !== 'number') { return null; }
                if (Date.now() - d.ts > MAX_AGE_MS) { return null; }
                return d;
            } catch (e) { return null; }
        }

        function write(webinarId, videoId, seconds) {
            try {
                sessionStorage.setItem(storageKey(webinarId, videoId), JSON.stringify({ t: seconds, ts: Date.now() }));
            } catch (e) {}
        }

        function clear(webinarId, videoId) {
            try { sessionStorage.removeItem(storageKey(webinarId, videoId)); } catch (e) {}
        }

        function getNavType() {
            try {
                var entries = performance.getEntriesByType('navigation');
                if (entries.length) { return entries[0].type; }
                // Fallback for older browsers
                if (performance.navigation) {
                    return ['navigate', 'reload', 'back_forward', 'prerender'][performance.navigation.type] || '';
                }
            } catch (e) {}
            return '';
        }

        /**
         * Returns true only when this is a soft tab reload (F5) with resume enabled.
         * Hard reload (Ctrl/Cmd+Shift+R) and fresh navigation both return false.
         */
        function shouldResume(resumeEnabled, phpHardReload, forceRestart) {
            if (!resumeEnabled) { return false; }
            if (forceRestart || phpHardReload) { return false; }
            var type = getNavType();
            // 'navigate' = fresh page load / link click; 'back_forward' = history navigation
            // 'reload'   = F5 or Ctrl+Shift+R — distinguished by phpHardReload above
            return type === 'reload' || type === 'back_forward';
        }

        return { read: read, write: write, clear: clear, shouldResume: shouldResume };
    }());

    window.WebinarIgnitionYouTubePlayer = {
        players: {},

        muteUiFor: function (containerId) {
            return $('.youtube-mute-controls[data-wi-youtube-player-id="' + containerId + '"]');
        },

        blockerFor: function (containerId) {
            return $('#' + containerId).siblings('.youtube-interaction-blocker');
        },

        /**
         * Intentional no-op: let YouTube adaptive bitrate choose quality (forced HD caused rebuffering).
         */
        applyPreferredQuality: function (player) {
            /* eslint-disable no-unused-vars */
            player;
            /* eslint-enable no-unused-vars */
        },
        
        init: function(videoId, containerId, gdprEnabled) {
            var self = this;
            var uniqueId = 'youtube-player-' + containerId;
            
            // Load YouTube IFrame API if not already loaded
            if (typeof YT === 'undefined') {
                var tag = document.createElement("script");
                tag.src = "https://www.youtube.com/iframe_api";
                var firstScriptTag = document.getElementsByTagName("script")[0];
                firstScriptTag.parentNode.insertBefore(tag, firstScriptTag);
                
                // Wait for API to be ready
                window.onYouTubeIframeAPIReady = function() {
                    self.createPlayer(videoId, containerId, gdprEnabled);
                };
            } else {
                // API already loaded, create player immediately
                self.createPlayer(videoId, containerId, gdprEnabled);
            }
        },
        
        createPlayer: function(videoId, containerId, gdprEnabled) {
            var self = this;
            var player;
            var isMuted = true;
            var hasStarted = false;
            
            // Build embed URL with GDPR consideration
            var domain = 'www.youtube-nocookie.com'; // Always use privacy-enhanced mode (Firefox ETP + GDPR)
            var embedUrl = 'https://' + domain + '/embed/' + videoId;
            var pageOrigin = (window.location && window.location.origin) ? window.location.origin : '';
            var $ytContainer = $('#' + containerId).closest('.youtube-video-container');
            var controlsBlocked = ($ytContainer.data('wi-video-controls-blocked') == '1');  // eslint-disable-line eqeqeq

            // P121: evergreen — seek to the simulated-live position (server offset + resume cookie),
            // same cookie convention as inc/lp/js/webinar-auto-video-inline.js. Live keeps start:0.
            var wiIsEvergreen = ($ytContainer.data('wi-evergreen') == '1');  // eslint-disable-line eqeqeq
            var wiEgLid = '';
            var wiEgStartOffset = 0;
            var wiEgHasTriggeredPlay = false;
            var wiEgResumeSaveInterval = null;
            if (wiIsEvergreen) {
                wiEgLid = (window.webinarParams && window.webinarParams.lid) || '';
                var wiEgResumeCookie = (wiEgLid && $.cookie) ? $.cookie('videoResumeTime-' + wiEgLid) : undefined;
                var wiEgIndividualOffset = (window.webinarParams && window.webinarParams.individual_offset) ? parseFloat(window.webinarParams.individual_offset) : 0;
                wiEgStartOffset = (typeof wiEgResumeCookie !== 'undefined' && wiEgResumeCookie !== null && wiEgResumeCookie !== '')
                    ? parseFloat(wiEgResumeCookie)
                    : wiEgIndividualOffset;
                if (!(wiEgStartOffset > 0) || isNaN(wiEgStartOffset)) {
                    wiEgStartOffset = 0;
                }
            }

            var playerVars = {
                    autoplay: 1,
                    controls: controlsBlocked ? 0 : 1,
                    disablekb: controlsBlocked ? 1 : 0,
                    fs: controlsBlocked ? 0 : 1,
                    modestbranding: 1,
                    rel: 0,
                    showinfo: 0,
                    iv_load_policy: 3,
                    cc_load_policy: 0,
                    playsinline: 1,
                    mute: 1,
                    start: wiIsEvergreen ? Math.floor(wiEgStartOffset) : 0,
                    enablejsapi: 1
            };
            if (pageOrigin) {
                playerVars.origin = pageOrigin;
            }

            // Read resume settings from the container element (data-wi-* attrs set by PHP).
            var wiResumeEnabled = ($ytContainer.data('wi-resume-on-reload') == '1');  // eslint-disable-line eqeqeq
            var wiPhpHardReload = ($ytContainer.data('wi-hard-reload') == '1');       // eslint-disable-line eqeqeq
            var wiWebinarId    = String($ytContainer.data('wi-webinar-id') || '0');
            var wiForceRestart = (window.location.search.indexOf('wi_restart') !== -1);
            var wiSaveInterval = null;

            player = new YT.Player(containerId, {
                videoId: videoId,
                host: 'https://www.youtube-nocookie.com', // privacy-enhanced embed (no tracking cookies)
                playerVars: playerVars,
                events: {
                    onReady: function(event) {
                        // Make iframe responsive
                        var iframe = event.target.getIframe();
                        iframe.style.position = 'absolute';
                        iframe.style.top = '0';
                        iframe.style.left = '0';
                        iframe.style.width = '100%';
                        // iframe.style.height = 'max(100%, calc(100% / (16.0 / 9.0))) !important';
                        iframe.style.border = 'none';
                        if (controlsBlocked) {
                            iframe.style.pointerEvents = 'none';
                            self.blockerFor(containerId).show();
                        } else {
                            iframe.style.pointerEvents = 'auto';
                            self.blockerFor(containerId).hide();
                        }
                        iframe.style.webkitUserSelect = 'none';
                        
                        event.target.setVolume(0);
                        event.target.playVideo();

                        // ── Resume on soft tab reload (live YouTube only — evergreen has its own
                        // simulated-live seek + resume cookie below) ────────────────────────
                        if (!wiIsEvergreen && window.WiYTResume) {
                            if (window.WiYTResume.shouldResume(wiResumeEnabled, wiPhpHardReload, wiForceRestart)) {
                                var wiStored = window.WiYTResume.read(wiWebinarId, videoId);
                                if (wiStored && wiStored.t > 3) {
                                    try {
                                        var wiDur = event.target.getDuration();
                                        if (!wiDur || wiStored.t < wiDur - 5) {
                                            event.target.seekTo(wiStored.t, true);
                                        }
                                    } catch (e) {}
                                }
                            } else {
                                // Hard reload or fresh navigation — clear any stale stored position.
                                window.WiYTResume.clear(wiWebinarId, videoId);
                            }
                            // Start periodic position save every 2 s.
                            if (wiResumeEnabled) {
                                wiSaveInterval = setInterval(function () {
                                    try {
                                        if (player && player.getPlayerState &&
                                                player.getPlayerState() === YT.PlayerState.PLAYING) {
                                            var wiT = player.getCurrentTime();
                                            if (wiT > 1) { window.WiYTResume.write(wiWebinarId, videoId, wiT); }
                                        }
                                    } catch (e) {}
                                }, 2000);
                            }
                        }
                        // ──────────────────────────────────────────────────────────────────

                        // ── Evergreen: seek to the simulated-live position + wire the CTA time-
                        // source bridge (inc/lp/js/after-footer.js scheduleAdditionalAutoactions).
                        // Driving CTAs off real getCurrentTime() means a YouTube ad simply pauses
                        // the timer — CTAs wait and stay in sync, they never fire early.
                        if (wiIsEvergreen) {
                            if (wiEgStartOffset > 1) {
                                try {
                                    var wiEgDur = event.target.getDuration();
                                    if (!wiEgDur || wiEgStartOffset < wiEgDur - 1) {
                                        event.target.seekTo(wiEgStartOffset, true);
                                    }
                                } catch (e) {}
                            }
                            if (typeof window.wiRegisterExternalVideoTimeSource === 'function') {
                                window.wiRegisterExternalVideoTimeSource(
                                    function () { try { return event.target.getCurrentTime(); } catch (e) { return undefined; } },
                                    function () { try { return event.target.getPlayerState() !== YT.PlayerState.PLAYING; } catch (e) { return false; } },
                                    function () { try { return event.target.getDuration(); } catch (e) { return 0; } }
                                );
                            }
                            if (wiEgLid) {
                                wiEgResumeSaveInterval = setInterval(function () {
                                    try {
                                        if (event.target.getPlayerState && event.target.getPlayerState() === YT.PlayerState.PLAYING) {
                                            var wiEgT = event.target.getCurrentTime();
                                            if (wiEgT > 1 && $.cookie) { $.cookie('videoResumeTime-' + wiEgLid, wiEgT); }
                                        }
                                    } catch (e) {}
                                }, 2000);
                            }
                        }
                        // ──────────────────────────────────────────────────────────────────

                        // Show loading indicator initially
                        self.muteUiFor(containerId).find('.loading-indicator').show();
                        
                        // Hide loading and show mute button after video actually starts playing
                        var checkPlaying = setInterval(function() {
                            if (event.target.getPlayerState() === YT.PlayerState.PLAYING) {
                                self.muteUiFor(containerId).find('.loading-indicator').hide();
                                self.muteUiFor(containerId).find('.mute-unmute-btn').css('display', 'inline-flex');
                                hasStarted = true;
                                clearInterval(checkPlaying);
                            }
                        }, 500);
                        
                        // Fallback timeout in case video doesn't start
                        setTimeout(function() {
                            self.muteUiFor(containerId).find('.loading-indicator').hide();
                            self.muteUiFor(containerId).find('.mute-unmute-btn').css('display', 'inline-flex');
                            hasStarted = true;
                            clearInterval(checkPlaying);
                        }, 3000);
                        self.blockMediaKeys(containerId, event.target, controlsBlocked, videoId);
                    },
                    onStateChange: function(event) {
                        if (controlsBlocked && event.data === YT.PlayerState.PAUSED && event.target && !event.target.wiAllowPause) {
                            setTimeout(function () {
                                try {
                                    event.target.playVideo();
                                } catch (e) {}
                            }, 0);
                        }
                        if (event.data === YT.PlayerState.ENDED && window.WiYTResume) {
                            window.WiYTResume.clear(wiWebinarId, videoId);
                            if (wiSaveInterval) { clearInterval(wiSaveInterval); wiSaveInterval = null; }
                        }
                        if (wiIsEvergreen) {
                            if (event.data === YT.PlayerState.PLAYING && !wiEgHasTriggeredPlay) {
                                wiEgHasTriggeredPlay = true;
                                $(document.body).trigger('wi_player_play');
                            }
                            if (event.data === YT.PlayerState.ENDED) {
                                if (wiEgResumeSaveInterval) { clearInterval(wiEgResumeSaveInterval); wiEgResumeSaveInterval = null; }
                                $(document.body).trigger('wi_video_ended');
                            }
                        }
                    }
                }
            });
            
            // Store player reference
            this.players[containerId] = {
                player: player,
                isMuted: isMuted,
                hasStarted: hasStarted
            };
            
            // Initialize controls
            this.initControls(containerId);

            // Flush position on page hide / unload so a quick F5 always has fresh data.
            if (window.WiYTResume && wiResumeEnabled) {
                $(window).on('pagehide.wi-yt-' + containerId + ' beforeunload.wi-yt-' + containerId, function () {
                    try {
                        if (player && player.getCurrentTime) {
                            var wiFlushT = player.getCurrentTime();
                            if (wiFlushT > 1) { window.WiYTResume.write(wiWebinarId, videoId, wiFlushT); }
                        }
                    } catch (e) {}
                });
            }
        },
        

        blockMediaKeys: function(containerId, player, controlsBlocked, videoId) {
            if (!controlsBlocked || !player) {
                return;
            }
            var ns = '.wi-yt-media-' + containerId;

            function wiYtIsTypingTarget(target) {
                if (!target) {
                    return false;
                }
                var tag = target.tagName ? target.tagName.toLowerCase() : '';
                return tag === 'input' || tag === 'textarea' || tag === 'select' || target.isContentEditable;
            }

            // Das Host-Teleprompter-Panel bringt eigene Bedienelemente mit (Ladekit, Fire line,
            // Prev/Trigger/Next, Schliessen-×). Der Blocker darf deren native Space-Aktivierung nicht
            // schlucken — sonst gilt die Zusage "Enter/Space" nur halb (gemessen 2026-09-17:
            // Space auf fokussiertem #wiPrompterClose erreichte window/document nicht, Panel blieb
            // offen; Enter schloss). Ausserhalb des Panels bleibt die Sperre unveraendert.
            // Der zweite, zuerst feuernde Blocker (window-capture) traegt dieselbe Ausnahme:
            // inc/lp/js/after-footer.js#wiMediaBlockCapture.
            function wiYtIsPrompterPanelTarget(target) {
                return !!(target && target.closest && target.closest('#wiPrompterRoomBody'));
            }

            function wiYtIsMediaKeyEvent(e) {
                return (
                    e.code === 'Space' || e.key === ' ' ||
                    e.key === 'k' || e.key === 'K' ||
                    e.code === 'MediaPlayPause' || e.code === 'MediaPlay' || e.code === 'MediaPause' ||
                    e.keyCode === 179
                );
            }

            if (typeof window.wiRefreshWebinarMediaKeyBlock === 'function') {
                window.wiRefreshWebinarMediaKeyBlock();
            }

            $(window).off('keydown' + ns).on('keydown' + ns, function(e) {
                if (wiYtIsTypingTarget(e.target) || wiYtIsPrompterPanelTarget(e.target)) {
                    return;
                }
                if (!wiYtIsMediaKeyEvent(e)) {
                    return;
                }
                e.preventDefault();
                e.stopImmediatePropagation();
                return false;
            });

            $(window).off('pagehide' + ns).on('pagehide' + ns, function() {
                $(window).off('keydown' + ns);
            });
        },
        preventSeeking: function(player) {
            var lastTime = 0;
            var checkInterval = setInterval(function() {
                if (player && player.getCurrentTime) {
                    var currentTime = player.getCurrentTime();
                    if (Math.abs(currentTime - lastTime) > 2) {
                        // User tried to seek, reset to last valid position
                        player.seekTo(lastTime);
                    }
                    lastTime = currentTime;
                }
            }, 100);
            
            // Clear interval when video ends or after reasonable time
            setTimeout(function() {
                clearInterval(checkInterval);
            }, 60000);
        },
        
        initControls: function(containerId) {
            var self = this;
            
            // Mute button functionality (centered button)
            $(document).on('click', '#btn-' + containerId, function(e) {
                e.stopPropagation();
                var playerData = self.players[containerId];
                
                if (playerData && playerData.player && playerData.player.unMute) {
                    // Unmute the video
                    playerData.player.unMute();
                    playerData.player.setVolume(100);
                    playerData.isMuted = false;
                    
                    // Hide mute button and show unmute button
                    $(this).hide();
                    $('#unmute-btn-' + containerId).show();
                    
                    // Remove dim on interaction blocker (below CTA; mute stays on top layer)
                    self.blockerFor(containerId).css('background', 'transparent');
                }
            });
            
            // Unmute button functionality (bottom-left button)
            $(document).on('click', '#unmute-btn-' + containerId, function(e) {
                e.stopPropagation();
                var playerData = self.players[containerId];
                
                if (playerData && playerData.player && playerData.player.mute) {
                    // Mute the video
                    playerData.player.mute();
                    playerData.isMuted = true;
                    
                    // Hide unmute button and show mute button
                    $(this).hide();
                    $('#btn-' + containerId).css('display', 'inline-flex');
                    
                    // Restore dim on blocker
                    self.blockerFor(containerId).css('background', 'rgba(0,0,0,0.3)');
                }
            });
            
            // Hide overlay after user interaction for better UX
            // $(document).on('click', '#overlay-' + containerId, function(e) {
            //     if (e.target.id === 'overlay-' + containerId) {
            //         $(this).fadeOut();
            //     }
            // });
        }
    };
    
    // Initialize on document ready
    $(document).ready(function() {
        // Auto-initialize YouTube players with data attributes
        $('.youtube-video-container').each(function() {
            var $container = $(this);
            var $muteTop = $container.closest('.webinarVideoCtaCombined').children('.wi-youtube-mute-top-layer');
            if (!$muteTop.length) {
                var $videoCol = $container.closest('.webinarVideo');
                if ($videoCol.length) {
                    $muteTop = $videoCol.children('.wi-youtube-mute-top-layer');
                    if (!$muteTop.length) {
                        $muteTop = $('<div class="wi-youtube-mute-top-layer" aria-hidden="true"></div>').css({
                            position: 'absolute',
                            top: 0,
                            left: 0,
                            right: 0,
                            bottom: 0,
                            zIndex: 100050,
                            pointerEvents: 'none'
                        });
                        $videoCol.append($muteTop);
                    }
                }
            }
            var $muteControls = $container.find('.youtube-mute-controls');
            if ($muteTop.length && $muteControls.length) {
                $muteTop.append($muteControls);
                $muteControls.find('.mute-unmute-btn, .unmute-btn').css('pointer-events', 'auto');
            }
            var videoId = $container.data('video-id');
            var containerId = $container.find('[id^="youtube-player-"]').attr('id');
            var gdprEnabled = $container.data('gdpr-enabled');
            
            if (videoId && containerId) {
                window.WebinarIgnitionYouTubePlayer.init(videoId, containerId, gdprEnabled);
            }
        });
    });

    window.wiNormalizeCtaBoxWidth = function (raw) {
        if (raw === null || raw === undefined) {
            return '60%';
        }
        var v = String(raw).trim();
        if (!v || v === '0') {
            return '60%';
        }
        if (/^\d+$/.test(v)) {
            return v + 'px';
        }
        if (/^\d+p$/i.test(v)) {
            return v.replace(/p$/i, '') + 'px';
        }
        return v;
    };
    window.wiCtaBoxWidthIsPercent = function (width) {
        return /%/.test(String(width || ''));
    };
    window.wiCtaOverlayUsesPixelWidth = function (area) {
        if (!area) {
            return false;
        }
        var unit = area.getAttribute('data-wi-cta-width-unit');
        if (unit === 'pixel') {
            return true;
        }
        if (unit === 'percent') {
            return false;
        }
        var w = area.style.width || '';
        if (!w && window.getComputedStyle) {
            w = window.getComputedStyle(area).width || '';
        }
        return w.indexOf('px') > -1;
    };

}(jQuery))
