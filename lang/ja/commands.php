<?php

/**
 * This file is part of Dixlase Pages.
 *
 * Copyright (C) 2026 exc-D inc. and Dixlase contributors
 * https://exc-d.com
 *
 * Dixlase Pages is dual-licensed. You may use this file under either:
 *
 *   (a) the GNU General Public License version 3, as published
 *       by the Free Software Foundation; or
 *
 *   (b) a commercial license agreement obtained from exc-D inc.
 *
 * Unless you have entered into a commercial license agreement, this
 * file is governed by the GPL terms below.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3 of the License.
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
    'member' => [
        'required' => '操作するメンバーを --as で指定してください（ID、メールアドレス、アカウント名のどれか）。',
        'ambiguous' => '「:identifier」は、あるメンバーの ID で、別のメンバーのアカウント名でもあります。メールアドレスで指定してください。',
        'not_found' => 'ID、メールアドレス、アカウント名が「:identifier」のメンバーがいません。',
        'inactive' => 'メンバー「:identifier」は有効ではありません。',
        'not_allowed' => 'メンバー「:identifier」は固定ページを編集できません。編集者以上のロールが必要です。',
    ],

    'page' => [
        'not_found' => 'パスまたは ID が「:identifier」のページがありません。',
        'ambiguous' => '「:identifier」は、あるページのパスで、別のページの ID でもあります。親を含めたパスか、もう一方の値で指定してください。',
    ],

    'import' => [
        'not_local' => 'このサイトはローカルではありません（APP_ENV は「:env」）。取り込みはこのサイトのデータベースに書き込みます。確認なしで動かすには --force を付けてください。',
        'invalid_storage' => '--storage は次のどれかにしてください: :types（指定は「:storage」）。',
        'file_not_found' => '読み込めるファイルではありません: :path',
        'no_page_files' => 'ディレクトリ :path に .md と .html のファイルがありません',
        'front_matter_unclosed' => 'フロントマターが「---」で始まっていますが、閉じる「---」の行がありません。',
        'front_matter_line' => 'フロントマターの :line 行目を読めません: :text',
        'front_matter_duplicate' => 'フロントマターの :line 行目で、キー「:key」が重複しています。',
        'unknown_key' => 'フロントマターのキー「:key」は使えません。使えるキー: :keys',
        'not_text' => '「:key」はリストではなく、1 つの値にしてください。',
        'parent_not_found' => '「parent」に書いたパスまたは ID「:parent」のページがありません。',
        'parent_ambiguous' => '「parent: :parent」は、あるページのパスで、別のページの ID でもあります。親ページのパスを、上から全部書いてください。',
        'invalid_editor' => '「editor」は次のどれかにしてください: :editors（指定は「:editor」）。',
        'html_not_allowed_new' => 'HTML のページを作れるのは、詳細モードで、スクリプトを書ける人（管理者以上）だけです。Markdown で書いてください。',
        'editor_not_importable' => 'ページ「:path」は :editor エディターのページで、ファイルから更新できる本文の形がありません。ファイルから更新できるのは、Markdown と HTML のページだけです。',
        'editor_fixed' => 'ページ「:path」は :editor で書かれています。保存したページのエディターは変えられないため、「editor: :named」には従えません。「editor」を書かないか、:editor にしてください。',
        'html_not_allowed' => 'ページ「:path」は HTML のページで、スクリプトを書ける人（管理者以上）しか変更できません。',
        'custom_js_html_only' => '「custom_js」は HTML のページだけで使えます。Markdown のページはスクリプトを動かしません。',
        'custom_css_not_carried' => '「custom_css」は :editor エディターでは使えません。',
        'custom_assets_not_allowed' => ':keys を設定できるのは、スクリプトを書ける人（管理者以上）だけです。',
        'asset_must_be_local' => ':key には、ページのファイルから見たローカルのファイルのパスを書いてください。',
        'asset_not_found' => ':key: ファイルが見つかりません: :path',
        'live_page' => 'ページ「:path」は公開中か予約中で、このメンバーのロールでは公開できないため、変更できません。',
        'draft_live_page' => 'ページ「:path」は公開中か予約中です。--draft を付けるとサイトから取り下げることになるため、変更しませんでした。先に管理画面で下書きに戻すか、--draft を外して取り込んでください。',
        'stale_revision' => 'ページ「:path」は、このファイルを書き出したあとに変更されています（ファイルの revision: :revision、今のページ: :current）。書き出し直してそのファイルを直すか、変更を上書きするなら --overwrite を付けてください。',
        'changed_in_admin' => 'ページ「:path」は、取り込み以外（管理画面など）で最後に保存されています。書き出してそのファイルを直すか、変更を上書きするなら --overwrite を付けてください。',
        'storage_simple_mode' => '管理画面が簡単モードのためページの保存方法を選べず、--storage=:storage には従えません。詳細モードに切り替えるか、--storage を外してください。',
        'image_not_found' => '画像が見つかりません: :path',
        'image_failed' => ':path を取り込めませんでした: :error',
        'failed' => '何も保存していません。',
        'would_create' => 'ページ「:path」を作成します。',
        'would_update' => 'ページ #:id（:path）を更新します。',
        'would_import' => ':count 件の画像を取り込みます:',
        'created' => 'ページ #:id（:path）を :status で作成しました。',
        'updated' => 'ページ #:id（:path）を更新しました。状態は :status です。',
        'status_line' => '状態: :status',
        'storage_line' => '保存方法: :storage',
        'status_lowered' => 'ファイルは :requested を指定していますが、このメンバーのロールでは公開できないため、ページは :status です。',
        'images' => '画像: 取り込み :imported 件、登録済み :reused 件。',
        'summary' => '完了: 取り込み :ok 件、失敗 :failed 件。',
        'summary_dry_run' => '確認: 取り込める :ok 件、失敗する :failed 件。',
    ],

    'export' => [
        'editor_not_exportable' => 'ページ「:path」は :editor エディターのページで、ファイルに書き出せる本文の形がありません。書き出せるのは、Markdown と HTML のページだけです。',
        'assets_omitted' => ':keys は書き出していません。ページのファイルの横にファイルとして書き出すには --output を付けてください。このファイルを取り込んでも、ページの今の値はそのまま残ります。',
        'file_exists' => ':path は既にあります。上書きするには --force を付けてください。',
        'written' => 'ページ #:id（:path）を :file に書き出しました。',
    ],

    'list' => [
        'invalid_status' => '--status は次のどれかにしてください: :statuses（指定は「:status」）。',
        'none' => 'ページがありません。',
        'none_trashed' => 'ゴミ箱にページはありません。',
        'id' => 'ID',
        'title' => 'タイトル',
        'path' => 'パス',
        'status' => '状態',
        'lang' => '言語',
        'storage' => '保存方法',
        'editor' => 'エディター',
        'updated_at' => '更新日時',
    ],
];
