# Kurage 防災AIチャット (kbousai)

住所か現在地（GPS）を入れて「逃げた方がいい？」「川が氾濫しそう？」「津波は来る？」「台風は直撃する？」と聞くと、
その地点のハザード・警報・観測・避難情報と、被害情報の公式な確認先を集めて答える防災チャットです。

公開画面: https://kurage.exbridge.jp/kbousai.php/

## 設計
- **結論は規則で決める**（`app/judge.py`）。警戒レベルは内閣府「避難情報に関するガイドライン」に合わせ、
  市区町村の避難情報・気象庁の警報（大雨・洪水・土砂・高潮と特別警報）・キキクル（黄2/赤3/紫4/黒5 相当）・津波警報を同じ物差しに載せる。
  雷・強風・波浪・暴風は表示しますが段階には数えません
- **AI は規則の結論を説明します**（`/api/say`）。`/api/ask` が発行したトークンに対応する事実と質問をAIへ渡します。
  外国語の質問では、日本語へ翻訳してから規則で種類を分ける処理もあります。AIの説明が取得できなくても規則の結果を表示します
- 取れなかった情報は「無い」と言わず「取得できない」と書きます
- 台風の位置と半径は補間による近似です。境界を含む案内は `app/judge.py` と照合し、公式情報へ戻る導線を残します

## 集める情報（`app/sources.py`）
| 層 | 出典 |
|---|---|
| ハザード | kflood（洪水・内水・高潮）/ khazard（土砂）/ ktsunami（津波浸水想定） |
| 警報 | 気象庁 警報・注意報 r8（kflood 経由）/ 津波警報・注意報 |
| 観測 | 気象庁 アメダス（最寄り雨量観測所）/ キキクルのタイルの色（z10）/ 台風情報（予報円・暴風警戒域を1時間補間） |
| 避難 | kflood（名古屋市・東京都・千葉県・神奈川県・静岡県の発令）/ krefuge（指定緊急避難場所までの徒歩分） |
| 被害 | 全国を機械で読めるデータが無いので、消防庁・自治体へのリンク |

**川の水位は取り込みません。** 国土交通省「川の防災情報」は「ツール等による定期的なデータ収集は…お控えください」という記載を確認したためです（2026年9月28日の記録。今回、現行の条件を再確認したものではありません）。

## AI から使う（MCP・API）
- **MCP**: `kbousai_mcp.py`（stdio・Python 標準ライブラリだけ）。ツールは2つです。
  - `bousai_ask`: 住所か緯度経度＋質問 → 警戒レベル相当といまやること（規則の判定をそのまま返す）
  - `bousai_facts`: その場所の事実だけ（警報・雨量・キキクル・台風・津波・避難情報・避難先、時点と出典つき）
  - 登録: `claude mcp add kbousai -e KBOUSAI_API=https://あなたの公開先/kbousai.php/ -- python3 kbousai_mcp.py`
  - 確認: `python3 tests/mcp_check.py`
- **HTTP API**: `GET /api/ask?q=<住所>&msg=<質問>`（または `lat=&lon=`）
- **llms.txt**: AI 検索向けの説明

## 単体で構築する

ここでいう単体構築は、このチャットを独立した環境へ設置することです。地図判定までこのリポジトリだけで完結する構成ではありません。2026年12月19日に、GitHubから新しく取得したリポジトリでこの節の手順を実行し、起動・`/api/ask`・`/api/say`（Ollama）・防災カード・規則の試験（14件）・MCPの確認（7件）が通ることを確かめました。このときの環境はPython 3.11、fastapi 0.168、uvicorn 0.58、requests 2.34、pillow 13.0です。依存する4つの地図APIは、各リポジトリで構築したものの代わりに稼働中のAPIへ接続して確かめました。

### 必要な環境

Python 3と仮想環境を用意します。最低版はREADME・requirementsには指定されておらず、コードの表記だけから全ライブラリを含めた最低版は確定できません。`requirements.txt` の直接依存は `fastapi`、`uvicorn`、`requests`、`pillow` で、バージョンは固定されていません。インストールしたPython・ライブラリの版を記録して動作を確認してください。規則の試験には別途 `pytest` が必要です。OSや必要なCPU・メモリ・ディスク量の下限は、この資料からは確定できません。

共有用カードには日本語フォントのNoto Sans CJKと、`data/cards/` に書き込める権限が必要です。取得した `data/muni.json`、`static/`、`templates/` も残します。Pythonのパッケージだけを別の場所へコピーする手順にはしません。

