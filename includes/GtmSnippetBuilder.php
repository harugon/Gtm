<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\Gtm;

use MediaWiki\Html\Html;

/**
 * Pure builder for the Google Tag Manager JavaScript / HTML snippets.
 *
 * All values that are interpolated into inline JavaScript are encoded with
 * JSON_HEX_TAG (and friends) so that a payload such as "</script>" cannot break
 * out of the surrounding <script> element.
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
	 * @param string $containerId Container ID, e.g. "GTM-XXXXXX".
	 * @param string $scriptSrc Base URL/path for gtm.js (host or first-party path).
	 * @param array $dataLayerPayload Key/value pairs pushed onto the dataLayer.
	 */
	public function __construct( string $containerId, string $scriptSrc, array $dataLayerPayload = [] ) {
		$this->containerId = $containerId;
		$this->scriptSrc = $scriptSrc;
		$this->dataLayerPayload = $dataLayerPayload;
	}

	/**
	 * @return string Default gtm.js host (no trailing path).
	 */
	public static function getDefaultScriptSrc(): string {
		return self::GTM_HOST . '/gtm.js';
	}

	/**
	 * Whether the given string is a well-formed GTM container ID.
	 *
	 * @param string $id
	 * @return bool
	 */
	public static function isValidContainerId( string $id ): bool {
		return (bool)preg_match( '/^GTM-[A-Z0-9]+$/', $id );
	}

	/**
	 * Build the inline bootstrap script (and optional dataLayer push).
	 *
	 * @return string JavaScript source, safe to embed inside a <script> element.
	 */
	public function getInlineScript(): string {
		$id = self::jsString( $this->containerId );
		$src = self::jsString( $this->scriptSrc );

		$js = <<<JS
window.dataLayer = window.dataLayer || [];
(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src={$src}+'?id='+i+dl;f.parentNode.insertBefore(j,f);
})(window,document,'script','dataLayer',{$id});
JS;

		if ( $this->dataLayerPayload !== [] ) {
			$js .= "\nwindow.dataLayer.push( " . self::jsValue( $this->dataLayerPayload ) . " );";
		}

		return $js;
	}

	/**
	 * Build the Google Consent Mode default script. Must be emitted before the
	 * GTM bootstrap so that defaults are registered before any tag fires.
	 *
	 * @param array $defaults Consent defaults, e.g. [ 'ad_storage' => 'denied' ].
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
	 * Build the <noscript> iframe fallback.
	 *
	 * @param string $containerId
	 * @return string HTML string.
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
	 * Encode a string as a JavaScript string literal, neutralising any
	 * "</script>" / quote / ampersand breakout.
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
	 * Encode an arbitrary value as JSON safe for inline-script embedding.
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
