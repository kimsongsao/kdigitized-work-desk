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
            section.querySelector('[data-column-count]').textContent = section.querySelectorAll('.task-card').length;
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
            column.insertBefore(dragged, column.querySelector('.task-board-empty'));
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
