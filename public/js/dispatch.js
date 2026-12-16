(() => {
    const selectAll = document.getElementById('select-all');
    const checkboxes = () => [...document.querySelectorAll('.load-select')];

    selectAll?.addEventListener('change', () => {
        checkboxes().forEach((checkbox) => { checkbox.checked = selectAll.checked; });
    });
    document.getElementById('clear-selection')?.addEventListener('click', () => {
        checkboxes().forEach((checkbox) => { checkbox.checked = false; });
        if (selectAll) selectAll.checked = false;
    });

    document.addEventListener('change', (event) => {
        if (!event.target.matches('.load-select')) return;
        const boxes = checkboxes();
        if (selectAll) selectAll.checked = boxes.length > 0 && boxes.every((box) => box.checked);
    });

    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) event.preventDefault();
        });
    });

    const bulkForm = document.getElementById('bulk-form');
    bulkForm?.addEventListener('submit', (event) => {
        if (event.submitter?.dataset.deleteSelected === '1') {
            const selected = checkboxes().filter((box) => box.checked).length;
            if (!selected) {
                event.preventDefault();
                window.alert('Select at least one load first.');
                return;
            }
            if (!window.confirm(bulkForm.dataset.confirmDelete || 'Delete selected loads?')) event.preventDefault();
        }
        if (event.submitter?.formAction?.includes('/bulk/') && !checkboxes().some((box) => box.checked)) {
            event.preventDefault();
            window.alert('Select at least one load first.');
        }
    });

    const copyButton = document.getElementById('copy-excel');
    copyButton?.addEventListener('click', async () => {
        try {
            const response = await fetch(copyButton.dataset.copyUrl, {
                credentials: 'same-origin',
                headers: { 'Accept': 'text/plain' },
            });
            if (!response.ok) throw new Error('Could not prepare the spreadsheet rows.');
            const text = await response.text();
            await navigator.clipboard.writeText(text);
            copyButton.textContent = 'Copied filtered loads';
            window.setTimeout(() => { copyButton.textContent = 'Copy filtered rows for Excel'; }, 1600);
        } catch (error) {
            window.alert('Copy was blocked by the browser. Use Export XLSX or Export CSV instead.');
        }
    });
})();
