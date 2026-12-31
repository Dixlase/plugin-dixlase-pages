<p align="center">
  <img src=".github/assets/social-preview.png" alt="Dixlase Pages" width="640">
</p>

# Dixlase Pages

For English, see [README.md](./README.md).

Dixlase 用の固定ページ管理プラグイン。

- 設定可能な URL プレフィックス配下に階層的なページツリー
- GUI / Markdown / HTML の 3 種類のエディタ、データベース またはファイルでの保存
- ページごとのカスタム CSS / JavaScript
- 復元可能なリビジョン履歴
- 下書き / 公開 / 予約公開のステータス
- DixlaseSEO 連携による SEO メタ管理
- DixlaseMenu からの内部リンク参照に対応

## 機能

- **階層ページ** — 最大 3 階層 (`/page/parent/child`)。親削除時は子をトップレベルへ昇格。
- **エディタ** — GUI / Markdown / HTML を切り替え可能。
- **ストレージ** — ページごとに DB / ファイルから選択。管理画面の外でページのファイルを変更すると、監査ログに残り、編集画面に表示されます。そこで反映すると、サイトに出ます。ローカル環境（`APP_ENV=local`）では、保存したファイルをすぐサイトに表示する設定にもできますが、その場合も変更は反映待ちのまま残ります。
- **カスタム CSS / JS** — ページごとに独自のスタイルとスクリプトを設定可能。
- **リビジョン** — 保存ごとに自動記録、いつでも復元可能。
- **公開ワークフロー** — 下書き / 公開 / 予約公開を切り替え可能。
- **URL プレフィックス設定** — 既定 `/page/` を変更可能。
- **ロール権限** — 管理メニューごとにロール権限を設定可能。
- **連携** — DixlaseSEO で SEO メタ、DixlaseMenu で内部リンク参照に対応。

## インストール

管理画面の **ダッシュボード → プラグイン** から本プラグインを検索し、ダウンロード → 有効化します。有効化すると本プラグイン用のテーブルが自動で作成されます。

## 使い方

有効化すると管理画面のサイドバーに **ページ管理** が追加され、一覧 / 新規 / 編集 / 設定の各画面でページを操作できます。

公開 URL はプレフィックス + ページのパスで構成されます。例: `about` のページは `/page/about`、その下の `team` は `/page/about/team`。

## コマンド

ページは、コマンドで書き込み、書き出し、一覧できます。保存には管理画面と同じ決まりが当たります。公開に必要な最低ロール、HTML のページとカスタム CSS・JavaScript のスクリプトの扱い、階層の上限、ファイルで保存するページのファイル名の確認、保存ごとの履歴、監査ログです。

`--as` には、コマンドを実行するメンバーを、ID・メールアドレス・アカウント名のどれかで指定します。メンバーは有効で、編集者以上である必要があります。あるメンバーの ID で、別のメンバーのアカウント名でもある値は受け付けません。そのときはメールアドレスで指定してください。

### ファイルからページを取り込む

```bash
php artisan dls:pages:page:import page.md --as=admin@example.com
php artisan dls:pages:page:import pages/ --as=admin --dry-run
```

フロントマター（ファイルの先頭の、2 本の `---` の行で囲んだ部分）付きの Markdown（`.md`）または HTML（`.html`）のファイルから、ページを作るか更新します。

```markdown
---
title: "会社概要"
parent: company
slug: about
lang: ja
status: draft
---

ページの本文。

![オフィス](./images/office.jpg)
```

- キー: `title`、`slug`、`parent`（親ページのスラッグのパス（`company/about` など）か ID。最上位のページでは書かない）、`lang`、`status`（`draft`・`published`・`scheduled`）、`published_at`（サイトの表示タイムゾーンの日時）、`editor`（`markdown` か `html`。書かなければ `.html` のファイルは HTML のページ）、`custom_css` と `custom_js`（ページのファイルの隣のファイルのパス。`custom_js` は HTML のページだけ）、`revision`（書き出しが書くもの）。
- スラッグは同じ親の中でだけ一意なので、ページは親を含めたパスで見分けます。そのパスのページがあれば更新し、なければ作ります。ファイルに書かなかったキーは、今の値のまま残ります。ページの移動とスラッグの変更は管理画面で行ってください。
- 新しいページは、状態を書かなければ下書きになります。公開に必要な最低ロールに満たないメンバーは下書きしか保存できず、公開中・予約中のページは変更できません。
- 保存したページのエディターは変わりません。HTML のページ、カスタム CSS、カスタム JavaScript は、詳細モードで、スクリプトを書ける人（管理者以上）だけが扱えます。
- 本文のローカルの画像（`![alt](path)`、HTML の本文では `<img src="path">`）は、メディアライブラリに入れ、サイトのパスに置き換えます。誤りのあるファイルは何も保存せず、画像も入れません。
- 書き出したあとに管理画面で保存されたページは、上書きしません。書き出したファイルには `revision` が入っています。手で書いたファイルは、ページを最後に保存したのが取り込みでなければ断ります。`--overwrite` を付けると、それでも取り込みます。
- 何枚かのファイルや、ディレクトリ（その中の `.md` と `.html` のファイル）は、1 枚ずつ取り込みます。失敗した 1 枚は何も保存せず、ほかは止めません。そのときコマンドは失敗で終わります。

