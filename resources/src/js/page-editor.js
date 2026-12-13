/**
 * This file is part of Dixlase Pages.
 *
 * Copyright (C) 2026 exc-D inc.
 * Website: https://exc-d.com
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Page editor Alpine.js component: the page form's own state around core's
 * shared content editor, which draws the editor and the live preview.
 */

document.addEventListener('alpine:init', () => {
    // The page's own state: slug, storage and editor type, and the file
    // path derived from them. The URL, the publish settings and the source
    // language are core's shared parts with their own state. The editor itself (type cards, field, CSS / JS
    // tabs, live preview) is core's shared <x-form-content-editor>, which
    // reports its editor type through the editor-type-changed event.
    // The initial state comes from the root element's
    // data-page-editor-config attribute (JSON), read in init(), so the
    // x-data directive carries no object literal.
    Alpine.data('pageEditor', () => ({
        storageType: 'database',
        editorType: 'html',
        identifier: '',
        // The slug field (x-model), for the file path of a file-stored page
        slug: '',
        isEditMode: false,
        fileStorageBasePath: '',
        isSimpleMode: false,
        isAdvancedEditor: false,

        configure(config) {
            this.storageType = config.storageType || 'database';
            this.editorType = config.editorType || 'html';
            this.identifier = config.identifier || '';
            this.slug = config.slug || '';
            this.isEditMode = config.isEditMode || false;
            this.fileStorageBasePath = config.fileStorageBasePath || '';
            this.isSimpleMode = config.isSimpleMode || false;
            this.isAdvancedEditor = config.isAdvancedEditor || false;
        },

        readConfig() {
            try {
                return JSON.parse(this.$el.dataset.pageEditorConfig || '{}') || {};
            } catch {
                return {};
            }
        },

        init() {
            this.configure(this.readConfig());

            // Tell the layout the page has a right sidebar.
            this.$dispatch('right-sidebar-active');

            // On create, open the right sidebar on phones and tablets too.
            if (!this.isEditMode) {
                window.dispatchEvent(new CustomEvent('right-sidebar-force-open'));
            }

            this._onEditorType = (event) => {
                if (event.detail?.editorType) {
                    this.editorType = event.detail.editorType;
                }
            };
            window.addEventListener('editor-type-changed', this._onEditorType);

            // The storage select sits in the sidebar; the shared editor
            // carries the storage type in the form too, so it follows.
            this.$watch('storageType', (value) => {
                window.dispatchEvent(new CustomEvent('content-editor-set-storage', { detail: { storageType: value } }));
            });
        },

        destroy() {
            window.removeEventListener('editor-type-changed', this._onEditorType);
        },

        /**
         * Whether the page is stored as a file.
         */
        get isFileStorage() {
            return this.storageType === 'file';
        },

        /**
         * Whether the page uses the HTML editor.
         */
        get isHtmlEditor() {
            return this.editorType === 'html';
        },

        /**
         * Path of the page's body file when it is stored as files.
         */
        get filePath() {
            if (!this.isFileStorage || !this.slug) {
                return '';
            }
            const extensions = {
                'blade': 'blade.php',
                'markdown': 'md',
                'html': 'html',
                'gui': 'json',
            };
            const ext = extensions[this.editorType] || 'txt';
            return `${this.fileStorageBasePath}/${this.slug}.${ext}`;
        },

        /**
         * Whether the page keeps a CSS file: HTML and Markdown pages carry
         * their own CSS (ScriptAuthoringPolicy::carriesCustomCss()).
         */
        get hasCssFile() {
            return this.filePath !== '' && (this.editorType === 'html' || this.editorType === 'markdown');
        },

        get cssFilePath() {
            return this.hasCssFile ? `${this.fileStorageBasePath}/${this.slug}.css` : '';
        },

        /**
         * Whether the page keeps a JavaScript file: only HTML pages carry
         * their own JavaScript (ScriptAuthoringPolicy::carriesCustomJs()).
         */
        get hasJsFile() {
            return this.filePath !== '' && this.editorType === 'html';
        },

        get jsFilePath() {
            return this.hasJsFile ? `${this.fileStorageBasePath}/${this.slug}.js` : '';
        },
    }));
});
