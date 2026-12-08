(() => {
    'use strict';

    const root = document.querySelector('.pm');
    if (!root) {
        return;
    }

    // As datas só aparecem em "Escolher datas".
    const period = root.querySelector('[data-pm-period]');
    period?.addEventListener('change', () => {
        for (const field of root.querySelectorAll('[data-pm-custom]')) {
            field.hidden = period.value !== 'livre';
        }
    });

    // Pontas das pilhas: só a parte de cima é arredondada.
    for (const column of root.querySelectorAll('.is-stacked .pm-column')) {
        const parts = column.querySelectorAll('i:not([hidden])');
        parts[0]?.classList.add('is-first');
        parts[parts.length - 1]?.classList.add('is-last');
    }

    // Dica com todas as séries da coluna, no mouse e no teclado.
    const tip = document.createElement('div');
    tip.className = 'pm-tip';
    tip.hidden = true;
    root.append(tip);

    const element = (tag, text = '', className = '') => Object.assign(document.createElement(tag), { textContent: text, className });

    const show = (column) => {
        const rows = [...column.querySelectorAll('i')].map((mark) => {
            const row = element('div');
            row.append(element('i', '', mark.classList[0]), element('strong', mark.dataset.value), element('span', mark.dataset.label));
            return row;
        });
        tip.replaceChildren(element('p', column.dataset.title), ...rows);
        tip.hidden = false;
        const box = column.getBoundingClientRect();
        const left = box.left + box.width / 2 - tip.offsetWidth / 2;
        tip.style.left = `${Math.max(8, Math.min(left, innerWidth - tip.offsetWidth - 8))}px`;
        tip.style.top = `${Math.max(8, box.top - tip.offsetHeight - 8)}px`;
    };
    const hide = () => { tip.hidden = true; };

    for (const column of root.querySelectorAll('.pm-column')) {
        column.addEventListener('pointerenter', () => show(column));
        column.addEventListener('focus', () => show(column));
        column.addEventListener('pointerleave', hide);
        column.addEventListener('blur', hide);
    }
    addEventListener('scroll', hide, { passive: true, capture: true });

    // Ordenação da tabela: o primeiro clique traz os maiores números ou a ordem alfabética.
    for (const table of root.querySelectorAll('[data-pm-sort]')) {
        const headers = [...table.tHead.rows[0].cells];
        table.tHead.addEventListener('click', (event) => {
            const header = event.target.closest('button')?.closest('th');
            if (!header) {
                return;
            }
            const index = headers.indexOf(header);
            const first = index === 0 ? 'ascending' : 'descending';
            const order = header.ariaSort === first ? (first === 'ascending' ? 'descending' : 'ascending') : first;
            headers.forEach((other) => other.removeAttribute('aria-sort'));
            header.setAttribute('aria-sort', order);

            const sign = order === 'ascending' ? 1 : -1;
            const value = (row) => row.cells[index].dataset.sort;
            const compare = index === 0
                ? (a, b) => value(a).localeCompare(value(b), 'pt-BR', { numeric: true })
                : (a, b) => value(a) - value(b);
            const body = table.tBodies[0];
            body.append(...[...body.rows].sort((a, b) => sign * compare(a, b)));
        });
    }
})();
