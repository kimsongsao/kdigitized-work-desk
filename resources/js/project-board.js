/**
 * Project board: drag task cards within and between status columns, then save the new order of the target column.
 * Without JavaScript every card still has a "Move to" menu.
 */
const board = document.querySelector('[data-board]');

if (board) {
    let dragged = null;
    let sourceColumn = null;
    let originalNext = null;
    let dropped = false;

    const columnOf = (element) => element.closest('[data-column]');

    const cardAfter = (column, y) => {
        const cards = [...column.querySelectorAll('.task-card:not(.is-dragging)')];

        return cards.reduce(
            (closest, card) => {
                const box = card.getBoundingClientRect();
                const offset = y - box.top - box.height / 2;

                return offset < 0 && offset > closest.offset ? { offset, card } : closest;
            },
            { offset: Number.NEGATIVE_INFINITY, card: null },
        ).card;
    };

    const refreshCounts = () => {
        board.querySelectorAll('.task-board-column').forEach((section) => {
            const cards = [...section.querySelectorAll('.task-card')];
            const points = cards.reduce((total, card) => total + Number(card.dataset.points || 0), 0);
            const pointsLabel = section.querySelector('[data-column-points]');

            const hours = cards.reduce((total, card) => total + Number(card.dataset.hours || 0), 0);
            const hoursLabel = section.querySelector('[data-column-hours]');

            section.querySelector('[data-column-count]').textContent = cards.length;
            pointsLabel.hidden = points === 0;
            pointsLabel.textContent = pointsLabel.textContent.replace(/^\d+/, points);
            hoursLabel.hidden = hours === 0;
            hoursLabel.textContent = hoursLabel.textContent.replace(/^[\d.]+/, Math.round(hours * 100) / 100);
        });
    };

    const save = async (column) => {
        const response = await fetch(board.dataset.updateUrl, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': board.dataset.csrf,
            },
            body: JSON.stringify({
                status: column.dataset.column,
                tasks: [...column.querySelectorAll('.task-card')].map((card) => Number(card.dataset.taskId)),
            }),
        });

        if (!response.ok) {
            throw new Error(`Board update failed with status ${response.status}`);
        }
    };

    board.addEventListener('dragstart', (event) => {
        const card = event.target.closest?.('.task-card');
        if (!card) {
            return;
        }

        dragged = card;
        sourceColumn = columnOf(card);
        originalNext = card.nextElementSibling;
        dropped = false;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', card.dataset.taskId);
        window.requestAnimationFrame(() => card.classList.add('is-dragging'));
    });

    board.addEventListener('dragover', (event) => {
        const column = dragged && columnOf(event.target);
        if (!column) {
            return;
        }

        event.preventDefault();
        board.querySelectorAll('.is-drop-target').forEach((element) => element.classList.remove('is-drop-target'));
        column.classList.add('is-drop-target');

        const after = cardAfter(column, event.clientY);
        if (after) {
            column.insertBefore(dragged, after);
        } else {
            column.insertBefore(dragged, column.querySelector('.task-board-empty, .task-board-no-match'));
        }
    });

    board.addEventListener('drop', async (event) => {
        const column = dragged && columnOf(event.target);
        if (!column) {
            return;
        }

        event.preventDefault();
        dropped = true;
        const card = dragged;
        card.classList.toggle('task-card-done', column.dataset.column === 'done');
        refreshCounts();

        try {
            await save(column);
        } catch {
            window.alert(board.dataset.error);
            window.location.reload();
        }
    });

    board.addEventListener('dragend', () => {
        dragged?.classList.remove('is-dragging');
        board.querySelectorAll('.is-drop-target').forEach((element) => element.classList.remove('is-drop-target'));

        if (dragged && !dropped) {
            sourceColumn.insertBefore(dragged, originalNext);
            refreshCounts();
        }

        dragged = null;
        sourceColumn = null;
        originalNext = null;
    });
}

/**
 * Instant search: hide the cards whose title and assignee don't match what is typed. Press "/" to jump to the box.
 */
const search = document.querySelector('[data-board-search]');
const boardRoot = document.querySelector('[data-board-root]');

if (search && boardRoot) {
    const filter = () => {
        const terms = search.value.trim().toLowerCase().split(/\s+/).filter(Boolean);

        boardRoot.querySelectorAll('[data-column]').forEach((column) => {
            const cards = [...column.querySelectorAll('.task-card')];
            let visible = 0;

            cards.forEach((card) => {
                const matches = terms.every((term) => card.dataset.search.includes(term));
                card.hidden = !matches;
                visible += matches ? 1 : 0;
            });

            column.querySelector('.task-board-no-match').hidden = terms.length === 0 || cards.length === 0 || visible > 0;
        });
    };

    search.addEventListener('input', filter);
    search.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            search.value = '';
            filter();
        } else if (event.key === 'Enter') {
            event.preventDefault();
        }
    });

    // The filter form submits on change; typing in the search box must not reload the page.
    search.addEventListener('change', (event) => event.stopPropagation());

    document.addEventListener('keydown', (event) => {
        if (event.key === '/' && !event.target.closest('input, textarea, select, [contenteditable]')) {
            event.preventDefault();
            search.focus();
        }
    });
}
