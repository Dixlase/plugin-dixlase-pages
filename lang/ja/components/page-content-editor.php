<?php

/**
 * This file is part of Dixlase Pages.
 *
 * Copyright (C) 2026 exc-D inc. and Dixlase contributors
 * https://exc-d.com
 *
 * Dixlase Pages is dual-licensed. You may use this file under either:
 *
 *   (a) the GNU General Public License version 3 or later, as published
 *       by the Free Software Foundation; or
 *
 *   (b) a commercial license agreement obtained from exc-D inc.
 *
 * Unless you have entered into a commercial license agreement, this
 * file is governed by the GPL terms below.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

return [
    'publish_section' => '公開設定',
    'title' => 'タイトル',
    'title_placeholder' => 'ページタイトルを入力',
    'slug' => 'スラッグ',
    'slug_help' => 'URLに使用される識別子。半角英数字とハイフンのみ。空欄の場合はタイトルから自動生成されます。',
    'status' => 'ステータス',
    'published_at' => '公開日時',
    'published_at_help' => '予約公開する日時を設定します。',
    'sidebar_open' => '設定サイドバーを開く',
    'sidebar_close' => '設定サイドバーを閉じる',
    'editor_type_help' => 'エディタータイプは新規作成時のみ選択でき、保存後は変更できません。',
    'public_url_label' => '公開先',
    'planned_url_label' => '公開予定の URL',
    'url_from_title' => 'スラッグが空のときは、保存したときにタイトルから作ります。',
    'url_changes_on_save' => '保存すると、このページの URL が変わります。',
    'public_url_open' => 'ページを新しいタブで開く',
    'public_url_copy' => 'URL をコピー',
    'public_url_copied' => 'コピーしました',
    'preview' => 'プレビュー',
    'preview_help' => '現在の内容を保存前に新しいウィンドウでプレビューします。',
    'tab_content' => 'コンテンツ',
    'tab_css' => 'CSS',
    'tab_js' => 'JavaScript',
    'css_placeholder' => 'このページ用のカスタムCSSを入力...',
    'js_placeholder' => 'このページ用のカスタムJavaScriptを入力...',
    'lang' => '言語',
    'lang_help' => 'このページの言語。',
    'lang_edit_help' => 'このページのソース言語です。変更すると /{locale}/page/... のどのロケールでこの行が表示されるかが変わり、旧言語に紐付いていた翻訳オーバーレイが取り残される可能性があります。',
    'simple_mode_notice' => '簡単モードでは一部の設定が自動的に構成されます。すべての設定をカスタマイズするには詳細モードに切り替えてください。',
    'advanced_editor_notice' => 'このページは上級者向けのエディタタイプを使用しています。引き続き編集できますが、簡単モードでの新規ページはGUIとMarkdownエディタのみに制限されます。',
    'slug_auto_generated' => 'スラッグはタイトルから自動生成されます。',
    'meta_section' => 'ページの情報',
    'meta_locked_help' => 'エディタ形式・言語・保存形式は初回作成時のみ選択できます。変更するには新規ページを作り直してください。',
    'revisions_section' => 'リビジョン',
    'slug_section' => 'スラッグ・親ページ',
    'summary_scheduled' => '予約: :date',
    'summary_set' => '設定済み',
    'summary_none' => 'なし',
    'seo_section' => 'SEO 設定',
    'revisions_button' => 'リビジョン履歴',
    'revisions_help' => '保存履歴を確認し、過去のバージョンへ復元できます。',
];
