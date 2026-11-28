/*
 * ohniva.js > the pre-body shiv IE6 needs, and the backdrop rotation.
 *
 * The kernel writes an HTML5 document and a theme cannot wrap <html> in a
 * conditional comment, so the element names are created here, before the
 * parser reaches the body. IE6 is identified by the three capabilities it
 * lacks; the class lets the IE6 stylesheet apply its rules and lets a modern
 * browser match nothing from it.
 *
 * The rotation is classic DOM script on purpose: no bundle, no dependency and
 * no work at all when the reader asked for less motion. The first slide is
 * marked active in the markup, so a document without JavaScript still has a
 * backdrop.
 */
(function () {
    var d = document;
    var tags = ['main', 'header', 'footer', 'nav', 'section', 'article', 'aside'];
    var i;

    for (i = 0; i < tags.length; i++) {
        d.createElement(tags[i]);
    }

    if (d.all && !window.XMLHttpRequest && !d.querySelector) {
        d.documentElement.className += ' oh-ie6';
    }

    function slides() {
        var found = [];
        var all;
        var n;

        if (d.querySelectorAll) {
            all = d.querySelectorAll('.oh-slide');

            for (n = 0; n < all.length; n++) {
                found.push(all[n]);
            }

            return found;
        }

        all = d.getElementsByTagName('img');

        for (n = 0; n < all.length; n++) {
            if ((' ' + all[n].className + ' ').indexOf(' oh-slide ') !== -1) {
                found.push(all[n]);
            }
        }

        return found;
    }

    function start() {
        var list = slides();
        var current = 0;
        var tick;

        if (list.length < 2) {
            return;
        }

        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        tick = function () {
            list[current].className = list[current].className.replace(' oh-slide--active', '');
            current = (current + 1) % list.length;
            list[current].className += ' oh-slide--active';
        };

        window.setInterval(tick, 6000);
    }

    /*
     * The date picker. A native input type=date follows the BROWSER locale, so
     * a Slovak page on an English browser still offers mm/dd/yyyy. The script
     * replaces that control with a Slovak text field and a calendar popover,
     * and keeps the ISO value in the hidden input the renderer named, so the
     * server contract does not change. Without this script the native control
     * is still there and still works.
     */
    var locale = (d.documentElement.lang || 'sk').toLowerCase();
    var slovak = locale.indexOf('sk') === 0;
    var months = slovak
        ? ['január', 'február', 'marec', 'apríl', 'máj', 'jún', 'júl', 'august', 'september', 'október', 'november', 'december']
        : ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    var weekdays = slovak
        ? ['Po', 'Ut', 'St', 'Št', 'Pi', 'So', 'Ne']
        : ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];
    var words = {
        open: slovak ? 'Otvoriť kalendár' : 'Open calendar',
        calendar: slovak ? 'Kalendár' : 'Calendar',
        previous: slovak ? 'Predchádzajúci mesiac' : 'Previous month',
        next: slovak ? 'Nasledujúci mesiac' : 'Next month',
        today: slovak ? 'Dnes' : 'Today',
        clear: slovak ? 'Vymazať' : 'Clear',
        placeholder: slovak ? 'dd. mm. rrrr' : 'dd/mm/yyyy'
    };

    function pad(value) {
        return (value < 10 ? '0' : '') + value;
    }

    function iso(date) {
        return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate());
    }

    function fromIso(value) {
        var parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
        var year;
        var month;
        var day;
        var date;

        if (!parts) {
            return null;
        }

        year = Number(parts[1]);
        month = Number(parts[2]) - 1;
        day = Number(parts[3]);
        date = new Date(year, month, day, 12, 0, 0, 0);

        if (date.getFullYear() !== year || date.getMonth() !== month || date.getDate() !== day) {
            return null;
        }

        return date;
    }

    function fromText(value) {
        var text = (value || '').replace(/^\s+|\s+$/g, '').replace(/\s+/g, ' ');
        var parts = /^(\d{1,2})[.\/\s]+(\d{1,2})[.\/\s]+(\d{4})$/.exec(text);

        if (parts) {
            return fromIso(parts[3] + '-' + pad(Number(parts[2])) + '-' + pad(Number(parts[1])));
        }

        parts = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(text);

        return parts
            ? fromIso(parts[1] + '-' + pad(Number(parts[2])) + '-' + pad(Number(parts[3])))
            : null;
    }

    function displayed(date) {
        return slovak
            ? pad(date.getDate()) + '. ' + pad(date.getMonth() + 1) + '. ' + date.getFullYear()
            : pad(date.getDate()) + '/' + pad(date.getMonth() + 1) + '/' + date.getFullYear();
    }

    function spoken(date) {
        return slovak
            ? date.getDate() + '. ' + months[date.getMonth()] + ' ' + date.getFullYear()
            : months[date.getMonth()] + ' ' + date.getDate() + ', ' + date.getFullYear();
    }

    function node(tag, className, text) {
        var element = d.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (text) {
            element.appendChild(d.createTextNode(text));
        }

        return element;
    }

    function enhanceDate(input, index) {
        var field = input.parentNode;
        var name = input.getAttribute('name');
        var initial = fromIso(input.value);
        var hidden;
        var toggle;
        var popover;
        var head;
        var title;
        var previous;
        var next;
        var week;
        var grid;
        var footer;
        var todayButton;
        var clearButton;
        var selected = initial;
        var view = initial ? new Date(initial.getTime()) : new Date();
        var opened = false;

        if (!name) {
            return;
        }

        field.className += ' oh-date-field';
        input.setAttribute('type', 'text');
        input.removeAttribute('name');
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('inputmode', 'numeric');
        input.placeholder = words.placeholder;
        input.value = initial ? displayed(initial) : '';

        hidden = d.createElement('input');
        hidden.type = 'hidden';
        hidden.name = name;
        hidden.value = initial ? iso(initial) : '';
        field.insertBefore(hidden, input);

        toggle = node('button', 'oh-date__toggle');
        toggle.type = 'button';
        toggle.setAttribute('aria-label', words.open);
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-controls', 'oh-date-popover-' + index);
        toggle.innerHTML = '<svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true" focusable="false">'
            + '<rect x="1.5" y="3.5" width="15" height="13" rx="2" fill="none" stroke="currentColor" stroke-width="1.5"></rect>'
            + '<path d="M1.5 7.5h15M5.5 1.5v4M12.5 1.5v4" fill="none" stroke="currentColor" stroke-width="1.5"></path>'
            + '</svg>';

        popover = node('div', 'oh-date__popover');
        popover.id = 'oh-date-popover-' + index;
        popover.hidden = true;
        popover.setAttribute('role', 'dialog');
        popover.setAttribute('aria-label', words.calendar);

        head = node('div', 'oh-date__head');
        previous = node('button', 'oh-date__nav', '‹');
        previous.type = 'button';
        previous.setAttribute('aria-label', words.previous);
        title = node('p', 'oh-date__title');
        title.setAttribute('aria-live', 'polite');
        next = node('button', 'oh-date__nav', '›');
        next.type = 'button';
        next.setAttribute('aria-label', words.next);
        head.appendChild(previous);
        head.appendChild(title);
        head.appendChild(next);

        week = node('div', 'oh-date__week');

        for (var dayName = 0; dayName < weekdays.length; dayName++) {
            week.appendChild(node('span', 'oh-date__weekday', weekdays[dayName]));
        }

        grid = node('div', 'oh-date__grid');
        footer = node('div', 'oh-date__foot');
        todayButton = node('button', 'oh-date__action', words.today);
        todayButton.type = 'button';
        clearButton = node('button', 'oh-date__action', words.clear);
        clearButton.type = 'button';
        footer.appendChild(todayButton);
        footer.appendChild(clearButton);

        popover.appendChild(head);
        popover.appendChild(week);
        popover.appendChild(grid);
        popover.appendChild(footer);
        field.appendChild(toggle);
        field.appendChild(popover);

        function render() {
            var year = view.getFullYear();
            var month = view.getMonth();
            var first = new Date(year, month, 1, 12, 0, 0, 0);
            var offset = (first.getDay() + 6) % 7;
            var total = new Date(year, month + 1, 0, 12, 0, 0, 0).getDate();
            var today = iso(new Date());
            var day;
            var button;

            title.textContent = months[month].charAt(0).toUpperCase() + months[month].slice(1) + ' ' + year;
            grid.innerHTML = '';

            for (day = 0; day < offset; day++) {
                grid.appendChild(node('span', 'oh-date__blank'));
            }

            for (day = 1; day <= total; day++) {
                button = node('button', 'oh-date__day', String(day));
                button.type = 'button';
                button.setAttribute('data-date', year + '-' + pad(month + 1) + '-' + pad(day));
                button.setAttribute('aria-label', spoken(new Date(year, month, day, 12, 0, 0, 0)));

                if (button.getAttribute('data-date') === today) {
                    button.className += ' is-today';
                }

                if (selected && button.getAttribute('data-date') === iso(selected)) {
                    button.className += ' is-selected';
                }

                grid.appendChild(button);
            }
        }

        function focusDay(date) {
            var button;

            view = new Date(date.getTime());
            render();
            button = grid.querySelector('[data-date="' + iso(date) + '"]');

            if (button) {
                button.focus();
            }
        }

        function choose(date) {
            selected = date;
            hidden.value = iso(date);
            input.value = displayed(date);
            input.removeAttribute('aria-invalid');
            close();
            input.focus();
        }

        function open() {
            if (opened) {
                return;
            }

            opened = true;
            view = selected ? new Date(selected.getTime()) : new Date();
            render();
            popover.hidden = false;
            toggle.setAttribute('aria-expanded', 'true');
            focusDay(selected || new Date());
        }

        function close() {
            opened = false;
            popover.hidden = true;
            toggle.setAttribute('aria-expanded', 'false');
        }

        toggle.onclick = function () {
            if (opened) {
                close();
                input.focus();
            } else {
                open();
            }
        };

        input.onclick = open;

        input.onkeydown = function (event) {
            if (event.key === 'ArrowDown' || event.key === 'Enter') {
                event.preventDefault();
                open();
            } else if (event.key === 'Escape') {
                close();
            }
        };

        input.oninput = function () {
            var date = fromText(input.value);

            hidden.value = date ? iso(date) : '';

            if (date) {
                selected = date;
            }
        };

        input.onblur = function () {
            var date = fromText(input.value);

            if (date) {
                selected = date;
                hidden.value = iso(date);
                input.value = displayed(date);
            } else if ('' === input.value.replace(/\s+/g, '')) {
                selected = null;
                hidden.value = '';
                input.value = '';
            }
        };

        grid.onclick = function (event) {
            var target = event.target;

            while (target && target !== grid && !target.getAttribute('data-date')) {
                target = target.parentNode;
            }

            if (target && target !== grid) {
                choose(fromIso(target.getAttribute('data-date')));
            }
        };

        previous.onclick = function () {
            view = new Date(view.getFullYear(), view.getMonth() - 1, 1, 12, 0, 0, 0);
            render();
        };

        next.onclick = function () {
            view = new Date(view.getFullYear(), view.getMonth() + 1, 1, 12, 0, 0, 0);
            render();
        };

        todayButton.onclick = function () {
            choose(new Date());
        };

        clearButton.onclick = function () {
            selected = null;
            hidden.value = '';
            input.value = '';
            close();
            input.focus();
        };

        popover.onkeydown = function (event) {
            var moves = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
            var current;

            if (event.key === 'Escape') {
                close();
                input.focus();
                return;
            }

            if (!moves[event.key]) {
                return;
            }

            event.preventDefault();
            current = selected || fromIso(hidden.value) || new Date();
            focusDay(new Date(current.getFullYear(), current.getMonth(), current.getDate() + moves[event.key], 12, 0, 0, 0));
        };

        d.addEventListener('click', function (event) {
            if (opened && !field.contains(event.target)) {
                close();
            }
        }, false);
    }

    function startDates() {
        var inputs;

        if (!d.querySelectorAll) {
            return;
        }

        inputs = d.querySelectorAll('.oh-form__input[type="date"]');

        for (var index = 0; index < inputs.length; index++) {
            enhanceDate(inputs[index], index);
        }
    }

    function ready(callback) {
        if ('loading' === d.readyState) {
            d.addEventListener('DOMContentLoaded', callback, false);
        } else {
            callback();
        }
    }

    ready(startDates);

    if (window.addEventListener) {
        window.addEventListener('load', start, false);
    } else if (window.attachEvent) {
        window.attachEvent('onload', start);
    }
})();