オプション: `--storage=file|database` は保存方法を選びます（指定しなければ、新しいページはページの設定の既定値、既存のページは今のまま）。`--draft` はすべてのページを下書きで保存し、公開中のページには触れません。`--dry-run` はファイルを確かめ、何が変わるかを表示するだけです。`--json` は結果を JSON で出します。`--force` は、`APP_ENV` が `local` でないときの確認を飛ばします。確認に「はい」と答えなかったときは、失敗で終わります。

### ページをファイルに書き出す

```bash
php artisan dls:pages:page:export company/about
php artisan dls:pages:page:export company/about --output=about.md
```

ページ（スラッグのパスか ID で指定）を、取り込みが読むファイルに書き出します。フロントマターに親のパスと `revision` が入るので、ファイルで続きを書いて、また取り込めます。`--output` がなければ標準出力に書きます。あれば、ページのカスタム CSS と JavaScript を、そのファイルの隣に同じ名前で書きます。`--force` は既にあるファイルを上書きします。ファイルで保存しているページは、作業中のファイルから書き出します。書き出せるのは、Markdown と HTML のページだけです。

### ページを一覧する

```bash
php artisan dls:pages:page:list
php artisan dls:pages:page:list --parent=company --status=published --json
```

ページの ID、タイトル、パス、状態、言語、保存方法、エディター、更新日時を、親子がわかる並び（親のあとに、その子をスラッグ順）で出します。`--status`、`--lang`、`--parent`（スラッグのパスか ID。その下のページ）で絞り込み、`--trashed` でゴミ箱のページを出し、`--json` で JSON にします。

## Capabilities

本プラグインは `plugin.json` で以下の capability を宣言しています。

- **`seo-meta`** — DixlaseSEO から SEO メタ(meta description / OGP 画像)を読み書きするための契約。
- **`linkable`** — DixlaseMenu などからページを ID 参照するための契約。階層パスと locale プレフィックス込みで URL を自動構築します。

## ライセンス

Dixlase Pages は **デュアルライセンス** で配布されています。

- **オープンソースライセンス**: [GNU General Public License v3](./LICENSE)
- **商用ライセンス**: GPL v3 の遵守が現実的でないユースケース向けに、別途商用ライセンスの提供を予定しています。

**現時点では商用ライセンスはまだ提供しておりません。**  
(雛形のみ [LICENSE-COMMERCIAL](./LICENSE-COMMERCIAL) に Draft として置いています)。  
提供開始時期や条件に関するお問い合わせは **info@dixlase.org** までご連絡ください。

各ファイルの関係概要は [NOTICE.ja](./NOTICE.ja)([English](./NOTICE))にあります。

## コントリビューションについて

現在、外部からのコード Pull Request は受け付けていません。  
受付は、コア API の安定化と初期リリース後の運用状況・反響を見極め、法務レビューを経たコントリビューターライセンス契約 (CLA) を用意した上で開始します。  
CLA 確定後、コントリビューションは [Dixlase Copyright Policy](https://github.com/Dixlase/dixlase-core/blob/main/COPYRIGHT-POLICY.md) と Dixlase CLA(詳細は CONTRIBUTING.md)の対象となります。  
なお、Issue での不具合報告・機能提案は歓迎しています。  
機能のご提案の際は、[Dixlase の思想](https://dixlase.org/philosophy) をご覧いただき、コアに入れるべき機能か、プラグインとして実現できるかもあわせてご検討いただけると、議論がスムーズです。

---

© 2026 exc-D inc. and Dixlase contributors
