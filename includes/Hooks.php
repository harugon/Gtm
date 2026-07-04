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
	 * Extract the configured keys from the JSVars into a dataLayer payload.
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
	 * Wrap inline JavaScript in a <script> element, adding the CSP nonce
	 * (and, optionally, extra attributes) when available.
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
	 * Inject GTM into the page <head>.
	 *
	 * @param OutputPage $out
	 * @param Skin $skin
	 * @return void
	 */
	public function onBeforePageDisplay( $out, $skin ): void {
		$containerId = (string)$this->config->get( 'GtmId' );
		// No (or malformed) container ID: do nothing, silently.
		if ( !GtmSnippetBuilder::isValidContainerId( $containerId ) ) {
			return;
		}

		$gateway = (bool)$this->config->get( 'GtmTagGateway' );
		$gatewayPath = (string)$this->config->get( 'GtmTagGatewayPath' );
		$useGateway = $gateway && $gatewayPath !== '';

		$scriptSrc = GtmSnippetBuilder::getDefaultScriptSrc();
		if ( $useGateway ) {
			// First-party Google Tag Gateway path, e.g. /metrics or /analytics.
			$scriptSrc = $gatewayPath;
		} else {
			// Allow the GTM host through CSP only when not using the first-party gateway.
			$csp = $out->getCSP();
			if ( $csp ) {
				$csp->addScriptSrc( 'https://www.googletagmanager.com' );
			}
		}

		// Google Consent Mode defaults must precede the GTM bootstrap.
		if ( (bool)$this->config->get( 'GtmConsentMode' ) ) {
			$consentDefaults = (array)$this->config->get( 'GtmConsentDefaults' );
			if ( $consentDefaults !== [] ) {
				$out->addHeadItem(
					'gtm-consent',
					$this->wrapScript( GtmSnippetBuilder::getConsentScript( $consentDefaults ), $out )
				);
			}
		}

		// Before tag (raw HTML injected ahead of the GTM snippet).
		$beforeTag = (string)$this->config->get( 'GtmBeforeTag' );
		if ( $beforeTag !== '' ) {
			$out->addHeadItem( 'gtm-before', $beforeTag );
		}

		// GTM bootstrap + optional dataLayer push.
		$payload = $this->buildDataLayerPayload(
			(array)$this->config->get( 'GtmData' ),
			$out->getJSVars()
		);
		$builder = new GtmSnippetBuilder( $containerId, $scriptSrc, $payload );
		$out->addHeadItem(
			'gtm-script',
			$this->wrapScript( $builder->getInlineScript(), $out, (array)$this->config->get( 'GtmAttribs' ) )
		);

		// After tag (raw HTML injected after the GTM snippet).
		$afterTag = (string)$this->config->get( 'GtmAfterTag' );
		if ( $afterTag !== '' ) {
			$out->addHeadItem( 'gtm-after', $afterTag );
		}
	}

	/**
	 * Inject the <noscript> fallback at the end of <body>.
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

		// With the first-party gateway enabled we suppress the <noscript>
		// iframe to avoid a third-party call to googletagmanager.com.
		if ( (bool)$this->config->get( 'GtmTagGateway' )
			&& (string)$this->config->get( 'GtmTagGatewayPath' ) !== ''
		) {
			return true;
		}

		$text .= GtmSnippetBuilder::getNoScript( $containerId );

		return true;
	}
}
