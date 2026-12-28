document.addEventListener('click', function (event) {
    document.querySelectorAll('.top-popover[open]').forEach(function (popover) {
        if (!popover.contains(event.target)) {
            popover.removeAttribute('open');
        }
    });
});

document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
        document.querySelectorAll('.top-popover[open]').forEach(function (popover) {
            popover.removeAttribute('open');
        });
    }
});

var draggedKanbanCard = null;

document.addEventListener('dragstart', function (event) {
    var card = event.target.closest('.kanban-card[draggable="true"]');
    if (!card || event.target.closest('a, button, input, select')) {
        return;
    }
    draggedKanbanCard = card;
    card.classList.add('dragging');
    event.dataTransfer.effectAllowed = 'move';
});

document.addEventListener('dragend', function () {
    if (draggedKanbanCard) {
        draggedKanbanCard.classList.remove('dragging');
        draggedKanbanCard = null;
    }
    document.querySelectorAll('.kanban-column.drag-over').forEach(function (column) {
        column.classList.remove('drag-over');
    });
});

document.addEventListener('dragover', function (event) {
    var column = event.target.closest('.kanban-column');
    if (column && draggedKanbanCard) {
        event.preventDefault();
        column.classList.add('drag-over');
        event.dataTransfer.dropEffect = 'move';
    }
});

document.addEventListener('dragleave', function (event) {
    var column = event.target.closest('.kanban-column');
    if (column && !column.contains(event.relatedTarget)) {
        column.classList.remove('drag-over');
    }
});

document.addEventListener('drop', function (event) {
    var column = event.target.closest('.kanban-column');
    if (!column || !draggedKanbanCard) {
        return;
    }
    event.preventDefault();
    var statusSelect = draggedKanbanCard.querySelector('.kanban-move-form select');
    var targetStatus = column.dataset.status;
    if (!statusSelect || !targetStatus || statusSelect.value === targetStatus) {
        return;
    }
    statusSelect.value = targetStatus;
    statusSelect.form.requestSubmit();
});
