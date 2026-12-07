@once
    @push('scripts')
        <script>
            document.addEventListener('livewire:init', () => {
                const attachMentionAutocomplete = (editor) => {
                    if (!editor || editor.__nerdikMentions) {
                        return;
                    }

                    editor.__nerdikMentions = true;

                    editor.ui.registry.addAutocompleter('nerdikMentions', {
                        trigger: '@',
                        minChars: 0,
                        columns: 1,
                        fetch: (pattern) => {
                            return new Promise((resolve) => {
                                @this.call('mentionSuggestions', pattern).then((items) => {
                                    resolve(items.map((item) => ({
                                        type: 'autocompleteitem',
                                        value: item.name,
                                        text: item.name,
                                        meta: item.id,
                                    })));
                                });
                            });
                        },
                        onAction: (api, rng, value, meta) => {
                            editor.selection.setRng(rng);
                            editor.selection.deleteSelection();

                            if (String(meta).startsWith('audience:')) {
                                const key = String(meta).replace('audience:', '');
                                editor.insertContent(
                                    `<span class="mention mention-audience-${key}">${value}</span>&nbsp;`,
                                );
                            } else if (String(meta).startsWith('user:')) {
                                editor.insertContent(
                                    `<span class="mention mention-user">${value}</span>&nbsp;`,
                                );
                            } else {
                                editor.insertContent(`${value} `);
                            }

                            api.hide();
                        },
                    });
                };

                const scan = () => {
                    if (typeof tinymce === 'undefined') {
                        return;
                    }

                    (tinymce.editors || []).forEach(attachMentionAutocomplete);
                };

                document.addEventListener('focusin', () => window.setTimeout(scan, 400));
                Livewire.hook('morph.updated', () => window.setTimeout(scan, 400));
            });
        </script>
    @endpush
@endonce