<?php

declare(strict_types=1);

namespace MediaWiki\Extension\Gtm\Test\Unit;

use MediaWiki\Config\HashConfig;
use MediaWiki\Extension\Gtm\Hooks;
use MediaWikiUnitTestCase;
use OutputPage;
use Skin;

/**
 * @covers \MediaWiki\Extension\Gtm\Hooks
 */
class HooksTest extends MediaWikiUnitTestCase {

	/**
	 * GtmId 未設定なら何もしない（addHeadItem が呼ばれない）
	 */
	public function testOnBeforePageDisplayDoesNothingWithoutContainerId(): void {
		$config = new HashConfig( [
			'GtmId' => '',
			'GtmData' => [],
			'GtmAttribs' => null,
			'GtmBeforeTag' => '',
			'GtmAfterTag' => '',
			'GtmTagGatewayPath' => '/q96x',
			'GtmTagGateway' => true,
		] );

		$hooks = new Hooks( $config );

		$out = $this->getMockBuilder( OutputPage::class )
			->disableOriginalConstructor()
			->onlyMethods( [ 'getJSVars', 'addHeadItem', 'getCSP' ] )
			->getMock();

		// addHeadItem が一切呼ばれないこと
		$out->expects( $this->never() )->method( 'addHeadItem' );
		$out->method( 'getJSVars' )->willReturn( [] );
		$out->method( 'getCSP' )->willReturn( null );

		$skin = $this->createMock( Skin::class );

		$hooks->onBeforePageDisplay( $out, $skin );
	}

	/**
	 * ゲートウェイ有効時、/q96x に差し替えた gtm.js が head に挿入され、
	 * dataLayer.push が選択キーの JSON を含む
	 */
	public function testOnBeforePageDisplayInjectsGatewayAndDataLayer(): void {
		$config = new HashConfig( [
			'GtmId' => 'GTM-TESTID',
			'GtmData' => [ 'wgPageName', 'wgUserId' ],
			'GtmAttribs' => null,
			'GtmBeforeTag' => '',
			'GtmAfterTag' => '',
			'GtmTagGatewayPath' => '/q96x',
			'GtmTagGateway' => true,
		] );

		$hooks = new Hooks( $config );

		$jsVars = [
			'wgPageName' => '特別:最近の更新',
			'wgUserId' => 1,
			'wgAction' => 'view',
		];

		$out = $this->getMockBuilder( OutputPage::class )
			->disableOriginalConstructor()
			->onlyMethods( [ 'getJSVars', 'addHeadItem', 'getCSP' ] )
			->getMock();

		$out->method( 'getJSVars' )->willReturn( $jsVars );
		$out->method( 'getCSP' )->willReturn( null );

		// addHeadItem で 'gtm-script' が一度呼ばれ、/q96x?id= と dataLayer.push が含まれる
		$out->expects( $this->atLeastOnce() )
			->method( 'addHeadItem' )
			->with(
				$this->logicalOr(
					$this->equalTo( 'gtm-script' ),
					$this->equalTo( 'gtm-before' ),
					$this->equalTo( 'gtm-after' )
				),
				$this->callback( function ( $html ) use ( $jsVars ) {
					// &amp; などのエスケープが混入していないこと
					$this->assertStringNotContainsString( '&amp;l=', $html );

					// ゲートウェイ先に差し替えられていること
					$this->assertStringContainsString( "j.src='/q96x?id='+i+dl", $html );

					// dataLayer.push に JSON が含まれる（wgPageName と wgUserId のみ）
					$this->assertStringContainsString( 'window.dataLayer.push(', $html );
					$this->assertStringContainsString( '"wgPageName":"特別:最近の更新"', $html );
					$this->assertStringContainsString( '"wgUserId":1', $html );
					$this->assertStringNotContainsString( '"wgAction":"view"', $html ); // 指定外キーは含まれないはず

					// コンテナ ID が使われていること
					$this->assertStringContainsString( ",'GTM-TESTID')", $html );

					return true;
				} )
			);

		$skin = $this->createMock( Skin::class );

		$hooks->onBeforePageDisplay( $out, $skin );
	}

	/**
	 * CSP がある場合、nonce 属性が script に付与される
	 */
	public function testAddsNonceWhenCspPresent(): void {
		$config = new HashConfig( [
			'GtmId' => 'GTM-TESTID',
			'GtmData' => [],
			'GtmAttribs' => null,
			'GtmBeforeTag' => '',
			'GtmAfterTag' => '',
			'GtmTagGatewayPath' => '/q96x',
			'GtmTagGateway' => false,
		] );

		$hooks = new Hooks( $config );

		// 簡易 CSP スタブ
		$cspStub = new class {
			public function getNonce() {
				return 'nonce-abc123';
			}
		};

		$out = $this->getMockBuilder( OutputPage::class )
			->disableOriginalConstructor()
			->onlyMethods( [ 'getJSVars', 'addHeadItem', 'getCSP' ] )
			->getMock();

		$out->method( 'getJSVars' )->willReturn( [] );
		$out->method( 'getCSP' )->willReturn( $cspStub );

		$out->expects( $this->atLeastOnce() )
			->method( 'addHeadItem' )
			->with(
				$this->equalTo( 'gtm-script' ),
				$this->callback( function ( $html ) {
					$this->assertStringContainsString( '<script nonce="nonce-abc123">', $html );
					return true;
				} )
			);

		$skin = $this->createMock( Skin::class );

		$hooks->onBeforePageDisplay( $out, $skin );
	}

	/**
	 * ゲートウェイ有効時は noscript を出さない
	 */
	public function testNoScriptSuppressedWhenGatewayEnabled(): void {
		$config = new HashConfig( [
			'GtmId' => 'GTM-TESTID',
			'GtmNoScript' => true,
			'GtmTagGateway' => true,
		] );

		$hooks = new Hooks( $config );

		$skin = $this->createMock( Skin::class );
		$text = '';

		$hooks->onSkinAfterBottomScripts( $skin, $text );
		$this->assertSame( '', $text, 'Gateway 有効なら noscript は追加しない' );
	}

	/**
	 * ゲートウェイ無効 + noscript 有効なら ns.html の iframe を追加
	 */
	public function testNoScriptAddedWhenEnabledAndIdSet(): void {
		$config = new HashConfig( [
			'GtmId' => 'GTM-TESTID',
			'GtmNoScript' => true,
			'GtmTagGateway' => false,
		] );

		$hooks = new Hooks( $config );

		$skin = $this->createMock( Skin::class );
		$text = '';

		$hooks->onSkinAfterBottomScripts( $skin, $text );

		$this->assertStringContainsString(
			'<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-TESTID"',
			$text
		);
		$this->assertStringContainsString( 'style="display:none;visibility:hidden"', $text );
	}
}
