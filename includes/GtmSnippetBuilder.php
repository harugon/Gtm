<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\Gtm;

use MediaWiki\Html\Html;

/**
 * Google Tag Manager の JavaScript / HTML スニペットを生成する純粋なビルダー。
 *
 * インラインスクリプトへ埋め込む値はすべて JSON_HEX_TAG 等でエンコードするため、
 * "</script>" のようなペイロードでも周囲の <script> 要素を閉じることはできない。
 */
class GtmSnippetBuilder {

	private const GTM_HOST = 'https://www.googletagmanager.com';

	/** @var string */
	private $containerId;

	/** @var string */
	private $scriptSrc;

	/** @var array */
	private $dataLayerPayload;

	/**
	 * @param string $containerId コンテナ ID（例: "GTM-XXXXXX"）
	 * @param string $scriptSrc gtm.js のベース URL / パス（ホストまたは 1st-party パス）
	 * @param array $dataLayerPayload dataLayer に push するキー/値のペア
	 */
	public function __construct( string $containerId, string $scriptSrc, array $dataLayerPayload = [] ) {
		$this->containerId = $containerId;
		$this->scriptSrc = $scriptSrc;
		$this->dataLayerPayload = $dataLayerPayload;
	}

	/**
	 * @return string 既定の gtm.js ホスト（末尾パスなし）
	 */
	public static function getDefaultScriptSrc(): string {
		return self::GTM_HOST . '/gtm.js';
	}

	/**
	 * 与えられた文字列が正しい形式の GTM コンテナ ID かどうか。
	 *
	 * @param string $id
	 * @return bool
	 */
	public static function isValidContainerId( string $id ): bool {
		return (bool)preg_match( '/^GTM-[A-Z0-9]+$/', $id );
	}

	/**
	 * インラインのブートストラップスクリプト（および任意の dataLayer push）を生成する。
	 *
	 * @return string <script> 要素内に安全に埋め込める JavaScript ソース
	 */
	public function getInlineScript(): string {
		$id = self::jsString( $this->containerId );
		$src = self::jsString( $this->scriptSrc );

		// コンテナロード（Initialization / All Pages）で発火するタグからも
		// 参照できるよう、変数の push は GTM ブートストラップより前に出力する。
		$push = '';
		if ( $this->dataLayerPayload !== [] ) {
			$push = "\nwindow.dataLayer.push( " . self::jsValue( $this->dataLayerPayload ) . ' );';
		}

		return <<<JS
window.dataLayer = window.dataLayer || [];{$push}
(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src={$src}+'?id='+i+dl;f.parentNode.insertBefore(j,f);
})(window,document,'script','dataLayer',{$id});
JS;
	}

	/**
	 * Google Consent Mode の既定値スクリプトを生成する。タグ発火前に既定値を
	 * 登録するため、GTM ブートストラップより前に出力する必要がある。
	 *
	 * @param array $defaults 同意の既定値（例: [ 'ad_storage' => 'denied' ]）
	 * @return string
	 */
	public static function getConsentScript( array $defaults ): string {
		$json = self::jsValue( $defaults );
		return <<<JS
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('consent','default',{$json});
JS;
	}

	/**
	 * <noscript> の iframe フォールバックを生成する。
	 *
	 * @param string $containerId
	 * @return string HTML 文字列
	 */
	public static function getNoScript( string $containerId ): string {
		$url = self::GTM_HOST . '/ns.html?id=' . rawurlencode( $containerId );
		$iframe = Html::element( 'iframe', [
			'src' => $url,
			'height' => '0',
			'width' => '0',
			'style' => 'display:none;visibility:hidden',
		] );
		return Html::rawElement( 'noscript', [], $iframe );
	}

	/**
	 * 文字列を JavaScript の文字列リテラルとしてエンコードし、
	 * "</script>" / クォート / アンパサンドによる脱出を無害化する。
	 *
	 * @param string $value
	 * @return string
	 */
	private static function jsString( string $value ): string {
		return json_encode(
			$value,
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
				| JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
	}

	/**
	 * 任意の値を、インラインスクリプトへの埋め込みに安全な JSON にエンコードする。
	 *
	 * @param mixed $value
	 * @return string
	 */
	private static function jsValue( $value ): string {
		return json_encode(
			$value,
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
	}
}
