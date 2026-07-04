# Gtm (MediaWiki Extension)

MediaWiki に **Google Tag Manager (GTM)** のコンテナスニペットを追加する拡張機能です。

[Google タグ マネージャー](https://tagmanager.google.com/?hl=ja#/home)

![MediaWiki Google Tag Manager](https://repository-images.githubusercontent.com/304636384/d496c1b9-b259-4b2b-bb3e-318484b52dcb)



## 概要

この MediaWiki 拡張は、すべてのページに **Google タグ マネージャーのコンテナスニペット**を自動挿入します。

- `<script>` タグは `<head>` 内に追加されます  
- `<noscript>` タグは `<body>` の末尾に追加されます（※無効化可能）  
- 1st-party Tag Gateway 経由の配信にも対応  
- Google Consent Mode v2 の既定値出力に対応  
- CSP（nonce / script-src 許可）に対応  

## 動作環境

- MediaWiki 1.43 以降
- PHP 8.1 以降



## ダウンロード

[Releases · harugon/Gtm](https://github.com/harugon/Gtm/releases)  
から `Gtm-vX.X.X.tar.gz` をダウンロードし、`extensions/` フォルダに展開してください。



## インストール

`LocalSettings.php` に以下を追記してください。

```php
wfLoadExtension( 'Gtm' );

// GTM コンテナ ID
$wgGtmId = "GTM-XXXXXXX";

// dataLayer に追加する MediaWiki 変数
$wgGtmData = [
    'wgPageName',
    'wgUserId',
];
```



## 設定項目

| Config名                      | 説明                                             | 例                                                    |
| ---------------------------- | ---------------------------------------------- | ---------------------------------------------------- |
| **\$wgGtmId**                | GTM コンテナ ID                                    | `$wgGtmId = "GTM-XXXXXX";`                           |
| **\$wgGtmBeforeTag**         | gtm.js の **上**に追加する任意タグ                        | `$wgGtmBeforeTag = "<script>/* custom */</script>";` |
| **\$wgGtmAfterTag**          | gtm.js の **下**に追加する任意タグ                        | `$wgGtmAfterTag = "<script>/* custom */</script>";`  |
| **\$wgGtmData**              | `OutputPage::getJSVars()` から dataLayer に追加するキー | `$wgGtmData = ['wgPageName','wgUserId'];`            |
| **\$wgGtmNoScript**          | `<noscript>` タグを追加するかどうか                       | `$wgGtmNoScript = false;`                            |
| **\$wgGtmAttribs**           | `<script>` タグの属性（連想配列で指定）                      | `$wgGtmAttribs = ["data-cookieconsent"=>"ignore"];`  |
| **\$wgGtmTagGatewayPath**    | Google タグゲートウェイのパス（例 `/metrics`）               | `$wgGtmTagGatewayPath = "/metrics";`                 |
| **\$wgGtmTagGateway** | タグゲートウェイを有効化するかどうか（true で有効）                   | `$wgGtmTagGateway = true;`                    |
| **\$wgGtmConsentMode**       | Google Consent Mode の既定値を GTM 前に出力するか            | `$wgGtmConsentMode = true;`                          |
| **\$wgGtmConsentDefaults**   | `gtag('consent','default', ...)` に渡す既定の同意状態         | `$wgGtmConsentDefaults = ['analytics_storage'=>'granted'];` |

### Consent Mode v2

`$wgGtmConsentMode = true;` を設定すると、GTM スニペットの**前**に
`gtag('consent','default', {...})` が出力されます。既定値は
`$wgGtmConsentDefaults` で上書きできます（未設定時は広告・解析系すべて `denied`）。

```php
$wgGtmConsentMode = true;
$wgGtmConsentDefaults = [
    'ad_storage'         => 'denied',
    'ad_user_data'       => 'denied',
    'ad_personalization' => 'denied',
    'analytics_storage'  => 'denied',
    'wait_for_update'    => 500,
];
```



## 関連資料

* [Manual\:Interface/JavaScript - MediaWiki](https://www.mediawiki.org/wiki/Manual:Interface/JavaScript/ja#All_pages_%28user/page-specific%29)
* [Google Tag Manager 公式ヘルプ](https://support.google.com/tagmanager/)



## ライセンス

MIT



## Author

[harugon](https://github.com/harugon)

