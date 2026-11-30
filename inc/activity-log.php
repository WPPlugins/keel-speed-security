<?php
/**
 * Activity log: who changed what in wp-admin.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add an activity entry.
 *
 * @param string $action Short action label, e.g.
 * @param string $object What it applied to.
 * @param string $context Category: plugin, theme, core, user, settings, content.
 */
function keel_activity( $action, $object = '', $context = '' ) {
	$user = wp_get_current_user();
	$who  = $user->exists() ? $user->user_login : ( wp_doing_cron() ? 'WP-Cron' : ( defined( 'WP_CLI' ) && WP_CLI ? 'WP-CLI' : '-' ) );

	keel_log_add( 'activity', $context, $action, $who, array( 'object' => wp_strip_all_tags( $object ) ) );
}

if ( ! keel_setting( 'activity_enabled' ) ) {
	return;
}

/**
 * Plugin name from its file.
 *
 * @param string $file Plugin file.
 * @return string
 */
function keel_activity_plugin_name( $file ) {
	$path = keel_plugins_dir() . '/' . $file;
	if ( file_exists( $path ) ) {
		$data = get_file_data( $path, array( 'Name' => 'Plugin Name', 'Version' => 'Version' ) );
		if ( $data['Name'] ) {
			return $data['Name'] . ( $data['Version'] ? ' ' . $data['Version'] : '' );
		}
	}
	return $file;
}

// Plugins.

add_action( 'activated_plugin', function ( $file ) { keel_activity( __( 'Plugin activated', 'keel-speed-security' ), keel_activity_plugin_name( $file ), 'plugin' ); } );
add_action( 'deactivated_plugin', function ( $file ) { keel_activity( __( 'Plugin deactivated', 'keel-speed-security' ), keel_activity_plugin_name( $file ), 'plugin' ); } );
add_action(
	'deleted_plugin',
	function ( $file, $deleted ) {
		if ( $deleted ) {
			keel_activity( __( 'Plugin deleted', 'keel-speed-security' ), $file, 'plugin' );
		}
	},
	10,
	2
);

// Installs and updates.

