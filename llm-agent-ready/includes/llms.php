<?php
namespace Lorca\AgentReady;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The site's /llms.txt. Titles and descriptions follow the SEO plugin (or WordPress itself
 * when there is none) and stay up to date by themselves; only edits made on the settings
 * screen are stored, per item.
 */
class Llms {

	const CACHE = 'ar_llms_cache'; // Not ar_llms_txt: an older version uses that name for plain text.

	public static function init() {
		if ( ! Env::on( 'llms' ) ) {
			return;
		}
		foreach ( array( 'save_post', 'deleted_post', 'created_term', 'edited_term', 'delete_term' ) as $h ) {
			add_action( $h, array( __CLASS__, 'flush' ) );
		}
	}

	public static function flush() {
		delete_transient( self::CACHE );
	}

	/** A real file at the site root is served by the web server, before WordPress. */
	public static function file_exists() {
		return is_file( ABSPATH . 'llms.txt' );
	}

	/* ---------- Sections ---------- */

	/** key => array( title, on, kind, name ), after the administrator's choices. */
	public static function sections() {
		$out = array();
		$add = function ( $kind, $name, $label, $on ) use ( &$out ) {
			$out[ $kind . ':' . $name ] = array(
				'title' => $label,
				'on'    => $on,
				'kind'  => $kind,
				'name'  => $name,
			);
		};
		$types = array_filter( get_post_types( array(), 'objects' ), 'is_post_type_viewable' );
		unset( $types['attachment'], $types['elementor_library'], $types['e-landing-page'] );
		$product = $types['product'] ?? null;
		unset( $types['product'] );
		foreach ( array( 'page', 'post' ) as $first ) {
			if ( isset( $types[ $first ] ) ) {
				$add( 'post', $first, $types[ $first ]->labels->name, true );
				unset( $types[ $first ] );
			}
		}
		foreach ( $types as $t ) {
			$add( 'post', $t->name, $t->labels->name, false );
		}
		if ( $product ) {
			$add( 'tax', 'product_cat', 'קטגוריות בחנות', true );
			$add( 'post', 'product', $product->labels->name, false );
		}
		foreach ( array_filter( get_taxonomies( array(), 'objects' ), 'is_taxonomy_viewable' ) as $t ) {
			if ( ! isset( $out[ 'tax:' . $t->name ] ) && ! in_array( $t->name, array( 'post_format', 'product_shipping_class' ), true ) && 0 !== strpos( $t->name, 'pa_' ) && ( 'product_cat' !== $t->name ) ) {
				$add( 'tax', $t->name, $t->labels->name, false );
			}
		}
		foreach ( Settings::get()['llms']['sections'] as $k => $v ) {
			if ( isset( $out[ $k ] ) ) {
				$out[ $k ]['on'] = ! empty( $v['on'] );
				if ( '' !== (string) ( $v['title'] ?? '' ) ) {
					$out[ $k ]['title'] = $v['title'];
				}
			}
		}
		return $out;
	}

	/* ---------- Items ---------- */

	private static function plain( $t ) {
		$t = preg_replace( '#<(/?(p|div|h[1-6]|li|ul|ol|td|tr|section|blockquote)|br)\b[^>]*>#i', ' ', (string) $t );
		$t = html_entity_decode( wp_strip_all_tags( $t ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $t ) );
	}

	/** Drops the site name that SEO plugins add at the end of every title. */
	private static function short_title( $t ) {
		$site = self::plain( get_bloginfo( 'name' ) );
		// "Name | English name": SEO plugins often use only the first part.
		$names = array( $site, preg_split( '/\s+[\-–—|·•»]\s+/u', $site )[0] );
		foreach ( array_filter( array_unique( $names ) ) as $n ) {
			$cut = preg_replace( '/\s*[\-–—|·•:»]\s*' . preg_quote( $n, '/' ) . '$/u', '', $t );
			if ( is_string( $cut ) && '' !== $cut && $cut !== $t ) {
				return $cut;
			}
		}
		return $t;
	}

