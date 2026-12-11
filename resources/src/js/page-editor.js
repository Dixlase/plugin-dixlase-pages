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
    // The page's own state: slug, parent, status, storage and the derived
    // URL and file path. The editor itself (type cards, field, CSS / JS
    // tabs, live preview) is core's shared <x-form-content-editor>, which
    // reports its editor type through the editor-type-changed event.
    // The initial state comes from the root element's
    // data-page-editor-config attribute (JSON), read in init(), so the
    // x-data directive carries no object literal.
    Alpine.data('pageEditor', () => ({
        storageType: 'database',
        editorType: 'html',
        identifier: '',
        status: 'draft',
        slug: '',
        publishedAt: '',
        slugBaseUrl: '',
        // Selected parent page id ('' or null = top-level). Bound to the
        // parent_id <select> via x-model so the URL preview updates live.
        parentId: '',
        // Map of [parent_id => "ancestor-slug/.../parent-slug"] used by
        // the pageUrl getter to prepend the parent path.
        parentPaths: {},
        isEditMode: false,
        // The saved page's slug and parent, and whether it is on the site
        // now. The URL under the preview button can be opened only while
        // the form still names that address (#142).
        savedSlug: '',
        savedParentId: '',
        visible: false,
        urlCopied: false,
        _urlCopiedTimer: null,
        fileStorageBasePath: '',
        lang: '',
        isSimpleMode: false,
        isAdvancedEditor: false,

        configure(config) {
            this.storageType = config.storageType || 'database';
            this.editorType = config.editorType || 'html';
            this.identifier = config.identifier || '';
            this.status = config.status || 'draft';
            this.slug = config.slug || '';
            this.publishedAt = config.publishedAt || '';
            this.slugBaseUrl = config.slugBaseUrl || '';
            this.parentId = config.parentId ?? '';
            this.parentPaths = config.parentPaths || {};
            this.isEditMode = config.isEditMode || false;
            this.savedSlug = config.savedSlug || '';
            this.savedParentId = config.savedParentId ?? '';
            this.visible = config.visible || false;
            this.fileStorageBasePath = config.fileStorageBasePath || '';
            this.lang = config.lang || '';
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

            // The editor's preview renders the body; the title travels
            // from the sidebar field, now and whenever the frame reloads.
            this._title = document.getElementById('title');
            this._onTitle = () => this.sendTitle();
            this._title?.addEventListener('input', this._onTitle);
            this._onMessage = (event) => {
                if (event.origin === window.location.origin && event.data?.type === 'dixlase-preview-ready') {
                    this.sendTitle();
                }
            };
            window.addEventListener('message', this._onMessage);
        },

        destroy() {
            window.removeEventListener('editor-type-changed', this._onEditorType);
            this._title?.removeEventListener('input', this._onTitle);
            window.removeEventListener('message', this._onMessage);
            clearTimeout(this._urlCopiedTimer);
        },

        sendTitle() {
            const iframe = document.querySelector('iframe[x-ref="previewIframe"]');
            iframe?.contentWindow?.postMessage(
                { type: 'dixlase-preview-update', action: 'updateTitle', title: this._title?.value || '' },
                window.location.origin,
            );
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
         * Path of the page's file when it is stored as a file.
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
         * The page URL preview. With a parent page chosen, the parent's
         * path (/page/parent/) comes before the page's own slug.
         */
        get pageUrl() {
            if (!this.hasUrl) {
                return '';
            }
            const slug = encodeURIComponent(this.slug.trim());
            const parentPath = this.parentId
                ? (this.parentPaths[this.parentId] || '')
                : '';
            return parentPath
                ? `${this.slugBaseUrl}${parentPath}/${slug}`
                : `${this.slugBaseUrl}${slug}`;
        },

        /**
         * Whether there is a URL to show. With no slug, one is made from
         * the title when the page is saved, which cannot be predicted here.
         */
        get hasUrl() {
            return (this.slug || '').trim() !== '';
        },

        /**
         * Whether the form still names the saved page's address.
         */
        get isUrlSaved() {
            return (this.slug || '').trim() === this.savedSlug
                && String(this.parentId ?? '') === String(this.savedParentId ?? '');
        },

        /**
         * Whether the URL answers now: the page is on the site and its slug
         * and parent are unchanged. Any other URL answers 404 until saved.
         */
        get canOpenUrl() {
            return this.visible && this.hasUrl && this.isUrlSaved;
        },

        /**
         * The open link's href, or none while it cannot be opened.
         */
        get openUrl() {
            return this.canOpenUrl ? this.pageUrl : null;
        },

        /**
         * Whether saving would move a page that is on the site.
         */
        get urlChangesOnSave() {
            return this.visible && this.hasUrl && !this.isUrlSaved;
        },

        /**
         * Copy the URL and show a check mark for a moment. Outside a secure
         * context the Clipboard API is missing, so a hidden textarea is used.
         */
        async copyPageUrl() {
            const url = this.pageUrl;
            if (url === '') {
                return;
            }
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(url);
                } else {
                    this.copyWithTextarea(url);
                }
                this.urlCopied = true;
                clearTimeout(this._urlCopiedTimer);
                this._urlCopiedTimer = setTimeout(() => {
                    this.urlCopied = false;
                }, 2000);
            } catch (error) {
                console.warn('[DixlasePages] copying the URL failed', error);
            }
        },

        copyWithTextarea(text) {
            const textarea = document.createElement('textarea');
            textarea.value = text;
            textarea.setAttribute('readonly', '');
            textarea.style.position = 'fixed';
            textarea.style.opacity = '0';
            document.body.appendChild(textarea);
            textarea.select();
            const ok = document.execCommand('copy');
            textarea.remove();
            if (!ok) {
                throw new Error('execCommand("copy") was refused');
            }
        },
    }));
});
