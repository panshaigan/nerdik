@php
    $wireModelName = $attributes->whereStartsWith('wire:model')->first();
    $resolvedUuid = $uuid.$wireModelName;
    $resolvedErrorField = $errorField ?? $wireModelName;
    $resolvedEditorId = $id ?? $resolvedUuid;
@endphp

<div>
    <fieldset class="fieldset py-0">
        @if ($label)
            <legend class="fieldset-legend mb-0.5">
                {{ $label }}

                @if ($attributes->get('required'))
                    <span class="text-error">*</span>
                @endif

                @if ($popover)
                    <x-mary-popover offset="5" position="top-start">
                        <x-slot:trigger class="{{ $popoverTriggerClass }}">
                            <x-mary-icon :name="$popoverIcon" class="w-4 h-4 opacity-40 mb-0.5" />
                        </x-slot:trigger>
                        <x-slot:content class="{{ $popoverContentClass }}">
                            {{ $popover }}
                        </x-slot:content>
                    </x-mary-popover>
                @endif
            </legend>
        @endif

        <div
            wire:ignore
            wire:key="tinymce-host-{{ $resolvedEditorId }}"
            data-tinymce-editor-host="{{ $resolvedEditorId }}"
            x-data="{
                editorId: @js($resolvedEditorId),
                value: @entangle($attributes->wire('model')),
                uploadUrl: '{{ $uploadUrl }}?disk={{ $disk }}&folder={{ $folder }}&_token={{ csrf_token() }}',
                visibilityObserver: null,
                destroyTinyMce() {
                    if (typeof tinymce === 'undefined') {
                        return;
                    }

                    const editor = tinymce.get(this.editorId);
                    if (editor) {
                        try {
                            editor.remove();
                        } catch (e) {
                            console.warn('TinyMCE remove', e);
                        }
                    }

                    this.cleanupDetachedEditorDom();
                },
                cleanupDetachedEditorDom() {
                    if (typeof tinymce === 'undefined') {
                        return;
                    }

                    const target = this.$refs.tinymce;
                    const scope = target?.closest('[data-ui=discussion-composer], [data-ui=discussion-panel], .fieldset') ?? this.$el;

                    scope?.querySelectorAll('.tox-tinymce').forEach((container) => {
                        const editor = (tinymce.editors || []).find((candidate) => candidate.getContainer() === container);

                        if (editor?.targetElm === target && target?.isConnected) {
                            return;
                        }

                        try {
                            editor?.remove();
                        } catch (e) {
                            console.warn('TinyMCE orphan cleanup', e);
                        }

                        container.remove();
                    });
                },
                loadTinyMceScript() {
                    if (typeof tinymce !== 'undefined') {
                        return Promise.resolve();
                    }

                    const src = 'https://cdn.jsdelivr.net/npm/tinymce@7/tinymce.min.js';

                    if (! window.__nerdikTinyMceLoading) {
                        window.__nerdikTinyMceLoading = new Promise((resolve, reject) => {
                            if (typeof tinymce !== 'undefined') {
                                resolve();

                                return;
                            }

                            const existing = [...document.scripts].find((script) => script.src === src);
                            const script = existing ?? document.createElement('script');

                            script.addEventListener('load', () => resolve(), { once: true });
                            script.addEventListener('error', () => reject(new Error('TinyMCE failed to load')), { once: true });

                            if (! existing) {
                                script.src = src;
                                script.referrerPolicy = 'origin';
                                document.head.appendChild(script);

                                return;
                            }

                            if (script.readyState === 'complete' || script.readyState === 'loaded') {
                                resolve();
                            }
                        });
                    }

                    return window.__nerdikTinyMceLoading;
                },
                mountTinyMce() {
                    const target = this.$refs.tinymce;
                    if (!target || typeof tinymce === 'undefined' || !this.composerHostVisible()) {
                        return;
                    }

                    this.cleanupDetachedEditorDom();

                    (tinymce.editors || []).forEach((editor) => {
                        if (editor.targetElm?.id !== target.id) {
                            return;
                        }

                        if (editor.targetElm !== target) {
                            try {
                                editor.remove();
                            } catch (e) {
                                console.warn('TinyMCE duplicate target cleanup', e);
                            }
                        }
                    });

                    const existing = tinymce.get(target.id);
                    if (existing?.getContainer?.()?.isConnected && existing.targetElm === target) {
                        return;
                    }

                    if (existing) {
                        try {
                            existing.remove();
                        } catch (e) {
                            console.warn('TinyMCE replace', e);
                        }
                    }

                    const isDark = document.documentElement.getAttribute('class') === 'dark';

                    tinymce.init({
                        {{ $setup() }},

                        @if ($gplLicense)
                            license_key: 'gpl',
                        @endif

                        target,
                        images_upload_url: this.uploadUrl,
                        readonly: {{ json_encode($attributes->get('readonly') || $attributes->get('disabled')) }},
                        skin: isDark ? 'oxide-dark' : 'oxide',
                        content_css: [
                            isDark ? 'dark' : 'default',
                            @if (isset($config['content_css'])) '{{ $config['content_css'] }}' @endif
                        ],

                        @if ($attributes->get('disabled'))
                            content_style: 'body { opacity: 50% }',
                        @else
                            content_style: 'img { max-width: 100%; height: auto; }',
                        @endif

                        setup: (editor) => {
                            @if ($mentions)
                                editor.ui.registry.addAutocompleter('nerdikMentions', {
                                    trigger: '@',
                                    minChars: 0,
                                    columns: 1,
                                    fetch: (pattern) => this.$wire.mentionSuggestions(pattern).then((items) => (
                                        (Array.isArray(items) ? items : []).map((item) => ({
                                            type: 'autocompleteitem',
                                            value: item.name,
                                            text: item.name,
                                            meta: item.id,
                                        }))
                                    )).catch(() => []),
                                    onAction: (api, rng, value, meta) => {
                                        editor.selection.setRng(rng);
                                        const token = String(meta ?? '');
                                        const label = editor.dom.encode(String(value ?? ''));
                                        let html = label + ' ';

                                        if (token.startsWith('audience:')) {
                                            const key = token.slice('audience:'.length).replace(/[^a-z0-9_]/g, '');
                                            html = '<span class=\'mention mention-audience-' + key + '\'>' + label + '</span>&nbsp;';
                                        } else if (token.startsWith('user:')) {
                                            html = '<span class=\'mention mention-user\'>' + label + '</span>&nbsp;';
                                        }

                                        editor.insertContent(html);
                                        api.hide();
                                    },
                                });
                            @endif

                            editor.on('keyup', () => this.value = editor.getContent());
                            editor.on('change', () => this.value = editor.getContent());
                            editor.on('undo', () => this.value = editor.getContent());
                            editor.on('redo', () => this.value = editor.getContent());
                            editor.on('init', () => editor.setContent(this.value ?? ''));
                            editor.on('OpenWindow', (e) => tinymce.activeEditor.topLevelWindow = e.dialog);

                            this.$watch('value', (newValue) => {
                                if (editor.removed || !editor.getContainer()?.isConnected) {
                                    return;
                                }

                                if (newValue !== editor.getContent()) {
                                    editor.resetContent(newValue || '');
                                }
                            });
                        },
                        file_picker_callback: (cb, value, meta) => {
                            const formData = new FormData();
                            const input = document.createElement('input');
                            input.setAttribute('type', 'file');
                            input.click();

                            tinymce.activeEditor.topLevelWindow.block('');

                            input.addEventListener('change', (e) => {
                                formData.append('file', e.target.files[0]);
                                formData.append('_token', '{{ csrf_token() }}');

                                fetch(this.uploadUrl, { method: 'POST', body: formData })
                                    .then((response) => response.json())
                                    .then((data) => cb(data.location))
                                    .catch((err) => console.error(err))
                                    .finally(() => tinymce.activeEditor.topLevelWindow.unblock());
                            });
                        }
                    });
                },
                composerHostVisible() {
                    const target = this.$refs.tinymce;
                    if (!target?.isConnected) {
                        return false;
                    }

                    const tabPanel = target.closest('[role=tabpanel]');
                    if (!tabPanel) {
                        return true;
                    }

                    return window.getComputedStyle(tabPanel).display !== 'none';
                },
                reconcileAfterMorph() {
                    if (!this.$refs.tinymce?.isConnected) {
                        this.destroyTinyMce();

                        return;
                    }

                    if (!this.composerHostVisible()) {
                        return;
                    }

                    this.loadTinyMceScript()
                        .then(() => {
                            if (typeof tinymce === 'undefined') {
                                return;
                            }

                            const editor = tinymce.get(this.editorId);
                            if (!editor || editor.targetElm !== this.$refs.tinymce || !editor.getContainer()?.isConnected) {
                                this.mountTinyMce();
                            }
                        })
                        .catch((error) => console.warn('TinyMCE reconcile load', error));
                },
                onVisibilityChanged(isVisible) {
                    if (isVisible) {
                        this.loadTinyMceScript()
                            .then(() => this.reconcileAfterMorph())
                            .catch((error) => console.warn('TinyMCE visibility load', error));

                        return;
                    }

                    this.destroyTinyMce();
                },
                registerGlobalReconcileHook() {
                    if (window.__nerdikTinyMceMorphHookRegistered) {
                        return;
                    }

                    window.__nerdikTinyMceMorphHookRegistered = true;

                    if (typeof Livewire === 'undefined' || typeof Livewire.hook !== 'function') {
                        return;
                    }

                    Livewire.hook('morphed', () => {
                        window.dispatchEvent(new CustomEvent('nerdik:tinymce-reconcile'));
                    });
                },
                observeTabVisibility() {
                    const target = this.$refs.tinymce;
                    const tabPanel = target?.closest('[role=tabpanel]');
                    if (!tabPanel) {
                        return;
                    }

                    this.visibilityObserver = new IntersectionObserver((entries) => {
                        const entry = entries[0];
                        if (!entry) {
                            return;
                        }

                        this.onVisibilityChanged(entry.isIntersecting);
                    }, { threshold: 0 });

                    this.visibilityObserver.observe(tabPanel);
                },
                init() {
                    this.registerGlobalReconcileHook();
                    this.observeTabVisibility();

                    this.$nextTick(() => {
                        if (this.composerHostVisible()) {
                            this.loadTinyMceScript()
                                .then(() => this.mountTinyMce())
                                .catch((error) => console.warn('TinyMCE load', error));
                        }
                    });
                },
            }"
            x-init="init()"
            x-on:nerdik:tinymce-reconcile.window="if ($refs.tinymce?.isConnected) { reconcileAfterMorph(); }"
            x-on:livewire:navigating.window="destroyTinyMce()"
        >
            <input id="{{ $resolvedEditorId }}" x-ref="tinymce" type="textarea" {{ $attributes->whereDoesntStartWith('wire:model') }} />
        </div>

        @if (! $omitError && $errors->has($resolvedErrorField))
            @foreach ($errors->get($resolvedErrorField) as $message)
                @foreach (Arr::wrap($message) as $line)
                    <div class="{{ $errorClass }}" x-class="text-error">{{ $line }}</div>
                    @break($firstErrorOnly)
                @endforeach
                @break($firstErrorOnly)
            @endforeach
        @endif

        @if ($hint)
            <div class="{{ $hintClass }}" x-classes="fieldset-label">{{ $hint }}</div>
        @endif
    </fieldset>
</div>