	/** What the SEO plugin publishes: array( title, description, noindex ). */
	private static function seo( $kind, $obj ) {
		$post = 'post' === $kind;
		$id   = $post ? $obj->ID : $obj->term_id;
		$out  = array( '', '', false );
		try {
			switch ( Env::seo() ) {
				case 'Yoast':
					if ( function_exists( 'YoastSEO' ) ) {
						$m = $post ? YoastSEO()->meta->for_post( $id ) : YoastSEO()->meta->for_term( $id );
						if ( $m ) {
							$robots = (array) $m->robots;
							$out    = array( (string) $m->title, (string) $m->description, 'noindex' === ( $robots['index'] ?? '' ) );
						}
					}
					break;
				case 'Rank Math':
					$get = function ( $k ) use ( $post, $id, $obj ) {
						$v = $post ? get_post_meta( $id, $k, true ) : get_term_meta( $id, $k, true );
						return is_string( $v ) && '' !== $v && is_callable( array( '\RankMath\Helper', 'replace_vars' ) ) ? (string) \RankMath\Helper::replace_vars( $v, $obj ) : $v;
					};
					$robots = $get( 'rank_math_robots' );
					$out    = array( (string) $get( 'rank_math_title' ), (string) $get( 'rank_math_description' ), is_array( $robots ) && in_array( 'noindex', $robots, true ) );
					break;
				case 'AIOSEO':
					if ( $post && function_exists( 'aioseo' ) && isset( aioseo()->meta->title, aioseo()->meta->description ) ) {
						$out[0] = (string) aioseo()->meta->title->getTitle( $obj );
						$out[1] = (string) aioseo()->meta->description->getDescription( $obj );
						if ( isset( aioseo()->meta->metaData ) ) {
							$m      = aioseo()->meta->metaData->getMetaData( $obj );
							$out[2] = $m && empty( $m->robots_default ) && ! empty( $m->robots_noindex );
						}
					}
					break;
			}
		} catch ( \Throwable $e ) {
			$out = array( '', '', false );
		}
		// A template that was not filled in is worse than no text.
		foreach ( array( 0, 1 ) as $i ) {
			$out[ $i ] = self::plain( $out[ $i ] );
			if ( preg_match( '/%%?[a-z_]+%|#(post|site|separator|tax)_[a-z]+/i', $out[ $i ] ) ) {
				$out[ $i ] = '';
			}
		}
		return $out;
	}

	private static function default_item( $kind, $obj ) {
		list( $title, $desc, $noindex ) = self::seo( $kind, $obj );
		$own = self::plain( 'post' === $kind ? get_the_title( $obj ) : $obj->name );
		if ( '' === $title ) {
			$title = $own;
		}
		if ( '' === $desc ) {
			if ( 'tax' === $kind ) {
				$desc = wp_trim_words( self::plain( $obj->description ), 35, '…' );
			} elseif ( '' !== $obj->post_excerpt ) {
				$desc = wp_trim_words( self::plain( strip_shortcodes( $obj->post_excerpt ) ), 35, '…' );
			} elseif ( ! Env::seo() ) {
				$desc = wp_trim_words( self::plain( Markdown::strip_shortcodes( strip_shortcodes( $obj->post_content ) ) ), 30, '…' );
			}
		}
		return array( self::short_title( $title ), $desc, $noindex );
	}

