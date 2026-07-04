<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\Gtm\Tests;

use MediaWiki\Config\HashConfig;
use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\Gtm\Hooks;
use MediaWiki\Output\OutputPage;
use MediaWikiIntegrationTestCase;

/**
 * @covers \MediaWiki\Extension\Gtm\Hooks
 * @group Database
 */
class HooksTest extends MediaWikiIntegrationTestCase {

	/**
	 * @param array $overrides
	 * @return HashConfig
	 */
	private function makeConfig( array $overrides = [] ): HashConfig {
		return new HashConfig( $overrides + [
			'GtmId' => 'GTM-ABC123',
			'GtmNoScript' => true,
			'GtmAttribs' => [],
			'GtmData' => [],
			'GtmBeforeTag' => '',
			'GtmAfterTag' => '',
			'GtmTagGatewayPath' => '/metrics',
			'GtmTagGateway' => false,
			'GtmConsentMode' => false,
			'GtmConsentDefaults' => [],
		] );
	}

	/**
	 * @return OutputPage
	 */
	private function makeOutputPage(): OutputPage {
		$context = new RequestContext();
		$context->setTitle( \Title::newFromText( 'Main Page' ) );
		return new OutputPage( $context );
	}

	public function testNoOutputWhenContainerIdMissing() {
		$out = $this->makeOutputPage();
		$hooks = new Hooks( $this->makeConfig( [ 'GtmId' => '' ] ) );
		$hooks->onBeforePageDisplay( $out, $out->getSkin() );
		$this->assertArrayNotHasKey( 'gtm-script', $out->getHeadItemsArray() );
	}

	public function testNoOutputWhenContainerIdInvalid() {
		$out = $this->makeOutputPage();
		$hooks = new Hooks( $this->makeConfig( [ 'GtmId' => 'not-a-real-id' ] ) );
		$hooks->onBeforePageDisplay( $out, $out->getSkin() );
		$this->assertArrayNotHasKey( 'gtm-script', $out->getHeadItemsArray() );
	}

	public function testInjectsGtmScript() {
		$out = $this->makeOutputPage();
		$hooks = new Hooks( $this->makeConfig() );
		$hooks->onBeforePageDisplay( $out, $out->getSkin() );
		$items = $out->getHeadItemsArray();
		$this->assertArrayHasKey( 'gtm-script', $items );
		$this->assertStringContainsString( 'GTM-ABC123', $items['gtm-script'] );
		$this->assertArrayNotHasKey( 'gtm-consent', $items );
	}

	public function testConsentScriptIsInjectedWhenEnabled() {
		$out = $this->makeOutputPage();
		$hooks = new Hooks( $this->makeConfig( [
			'GtmConsentMode' => true,
			'GtmConsentDefaults' => [ 'ad_storage' => 'denied' ],
		] ) );
		$hooks->onBeforePageDisplay( $out, $out->getSkin() );
		$items = $out->getHeadItemsArray();
		$this->assertArrayHasKey( 'gtm-consent', $items );
		$this->assertStringContainsString( 'consent', $items['gtm-consent'] );
	}

	public function testBeforeAndAfterTags() {
		$out = $this->makeOutputPage();
		$hooks = new Hooks( $this->makeConfig( [
			'GtmBeforeTag' => '<!-- before -->',
			'GtmAfterTag' => '<!-- after -->',
		] ) );
		$hooks->onBeforePageDisplay( $out, $out->getSkin() );
		$items = $out->getHeadItemsArray();
		$this->assertSame( '<!-- before -->', $items['gtm-before'] );
		$this->assertSame( '<!-- after -->', $items['gtm-after'] );
	}

	public function testNoScriptAppended() {
		$hooks = new Hooks( $this->makeConfig() );
		$text = '';
		$skin = $this->makeOutputPage()->getSkin();
		$hooks->onSkinAfterBottomScripts( $skin, $text );
		$this->assertStringContainsString( 'ns.html?id=GTM-ABC123', $text );
	}

	public function testNoScriptSuppressedWhenDisabled() {
		$hooks = new Hooks( $this->makeConfig( [ 'GtmNoScript' => false ] ) );
		$text = '';
		$skin = $this->makeOutputPage()->getSkin();
		$hooks->onSkinAfterBottomScripts( $skin, $text );
		$this->assertSame( '', $text );
	}

	public function testNoScriptSuppressedWhenGatewayEnabled() {
		$hooks = new Hooks( $this->makeConfig( [ 'GtmTagGateway' => true ] ) );
		$text = '';
		$skin = $this->makeOutputPage()->getSkin();
		$hooks->onSkinAfterBottomScripts( $skin, $text );
		$this->assertSame( '', $text );
	}
}
