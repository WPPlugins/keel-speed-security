<?php
/**
 * Database cleanup.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KEEL_DB_CRON = 'keel_db_cleanup';

/**
 * Item definitions with live counts.
 *
 * @return array Key => { label, help, count }.
 */
function keel_db_items() {
	global $wpdb;

	$cutoff = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	return array(
		'revisions'      => array(
			'label' => __( 'Revisions older than 30 days', 'keel-speed-security' ),
			'help'  => __( 'Old saved copies of pages and posts. Recent ones stay so mistakes can still be undone.', 'keel-speed-security' ),
			'count' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_modified_gmt < %s", $cutoff ) ),
		),
		'auto_drafts'    => array(
			'label' => __( 'Unused auto-drafts', 'keel-speed-security' ),
			'help'  => __( 'Created every time "Add New" is opened, even if nothing was written.', 'keel-speed-security' ),
			'count' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" ),
		),
		'trash_posts'    => array(
			'label' => __( 'Trashed content', 'keel-speed-security' ),
			'help'  => __( 'Pages and posts in the trash. WordPress empties it after 30 days anyway.', 'keel-speed-security' ),
			'count' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'" ),
		),
		'spam_comments'  => array(
			'label' => __( 'Spam comments', 'keel-speed-security' ),
			'help'  => __( 'Comments marked as spam.', 'keel-speed-security' ),
			'count' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'" ),
		),
		'trash_comments' => array(
			'label' => __( 'Trashed comments', 'keel-speed-security' ),
			'help'  => __( 'Comments in the trash.', 'keel-speed-security' ),
			'count' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash'" ),
		),
		'transients'     => array(
			'label' => __( 'Expired temporary data', 'keel-speed-security' ),
			'help'  => __( 'Short-lived cached values (transients) that expired but were never deleted.', 'keel-speed-security' ),
			'count' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) ),
		),
		'orphan_meta'    => array(
			'label' => __( 'Leftover data of deleted content', 'keel-speed-security' ),
			'help'  => __( 'Custom field values whose page or post no longer exists.', 'keel-speed-security' ),
			'count' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" ),
		),
	);
	// phpcs:enable
}

/**
 * Clean one item.
 *
 * @param string $item Item key.
 * @return int Rows removed.
 */
function keel_db_clean( $item ) {
	global $wpdb;

	$removed = 0;
	$cutoff  = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );

	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Long-running task.
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	switch ( $item ) {
		case 'revisions':
			do {
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_modified_gmt < %s LIMIT 500", $cutoff ) );
				foreach ( $ids as $id ) {
					$removed += wp_delete_post_revision( (int) $id ) ? 1 : 0;
				}
			} while ( count( $ids ) === 500 );
			break;

		case 'auto_drafts':
		case 'trash_posts':
			$status = 'auto_drafts' === $item ? 'auto-draft' : 'trash';
			do {
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = %s LIMIT 500", $status ) );
				foreach ( $ids as $id ) {
					$removed += wp_delete_post( (int) $id, true ) ? 1 : 0;
				}
			} while ( count( $ids ) === 500 );
			break;

		case 'spam_comments':
		case 'trash_comments':
			$status = 'spam_comments' === $item ? 'spam' : 'trash';
			do {
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved = %s LIMIT 500", $status ) );
				foreach ( $ids as $id ) {
					$removed += wp_delete_comment( (int) $id, true ) ? 1 : 0;
				}
			} while ( count( $ids ) === 500 );
			break;

		case 'transients':
			$before = (int) keel_db_items()['transients']['count'];
			delete_expired_transients( true );
			$removed = $before;
			break;

		case 'orphan_meta':
			$removed = (int) $wpdb->query( "DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" );
			wp_cache_flush_group( 'post_meta' );
			break;
	}
	// phpcs:enable

	return $removed;
}

/**
 * Size of this site's tables and reclaimable space.
 *
 * @return array { size, overhead, tables }.
 */
function keel_db_size() {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	$size     = 0;
	$overhead = 0;
	foreach ( (array) $rows as $row ) {
		$size     += (int) $row->Data_length + (int) $row->Index_length; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		$overhead += (int) $row->Data_free; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	}

	return array( 'size' => $size, 'overhead' => $overhead, 'tables' => count( (array) $rows ) );
}

