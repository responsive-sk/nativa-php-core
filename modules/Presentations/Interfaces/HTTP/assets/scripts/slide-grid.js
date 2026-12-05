/**
 * slide-grid.js — a section's edge dragged into a larger rectangle.
 *
 * The server renders one box per stored section and the two span selects the
 * POST already carries. This script lets the operator drag a box's right or
 * bottom edge, writes the result into those selects, and stops the box at the
 * layout's edge or at another section's rectangle. The same values move from
 * the keyboard on the handle's arrow keys, because a drag is not a control
 * everybody can perform.
 *
 * The board is a grid of fixed tracks, so one cell is one column track wide
 * and one row track tall, plus the gap. A browser that has no pointer events
 * keeps the selects and loses only the gesture.
 */
(function () {
    'use strict';

    var map = document.querySelector('[data-span-map]');

    if (!map) {
        return;
    }

    var rows = parseInt(map.getAttribute('data-rows'), 10) || 1;
    var columns = parseInt(map.getAttribute('data-columns'), 10) || 1;
    var status = document.querySelector('[data-span-status]');
    var sections = Array.prototype.slice.call(map.querySelectorAll('[data-span-section]'));

    function spans(element) {
        return {
            row: parseInt(element.getAttribute('data-row'), 10),
            column: parseInt(element.getAttribute('data-column'), 10),
            rowSpan: parseInt(element.getAttribute('data-row-span'), 10),
            columnSpan: parseInt(element.getAttribute('data-column-span'), 10)
        };
    }

    function overlaps(a, b) {
        return a.row < b.row + b.rowSpan
            && a.row + a.rowSpan > b.row
            && a.column < b.column + b.columnSpan
            && a.column + a.columnSpan > b.column;
    }

    function fits(element, box) {
        if (box.rowSpan < 1 || box.columnSpan < 1) {
            return false;
        }

        if (box.row + box.rowSpan - 1 > rows || box.column + box.columnSpan - 1 > columns) {
            return false;
        }

        return !sections.some(function (other) {
            return other !== element && overlaps(box, spans(other));
        });
    }

    /**
     * The largest span the edge can reach without leaving the layout or
     * covering another section.
     */
    function limit(element, axis) {
        var box = spans(element);
        var max = axis === 'row' ? rows - box.row + 1 : columns - box.column + 1;
        var candidate = {
            row: box.row,
            column: box.column,
            rowSpan: box.rowSpan,
            columnSpan: box.columnSpan
        };
        var best = 1;

        for (var span = 1; span <= max; span += 1) {
            candidate[axis === 'row' ? 'rowSpan' : 'columnSpan'] = span;

            if (!fits(element, candidate)) {
                break;
            }

            best = span;
        }

        return best;
    }

    function input(element, field) {
        var box = spans(element);

        return document.querySelector(
            '[name="cells[' + box.row + '][' + box.column + '][' + field + ']"]'
        );
    }

    function apply(element, rowSpan, columnSpan) {
        var box = spans(element);

        rowSpan = Math.min(Math.max(1, rowSpan), limit(element, 'row'));
        columnSpan = Math.min(Math.max(1, columnSpan), limit(element, 'column'));

        element.setAttribute('data-row-span', String(rowSpan));
        element.setAttribute('data-column-span', String(columnSpan));
        element.style.gridArea = box.row + ' / ' + box.column
            + ' / span ' + rowSpan + ' / span ' + columnSpan;

        var rowSelect = input(element, 'row_span');
        var columnSelect = input(element, 'column_span');

        if (rowSelect) {
            rowSelect.value = String(rowSpan);
        }

        if (columnSelect) {
            columnSelect.value = String(columnSpan);
        }

        if (status) {
            status.textContent = 'Row ' + box.row + ', column ' + box.column
                + ' now covers ' + rowSpan + ' row(s) and ' + columnSpan
                + ' column(s). Save the slide to keep it.';
        }
    }

    /**
     * One cell's track and gap, read from the board's own computed grid, so
     * the script and the inline track rule cannot disagree.
     */
    function geometry() {
        var style = window.getComputedStyle(map);
        var gap = parseFloat(style.rowGap) || 0;
        var height = parseFloat(style.gridAutoRows) || 0;

        return {
            gap: gap,
            width: (map.getBoundingClientRect().width - gap * (columns - 1)) / columns,
            height: height
        };
    }

    function keydown(element, event) {
        var box = spans(element);
        var rowSpan = box.rowSpan;
        var columnSpan = box.columnSpan;

        if ('ArrowRight' === event.key) {
            columnSpan += 1;
        } else if ('ArrowLeft' === event.key) {
            columnSpan -= 1;
        } else if ('ArrowDown' === event.key) {
            rowSpan += 1;
        } else if ('ArrowUp' === event.key) {
            rowSpan -= 1;
        } else {
            return;
        }

        event.preventDefault();
        apply(element, rowSpan, columnSpan);
    }

    function pointer(element, handle, event) {
        var start = spans(element);
        var x = event.clientX;
        var y = event.clientY;
        var size = geometry();

        event.preventDefault();
        handle.setPointerCapture(event.pointerId);

        function move(moveEvent) {
            var columnSpan = start.columnSpan
                + Math.round((moveEvent.clientX - x) / (size.width + size.gap));
            var rowSpan = start.rowSpan
                + Math.round((moveEvent.clientY - y) / (size.height + size.gap));

            apply(element, rowSpan, columnSpan);
        }

        function stop(stopEvent) {
            handle.removeEventListener('pointermove', move);
            handle.removeEventListener('pointerup', stop);
            handle.removeEventListener('pointercancel', stop);

            if (handle.hasPointerCapture(stopEvent.pointerId)) {
                handle.releasePointerCapture(stopEvent.pointerId);
            }
        }

        handle.addEventListener('pointermove', move);
        handle.addEventListener('pointerup', stop);
        handle.addEventListener('pointercancel', stop);
    }

    sections.forEach(function (element) {
        element.querySelectorAll('[data-span-handle]').forEach(function (handle) {
            handle.addEventListener('keydown', function (event) {
                keydown(element, event);
            });

            handle.addEventListener('pointerdown', function (event) {
                pointer(element, handle, event);
            });
        });
    });
}());