	/** Pages that belong to the system and not to a reader. */
	private static function system_pages() {
		$ids = array( (int) get_option( 'page_for_posts' ) );
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $p ) {
			$ids[] = (int) get_option( 'woocommerce_' . $p . '_page_id' );
		}
		return array_filter( $ids );
	}

	private static function other_language( $kind, $obj, $title, $url ) {
		if ( ! Settings::get()['llms']['only_lang'] ) {
			return false;
		}
		$main = '';
		$own  = '';
		$id   = 'post' === $kind ? $obj->ID : $obj->term_id;
		if ( function_exists( 'pll_default_language' ) ) {
			$main = (string) pll_default_language();
			$own  = (string) ( 'post' === $kind ? pll_get_post_language( $id ) : pll_get_term_language( $id ) );
		} elseif ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$main = (string) apply_filters( 'wpml_default_language', '' );
			$info = apply_filters( 'wpml_element_language_code', '', array( 'element_id' => $id, 'element_type' => 'post' === $kind ? $obj->post_type : $obj->taxonomy ) );
			$own  = is_string( $info ) ? $info : '';
		}
		if ( '' !== $main && '' !== $own && $main !== $own ) {
			return true;
		}
		if ( 0 !== strpos( get_locale(), 'he' ) ) {
			return false;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return 1 === preg_match( '#^/(en|ru|fr|ar|es|de)/#', $path ) || ! preg_match( '/\p{Hebrew}/u', $title );
	}

	/** Up to this many entries per section, so that a large shop gets a usable file. */
	private static function limit() {
		return max( 1, (int) apply_filters( 'agent_ready_llms_limit', 500 ) );
	}

	/** Every candidate of a section: id, url, defaults, final texts, on, and why it is off. */
	public static function items( $sec ) {
		$list = array();
		if ( 'post' === $sec['kind'] ) {
			$tree = is_post_type_hierarchical( $sec['name'] );
			$list = get_posts(
				array(
					'post_type'        => $sec['name'],
					'post_status'      => 'publish',
					'has_password'     => false,
					'numberposts'      => self::limit(),
					'orderby'          => $tree ? array( 'menu_order' => 'ASC', 'title' => 'ASC' ) : array( 'date' => 'DESC' ),
					'exclude'          => array_filter( array( 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0 ) ),
					'suppress_filters' => true,
				)
			);
		} else {
			$t    = get_terms(
				array(
					'taxonomy'   => $sec['name'],
					'hide_empty' => true,
					'number'     => self::limit(),
				)
			);
			$list = is_array( $t ) ? $t : array();
		}
		$system = self::system_pages();
		$edits  = Settings::get()['llms']['items'];
		$out    = array();
		foreach ( $list as $o ) {
			$post = 'post' === $sec['kind'];
			$id   = $post ? $o->ID : $o->term_id;
			if ( $post && ! Markdown::allowed( $id ) ) {
				continue;
			}
			$url = $post ? get_permalink( $o ) : get_term_link( $o );
			if ( ! is_string( $url ) ) {
				continue;
			}
			list( $title, $desc, $noindex ) = self::default_item( $sec['kind'], $o );
			$own  = self::plain( $post ? get_the_title( $o ) : $o->name );
			$why  = '';
			if ( $post && in_array( $id, $system, true ) ) {
				$why = 'עמוד מערכת';
			} elseif ( $noindex ) {
				$why = 'מוסתר ממנועי חיפוש';
			} elseif ( self::other_language( $sec['kind'], $o, $title . ' ' . $own, $url ) ) {
				$why = 'שפה אחרת';
			}
			$key   = ( $post ? 'p' : 't' ) . $id;
			$e     = $edits[ $key ] ?? array();
			$out[] = array(
				'key'   => $key,
				'url'   => self::readable( $url ),
				'title' => $title,
				'desc'  => $desc,
				'why'   => $why,
				'on'    => isset( $e['on'] ) ? (bool) $e['on'] : '' === $why,
				'text'  => array( '' !== ( $e['title'] ?? '' ) ? $e['title'] : $title, $e['desc'] ?? $desc ),
			);
		}
		return $out;
	}

	/** Hebrew letters instead of %D7…, unless that would break the Markdown link. */
	private static function readable( $url ) {
		$u = rawurldecode( $url );
		return preg_match( '/[\s()<>\[\]]/u', $u ) || ! preg_match( '//u', $u ) ? $url : $u;
	}

	/* ---------- The file ---------- */

	public static function default_title() {
		$n = Settings::get()['name'];
		return '' !== $n ? $n : self::plain( get_bloginfo( 'name' ) );
	}

	public static function default_summary() {
		$front = 'page' === get_option( 'show_on_front' ) ? get_post( (int) get_option( 'page_on_front' ) ) : null;
		$d     = $front ? self::seo( 'post', $front )[1] : '';
		if ( '' === $d ) {
			$d = Settings::get()['tagline'];
		}
		return '' !== $d ? $d : self::plain( get_bloginfo( 'description' ) );
	}

	private static function line( $title, $url, $desc ) {
		$title = str_replace( array( '\\', '[', ']' ), array( '/', '(', ')' ), $title );
		return '- [' . $title . '](' . $url . ')' . ( '' !== $desc ? ': ' . $desc : '' ) . "\n";
	}

	public static function build() {
		$s   = Settings::get();
		$l   = $s['llms'];
		$sum = '' !== $l['summary'] ? $l['summary'] : self::default_summary();
		$md  = '# ' . ( '' !== $l['title'] ? $l['title'] : self::default_title() ) . "\n\n";
		if ( '' !== $sum ) {
			$md .= '> ' . preg_replace( '/\s*\n\s*/', ' ', $sum ) . "\n\n";
		}
		$guide = array_filter(
			array(
				Env::on( 'agents_md' ) ? 'Guide for AI agents: ' . home_url( '/agents.md' ) : '',
				Env::on( 'md_urls' ) ? 'Every page has a Markdown version: add `.md` to its URL (home: /index.md).' : '',
			)
		);
		if ( $guide ) {
			$md .= implode( ' · ', $guide ) . "\n\n";
		}
		if ( '' !== $l['notes'] ) {
			$md .= $l['notes'] . "\n\n";
		}
		foreach ( self::sections() as $sec ) {
			if ( ! $sec['on'] ) {
				continue;
			}
			$rows = '';
			foreach ( self::items( $sec ) as $i ) {
				if ( $i['on'] ) {
					$rows .= self::line( $i['text'][0], $i['url'], $i['text'][1] );
				}
			}
			if ( '' !== $rows ) {
				$md .= '## ' . $sec['title'] . "\n\n" . $rows . "\n";
			}
		}
		$md .= "## Optional\n\n" . self::line( 'Sitemap', home_url( Env::sitemap() ), '' );
		if ( Env::on( 'skill' ) ) {
			$md .= self::line( 'Agent skill', home_url( Outputs::skill_path() ), '' );
		}
		return (string) apply_filters( 'agent_ready_llms_txt', $md );
	}

	/** Cached copy; a change in the settings or in the content builds a new one. */
	public static function text() {
		$sig = md5( VERSION . wp_json_encode( Settings::get() ) );
		$c   = get_transient( self::CACHE );
		if ( is_array( $c ) && ( $c[0] ?? '' ) === $sig ) {
			return $c[1];
		}
		$md = self::build();
		set_transient( self::CACHE, array( $sig, $md ), 12 * HOUR_IN_SECONDS );
		return $md;
	}

	/* ---------- For the settings screen ---------- */

	/** Runs $fn as if $llms was already saved. */
	public static function with( $llms, $fn ) {
		$f = function ( $s ) use ( $llms ) {
			$s['llms'] = $llms;
			return $s;
		};
		add_filter( 'agent_ready_settings', $f, 5 );
		$r = $fn();
		remove_filter( 'agent_ready_settings', $f, 5 );
		return $r;
	}

	/** One readable line for every edited item. */
	public static function describe( $items ) {
		$out = array();
		foreach ( $items as $k => $e ) {
			$id   = (int) substr( $k, 1 );
			$t    = 'p' === $k[0] ? get_post( $id ) : get_term( $id );
			$name = $t instanceof \WP_Post ? self::plain( get_the_title( $t ) ) : ( $t instanceof \WP_Term ? $t->name : 'פריט שנמחק (' . $k . ')' );
			$bits = array();
			if ( isset( $e['on'] ) ) {
				$bits[] = $e['on'] ? 'נכלל' : 'לא נכלל';
			}
			if ( isset( $e['title'] ) ) {
				$bits[] = 'כותרת: ' . $e['title'];
			}
			if ( isset( $e['desc'] ) ) {
				$bits[] = 'תיאור: ' . ( '' === $e['desc'] ? 'ללא' : $e['desc'] );
			}
			$out[] = $name . ' – ' . implode( ', ', $bits );
		}
		return implode( "\n", $out );
	}

	/** Settings that reproduce a file made by an older version: same sections, same entries. */
	public static function from_text( $txt, $llms ) {
		$old  = array();
		$text = array();
		$cur  = '';
		foreach ( preg_split( '/\R/', $txt ) as $line ) {
			if ( 0 === strpos( $line, '## ' ) ) {
				$cur = trim( substr( $line, 3 ) );
			} elseif ( '' !== $cur && preg_match( '#^- \[(.*?)\]\((https?://\S+)\)#u', $line, $m ) ) {
				$old[ rawurldecode( $m[2] ) ]  = $cur;
				$text[ rawurldecode( $m[2] ) ][] = $m[1]; // Two entries may share one address.
			}
		}
		return self::with(
			$llms,
			function () use ( $old, $text, $llms ) {
				foreach ( self::sections() as $k => $sec ) {
					$items = self::items( $sec );
					$title = '';
					foreach ( $items as $i ) {
						$title = $old[ rawurldecode( $i['url'] ) ] ?? $title;
					}
					$row = array(
						'on'    => '' !== $title,
						'title' => $title === $sec['title'] ? '' : $title,
					);
					if ( $row['on'] !== $sec['on'] || '' !== $row['title'] ) {
						$llms['sections'][ $k ] = $row;
					}
					if ( '' === $title ) {
						continue;
					}
					foreach ( $items as $i ) {
						$was = isset( $old[ rawurldecode( $i['url'] ) ] );
						if ( $was !== $i['on'] ) {
							$llms['items'][ $i['key'] ] = array( 'on' => $was );
						}
						// A title that the older version shortened in its own way is kept as it was.
						if ( $was && 1 === count( $text[ rawurldecode( $i['url'] ) ] ) && $text[ rawurldecode( $i['url'] ) ][0] !== $i['title'] ) {
							$llms['items'][ $i['key'] ]['title'] = $text[ rawurldecode( $i['url'] ) ][0];
						}
					}
				}
				return $llms;
			}
		);
	}
}
