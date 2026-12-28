<p align="center">🌐 <a href="README.md">English</a> · <a href="README.zh-CN.md">简体中文</a> · <a href="README.de.md">Deutsch</a> · <a href="README.id.md">Bahasa Indonesia</a> · <b>日本語</b> · <a href="README.pt-BR.md">Português (Brasil)</a> · <a href="README.es.md">Español</a> · <a href="README.fr.md">Français</a> · <a href="README.ru.md">Русский</a></p>

# LinkHop · 短縮 URL、QR コード & クリック解析

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="MIT license"></a>
  <a href="https://github.com/navi-crwn/LinkHop/actions/workflows/tests.yml"><img src="https://github.com/navi-crwn/LinkHop/actions/workflows/tests.yml/badge.svg?branch=main" alt="tests workflow"></a>
</p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="docs/readme/hero-en-dark.webp"><img src="docs/readme/hero-en-light.webp" alt="LinkHop · HOP 短縮 URL" width="100%"></picture></p>

<p align="center"><b>リンクを短縮し、すべてのクリックを記録。国別・端末別にアクセスを分析し、自動脅威検知で安全を確保します。</b></p>

<p align="center">
  <a href="https://link.hel.ink">link.hel.ink</a> ·
  <a href="#run">セルフホスト</a> ·
  <a href="#features">機能紹介</a> ·
  <a href="#faq">よくある質問</a> ·
  <a href="#family">HOP ファミリー</a>
</p>

---

1 つのコマンドでインストール（まずお使いのコンピューターを確認し、いくつか質問し、HOP ID ハブの設定もできます）：

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/LinkHop/main/install.sh | bash
```

クローンから: `./install.sh` · 更新: `./update.sh` · 削除: `./uninstall.sh`。`--yes` を付けるとすべて既定値になります。`--help` でオプション一覧を表示します。

## HOP 短縮 URL サービス

カスタムスラッグ、QR コード、クリック解析、リンクの確認を備えた短縮 URL サービス。訪問者の IP アドレスはクリックと一緒に保存しません。HOP ファミリーの一員。

<a id="features"></a>

## 主な機能

- **短縮リンク**: 好きなスラッグまたはランダムなスラッグを hel.ink/l/{slug} で使えます。アカウントは不要です。ゲストリンクは最長 30 日間残ります。
- **QR コード**: すべてのリンクに PNG、SVG、JPG の QR コードが付きます。あとでリンク先を変えても、印刷したコードはそのまま使えます。
- **クリック解析**: クリックの国（GeoIP）、デバイス、ブラウザ、OS、リファラーを確認できます。期間は 24 時間、7 日、30 日、または過去 30 日以内の任意の日付から選べます。
- **リンク先の自動チェック**: 転送先は hop/safety と共有のブロックドメインリストで確認され、別の短縮リンクを指すリンクは受け付けません。
- **リンクの設定**: 開始日と有効期限、クリック数の上限、パスワード、終了後の転送先を設定できます。ルールを使うと、国、言語、端末、ブラウザによって別のアドレスに送ったり、複数のページに振り分けたりできます。
- **フォルダとタグ**: リンクをフォルダとタグで整理できます。複数のリンクを選んで、フォルダへの移動、タグ付け、オン・オフの切り替えを一度に行えます。
- **HOP ID シングルサインオン**: HOP ID で一度ログインすれば、同じアカウントをすべての HOP アプリで使えます。
- **開発者向け REST API**: スコープ付きトークンでリンクの作成、一覧、取得、削除ができます。リンクが変わると、署名付き Webhook が自分のサーバーに知らせます。

そのほかの機能（ルール、アプリストアのリンク、WhatsApp の番号、CSV インポート、Webhook）は英語版 [README](README.md#features) をご覧ください。

<a id="run"></a>

## 独自の LinkHop を構築する

LinkHop は標準的なモダン PHP と Laravel 環境で動作します。

```bash
git clone https://github.com/navi-crwn/LinkHop.git
cd LinkHop
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
npm install && npm run build
php artisan serve
```

<a id="faq"></a>

## よくある質問

**以前のリンクインバイオ機能はどうなりましたか？**
バイオページは、同じアカウントで使える別のアプリ BioHop (bio.hel.ink) で作ります。hel.ink/b/ と名前からなるリンクは変わりません。

**好きな文字列で短縮 URL を作れますか？**
はい。空いていて使用できるスラッグなら、アカウントがなくても選べます。リンクを削除すると、その名前は 90 日間あなたのために確保されます。

**アクセス解析のプライバシーは守られていますか？**
クリックは IP アドレスなしで保存され、詳細は 30 日後に削除されます。サーバーの運営者が有効にしない限り、アドレスを外部の検索サービスに送ることはありません。その場合、VPN やプロキシと判定されるアクセスは少なくなります。

**LinkHop はオープンソースですか？**
はい、LinkHop は MIT ライセンスのもとで自由に利用およびセルフホスト可能です。

**暗号化された NoteHop ノートのリンクは短縮できますか？**
できません。暗号化ノートの鍵はリンクの `#` 以降の部分で、短縮リンクにするとその鍵がサーバーに保存されてしまうため、LinkHop はこうしたリンクを受け付けません。NoteHop のリンクはそのまま共有してください（共有ボタンで短いアドレスも得られます）。

