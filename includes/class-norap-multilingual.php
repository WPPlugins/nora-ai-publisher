<?php
/**
 * Hands the language of each article to Polylang or WPML, when the site
 * uses one of them.
 *
 * The backend publishes one post per language. With every post it sends two
 * meta values: norap_lang (our language code) and norap_group (the same value
 * for all the language versions of one article). After WordPress saves such
 * a post, this class gives it its language in Polylang or WPML and links it
 * to the other versions of the same article, so each language's blog shows
 * its own posts and the language switcher moves between translations.
 *
 * On a site without Polylang or WPML nothing happens.
 *
 * @package Nora_AI_Publisher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Norap_Multilingual
 */
class Norap_Multilingual {

	/**
	 * Our codes whose WordPress locale is not simply "<code>_XX".
	 * The first locale found on the site wins.
	 */
	const LOCALE_HINTS = array(
		'zh'    => array( 'zh_CN', 'zh_SG' ),
		'zh-tw' => array( 'zh_TW', 'zh_HK' ),
		'no'    => array( 'nb_NO', 'nn_NO' ),
		'he'    => array( 'he_IL' ),
		'tl'    => array( 'tl', 'fil' ),
	);

	/**
	 * Hook into WordPress.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_meta' ) );
		add_action( 'rest_after_insert_post', array( $this, 'after_rest_insert' ), 20, 1 );
	}

	/**
	 * Let the REST API accept the two values the backend sends.
	 */
	public function register_meta() {
		foreach ( array( 'norap_lang', 'norap_group' ) as $key ) {
			register_post_meta(
				'post',
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => function ( $allowed, $meta_key, $post_id ) {
						return current_user_can( 'edit_post', $post_id );
					},
				)
			);
		}
	}

	/**
	 * After a post is saved through the REST API, set its language and link
	 * it to its other language versions.
	 *
	 * @param WP_Post $post The saved post.
	 */
	public function after_rest_insert( $post ) {
		$lang  = get_post_meta( $post->ID, 'norap_lang', true );
		$group = get_post_meta( $post->ID, 'norap_group', true );
		if ( ! $lang || ! $group ) {
			return;
		}

		if ( function_exists( 'pll_set_post_language' ) && function_exists( 'pll_languages_list' ) ) {
			$this->apply_polylang( $post->ID, $lang, $group );
		} elseif ( has_filter( 'wpml_active_languages' ) ) {
			$this->apply_wpml( $post->ID, $lang, $group );
		}
	}

	/**
	 * Find the site's language that matches one of our codes.
	 *
	 * @param string $code      Our language code, e.g. "fr" or "zh-tw".
	 * @param array  $languages Site language code => WordPress locale.
	 * @return string|null The site's code, or null when the site lacks it.
	 */
	private static function match_language( $code, $languages ) {
		$code = strtolower( $code );

		if ( isset( self::LOCALE_HINTS[ $code ] ) ) {
			foreach ( self::LOCALE_HINTS[ $code ] as $locale ) {
				$found = array_search( $locale, $languages, true );
				if ( false !== $found ) {
					return $found;
				}
			}
		}

		if ( isset( $languages[ $code ] ) ) {
			return $code;
		}

		foreach ( $languages as $site_code => $locale ) {
			if ( strtolower( strtok( (string) $locale, '_' ) ) === $code ) {
				return $site_code;
			}
		}

		return null;
	}

	/**
	 * Other posts of the same article, as post IDs.
	 *
	 * @param int    $post_id This post.
	 * @param string $group   The article's group value.
	 * @return int[]
	 */
	private static function group_posts( $post_id, $group ) {
		return get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => 'any',
				'posts_per_page'   => 50,
				'fields'           => 'ids',
				'post__not_in'     => array( $post_id ),
				'meta_key'         => 'norap_group', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $group, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'suppress_filters' => true,
				'lang'             => '', // Polylang: every language.
			)
		);
	}

	/**
	 * Polylang: set the language, then link all versions together.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Our language code.
	 * @param string $group   The article's group value.
	 */
	private function apply_polylang( $post_id, $lang, $group ) {
		$languages = array_combine(
			pll_languages_list( array( 'fields' => 'slug' ) ),
			pll_languages_list( array( 'fields' => 'locale' ) )
		);
		$site_lang = self::match_language( $lang, $languages ? $languages : array() );
		if ( ! $site_lang ) {
			return;
		}

		pll_set_post_language( $post_id, $site_lang );

		if ( ! function_exists( 'pll_save_post_translations' ) || ! function_exists( 'pll_get_post_language' ) ) {
			return;
		}
		$translations = array( $site_lang => $post_id );
		foreach ( self::group_posts( $post_id, $group ) as $other_id ) {
			$other_lang = pll_get_post_language( $other_id );
			if ( $other_lang && ! isset( $translations[ $other_lang ] ) ) {
				$translations[ $other_lang ] = $other_id;
			}
		}
		if ( count( $translations ) > 1 ) {
			pll_save_post_translations( $translations );
		}
	}

	/**
	 * WPML: set the language and join the translation group of the
	 * article's first post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Our language code.
	 * @param string $group   The article's group value.
	 */
	private function apply_wpml( $post_id, $lang, $group ) {
		$active    = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
		$languages = array();
		foreach ( (array) $active as $site_code => $info ) {
			$languages[ $site_code ] = isset( $info['default_locale'] ) ? $info['default_locale'] : $site_code;
		}
		$site_lang = self::match_language( $lang, $languages );
		if ( ! $site_lang ) {
			return;
		}

		$trid        = false;
		$source_lang = null;
		$others      = self::group_posts( $post_id, $group );
		if ( $others ) {
			$first       = min( $others );
			$trid        = apply_filters( 'wpml_element_trid', null, $first, 'post_post' );
			$details     = apply_filters( 'wpml_element_language_details', null, array( 'element_id' => $first, 'element_type' => 'post' ) );
			$source_lang = ( $details && ! empty( $details->language_code ) ) ? $details->language_code : null;
			if ( $source_lang === $site_lang ) {
				$source_lang = null;
			}
		}

		do_action(
			'wpml_set_element_language_details',
			array(
				'element_id'           => $post_id,
				'element_type'         => 'post_post',
				'trid'                 => $trid ? $trid : false,
				'language_code'        => $site_lang,
				'source_language_code' => $source_lang,
			)
		);
	}
}
