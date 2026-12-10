(() => {
    const dialog = document.querySelector('#document-preview');
    if (!dialog || !dialog.showModal) return;

    const list = dialog.querySelector('[data-documents]');
    const confirm = dialog.querySelector('[data-confirm]');
    const summary = dialog.querySelector('[data-evaluation-summary]');
    const title = dialog.querySelector('#preview-title');
    const cancel = dialog.querySelector('[data-cancel]');
    const confirmed = new WeakSet();
    const urls = [];
    let pending;

    dialog.addEventListener('close', () => {
        urls.splice(0).forEach(url => URL.revokeObjectURL(url));
        list.replaceChildren();
        pending = null;
    });

    cancel.onclick = () => dialog.close();
    confirm.onclick = () => {
        const {form, submitter} = pending;
        dialog.close();
        confirmed.add(form);
        try {
            form.requestSubmit(submitter || undefined);
        } finally {
            confirmed.delete(form);
        }
    };

    document.addEventListener('submit', event => {
        const form = event.target;
        if (confirmed.has(form) || event.defaultPrevented) return;
        const files = Array.from(form.querySelectorAll('input[type=file]:enabled'))
            .flatMap(input => Array.from(input.files, file => ({
                file,
                label: input.labels?.[0]?.textContent.trim() || input.getAttribute('aria-label') || input.name,
            })));
        const evaluation = form.hasAttribute('data-evaluation-preview');
        if (!files.length && !evaluation) return;

        event.preventDefault();
        pending = {form, submitter: event.submitter};
        title.textContent = evaluation ? 'Revisa los resultados antes de enviarlos al autor' : 'Revisa los archivos antes de enviar';
        confirm.textContent = evaluation ? 'Enviar resultados al autor' : 'Confirmar envío';
        summary.hidden = !evaluation && !form.dataset.documentReminder;
        summary.replaceChildren();
        if (form.dataset.documentReminder) summary.append(documentReminder(form));
        if (evaluation) {
            const result = document.createElement('p');
            result.className = 'fw-semibold';
            result.textContent = 'Dictamen: ' + form.elements.estado.selectedOptions[0].textContent.trim();
            summary.append(evaluationNotice(form), result);
            const notice = form.querySelector('[data-decision-notice]:not([hidden])');
            if (notice) summary.append(notice.cloneNode(true));
        }
        list.replaceChildren();
        files.forEach(({file, label}) => addPreview(file, label));
        dialog.showModal();
    });

    document.querySelectorAll('[data-evaluation-preview]').forEach(form => {
        const status = form.elements.estado;
        const letters = form.querySelectorAll('[data-letter-for]');
        const notices = form.querySelectorAll('[data-decision-notice]');
        const sync = () => {
            letters.forEach(letter => {
                const show = status.value === letter.dataset.letterFor;
                letter.disabled = !show;
                letter.required = show;
                letter.closest('label').hidden = !show;
            });
            notices.forEach(notice => { notice.hidden = status.value !== notice.dataset.decisionNotice; });
        };
        status.addEventListener('change', sync);
        sync();
    });

    function documentReminder(form) {
        const notice = document.createElement('p');
        notice.className = 'alert alert-warning mt-2';
        notice.textContent = form.dataset.documentReminder;
        return notice;
    }

    function evaluationNotice(form) {
        const notice = document.createElement('div');
        notice.className = 'alert alert-warning mt-2';
        const warning = document.createElement('strong');
        warning.textContent = 'Asegúrese de que el archivo corresponde al trabajo evaluado.';
        const article = document.createElement('p');
        article.className = 'mb-0';
        article.textContent = form.dataset.articleTitle;
        notice.append(warning, article);
        return notice;
    }

    document.querySelectorAll('[data-inline-file-preview]').forEach(input => {
        const container = document.getElementById(input.dataset.inlineFilePreview);
        const inlineUrls = [];
        input.addEventListener('change', () => {
            inlineUrls.splice(0).forEach(url => URL.revokeObjectURL(url));
            container.replaceChildren();
            if (input.files.length && input.form.hasAttribute('data-evaluation-preview')) {
                container.append(evaluationNotice(input.form));
            } else if (input.files.length && input.form.dataset.documentReminder) {
                container.append(documentReminder(input.form));
            }
            Array.from(input.files).forEach(file => addPreview(file, 'Archivo seleccionado', container, inlineUrls));
        });
    });

    function addPreview(file, label, target = list, objectUrls = urls) {
        const section = document.createElement('section');
        section.className = 'border rounded p-3 mb-3';
        const heading = document.createElement('h3');
        heading.className = 'h6';
        heading.textContent = label + ' · ' + file.name;

        const link = document.createElement('a');
        link.href = URL.createObjectURL(file);
        objectUrls.push(link.href);
        link.target = '_blank';
        link.rel = 'noopener';
        link.className = 'd-inline-flex align-items-center gap-2';
        link.setAttribute('aria-label', 'Ver archivo: ' + file.name);
        const icon = document.createElement('span');
        icon.setAttribute('aria-hidden', 'true');
        icon.textContent = '📄';
        link.append(icon, 'Ver archivo');
        section.append(heading, link);
        target.append(section);

        const extension = file.name.split('.').pop().toLowerCase();
        if (extension === 'pdf') {
            const frame = document.createElement('iframe');
            frame.src = link.href;
            frame.title = 'Vista previa de ' + file.name;
            frame.className = 'd-block w-100 border mt-2';
            frame.height = 400;
            section.append(frame);
        } else if (['docx', 'xml'].includes(extension)) {
            const content = document.createElement('pre');
            content.className = 'mt-2 p-2 border rounded text-wrap';
            content.style.maxHeight = '24rem';
            content.style.overflow = 'auto';
            content.textContent = 'Cargando vista previa…';
            section.append(content);
            const preview = extension === 'xml'
                ? file.text()
                : file.arrayBuffer().then(arrayBuffer => window.mammoth.extractRawText({arrayBuffer})).then(result => result.value);
            preview.then(value => {
                content.textContent = value.trim() || 'Sin texto visible. Usa «Ver archivo» para abrir el original.';
            }).catch(() => {
                content.textContent = 'La vista previa no está disponible. Usa «Ver archivo» para abrir el original.';
            });
        } else {
            const note = document.createElement('p');
            note.className = 'mt-2 mb-0';
            note.textContent = 'Usa «Ver archivo» para revisar el original.';
            section.append(note);
        }
    }
})();