<a id="family"></a>

## セルフホスティング

<!-- self-hosting:start -->
LinkHop に必要なものはすべて公開リポジトリにあります。非公開リポジトリ、トークン、hel.ink のアカウントは不要です。詳しくはファミリーガイド [docs/self-hosting.md](https://github.com/navi-crwn/HEL.ink/blob/main/docs/self-hosting.md)（英語）を参照してください。

| 構成要素 | LinkHop にとって | 役割 |
| --- | --- | --- |
| [HEL.ink](https://github.com/navi-crwn/HEL.ink) (ハブ、HOP ID) | **必須**：アカウントはそこにあり、同じデータベースを使います | すべてのアプリのアカウントとサインイン |
| [hop/auth](https://github.com/navi-crwn/hop-auth), [hop/ui](https://github.com/navi-crwn/hop-ui), [hop/safety](https://github.com/navi-crwn/hop-safety) | `composer install` が公開 GitHub から取得 | 共有 PHP コード：サインイン、UI、リンクの安全性 |
| [Imperium](https://github.com/navi-crwn/Imperium) | 任意。ただし LinkHop の管理ページはそこにあります | ファミリー全体の管理パネル。ハブが必要 |
| ファミリーのフォントとタイル | インストール不要：`hel.ink/hop-assets` から読み込み | hel.ink がなければシステムフォント、浮遊タイルなし |

- **インストール順**：まず[ハブ](https://github.com/navi-crwn/HEL.ink)、次に LinkHop。`./install.sh --hub new` で両方をインストールします。
- **最小限の設定**：`APP_URL`, `PUBLIC_URL`, `HOP_APP=linkhop`, `HOP_HUB_URL`, `HOP_SSO_SECRET` (ハブと同じ), `DB_*` (ハブのデータベース), `HOP_TRUSTED_HOSTS` (自分のホスト名); Imperium 利用時: `HOP_CONTROL_URL`。
- **常に動かしておくもの**：`php artisan queue:work`（クリックの集計とメール送信）と `php artisan schedule:work`（30日を過ぎたクリック詳細と古いゲストリンクの削除、安全確認のやり直し、毎晩のバックアップ）。後者は cron でも代用できます：`* * * * * cd /path/to/LinkHop && php artisan schedule:run`。
- **単体かファミリーか**：LinkHop はハブなしでは動きません。ファミリーではハブとデータベースおよび `HOP_SSO_SECRET` を共有します。
- **Imperium なしの場合**：`/admin` には案内が表示されるだけです。アカウントはハブ自身の管理ページで管理し、署名付き `/api/hop/*` API と artisan コマンド を使えます。
<!-- self-hosting:end -->

## HOP ファミリー

LinkHop はセルフホスト可能なオープンソース Web ツール群 HOP の一部です。

| アプリ | 公開アドレス | ソースコード | 役割 |
| --- | --- | --- | --- |
| **HOP ID** | `hel.ink` · `hub.hel.ink` | [navi-crwn/HEL.ink](https://github.com/navi-crwn/HEL.ink) | アカウントポータル、HOP ID ログイン |
| **LinkHop** | `link.hel.ink` · `hel.ink/l/…` | このリポジトリ | 短縮 URL、QR コード & クリック解析 |
| **BioHop** | `bio.hel.ink` · `hel.ink/b/…` | [navi-crwn/BioHop](https://github.com/navi-crwn/BioHop) | リンクインバイオとテーマ |
| **PixelHop** | `pixel.hel.ink` · `p.hel.ink/…` | [navi-crwn/PixelHop](https://github.com/navi-crwn/PixelHop) | 画像およびメディア配信 |
| **NoteHop** | `note.hel.ink` · `n.hel.ink/…` | [navi-crwn/NoteHop](https://github.com/navi-crwn/NoteHop) | クライアント暗号化プライベートノート |
| **FileHop** | `file.hel.ink` | [navi-crwn/FileHop](https://github.com/navi-crwn/FileHop) | ブラウザー内でファイルを変換。何もアップロードされません |
| **PayHop** | `pay.hel.ink` | [navi-crwn/PayHop](https://github.com/navi-crwn/PayHop) | 支払い用QRの作成と割り勘。データはブラウザーの外に出ません |

<a id="security"></a>

## ヘルプとサポート

バグの報告やサポートが必要ですか？ 次の場所で Issue を開いてください： <a href="https://github.com/navi-crwn/LinkHop/issues">GitHub Issues</a>またはプルリクエストを送信してください。

---

<p align="center"><sub>LinkHop · HOP ファミリーの一員 · <a href="https://link.hel.ink">link.hel.ink</a></sub></p>