### 先に用意するシステムとデータ

1. `kflood` と `khazard` の各README・`docs/SETUP.md` に従い、データベース、対象地域のデータ、APIを用意します。kfloodは洪水・内水・高潮に加え、対応地域の警報・避難情報の取得にも使います。洪水の新規構築ではSETUPのA31bを使い、旧版の取り込み例と区別します。
2. `ktsunami` のREADME・`docs/SETUP.md` に従い、A40の県別データを取り込み、APIを用意します。未収録を区域外と混ぜない表示を残します。
3. `krefuge` のREADME・`docs/SETUP.md` に従い、指定緊急避難場所と市町村別の公開・更新履歴を取り込み、APIを用意します。道路網で徒歩時間を求める場合はValhallaも先に準備し、krefuge側の `KREFUGE_VALHALLA` を設定します。接続がない場合の直線距離による目安は、道路をたどった時間とは区別します。
4. 各APIの `/healthz` と、取り込んだ地域への `/api/check` を個別に確認してからkbousaiへ接続します。これらのシステム同士に、この順序でしか構築できない依存があるわけではありません。kbousaiを最後に確認するための順番です。
5. AIの説明を使う場合は、Ollamaと呼び出すモデルを準備します。コードはOllamaの `/api/generate` に接続します。OpenAI互換APIへ接続先だけを変更して動く構成ではなく、APIキーを設定する実装もありません。モデルの必要資源は別に確認してください。

`kjishin`、`kriskarea`、`khisai`、`klchatbot`、`kfault`、`kmorido` は、今回読んだkbousaiのコードから直接呼ぶ依存先にはありません。

外部へは、国土地理院の住所検索・逆ジオコーディングと、気象庁のアメダス、キキクルのタイル、台風情報、津波警報・注意報を取得しに行きます。気象庁などへの通信と、ブラウザが表示用の外部資源を取得できることも確認します。河川水位は自動取得せず、被害情報は消防庁・自治体の確認先を案内する構成です。ソフトウェアのMITライセンスと、各データ・外部サービスの利用条件は別に確認します。

### 接続先を環境変数で設定する

設定の例は `.env.example` にあります。`cp .env.example .env` で写し、自分で用意した接続先に書き換えます。アプリは `os.environ` を読み、Pythonから `.env` を自動で読み込む実装はありません。前面で起動するときは、起動するシェルで `set -a; . ./.env; set +a` を実行してから起動します。常駐では systemd の `EnvironmentFile=` などから渡してください。

| 環境変数 | 用途 |
|---|---|
| `KBOUSAI_KFLOOD` | kfloodのAPI基点です。末尾のスラッシュは付けません |
| `KBOUSAI_KHAZARD` | khazardのAPI基点です。末尾のスラッシュは付けません |
| `KBOUSAI_KTSUNAMI` | ktsunamiのAPI基点です。末尾のスラッシュは付けません |
| `KBOUSAI_KREFUGE` | krefugeのAPI基点です。末尾のスラッシュは付けません |
| `KBOUSAI_OLLAMA` | Ollamaの基点です。末尾のスラッシュは付けません |
| `KBOUSAI_MODEL` | 用意したOllamaのモデル名です |
| `KBOUSAI_PUBLIC_URL` | カードなどのURLを作る、このチャットの基点です。**末尾のスラッシュを必ず付けます**（例 `http://localhost:8000/`）。付けないとカードのURLが `http://localhost:8000c/<id>` のように壊れます |
| `KBOUSAI_UA` | 外部取得時のUser-Agentです |
| `KBOUSAI_FONT_DIR` | カード用の日本語フォントを探す場所です |
| `KBOUSAI_API` | MCPクライアントが呼ぶkbousaiの基点です。Webアプリ側の接続設定とは別です |

表示に関する任意設定は `KBOUSAI_BRAND`、`KBOUSAI_BRAND_SUB`、`KBOUSAI_LOGO_URL`、`KBOUSAI_LOGO_ALT`、`KBOUSAI_OPERATOR`、`KBOUSAI_OPERATOR_URL`、`KBOUSAI_AI_LABEL` です。詳しく見るリンクは `KBOUSAI_LINK_KFLOOD`、`KBOUSAI_LINK_KHAZARD`、`KBOUSAI_LINK_KTSUNAMI`、`KBOUSAI_LINK_KREFUGE` で設定します。紹介用には `KBOUSAI_PV_URL`、`KBOUSAI_PV_POSTER`、`KBOUSAI_PV_NOTE`、`KBOUSAI_BUY_URL`、`KBOUSAI_BUY_TEXT` があり、計測タグには `KBOUSAI_GA_ID` があります。必要なものだけ設定し、APIへの接続先と利用者が開く画面のリンクを分けてください。

