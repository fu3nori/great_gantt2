# ugsf.org / Great Gantt アップロード手順

アップロード成果物の直下は、さくらのサーバーのWordPress `DocumentRoot` と同じ構成です。

1. サーバー上の既存 `.htaccess` とGreat GanttのDBをバックアップします。
2. 成果物直下の `.htaccess` は、既存WordPress固有ルールがある場合は上書きせず、`Laravel Great Gantt` ブロックを既存WordPressブロックより前へマージします。
3. 成果物の `great-gantt/` をDocumentRoot直下へアップロードします。サーバー上の既存 `great-gantt/.env` と運用中の `storage` データは削除・上書きしません。
4. 初回だけ `deployment/sakura/.env.production.example` を参考に、サーバー上の `great-gantt/.env` を作成します。`APP_KEY`、DB、SMTP欄は実値へ置き換えます。
5. SSHで次を実行します。

```bash
cd /home/アカウント名/www/great-gantt
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
php artisan config:clear
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

6. `https://ugsf.org/great-gantt`、`/great-gantt/build/*`、`/entry/`、WordPress側のページを確認します。
7. `https://ugsf.org/great-gantt/.env` が403または404になることを必ず確認します。

`public/.htaccess` はLaravel 12標準のままです。公開URLへ `/public` を付けないでください。
