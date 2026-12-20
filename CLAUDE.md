# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## このリポジトリについて

投稿を一覧・編集・削除できる、小さな Laravel 10 の練習用アプリ（post-app）です。チュートリアルの題材として使います（Tutorial 13 はシステム設計、14〜15 は実装とその先の作業）。README・設計書・画面の文言・コミットメッセージはすべて日本語なので、新しく足す画面の文言や設計書も日本語で書いてください。

## コマンド

すべて Laravel Sail（Docker）経由で実行します。Windows の場合は WSL（Ubuntu）のターミナルから実行します。

```bash
./vendor/bin/sail up -d                         # 起動（http://localhost）
./vendor/bin/sail down                          # 停止
./vendor/bin/sail artisan migrate --seed        # テーブル作成と練習用データの投入
./vendor/bin/sail artisan migrate:fresh --seed  # DB を作り直す
./vendor/bin/sail artisan test                  # テストをすべて実行
./vendor/bin/sail artisan test --filter=テストメソッド名またはクラス名   # 1 件だけ実行
./vendor/bin/sail artisan test tests/Feature/SomeTest.php            # 1 ファイルだけ実行
./vendor/bin/sail pint                          # コードスタイルの整形（Laravel Pint）
```

`vendor/` がないときは、README.md にある `laravelsail/php82-composer` の docker コマンドでインストールします。テストは別の `testing` データベース（Sail の初期化スクリプトが作成し、`phpunit.xml` で指定）を使います。初回の `migrate` で「Connection refused」が出るのは MySQL の起動が終わっていないだけなので、少し待ってから再実行してください。

練習用アカウント（パスワードはどちらも `password`）: `usera@example.com` が投稿 1〜2、`userb@example.com` が投稿 3〜4 の持ち主です。カテゴリは「お知らせ・技術メモ・雑記」の 3 件です。

## 構成

- **認証は Laravel Fortify**（Breeze や Jetstream ではない）。認証用のコントローラーはなく、`routes/web.php` にもログイン関連のルートはありません。ログイン・登録・ログアウト・パスワードリセットのルートは Fortify 自身が登録します。ビューの指定は `app/Providers/FortifyServiceProvider.php`（`auth.login`・`auth.register`）、ユーザー作成の処理は `app/Actions/Fortify/`、有効な機能は `config/fortify.php`（登録とパスワードリセットのみ）にあります。ログイン後の遷移先は `/posts` です（`config/fortify.php` の `home` と `RouteServiceProvider::HOME`）。
- **投稿**: `routes/web.php` にあるのは `auth` ミドルウェア配下の一覧・作成・詳細・編集・更新・削除です。処理はすべて `PostController` にあります。作成画面（`/posts/create`、`posts/create.blade.php`）への入口はタイムラインのヘッダーの「ポストする」ボタンで、ルートは `/posts/{post}` より前に定義しています。ポストの投稿者はリクエストの値ではなく、ログイン中のユーザーから決めます。詳細ページ（`posts.show`）ではポストとリプライ一覧（古い順）を表示します。一覧（`posts/index.blade.php`）の各ポストのタイトルが詳細ページへのリンクです。バリデーションは作成・更新で共通の `PostController::validatePost()` の中で `$request->validate()` を直接書いています（FormRequest クラスは使っていない）。
- **リプライ**: ルートは `auth` 配下の送信（`POST /posts/{post}/replies`）と削除（`DELETE /replies/{reply}`）です。処理は `ReplyController` にあり、送信フォームは `posts/show.blade.php` にあります。バリデーションは投稿と同じく `$request->validate()` で直接書いていて、本文の上限は 255 字です（ポスト本文の上限 `Post::CONTENT_MAX_LENGTH` とは別）。リプライの投稿者はリクエストの値ではなく、ログイン中のユーザーから決めます。
- **認可**: `app/Policies/PostPolicy.php`（`update`・`delete` は投稿者本人のみ）と `app/Policies/ReplyPolicy.php`（`delete` はリプライを書いた本人のみ。ポスト主でも他人のリプライは消せない）は Laravel の自動検出で読み込まれるため、`AuthServiceProvider::$policies` は意図的に空です。チェックは 2 か所で行っています。コントローラーの `$this->authorize()`（URL を直接開くと 403）と、ビューの `@can`・`@canany`（ボタンを隠す。投稿は `posts/index.blade.php`、リプライは `posts/show.blade.php`）です。操作を追加するときは両方をそろえてください。
- **データ**: `users` 1–N `posts` N–1 `categories`、`posts` 1–N `replies` N–1 `users`。ユーザーを削除すると `posts.user_id` によって投稿も消えます（cascade）。`posts.category_id` には cascade がありません。`replies` は `post_id`・`user_id` の両方が cascade なので、ポストを消してもユーザーを消してもリプライは消えます。`replies.content` は varchar(255) です。
- **Factory** は `UserFactory` と `ReplyFactory` だけです（`Post`・`Category` は `HasFactory` を使っていますが Factory はありません）。`ReplyFactory` を使うときは、リプライ先を `->for($post)` で必ず指定してください。
- **ビュー**は共通レイアウトを使わない単独の Blade ファイルで、CSS は各ファイル内の `<style>` に書いています。Vite・Tailwind は使っていません（`package.json`・`vite.config.js` は Laravel の雛形の残り）。
- **テスト**は、投稿本文の文字数上限の `tests/Feature/PostContentMaxLengthTest.php`、ポスト作成の `tests/Feature/PostCreateTest.php`、リプライ機能の `tests/Feature/ReplyTest.php`、Laravel 標準のサンプルテストがあります。投稿の削除や認証のテストはまだありません。

## コード以外のフォルダ

- `answers/` — Tutorial 13 の設計演習の解答例です（`post-*` はこのアプリ、`cafe-*` は章末演習のカフェのモバイルオーダーアプリ、`register-*` は会員登録のテスト設計）。アプリの一部ではないので、機能を実装するときの仕様として読まないでください。また、編集もしないでください。
- `docs/<章>/`（例: `docs/13-1/`）— 学習者自身が作る設計書の置き場です。図は draw.io（`.drawio`）で作り、書き出した `.png` を同じ場所に置きます。
