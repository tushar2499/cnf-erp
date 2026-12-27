@push('scripts')
    <script>
        (() => {
            const modal = document.getElementById('changeNumberModal');
            const form = modal.querySelector('form');
            const input = form.elements.number;
            const error = form.querySelector('.invalid-feedback');
            const save = form.querySelector('[type="submit"]');
            const spinner = save.querySelector('.spinner-border');
            const current = modal.querySelector('[data-current-number]');
            const failed = 'The number could not be changed.';

            const showError = (message) => {
                error.textContent = message;
                input.classList.toggle('is-invalid', message !== '');
                if (message) input.focus();
            };

            // Replaces the number in the page's text, also inside a partial job's number, but not inside a longer one.
            const rename = (from, to) => {
                const pattern = new RegExp('(?<![A-Za-z0-9_])' + from.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '(?![A-Za-z0-9])', 'g');
                const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);

                while (walker.nextNode()) {
                    const node = walker.currentNode;
                    const text = node.nodeValue.replace(pattern, to);
                    if (text !== node.nodeValue) node.nodeValue = text;
                }

                document.title = document.title.replace(pattern, to);
            };

            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                showError('');
                save.disabled = true;
                spinner.classList.remove('d-none');

                try {
                    const response = await fetch(form.action, {
                        method: 'POST',
                        body: new FormData(form),
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const data = await response.json().catch(() => ({}));

                    if (!response.ok) {
                        showError(data.errors?.number?.[0] || data.message || failed);
                        return;
                    }

                    rename(current.textContent.trim(), data.number);
                    input.defaultValue = data.number;
                    bootstrap.Modal.getOrCreateInstance(modal).hide();
                    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: data.message, showConfirmButton: false, timer: 4000 });
                } catch {
                    showError(failed + ' Check the connection and try again.');
                } finally {
                    save.disabled = false;
                    spinner.classList.add('d-none');
                }
            });

            modal.addEventListener('shown.bs.modal', () => input.focus());
            modal.addEventListener('hidden.bs.modal', () => {
                form.reset();
                showError('');
            });
        })();
    </script>
@endpush
