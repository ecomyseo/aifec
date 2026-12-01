/**
 * AIFEC — AI-First E-Commerce.
 *
 * La ventana del buscador: al pulsar o escribir en cualquier <input type="search" name="q"> del tema (o el botón que abre el
 * panel de búsqueda) se abre una ventana con lo más buscado, las categorías y el historial; al escribir, los productos con
 * precio, imagen, filtros y «Añadir», sin salir de la página. Sin JavaScript el formulario de búsqueda funciona como siempre.
 *
 * Todo va por delegación sobre document y se pinta con textContent. No lleva ningún texto visible: las direcciones y las
 * cadenas, ya traducidas, llegan en los atributos data-af-popup-* de su propia etiqueta <script>. El historial solo se
 * guarda si el visitante lo activa, y se borra al desactivarlo. «Añadir» es un formulario data-af-cart-add: lo atiende
 * theme.js, igual que en las tarjetas del listado.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */
(function () {
    'use strict';

    var SELECTOR = 'input[type="search"][name="q"]';
    var DELAY = 220;
    var COMMIT_IDLE = 2000;
    var MIN_CHARS = 2;
    var HISTORY_ON = 'af-search-history-on';
    var HISTORY = 'af-search-history';
    var HISTORY_MAX = 8;

    var script = document.currentScript || document.querySelector('script[data-af-popup-url]');
    if (!script || !window.fetch) {
        return;
    }
    var url = script.getAttribute('data-af-popup-url');
    var cssUrl = script.getAttribute('data-af-popup-css');
    var cartUrl = script.getAttribute('data-af-popup-cart');
    var texts = {};
    try {
        texts = JSON.parse(script.getAttribute('data-af-popup-text') || '{}');
    } catch (error) {
        texts = {};
    }
    if (!url) {
        return;
    }

    var root = null;
    var field = null;
    var body = null;
    var opener = null;
    var timer = 0;
    var idle = 0;
    var seq = 0;
    var asked = '';
    var committed = '';
    var filters = {};
    var price = { min: '', max: '' };
    var sort = '';
    var filtersOpen = false;

    function t(key) {
        return texts[key] || '';
    }

    // ------------------------------------------------------------------ historial (solo si se activa)

    function store(key, value) {
        try {
            if (value === null) {
                window.localStorage.removeItem(key);
            } else {
                window.localStorage.setItem(key, value);
            }
        } catch (error) {
            // Almacenamiento cerrado (navegación privada): no hay historial.
        }
    }

    function stored(key) {
        try {
            return window.localStorage.getItem(key);
        } catch (error) {
            return null;
        }
    }

    function history() {
        var list = [];
        try {
            list = JSON.parse(stored(HISTORY) || '[]');
        } catch (error) {
            list = [];
        }

        return Array.isArray(list) ? list.filter(function (item) { return typeof item === 'string'; }) : [];
    }

    function remember(phrase) {
        if (stored(HISTORY_ON) !== '1' || phrase.length < MIN_CHARS) {
            return;
        }
        var list = history().filter(function (item) { return item.toLowerCase() !== phrase.toLowerCase(); });
        list.unshift(phrase);
        store(HISTORY, JSON.stringify(list.slice(0, HISTORY_MAX)));
    }

    // ------------------------------------------------------------------ piezas

    function el(tag, className, value) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (value) {
            node.textContent = value;
        }

        return node;
    }

    function link(href, className, value) {
        var node = el('a', className, value);
        node.href = href;

        return node;
    }

    function button(className, value) {
        var node = el('button', className, value);
        node.type = 'button';

        return node;
    }

    function block(title) {
        var node = el('section', 'af-sw-block');
        if (title) {
            node.appendChild(el('h3', 'af-sw-title', title));
        }

        return node;
    }

    function chips(title, items) {
        var node = block(title);
        var list = el('ul', 'af-sw-chips');
        items.forEach(function (item) {
            var li = el('li');
            if (item.url) {
                li.appendChild(link(item.url, 'af-sw-chip', item.label));
            } else {
                var chip = button('af-sw-chip', item.label);
                chip.setAttribute('data-af-sw-phrase', item.label);
                li.appendChild(chip);
            }
            list.appendChild(li);
        });
        node.appendChild(list);

        return node;
    }

    function card(item) {
        var li = el('li', 'af-sw-card');
        var main = link(item.url, 'af-sw-link');
        if (item.image) {
            var img = el('img');
            img.src = item.image;
            img.alt = item.alt || '';
            img.loading = 'lazy';
            img.width = 240;
            img.height = 240;
            main.appendChild(img);
        } else {
            main.appendChild(el('span', 'af-sw-noimage'));
        }
        if (item.brand) {
            main.appendChild(el('span', 'af-sw-brand', item.brand));
        }
        main.appendChild(el('span', 'af-sw-name', item.name));
        if (item.price) {
            var prices = el('span', 'af-sw-prices');
            if (item.from) {
                prices.appendChild(el('small', '', t('from')));
            }
            prices.appendChild(el('span', '', item.price));
            if (item.compare) {
                prices.appendChild(el('del', '', item.compare));
            }
            main.appendChild(prices);
        }
        li.appendChild(main);
        if (item.buy && cartUrl) {
            var form = el('form');
            form.method = 'post';
            form.action = cartUrl;
            form.setAttribute('data-af-cart-add', '');
            [['product_id', item.buy], ['variant_id', 0], ['qty', 1]].forEach(function (pair) {
                var input = el('input');
                input.type = 'hidden';
                input.name = pair[0];
                input.value = String(pair[1]);
                form.appendChild(input);
            });
            var add = el('button', 'af-btn af-btn-primary af-btn-sm', t('add'));
            add.type = 'submit';
            add.setAttribute('aria-label', t('add') + ': ' + item.name);
            form.appendChild(add);
            li.appendChild(form);
        } else if (item.choose) {
            li.appendChild(link(item.url, 'af-btn af-btn-sm', t('choose')));
        } else if (item.status) {
            li.appendChild(el('span', 'af-sw-status', item.status));
        }

        return li;
    }

    function grid(items) {
        var list = el('ul', 'af-sw-grid');
        items.forEach(function (item) {
            list.appendChild(card(item));
        });

        return list;
    }

    // ------------------------------------------------------------------ estados

    function start(data) {
        body.textContent = '';
        var past = history();
        var recent = past.length
            ? chips(t('history'), past.map(function (phrase) { return { label: phrase }; }))
            : block(t('history'));
        var label = el('label', 'af-sw-remember');
        var box = el('input');
        box.type = 'checkbox';
        box.checked = stored(HISTORY_ON) === '1';
        box.setAttribute('data-af-sw-remember', '');
        label.appendChild(box);
        label.appendChild(el('span', '', t('remember')));
        recent.appendChild(label);
        if (past.length) {
            var clear = button('af-sw-chip', t('clear'));
            clear.setAttribute('data-af-sw-forget', '');
            recent.appendChild(clear);
        }
        body.appendChild(recent);
        if (data.popular && data.popular.length) {
            body.appendChild(chips(t('popular'), data.popular.map(function (item) { return { label: item.phrase }; })));
        }
        if (data.categories && data.categories.length) {
            body.appendChild(chips(t('categories'), data.categories.map(function (item) { return { label: item.name, url: item.url }; })));
        }
    }

    function hasFilters() {
        return Object.keys(filters).length > 0 || price.min !== '' || price.max !== '';
    }

    function clearButton() {
        var node = button('af-sw-chip', t('clear_filters'));
        node.setAttribute('data-af-sw-clear', '');

        return node;
    }

    function sidebar(data) {
        var details = el('details', 'af-sw-filters');
        details.open = filtersOpen || window.matchMedia('(min-width: 721px)').matches;
        details.appendChild(el('summary', '', t('filters')));
        (data.facets || []).forEach(function (facet) {
            var set = el('fieldset');
            set.appendChild(el('legend', 'af-sw-title', facet.name));
            var values = el('div', 'af-sw-values');
            facet.values.forEach(function (value) {
                var label = el('label');
                var box = el('input');
                box.type = 'checkbox';
                box.value = value.code;
                box.checked = !!value.selected;
                box.setAttribute('data-af-sw-facet', facet.code);
                label.appendChild(box);
                label.appendChild(el('span', '', value.label));
                label.appendChild(el('span', 'af-sw-count', String(value.count)));
                values.appendChild(label);
            });
            set.appendChild(values);
            details.appendChild(set);
        });
        if (data.price) {
            var set = el('fieldset');
            set.appendChild(el('legend', 'af-sw-title', t('price')));
            var row = el('div', 'af-sw-price');
            ['min', 'max'].forEach(function (side) {
                var input = el('input');
                input.type = 'text';
                input.inputMode = 'decimal';
                input.value = price[side];
                input.placeholder = data.price[side];
                input.setAttribute('aria-label', t(side));
                input.setAttribute('data-af-sw-price', side);
                row.appendChild(input);
            });
            set.appendChild(row);
            var apply = button('af-btn af-btn-sm', t('apply'));
            apply.setAttribute('data-af-sw-apply', '');
            set.appendChild(apply);
            details.appendChild(set);
        }
        if (hasFilters()) {
            details.appendChild(clearButton());
        }

        return details;
    }

    function summary(data, parent) {
        ['corrected', 'understood'].forEach(function (key) {
            if (data[key]) {
                parent.appendChild(el('p', 'af-sw-note', data[key]));
            }
        });
        if (data.shop) {
            var note = el('p', 'af-sw-note', data.shop.text + ' ');
            if (data.shop.url) {
                note.appendChild(link(data.shop.url, '', t('read')));
            }
            parent.appendChild(note);
        }
        if (data.categories && data.categories.length) {
            parent.appendChild(chips(t('categories'), data.categories.map(function (item) { return { label: item.name, url: item.url }; })));
        }
    }

    function results(data) {
        body.textContent = '';
        var wrap = el('div', 'af-sw-results');
        summary(data, wrap);
        var bar = el('div', 'af-sw-bar');
        bar.appendChild(el('strong', '', data.total === 1 ? t('one') : t('found').replace('{n}', String(data.total))));
        if (data.sorts && data.sorts.length > 1) {
            var label = el('label', '', t('sort') + ' ');
            var select = el('select');
            select.setAttribute('data-af-sw-sort', '');
            data.sorts.forEach(function (option) {
                var node = el('option', '', option.label);
                node.value = option.code;
                node.selected = option.code === data.sort;
                select.appendChild(node);
            });
            label.appendChild(select);
            bar.appendChild(label);
        }
        wrap.appendChild(bar);
        var withFilters = (data.facets && data.facets.length) || data.price || hasFilters();
        var layout = el('div', 'af-sw-layout' + (withFilters ? '' : ' af-sw-nofilters'));
        if (withFilters) {
            layout.appendChild(sidebar(data));
        }
        var main = el('div');
        main.appendChild(grid(data.items || []));
        var foot = el('p', 'af-sw-foot');
        foot.appendChild(link(data.all_url, 'af-btn af-btn-primary', t('all')));
        main.appendChild(foot);
        layout.appendChild(main);
        wrap.appendChild(layout);
        body.appendChild(wrap);
    }

    function nothing(data) {
        body.textContent = '';
        var wrap = el('div', 'af-sw-results');
        summary(data, wrap);
        wrap.appendChild(el('p', 'af-sw-note', t('nothing')));
        if (hasFilters()) {
            wrap.appendChild(clearButton());
        }
        if (data.relaxed && data.relaxed.length) {
            var relaxed = block('');
            if (data.relaxed_url && data.relaxed_label) {
                relaxed.appendChild(link(data.relaxed_url, 'af-sw-chip', data.relaxed_label + ' ✕'));
            }
            relaxed.appendChild(grid(data.relaxed));
            wrap.appendChild(relaxed);
        }
        if (data.items && data.items.length) {
            var related = block(data.related_title);
            related.appendChild(grid(data.items));
            wrap.appendChild(related);
        }
        if (data.popular && data.popular.length) {
            wrap.appendChild(chips(t('popular'), data.popular.map(function (item) { return { label: item.phrase }; })));
        }
        if (data.top_categories && data.top_categories.length) {
            wrap.appendChild(chips(t('categories'), data.top_categories.map(function (item) { return { label: item.name, url: item.url }; })));
        }
        body.appendChild(wrap);
    }

    // ------------------------------------------------------------------ pedir

    function join(address, params) {
        return address + (address.indexOf('?') === -1 ? '?' : '&') + params;
    }

    // La frase con los filtros y el orden puestos, como parámetros de dirección.
    function params(phrase) {
        var parts = ['q=' + encodeURIComponent(phrase)];
        Object.keys(filters).forEach(function (code) {
            filters[code].forEach(function (value) {
                parts.push('f%5B' + encodeURIComponent(code) + '%5D%5B%5D=' + encodeURIComponent(value));
            });
        });
        ['min', 'max'].forEach(function (side) {
            if (price[side] !== '') {
                parts.push(side + '=' + encodeURIComponent(price[side]));
            }
        });
        if (sort) {
            parts.push('sort=' + encodeURIComponent(sort));
        }

        return parts.join('&');
    }

    function get(address) {
        return window.fetch(address, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'fetch' } })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }

                return response.json();
            });
    }

    // La búsqueda cuenta (registro e historial) cuando el visitante usa lo encontrado, no con cada tecla.
    function commit() {
        window.clearTimeout(idle);
        var phrase = asked;
        if (phrase.length < MIN_CHARS) {
            return;
        }
        remember(phrase);
        if (committed === phrase) {
            return;
        }
        committed = phrase;
        window.fetch(join(url, 'commit=1&q=' + encodeURIComponent(phrase)), {
            credentials: 'same-origin', keepalive: true, headers: { Accept: 'application/json', 'X-Requested-With': 'fetch' }
        }).catch(function () {
            committed = '';
        });
    }

    function load() {
        var phrase = field.value.replace(/^\s+|\s+$/g, '');
        var mine = ++seq;
        window.clearTimeout(idle);
        if (phrase.length < MIN_CHARS) {
            phrase = '';
        }
        asked = phrase;
        root.classList.add('af-sw-busy');
        get(phrase ? join(url, params(phrase)) : url).then(function (data) {
            // Una respuesta que llega tarde (ya se pidió otra cosa) no pisa a la última.
            if (mine !== seq) {
                return;
            }
            root.classList.remove('af-sw-busy');
            var focus = document.activeElement && body.contains(document.activeElement) ? mark(document.activeElement) : '';
            var top = body.scrollTop;
            if (data.state === 'results') {
                results(data);
            } else if (data.state === 'nothing') {
                nothing(data);
                if (!hasFilters()) {
                    idle = window.setTimeout(commit, COMMIT_IDLE);
                }
            } else {
                start(data);
            }
            if (focus) {
                body.scrollTop = top;
                var again = body.querySelector(focus);
                if (again) {
                    again.focus();
                }
            }
        }).catch(function () {
            if (mine !== seq) {
                return;
            }
            root.classList.remove('af-sw-busy');
            body.textContent = '';
            body.appendChild(el('p', 'af-sw-note', t('error')));
        });
    }

    // Al repintar tras filtrar u ordenar, el foco vuelve al mismo control.
    function mark(node) {
        var code = node.getAttribute('data-af-sw-facet');
        if (code) {
            return '[data-af-sw-facet="' + escape(code) + '"][value="' + escape(node.value) + '"]';
        }
        if (node.hasAttribute('data-af-sw-sort')) {
            return '[data-af-sw-sort]';
        }

        return '';
    }

    function escape(value) {
        return String(value).replace(/["\\]/g, '\\$&');
    }

    function reset() {
        filters = {};
        price = { min: '', max: '' };
        sort = '';
    }

    function search(phrase) {
        field.value = phrase;
        reset();
        window.clearTimeout(timer);
        load();
        field.focus();
    }

    // ------------------------------------------------------------------ abrir y cerrar

    function build() {
        if (root) {
            return;
        }
        if (cssUrl && !document.querySelector('link[data-af-sw-css]')) {
            var sheet = el('link');
            sheet.rel = 'stylesheet';
            sheet.href = cssUrl;
            sheet.setAttribute('data-af-sw-css', '');
            // Hasta que llega la hoja, la ventana no se enseña a medio pintar.
            sheet.onload = sheet.onerror = function () { root.style.visibility = ''; };
            document.head.appendChild(sheet);
        }
        root = el('div', 'af-sw');
        root.hidden = true;
        root.style.visibility = 'hidden';
        root.setAttribute('data-af-sw', '');
        var panel = el('div', 'af-sw-panel');
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-modal', 'true');
        panel.setAttribute('aria-label', t('title'));
        var head = el('form', 'af-sw-head');
        head.setAttribute('role', 'search');
        head.setAttribute('data-af-sw-form', '');
        field = el('input');
        field.type = 'search';
        field.maxLength = 80;
        field.placeholder = t('placeholder');
        field.setAttribute('aria-label', t('title'));
        field.setAttribute('autocomplete', 'off');
        field.setAttribute('data-af-sw-input', '');
        head.appendChild(field);
        var close = button('af-sw-close', '×');
        close.setAttribute('aria-label', t('close'));
        close.setAttribute('data-af-sw-close', '');
        head.appendChild(close);
        panel.appendChild(head);
        body = el('div', 'af-sw-body');
        body.setAttribute('aria-live', 'polite');
        panel.appendChild(body);
        root.appendChild(panel);
        document.body.appendChild(root);
        if (!cssUrl) {
            root.style.visibility = '';
        }
    }

    function isOpen() {
        return !!root && !root.hidden;
    }

    function open(source, value) {
        build();
        if (isOpen()) {
            return;
        }
        opener = source;
        field.value = value;
        // Adónde va Intro: lo mismo que el formulario desde el que se abrió.
        var input = source && source.form ? source : document.querySelector('form ' + SELECTOR);
        root.afAction = input && input.form ? input.form.getAttribute('action') : '';
        reset();
        root.hidden = false;
        document.documentElement.classList.add('af-sw-open');
        field.focus();
        // La hoja puede no haber llegado: un elemento invisible no admite el foco.
        window.setTimeout(function () {
            if (isOpen() && document.activeElement !== field) {
                field.focus();
            }
        }, 120);
        load();
    }

    function close() {
        if (!isOpen()) {
            return;
        }
        seq++;
        window.clearTimeout(timer);
        window.clearTimeout(idle);
        root.hidden = true;
        document.documentElement.classList.remove('af-sw-open');
        // El foco vuelve a quien la abrió sin que eso la abra otra vez (se abre al pulsar o escribir, no al recibir el foco).
        if (opener && opener.focus && document.contains(opener)) {
            if (opener.value !== undefined && opener.tagName === 'INPUT') {
                opener.value = field.value;
            }
            opener.focus();
        }
    }

    // ------------------------------------------------------------------ eventos (todo por delegación)

    function matches(node, selector) {
        return !!node && !!node.matches && node.matches(selector);
    }

    function closest(node, selector) {
        return node && node.closest ? node.closest(selector) : null;
    }

    // El botón que abre el panel de búsqueda del tema abre la ventana: en captura, antes de que theme.js abra el panel.
    document.addEventListener('click', function (event) {
        var drawer = closest(event.target, '[data-af-drawer-open="af-search"]');
        if (drawer && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
            event.preventDefault();
            event.stopPropagation();
            open(drawer, '');
        }
    }, true);

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (matches(target, SELECTOR)) {
            open(target, target.value);

            return;
        }
        if (!isOpen() || !root.contains(target)) {
            // Un clic fuera (el fondo es la propia raíz) no cuenta: se mira abajo.
            return;
        }
        if (target === root || closest(target, '[data-af-sw-close]')) {
            close();

            return;
        }
        var phrase = closest(target, '[data-af-sw-phrase]');
        if (phrase) {
            search(phrase.getAttribute('data-af-sw-phrase'));

            return;
        }
        if (closest(target, '[data-af-sw-forget]')) {
            store(HISTORY, null);
            load();

            return;
        }
        if (closest(target, '[data-af-sw-clear]')) {
            reset();
            load();

            return;
        }
        if (closest(target, '[data-af-sw-apply]')) {
            applyPrice();

            return;
        }
        if (closest(target, '.af-sw-card') || closest(target, '.af-sw-foot')) {
            commit();
        }
    });

    function applyPrice() {
        var inputs = body.querySelectorAll('[data-af-sw-price]');
        for (var i = 0; i < inputs.length; i++) {
            price[inputs[i].getAttribute('data-af-sw-price')] = inputs[i].value.replace(/^\s+|\s+$/g, '');
        }
        load();
    }

    document.addEventListener('input', function (event) {
        var target = event.target;
        if (matches(target, SELECTOR)) {
            open(target, target.value);

            return;
        }
        if (!matches(target, '[data-af-sw-input]')) {
            return;
        }
        reset();
        window.clearTimeout(timer);
        window.clearTimeout(idle);
        timer = window.setTimeout(load, DELAY);
    });

    document.addEventListener('change', function (event) {
        var target = event.target;
        if (!isOpen() || !root.contains(target)) {
            return;
        }
        var code = target.getAttribute('data-af-sw-facet');
        if (code) {
            var list = [];
            var boxes = body.querySelectorAll('[data-af-sw-facet="' + escape(code) + '"]');
            for (var i = 0; i < boxes.length; i++) {
                if (boxes[i].checked) {
                    list.push(boxes[i].value);
                }
            }
            if (list.length) {
                filters[code] = list;
            } else {
                delete filters[code];
            }
            filtersOpen = true;
            load();
        } else if (target.hasAttribute('data-af-sw-sort')) {
            sort = target.value;
            load();
        } else if (target.hasAttribute('data-af-sw-remember')) {
            if (target.checked) {
                store(HISTORY_ON, '1');
            } else {
                store(HISTORY_ON, null);
                store(HISTORY, null);
            }
            load();
        }
    });

    // Intro en la ventana: la página de resultados con la frase y los filtros puestos.
    document.addEventListener('submit', function (event) {
        if (!matches(event.target, '[data-af-sw-form]')) {
            return;
        }
        event.preventDefault();
        var phrase = field.value.replace(/^\s+|\s+$/g, '');
        if (!phrase) {
            return;
        }
        remember(phrase);
        var action = root.afAction || url.replace(/\/ventana\.json.*$/, '');
        window.location.href = join(action, params(phrase));
    });

    document.addEventListener('keydown', function (event) {
        var target = event.target;
        if (!isOpen()) {
            // Con el teclado, escribir ya abre (evento input); la flecha abajo, también.
            if (event.key === 'ArrowDown' && matches(target, SELECTOR)) {
                event.preventDefault();
                open(target, target.value);
            }

            return;
        }
        if (event.key === 'Escape' || event.key === 'Esc') {
            event.preventDefault();
            close();

            return;
        }
        if (event.key === 'Enter' && matches(target, '[data-af-sw-price]')) {
            event.preventDefault();
            applyPrice();

            return;
        }
        if (event.key !== 'Tab' || !root.contains(target)) {
            return;
        }
        var nodes = Array.prototype.filter.call(
            root.querySelectorAll('a[href],button:not([disabled]),input:not([type="hidden"]),select,summary'),
            function (node) { return node.getClientRects().length > 0; }
        );
        if (!nodes.length) {
            return;
        }
        var first = nodes[0];
        var last = nodes[nodes.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });

    // Volver atrás con la página guardada por el navegador: la ventana no se queda abierta.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            close();
        }
    });
}());
