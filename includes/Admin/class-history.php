<?php
/**
 * History page AJAX controller.
 *
 * @package Businora\ImageGenerator\Admin
 */

namespace Businora\ImageGenerator\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Businora\ImageGenerator\Security\NonceManager;

/**
 * History controller.
 *
 * Registers AJAX actions for fetching paginated history rows
 * and deleting individual history records.
 */
class History {

	/**
	 * Number of rows returned per page / fetch.
	 */
	const PER_PAGE = 20;

	/**
	 * Registers all AJAX action hooks for the history page.
	 */
	public function register(): void {
		add_action( 'wp_ajax_businora_history_fetch',  [ $this, 'handle_fetch' ] );
		add_action( 'wp_ajax_businora_history_delete', [ $this, 'handle_delete' ] );
	}

	// ── AJAX Handlers ─────────────────────────────────────────────────────────

	/**
	 * Fetches a paginated, filtered slice of history records.
	 *
	 * Expected POST parameters:
	 *   nonce      — Security nonce.
	 *   page       — Page number (1-based).
	 *   type       — 'featured' | 'inline' | '' (all).
	 *   status     — 'success' | 'error' | '' (all).
	 *   search     — Partial post title search string.
	 *   date_from  — MySQL date string YYYY-MM-DD.
	 *   date_to    — MySQL date string YYYY-MM-DD.
	 */
	public function handle_fetch(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify( 'history_fetch', sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ) );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'code' => 'FORBIDDEN', 'message' => __( 'Permission denied.', 'businora-ai-post-image-generator' ) ], 403 );
		}

		global $wpdb;

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$page      = max( 1, absint( $_POST['page'] ?? 1 ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$type      = sanitize_key( wp_unslash( $_POST['type']   ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$status    = sanitize_key( wp_unslash( $_POST['status'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$search    = sanitize_text_field( wp_unslash( $_POST['search']    ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$date_from = sanitize_text_field( wp_unslash( $_POST['date_from'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$date_to   = sanitize_text_field( wp_unslash( $_POST['date_to']   ?? '' ) );

		$table  = $wpdb->prefix . 'businora_history';
		$offset = ( $page - 1 ) * self::PER_PAGE;
		$can_edit_others = current_user_can( 'edit_others_posts' );

		// Build WHERE clauses dynamically.
		$where  = '1=1';
		$params = [];

		if ( in_array( $type, [ 'featured', 'inline' ], true ) ) {
			$where   .= ' AND h.image_type = %s';
			$params[] = $type;
		}

		if ( in_array( $status, [ 'success', 'error' ], true ) ) {
			$where   .= ' AND h.status = %s';
			$params[] = $status;
		}

		if ( '' !== $date_from && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_from ) ) {
			$where   .= ' AND DATE(h.created_at) >= %s';
			$params[] = $date_from;
		}

		if ( '' !== $date_to && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_to ) ) {
			$where   .= ' AND DATE(h.created_at) <= %s';
			$params[] = $date_to;
		}

		// Post title search via LEFT JOIN.
		$join = "LEFT JOIN {$wpdb->posts} p ON p.ID = h.post_id";
		if ( ! $can_edit_others ) {
			$where   .= ' AND p.post_author = %d';
			$params[] = get_current_user_id();
		}
		if ( '' !== $search ) {
			$where   .= ' AND p.post_title LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $search ) . '%';
		}

		// Total count.
		$count_sql = "SELECT COUNT(*) FROM {$table} h {$join} WHERE {$where}";
		if ( empty( $params ) ) {
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$params ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		// Data rows.
		$data_sql = "SELECT h.id, h.post_id, h.image_type, h.heading, h.heading_level, h.heading_index, h.provider, h.status,
			h.attachment_id, h.image_url, h.model, h.error_code, h.error_message,
			h.width, h.height, h.format, h.created_at,
			p.post_title
			FROM {$table} h {$join}
			WHERE {$where}
			ORDER BY h.created_at DESC
			LIMIT %d OFFSET %d";

		$all_params = array_merge( $params, [ self::PER_PAGE, $offset ] );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $data_sql, ...$all_params ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$output = [];
		foreach ( $rows as $row ) {
			$thumb_url = '';
			if ( $row->attachment_id ) {
				$thumb = wp_get_attachment_image_src( (int) $row->attachment_id, [ 80, 80 ] );
				if ( $thumb ) {
					$thumb_url = $thumb[0];
				}
			}

			$output[] = [
				'id'            => (int) $row->id,
				'post_id'       => (int) $row->post_id,
				'post_title'    => esc_html( $row->post_title ?? __( '(Unknown)', 'businora-ai-post-image-generator' ) ),
				'post_edit_url' => esc_url( (string) get_edit_post_link( (int) $row->post_id ) ),
				'image_type'    => esc_html( $row->image_type ),
				'heading'       => esc_html( $row->heading ?? '' ),
				'heading_level' => esc_html( $row->heading_level ?? '' ),
				'heading_index' => isset( $row->heading_index ) ? (int) $row->heading_index : -1,
				'provider'      => esc_html( $row->provider ),
				'model'         => esc_html( $row->model ?? '' ),
				'status'        => esc_html( $row->status ),
				'error_code'    => esc_html( $row->error_code ?? '' ),
				'error_message' => esc_html( $row->error_message ?? '' ),
				'image_url'     => esc_url( $row->image_url ?? '' ),
				'thumb_url'     => esc_url( $thumb_url ),
				'width'         => $row->width ? (int) $row->width : null,
				'height'        => $row->height ? (int) $row->height : null,
				'format'        => esc_html( $row->format ?? '' ),
				'created_at'    => esc_html( $row->created_at ),
				'created_human' => esc_html( human_time_diff( (int) strtotime( $row->created_at ), (int) current_time( 'timestamp' ) ) . ' ' . __( 'ago', 'businora-ai-post-image-generator' ) ),
			];
		}

		wp_send_json_success( [
			'rows'        => $output,
			'total'       => $total,
			'page'        => $page,
			'per_page'    => self::PER_PAGE,
			'total_pages' => (int) ceil( $total / self::PER_PAGE ),
		] );
	}

	/**
	 * Deletes a single history record by ID.
	 *
	 * Removes the DB row only — the Media Library attachment is preserved.
	 *
	 * Expected POST parameters:
	 *   nonce      — Security nonce.
	 *   history_id — The row ID to delete.
	 */
	public function handle_delete(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify( 'history_delete', sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ) );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'code' => 'FORBIDDEN', 'message' => __( 'Permission denied.', 'businora-ai-post-image-generator' ) ], 403 );
		}

		global $wpdb;

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$history_id = absint( $_POST['history_id'] ?? 0 );
		if ( ! $history_id ) {
			wp_send_json_error( [ 'code' => 'INVALID_ID', 'message' => __( 'Invalid history ID.', 'businora-ai-post-image-generator' ) ] );
		}

		$table = $wpdb->prefix . 'businora_history';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$post_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT post_id FROM ' . esc_sql( $table ) . ' WHERE id = %d',
				$history_id
			)
		);
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( [ 'code' => 'FORBIDDEN', 'message' => __( 'You do not have permission to delete this history record.', 'businora-ai-post-image-generator' ) ], 403 );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->delete( $table, [ 'id' => $history_id ], [ '%d' ] );

		if ( false === $result ) {
			wp_send_json_error( [ 'code' => 'DB_ERROR', 'message' => __( 'Failed to delete the history record.', 'businora-ai-post-image-generator' ) ] );
		}

		wp_send_json_success( [
			'message'    => __( 'History record deleted.', 'businora-ai-post-image-generator' ),
			'history_id' => $history_id,
		] );
	}
}
