<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\Gtm;

use MediaWiki\Config\Config;
use MediaWiki\Hook\BeforePageDisplayHook;
use MediaWiki\Hook\SkinAfterBottomScriptsHook;
use MediaWiki\Html\Html;

class Hooks implements BeforePageDisplayHook, SkinAfterBottomScriptsHook {

	/** @var Config */
	private $config;

	/**
	 * @param Config $config
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * 設定されたキーを JSVars から抽出し、dataLayer 用のペイロードを構築する。
	 *
	 * @param string[] $gtmDataKeys
	 * @param array $jsVars
	 * @return array
	 */
	private function buildDataLayerPayload( array $gtmDataKeys, array $jsVars ): array {
		$payload = [];
		foreach ( $gtmDataKeys as $key ) {
			if ( is_string( $key ) && $key !== '' && array_key_exists( $key, $jsVars ) ) {
				$payload[$key] = $jsVars[$key];
			}
		}
		return $payload;
	}

	/**
	 * インライン JavaScript を <script> 要素で包み、利用可能なら CSP nonce
	 * （および任意の追加属性）を付与する。
	 *
	 * @param string $js
	 * @param OutputPage $out
	 * @param array $attribs
	 * @return string
	 */
	private function wrapScript( string $js, $out, array $attribs = [] ): string {
		$csp = $out->getCSP();
		if ( $csp ) {
			$nonce = $csp->getNonce();
			if ( is_string( $nonce ) && $nonce !== '' ) {
				$attribs['nonce'] = $nonce;
			}
		}
		return Html::rawElement( 'script', $attribs, $js );
	}

	/**
	 * ページの <head> に GTM を挿入する。
	 *
	 * @param OutputPage $out
	 * @param Skin $skin
	 * @return void
	 */
	public function onBeforePageDisplay( $out, $skin ): void {
		$containerId = (string)$this->config->get( 'GtmId' );
		// コンテナ ID が未設定・不正な場合はエラーを出さず何もしない。
		if ( !GtmSnippetBuilder::isValidContainerId( $containerId ) ) {
			return;
		}

		$gateway = (bool)$this->config->get( 'GtmTagGateway' );
		$gatewayPath = (string)$this->config->get( 'GtmTagGatewayPath' );
		$useGateway = $gateway && $gatewayPath !== '';

		$scriptSrc = GtmSnippetBuilder::getDefaultScriptSrc();
		if ( $useGateway ) {
			// 1st-party Google タグ ゲートウェイのパス（例: /metrics や /analytics）。
			$scriptSrc = $gatewayPath;
		} else {
			// ゲートウェイ未使用時のみ、GTM ホストを CSP で許可する。
			$csp = $out->getCSP();
			if ( $csp ) {
				$csp->addScriptSrc( 'https://www.googletagmanager.com' );
			}
		}

		// Consent Mode の既定値は GTM ブートストラップより前に出力する。
		if ( (bool)$this->config->get( 'GtmConsentMode' ) ) {
			$consentDefaults = (array)$this->config->get( 'GtmConsentDefaults' );
			if ( $consentDefaults !== [] ) {
				$out->addHeadItem(
					'gtm-consent',
					$this->wrapScript( GtmSnippetBuilder::getConsentScript( $consentDefaults ), $out )
				);
			}
		}

		// 事前タグ（GTM スニペットの前に挿入する生 HTML）。
		$beforeTag = (string)$this->config->get( 'GtmBeforeTag' );
		if ( $beforeTag !== '' ) {
			$out->addHeadItem( 'gtm-before', $beforeTag );
		}

		// GTM ブートストラップ + 任意の dataLayer push。
		$payload = $this->buildDataLayerPayload(
			(array)$this->config->get( 'GtmData' ),
			$out->getJSVars()
		);
		$builder = new GtmSnippetBuilder( $containerId, $scriptSrc, $payload );
		$out->addHeadItem(
			'gtm-script',
			$this->wrapScript( $builder->getInlineScript(), $out, (array)$this->config->get( 'GtmAttribs' ) )
		);

		// 事後タグ（GTM スニペットの後に挿入する生 HTML）。
		$afterTag = (string)$this->config->get( 'GtmAfterTag' );
		if ( $afterTag !== '' ) {
			$out->addHeadItem( 'gtm-after', $afterTag );
		}
	}

	/**
	 * <body> 末尾に <noscript> フォールバックを挿入する。
	 *
	 * @param Skin $skin
	 * @param string &$text
	 * @return bool
	 */
	public function onSkinAfterBottomScripts( $skin, &$text ): bool {
		$containerId = (string)$this->config->get( 'GtmId' );
		if ( !GtmSnippetBuilder::isValidContainerId( $containerId ) ) {
			return true;
		}

		if ( !(bool)$this->config->get( 'GtmNoScript' ) ) {
			return true;
		}

		// 1st-party ゲートウェイ有効時は、googletagmanager.com への
		// サードパーティ呼び出しを避けるため <noscript> iframe を抑止する。
		if ( (bool)$this->config->get( 'GtmTagGateway' )
			&& (string)$this->config->get( 'GtmTagGatewayPath' ) !== ''
		) {
			return true;
		}

		$text .= GtmSnippetBuilder::getNoScript( $containerId );

		return true;
	}
}
