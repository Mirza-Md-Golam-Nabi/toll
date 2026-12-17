/*
 * The receipt of the collection app: what is on it, its lines, and the same lines as printer
 * bytes (ESC/POS) or HTML (browser print, styled by receipt.css).
 *
 * The server prints the very same receipt from App\Services\Receipt (ReceiptData, ReceiptLayout).
 * Change both together; tests/Feature/ReceiptLayoutTest.php runs this file and compares them.
 */
(function (scope) {
    'use strict';

    /** Lines with at least this many characters (80mm-class paper) get the amount in double width too. */
    const WIDE_CHARS = 42;

    /** Largest bridge name, in multiples of the normal letter size. */
    const MAX_TITLE_SIZE = 4;

    const pad = (n) => String(n).padStart(2, '0');

    /** A layout value as a whole number between 0 and max. */
    const spacing = (value, max) => Math.min(max, Math.max(0, Math.round(Number(value) || 0)));

    /** Thermal printers only print plain ASCII reliably (no Bangla glyphs). */
    const ascii = (text) => String(text ?? '').normalize('NFKD').replace(/[^\x20-\x7E]/g, '').replace(/ +/g, ' ').trim();

    const englishName = (category) => category?.name_en || category?.code || category?.name_bn || '';

    /** "2026-01-31 18:05:09" => "31/01/2026 06:05:09 PM" */
    const printedTime = (issuedAt) => {
        const d = new Date(issuedAt.replace(' ', 'T'));

        return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours() % 12 || 12)}:${pad(d.getMinutes())}:${pad(d.getSeconds())} ${d.getHours() < 12 ? 'AM' : 'PM'}`;
    };

    /** The receipt of a ticket with the items the admin chose (settings.receipt_items; all until it is synced). */
    const fromTicket = (ticket, category, settings) => {
        const items = settings.receipt_items ? settings.receipt_items.split(',') : null;
        const pick = (item, value) => (!items || items.includes(item) ? value || '' : '');

        return {
            title: pick('bridge_name', settings.bridge_name_en),
            titleWidth: spacing(settings.bridge_name_width, MAX_TITLE_SIZE) || 1,
            titleHeight: spacing(settings.bridge_name_height, MAX_TITLE_SIZE) || 1,
            headers: [
                pick('lessee', settings.receipt_lessee),
                pick('division', settings.receipt_division),
                pick('header', settings.receipt_header),
            ],
            duplicate: ticket.print_count > 1,
            exempt: Boolean(ticket.is_exempt),
            rows: [
                ['Ticket', pick('ticket_no', ticket.ticket_no)],
                ['Date', pick('date', printedTime(ticket.issued_at))],
                ['Vehicle', pick('vehicle', englishName(category))],
                ['Plate', pick('plate', ticket.plate_number)],
                ['Exempt', ticket.is_exempt ? pick('exempt_reason', ticket.exempt_reason) : ''],
            ],
            amount: pick('amount', 'Tk ' + Number(ticket.amount).toFixed(2)),
            footers: [
                pick('footer', settings.receipt_footer),
                pick('helpline', settings.helpline ? 'Helpline: ' + settings.helpline : ''),
            ],
        };
    };

    /** Breaks a text between words; only a word longer than the line is cut. */
    const wrap = (text, width) => {
        const lines = [];
        let line = '';

        text.split(' ').forEach((word) => {
            if (line && line.length + 1 + word.length <= width) {
                line += ' ' + word;

                return;
            }

            if (line) {
                lines.push(line);
            }

            while (word.length > width) {
                lines.push(word.slice(0, width));
                word = word.slice(width);
            }

            line = word;
        });

        return line ? [...lines, line] : lines;
    };

    /** The printed lines; blank texts take no line. */
    const lines = (receipt, chars) => {
        const result = [];
        const add = (text, style = {}) => wrap(ascii(text), Math.floor(chars / (style.width || 1))).forEach((part) => {
            result.push({ text: part, center: true, bold: false, width: 1, height: 1, reverse: false, ...style });
        });
        const rows = receipt.rows.filter(([, value]) => ascii(value) !== '');

        add(receipt.title, { bold: true, width: receipt.titleWidth || 1, height: receipt.titleHeight || 1 });
        receipt.headers.forEach((text) => add(text));

        if (receipt.duplicate) {
            add('DUPLICATE', { reverse: true });
        }

        add('-'.repeat(chars));

        if (rows.length) {
            rows.forEach(([label, value]) => add(`${label}: ${value}`, { center: false }));
            add('-'.repeat(chars));
        }

        add((receipt.exempt ? 'EXEMPT ' : '') + receipt.amount, { bold: true, width: chars >= WIDE_CHARS ? 2 : 1, height: 2 });
        receipt.footers.forEach((text) => add(text));

        return result;
    };

    /** ESC/POS bytes for the paper (printer layout) the receipt is printed on. */
    const escpos = (receipt, paper) => {
        const bytes = [0x1b, 0x40];
        /** ESC d n: prints and feeds n blank lines. */
        const feed = (count) => count > 0 && bytes.push(0x1b, 0x64, count);

        feed(spacing(paper.feed_top, 255));
        lines(receipt, paper.chars_per_line).forEach((line) => {
            bytes.push(0x1b, 0x61, line.center ? 1 : 0);
            bytes.push(0x1b, 0x45, line.bold ? 1 : 0);
            bytes.push(0x1d, 0x21, ((line.width - 1) << 4) | (line.height - 1));
            bytes.push(0x1d, 0x42, line.reverse ? 1 : 0);
            bytes.push(...[...line.text].map((ch) => ch.charCodeAt(0)), 0x0a);
        });
        feed(spacing(paper.feed_bottom, 255));

        if (paper.auto_cut) {
            bytes.push(0x1d, 0x56, 0x42, 0x00); // feed to the cutter, partial cut
        }

        return new Uint8Array(bytes);
    };

    const esc = (value) => value.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    /** The same lines for the browser's print dialog; same markup as resources/views/receipts/ticket.blade.php. */
    const html = (receipt, paper) => {
        const [top, right, bottom, left] = ['padding_top', 'padding_right', 'padding_bottom', 'padding_left'].map((key) => spacing(paper[key], 20));
        const charWidth = Math.min(1.5, (paper.paper_width - left - right) / paper.chars_per_line);
        const classes = (line) => [
            'receipt__line',
            line.center && 'is-center',
            line.bold && 'is-bold',
            line.reverse && 'is-reverse',
        ].filter(Boolean).join(' ');

        return `<div class="receipt" style="--paper: ${paper.paper_width}mm; --padding: ${top}mm 0 ${bottom}mm; --char: ${charWidth}mm; --chars: ${paper.chars_per_line}">`
            + lines(receipt, paper.chars_per_line).map((line) => `<div class="${classes(line)}" style="--w: ${line.width}; --h: ${line.height}"><span>${esc(line.text)}</span></div>`).join('')
            + '</div>';
    };

    scope.TollReceipt = Object.freeze({ englishName, fromTicket, lines, escpos, html });
})(self);
