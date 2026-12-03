<?php
/**
 * Admin detail output: stored bodies are re-filtered before they reach the browser.
 *
 * @package Inquiry_Form_Inbox
 */

declare( strict_types = 1 );

namespace Ifi\Tests\Integration;

use Ifi\Tests\IfiTestCase;
use Ifi\Tests\Reflect;

/**
 * Covers render_stored_body().
 */
final class AdminRenderTest extends IfiTestCase {

	public function test_stored_bodies_are_filtered_before_the_admin_detail_view(): void {
		$html = '<script>alert(1)</script><p style="color:rgba(0,0,0,.5)">x</p>';

		$out = (string) Reflect::call( 'render_stored_body', array( $html ) );

		$this->assertStringNotContainsString( '<script', $out );
		$this->assertStringContainsString( 'rgba(0,0,0,.5)', $out );
	}

	public function test_language_add_button_starts_disabled_until_a_language_is_picked(): void {
		$slots = array(
			array( 'lang' => '' ),
			array( 'lang' => 'zh-hans' ),
		);

		ob_start();
		Reflect::call( 'render_lang_bar', array( 'autoreply', $slots, 0 ) );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'name="newlang"', $html );
		$this->assertStringContainsString( '<option value="">', $html );
		$this->assertStringContainsString( 'value="en"', $html );
		$this->assertStringNotContainsString( 'value="zh-hans"', $html );
		$this->assertMatchesRegularExpression( '/<button type="submit" class="button button-small" disabled>/', $html );
	}

	public function test_view_mode_is_disabled_for_inquiries(): void {
		$types = (array) Reflect::call( 'disable_view_mode', array( array( 'post', 'page', 'ifi_inquiry' ) ) );

		$this->assertContains( 'post', $types );
		$this->assertNotContains( 'ifi_inquiry', $types );
	}

	public function test_bulk_actions_trash_restore_and_permanently_delete(): void {
		$id = (int) wp_insert_post(
			array(
				'post_type'   => 'ifi_inquiry',
				'post_status' => 'publish',
				'post_title'  => 'Bulk fixture',
			)
		);

		Reflect::call( 'run_bulk_action', array( 'trash', array( $id ) ) );
		$this->assertSame( 'trash', get_post_status( $id ) );

		Reflect::call( 'run_bulk_action', array( 'untrash', array( $id ) ) );
		$this->assertSame( 'publish', get_post_status( $id ) );

		Reflect::call( 'run_bulk_action', array( 'trash', array( $id ) ) );
		Reflect::call( 'run_bulk_action', array( 'delete', array( $id ) ) );
		$this->assertNull( get_post( $id ) );
	}

	public function test_bulk_delete_only_removes_trashed_records(): void {
		$id = (int) wp_insert_post(
			array(
				'post_type'   => 'ifi_inquiry',
				'post_status' => 'publish',
				'post_title'  => 'Not trashed',
			)
		);

		Reflect::call( 'run_bulk_action', array( 'delete', array( $id ) ) );

		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_empty_trash_button_is_recognised_as_delete_all(): void {
		$original = $_REQUEST;

		try {
			$_REQUEST = array( 'delete_all' => 'Empty Trash' );
			$this->assertSame( 'delete_all', Reflect::call( 'current_bulk_action', array() ) );

			$_REQUEST = array( 'delete_all2' => 'Empty Trash' );
			$this->assertSame( 'delete_all', Reflect::call( 'current_bulk_action', array() ) );
		} finally {
			$_REQUEST = $original;
		}
	}

	public function test_inquiry_badge_follows_the_triage_order(): void {
		$today = $this->make_inquiry();
		$this->assertSame( 'new', $this->badge_state( $today ) );

		update_post_meta( $today, 'ifi_inquiry_viewed', time() );
		$this->assertSame( 'pending', $this->badge_state( $today ) );

		update_post_meta( $today, 'ifi_inquiry_contacted', time() );
		$this->assertSame( 'contacted', $this->badge_state( $today ) );

		update_post_meta( $today, 'ifi_inquiry_spam', 'honeypot' );
		$this->assertSame( 'spam', $this->badge_state( $today ) );

		$older = $this->make_inquiry( 2 );
		$this->assertSame( 'pending', $this->badge_state( $older ) );

		wp_trash_post( $today );
		$this->assertNull( Reflect::call( 'inquiry_badge', array( $today ) ) );
	}

	/* ------------------------------------------------------------ 菜单数字角标 */

	public function test_menu_badge_counts_todays_inquiries_only(): void {
		$this->make_inquiry();
		$this->make_inquiry();
		$this->make_inquiry( 2 );

		$spam = $this->make_inquiry();
		update_post_meta( $spam, 'ifi_inquiry_spam', 'honeypot' );

		$html = (string) Reflect::call( 'menu_badge', array( 'Inquiries' ) );

		$this->assertStringStartsWith( 'Inquiries', $html );
		$this->assertStringContainsString( 'ifi-menu-badge count-2', $html );
		$this->assertStringContainsString( '<span class="count" aria-hidden="true">2</span>', $html );
		$this->assertStringContainsString( 'class="screen-reader-text"', $html );

		// 内层数字不能叫 pending-count：edit-comments.js 会把页面上每个 span.pending-count
		// 重算成评论数，站在「评论」列表页时角标会被改写。
		$this->assertStringNotContainsString( 'pending-count', $html );
	}

	public function test_menu_badge_is_not_rendered_when_nothing_arrived_today(): void {
		$this->make_inquiry( 3 );

		$this->assertSame( 'Inquiries', Reflect::call( 'menu_badge', array( 'Inquiries' ) ) );
	}

	public function test_menu_badge_is_hidden_from_users_without_the_view_capability(): void {
		$this->make_inquiry();
		wp_set_current_user( 0 );

		$this->assertSame( 'Inquiries', Reflect::call( 'menu_badge', array( 'Inquiries' ) ) );
	}

	public function test_menu_badge_is_attached_to_the_inquiries_menu_item_only(): void {
		$this->make_inquiry();

		global $menu;
		$original = $menu;

		try {
			$menu = array(
				2  => array( 'Dashboard', 'read', 'index.php' ),
				26 => array( 'Inquiries', 'ifi_view_inquiries', 'ifi-inquiry', 'Inquiries', 'menu-top', 'toplevel_page_ifi-inquiry', 'dashicons-email' ),
			);

			Reflect::call( 'add_menu_badge' );
			// 第二次执行不得再叠一个角标（admin_menu 在测试里会被重复触发）
			Reflect::call( 'add_menu_badge' );

			$this->assertSame( 1, substr_count( (string) $menu[26][0], 'ifi-menu-badge' ) );
			$this->assertStringContainsString( 'count-1', (string) $menu[26][0] );
			$this->assertSame( 'Dashboard', $menu[2][0] );
		} finally {
			$menu = $original;
		}
	}

	/** 创建一条指定天数的询盘，日期同时写 post_date 与 post_date_gmt */
	private function make_inquiry( int $days_ago = 0 ): int {
		$date = gmdate( 'Y-m-d H:i:s', time() - $days_ago * DAY_IN_SECONDS );
		return (int) wp_insert_post(
			array(
				'post_type'     => 'ifi_inquiry',
				'post_status'   => 'publish',
				'post_title'    => 'Badge fixture',
				'post_date'     => get_date_from_gmt( $date ),
				'post_date_gmt' => $date,
			)
		);
	}

	private function badge_state( int $post_id ): ?string {
		$badge = Reflect::call( 'inquiry_badge', array( $post_id ) );
		return is_array( $badge ) ? (string) ( $badge['state'] ?? '' ) : null;
	}
}