add_action(
	'upgrader_process_complete',
	function ( $upgrader, $extra ) {
		$type   = $extra['type'] ?? '';
		$action = $extra['action'] ?? '';

		if ( 'core' === $type ) {
			keel_activity( __( 'WordPress updated', 'keel-speed-security' ), get_bloginfo( 'version' ), 'core' );
			return;
		}

		if ( 'plugin' === $type ) {
			$files = $extra['plugins'] ?? ( isset( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() );
			if ( 'install' === $action && ! $files && method_exists( $upgrader, 'plugin_info' ) ) {
				$files = array_filter( array( $upgrader->plugin_info() ) );
			}
			foreach ( $files as $file ) {
				keel_activity( 'install' === $action ? __( 'Plugin installed', 'keel-speed-security' ) : __( 'Plugin updated', 'keel-speed-security' ), keel_activity_plugin_name( $file ), 'plugin' );
			}
		}

		if ( 'theme' === $type ) {
			$themes = $extra['themes'] ?? ( isset( $extra['theme'] ) ? array( $extra['theme'] ) : array() );
			if ( 'install' === $action && ! $themes && method_exists( $upgrader, 'theme_info' ) ) {
				$info   = $upgrader->theme_info();
				$themes = $info ? array( $info->get_stylesheet() ) : array();
			}
			foreach ( $themes as $theme ) {
				keel_activity( 'install' === $action ? __( 'Theme installed', 'keel-speed-security' ) : __( 'Theme updated', 'keel-speed-security' ), $theme, 'theme' );
			}
		}
	},
	10,
	2
);

add_action( 'switch_theme', function ( $name ) { keel_activity( __( 'Theme switched', 'keel-speed-security' ), $name, 'theme' ); } );
add_action( 'deleted_theme', function ( $stylesheet, $deleted ) { if ( $deleted ) { keel_activity( __( 'Theme deleted', 'keel-speed-security' ), $stylesheet, 'theme' ); } }, 10, 2 );

// Users.

add_action(
	'user_register',
	function ( $id ) {
		$user = get_userdata( $id );
		keel_activity( __( 'User created', 'keel-speed-security' ), $user ? $user->user_login . ' (' . implode( ', ', $user->roles ) . ')' : '#' . $id, 'user' );
	}
);

add_action(
	'delete_user',
	function ( $id ) {
		$user = get_userdata( $id );
		keel_activity( __( 'User deleted', 'keel-speed-security' ), $user ? $user->user_login : '#' . $id, 'user' );
	}
);

add_action(
	'set_user_role',
	function ( $id, $role, $old ) {
		if ( $old ) {
			$user = get_userdata( $id );
			/* translators: 1: old roles, 2: new role */
			keel_activity( __( 'Role changed', 'keel-speed-security' ), ( $user ? $user->user_login : '#' . $id ) . ': ' . sprintf( __( '%1$s to %2$s', 'keel-speed-security' ), implode( ', ', $old ), $role ), 'user' );
		}
	},
	10,
	3
);

add_action(
	'profile_update',
	function ( $id, $old ) {
		$user = get_userdata( $id );
		if ( $user && $old->user_pass !== $user->user_pass ) {
			keel_activity( __( 'Password changed', 'keel-speed-security' ), $user->user_login, 'user' );
		}
		if ( $user && $old->user_email !== $user->user_email ) {
			keel_activity( __( 'Email changed', 'keel-speed-security' ), $user->user_login . ': ' . $old->user_email . ' to ' . $user->user_email, 'user' );
		}
	},
	10,
	2
);

add_action( 'after_password_reset', function ( $user ) { keel_activity( __( 'Password reset', 'keel-speed-security' ), $user->user_login, 'user' ); } );

// Settings.

add_action(
	'updated_option',
	function ( $option, $old, $new ) {
		$watched = array(
			'siteurl'             => __( 'WordPress address', 'keel-speed-security' ),
			'home'                => __( 'Site address', 'keel-speed-security' ),
			'admin_email'         => __( 'Administration email', 'keel-speed-security' ),
			'users_can_register'  => __( 'Anyone can register', 'keel-speed-security' ),
			'default_role'        => __( 'New user default role', 'keel-speed-security' ),
			'blog_public'         => __( 'Search engine visibility', 'keel-speed-security' ),
			'permalink_structure' => __( 'Permalinks', 'keel-speed-security' ),
			'blogname'            => __( 'Site title', 'keel-speed-security' ),
			'show_on_front'       => __( 'Homepage displays', 'keel-speed-security' ),
			'page_on_front'       => __( 'Homepage', 'keel-speed-security' ),
		);

		if ( isset( $watched[ $option ] ) ) {
			$fmt = function ( $v ) {
				return is_scalar( $v ) ? (string) $v : wp_json_encode( $v );
			};
			keel_activity( __( 'Setting changed', 'keel-speed-security' ), $watched[ $option ] . ': "' . $fmt( $old ) . '" to "' . $fmt( $new ) . '"', 'settings' );
		}

		if ( KEEL_SETTINGS_OPTION === $option ) {
			$changed = array();
			foreach ( (array) $new as $key => $value ) {
				if ( '_section' !== $key && ( $old[ $key ] ?? null ) !== $value ) {
					$changed[] = $key;
				}
			}
			if ( $changed ) {
				keel_activity( __( 'Keel changed', 'keel-speed-security' ), implode( ', ', array_slice( $changed, 0, 8 ) ) . ( count( $changed ) > 8 ? '…' : '' ), 'settings' );
			}
		}
	},
	10,
	3
);

// Content.

$keel_activity_content = function ( $post_id, $label ) {
	$post = get_post( $post_id );
	if ( ! $post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || in_array( $post->post_type, array( 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_global_styles' ), true ) ) {
		return;
	}
	$type = get_post_type_object( $post->post_type );
	keel_activity( $label, ( $type ? $type->labels->singular_name . ': ' : '' ) . ( $post->post_title ?: '#' . $post->ID ), 'content' );
};

add_action( 'wp_trash_post', function ( $id ) use ( $keel_activity_content ) { $keel_activity_content( $id, __( 'Moved to trash', 'keel-speed-security' ) ); } );
add_action( 'before_delete_post', function ( $id ) use ( $keel_activity_content ) { $keel_activity_content( $id, __( 'Deleted permanently', 'keel-speed-security' ) ); } );
add_action( 'export_wp', function () { keel_activity( __( 'Content exported', 'keel-speed-security' ), '', 'content' ); } );

unset( $keel_activity_content );