### 起動と確かめ方

取得したkbousaiのルートで仮想環境を作り、依存ライブラリを入れます。2026年12月19日にこのとおり実行して確かめました。

```bash
python3 -m venv .venv
.venv/bin/pip install -r requirements.txt
```

前節の環境変数を設定したシェルから起動します。次の `8000` はlocalhostでの確認用の例です。利用環境に合わせて決め、`KBOUSAI_PUBLIC_URL` の番号もそろえてください。

```bash
set -a; . ./.env; set +a
.venv/bin/uvicorn app.main:app --host localhost --port 8000
```

別の端末から起動と実データの取得を分けて確認します。

```bash
curl 'http://localhost:8000/healthz'
curl -G 'http://localhost:8000/api/ask' \
  --data-urlencode 'q=愛知県名古屋市中川区' \
  --data-urlencode 'msg=津波の想定を確認したい'
```

`/healthz` は `{"ok":true}` を返すだけで、依存先の接続やデータ収録を検査しません。`/api/ask` の `snapshot` で各情報の取得状態・出典・時点を、`answer` で規則の結果を確認します。住所検索と、緯度経度を渡す場合の応答も別に確認してください。依存先が使えない場合や地域が未収録の場合を、安全や「なし」と言い換えていないかも見ます。

AIの説明は `/api/ask` が返した `token` を自分の環境で `/api/say` に渡して確認します。トークンには有効期間があり、再起動後にも維持されるものではありません。AIの取得状態と規則の結果を分けて記録します。翻訳を使う外国語の質問も別に確かめてください。答える言葉は `/api/ask` の `lang` で選びます（`ja` 既定・`easy` やさしい日本語・`en` 英語など。一覧は `app/main.py` の `LANGS`）。`lang` を付けずに英語で質問すると、日本語の答えとして扱われます。

規則の試験は、pytestを用意した環境で次を実行します。外部サービスの通信試験とは別です。

```bash
.venv/bin/pip install pytest
.venv/bin/python -m pytest -q tests
```

ブラウザで `http://localhost:8000/` を開き、公式情報へのリンク、未取得の表示、カードの日本語表示も確認します。MCPを使う場合は `KBOUSAI_API` を自分の確認先へ設定してから `python3 tests/mcp_check.py` を実行します。この試験は稼働中のAPIが必要です。

常駐用の `systemd/kbousai.service` は当社の設置先の例です。そのまま複写するのではなく、作業ディレクトリ、仮想環境の実行先、環境変数ファイルと待受設定を設置先に合わせて確認します。前面起動では `.env` が自動では読まれない点に注意してください。

規則もAIも個別の避難判断を保証しません。自治体・気象庁などの最新の公式情報へ戻る導線を残してください。

## 防災カード（`app/card.py`）
調べた場所に想定されている災害（洪水・内水・高潮・土砂・津波）を、1枚の画像（1200×630）にして共有します。
画面の「この場所の防災カードを作る」→ `/api/card?token=…` → カードのページ `/c/<id>`（noindex）と画像 `/c/<id>.png` へ進みます。

- **住所は保存しません。** `data/cards/<id>.json` に残すのは市区町村と5つの想定の行だけ（緯度経度・番地・避難所の名前と距離は保存しません）。URLにはランダムなIDを使います。
- 想定（平時のハザードマップ）だけを載せ、その時点の警報は入れません（後から見た人が古い警報を「いま」と取り違えないためです）
- 画像は Pillow と日本語フォント（Noto Sans CJK）で描きます。Ubuntu/Debianでのフォントの導入例は
  `sudo apt install fonts-noto-cjk fonts-noto-cjk-extra` です。別の場所にあるときは環境変数 `KBOUSAI_FONT_DIR` を設定します（前面起動では `.env` は自動で読み込まれません）
- カード画像の下端の案内文（当社の公開画面のURL）は `app/card.py` に書かれています。自分の公開先で使うときは、その1行を自分のURLに書き換えてください（環境変数では変わりません）
- `data/cards/` は利用者が作ったデータです。バージョン管理へ含めないよう `.gitignore` で除外しています。
