<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\Gtm\Tests;

use MediaWiki\Extension\Gtm\GtmSnippetBuilder;
use MediaWikiIntegrationTestCase;

/**
 * @covers \MediaWiki\Extension\Gtm\GtmSnippetBuilder
 */
class GtmSnippetBuilderTest extends MediaWikiIntegrationTestCase {

	public function testValidContainerId() {
		$this->assertTrue( GtmSnippetBuilder::isValidContainerId( 'GTM-ABC123' ) );
	}

	/**
	 * @dataProvider provideInvalidContainerIds
	 */
	public function testInvalidContainerId( string $id ) {
		$this->assertFalse( GtmSnippetBuilder::isValidContainerId( $id ) );
	}

	public static function provideInvalidContainerIds() {
		return [
			'empty' => [ '' ],
			'no prefix' => [ 'ABC123' ],
			'lowercase' => [ 'gtm-abc' ],
			'html injection' => [ 'GTM-X"></script>' ],
			'placeholder' => [ 'GTM-XXXXXX/' ],
		];
	}

	public function testInlineScriptContainsContainerAndSrc() {
		$builder = new GtmSnippetBuilder( 'GTM-ABC123', 'https://www.googletagmanager.com/gtm.js' );
		$js = $builder->getInlineScript();
		$this->assertStringContainsString( 'GTM-ABC123', $js );
		$this->assertStringContainsString( 'googletagmanager.com/gtm.js', $js );
		$this->assertStringContainsString( "window.dataLayer = window.dataLayer || []", $js );
	}

	public function testInlineScriptOmitsPushWhenPayloadEmpty() {
		$builder = new GtmSnippetBuilder( 'GTM-ABC123', 'https://www.googletagmanager.com/gtm.js', [] );
		$this->assertStringNotContainsString( 'window.dataLayer.push(', $builder->getInlineScript() );
	}

	public function testInlineScriptPushesPayload() {
		$builder = new GtmSnippetBuilder(
			'GTM-ABC123',
			'https://www.googletagmanager.com/gtm.js',
			[ 'wgPageName' => 'Main_Page', 'wgUserId' => 42 ]
		);
		$js = $builder->getInlineScript();
		$this->assertStringContainsString( 'window.dataLayer.push(', $js );
		$this->assertStringContainsString( '"wgPageName":"Main_Page"', $js );
		$this->assertStringContainsString( '"wgUserId":42', $js );
		// 変数 push は gtm.js イベント（ブートストラップ）より前に出力されること。
		$this->assertLessThan(
			strpos( $js, "event:'gtm.js'" ),
			strpos( $js, 'window.dataLayer.push(' ),
			'変数 push は GTM ブートストラップより前に置かれる必要がある'
		);
	}

	public function testInlineScriptEscapesScriptBreakout() {
		$builder = new GtmSnippetBuilder(
			'GTM-ABC123',
			'https://www.googletagmanager.com/gtm.js',
			[ 'wgTitle' => '</script><script>alert(1)</script>' ]
		);
		$js = $builder->getInlineScript();
		// 生の閉じタグがスクリプト内にそのまま現れてはならない（< にエスケープされる）。
		$this->assertStringNotContainsString( '</script>', $js );
		$this->assertStringNotContainsString( '<script>', $js );
		$this->assertStringContainsString( '\u003C', $js );
	}

	public function testGatewaySrcIsUsed() {
		$builder = new GtmSnippetBuilder( 'GTM-ABC123', '/metrics' );
		$js = $builder->getInlineScript();
		$this->assertStringContainsString( '"/metrics"', $js );
		$this->assertStringNotContainsString( 'googletagmanager.com/gtm.js', $js );
	}

	public function testConsentScript() {
		$js = GtmSnippetBuilder::getConsentScript( [ 'ad_storage' => 'denied', 'wait_for_update' => 500 ] );
		$this->assertStringContainsString( "gtag('consent','default',", $js );
		$this->assertStringContainsString( '"ad_storage":"denied"', $js );
		$this->assertStringContainsString( '"wait_for_update":500', $js );
	}

	public function testNoScriptBuildsIframe() {
		$html = GtmSnippetBuilder::getNoScript( 'GTM-ABC123' );
		$this->assertStringContainsString( '<noscript>', $html );
		$this->assertStringContainsString( 'ns.html?id=GTM-ABC123', $html );
		$this->assertStringContainsString( 'display:none', $html );
	}
}
