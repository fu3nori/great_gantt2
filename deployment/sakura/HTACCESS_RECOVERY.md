# ugsf.org `.htaccess` 復旧・維持手順

Great GanttのRewriteは、WordPressのDocumentRootと`great-gantt/`の2か所に分けます。

## 配置するファイル

1. WordPressのDocumentRoot直下の`.htaccess`
   - `deployment/sakura/document-root.htaccess`を基準にします。
   - 既存サイト固有ルールがある場合は全体を上書きせず、`Laravel Great Gantt`ブロックだけを`# BEGIN WordPress`より前へ戻します。
2. `DocumentRoot/great-gantt/.htaccess`
   - リポジトリ直下の`.htaccess`をそのまま配置します。
3. `DocumentRoot/great-gantt/public/.htaccess`
   - Laravel標準の`public/.htaccess`をそのまま維持します。

## WordPress自動更新への対策

WordPressが通常書き換えるのは`# BEGIN WordPress`から`# END WordPress`までです。Great Ganttの除外ルールは必ずこのマーカーの外側（前）に置きます。

更新後は次を確認します。

```bash
grep -n "Laravel Great Gantt\|BEGIN WordPress\|great-gantt" /home/アカウント名/www/.htaccess
test -f /home/アカウント名/www/great-gantt/.htaccess
cd /home/アカウント名/www/great-gantt
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

`Laravel Great Gantt`が`BEGIN WordPress`より前にあり、`great-gantt/.htaccess`が存在すれば正常です。

## 動作確認

```bash
curl -I https://ugsf.org/great-gantt/
curl -I https://ugsf.org/great-gantt/login
curl -I https://ugsf.org/great-gantt/home
curl -I https://ugsf.org/great-gantt/.env
```

先頭3つが405にならず、`.env`が403または404になることを確認します。
